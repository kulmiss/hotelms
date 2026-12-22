<?php

namespace Tests\Feature\Admin;

use App\Models\Hotel;
use App\Models\Plan;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Services\HotelBilling;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class SubscriptionPaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Plan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-10 10:00:00');
        $this->owner = User::factory()->superAdmin()->create();
        $this->plan = Plan::factory()->create(['price_per_room' => '100.00', 'minimum_monthly' => '2000.00']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function pay(Hotel $hotel, array $overrides = [])
    {
        return $this->actingAs($this->owner)->postJson("/api/v1/admin/hotels/{$hotel->id}/payments", [
            'plan_id' => $this->plan->id,
            'amount' => '2000.00',
            'currency' => 'ETB',
            'method' => 'bank_transfer',
            'reference' => 'CBE-123',
            'billing_cycle' => 'monthly',
            'periods' => 1,
            ...$overrides,
        ]);
    }

    public function test_payment_reactivates_a_suspended_hotel_immediately(): void
    {
        $hotel = Hotel::factory()->create(['status' => 'suspended', 'subscription_ends_at' => '2026-10-01', 'trial_ends_at' => null]);

        $this->pay($hotel)->assertCreated()
            ->assertJsonPath('hotel.status', 'active')
            ->assertJsonPath('hotel.subscription_ends_at', '2026-12-09');
    }

    public function test_paying_early_adds_to_the_end_of_the_current_period(): void
    {
        $hotel = Hotel::factory()->create(['subscription_ends_at' => '2026-11-30']);

        $this->pay($hotel, ['billing_cycle' => 'yearly', 'amount' => '20000.00'])->assertCreated()
            ->assertJsonPath('hotel.subscription_ends_at', '2027-11-30')
            ->assertJsonPath('data.months', 12);
    }

    public function test_paying_during_the_trial_starts_after_the_trial_and_pays_its_invoice(): void
    {
        $hotel = Hotel::factory()->create(['status' => 'trial', 'trial_ends_at' => '2026-11-15', 'subscription_ends_at' => null, 'plan_id' => $this->plan->id, 'billing_cycle' => 'monthly']);
        $invoice = app(HotelBilling::class)->issue($hotel, null, false); // a week before the trial ends
        $this->assertSame('2026-11-16', $invoice->period_start->toDateString());

        // Paid early: the trial days are kept, and the invoice for that period is paid.
        $this->pay($hotel)->assertCreated()->assertJsonPath('hotel.subscription_ends_at', '2026-12-15');
        $this->assertSame('2026-11-16', substr((string) SubscriptionPayment::latest('id')->value('period_start'), 0, 10));
        $this->assertSame('paid', $invoice->fresh()->status);
    }

    public function test_a_period_starting_on_the_31st_loses_no_days(): void
    {
        $hotel = Hotel::factory()->create(['subscription_ends_at' => '2027-01-30', 'plan_id' => $this->plan->id, 'billing_cycle' => 'monthly']);
        // 31 Jan + one month: there is no 31 Feb, so it runs to the end of February (not 27 Feb).
        $this->assertSame(['2027-01-31', '2027-02-28'], array_map(fn ($d) => $d->toDateString(), app(HotelBilling::class)->nextPeriod($hotel)));
        $this->pay($hotel)->assertCreated()->assertJsonPath('hotel.subscription_ends_at', '2027-02-28');
        $this->pay($hotel->fresh())->assertCreated()->assertJsonPath('hotel.subscription_ends_at', '2027-03-31');
        // A normal date keeps its day: 10 Jan → 9 Feb.
        $other = Hotel::factory()->create(['subscription_ends_at' => '2027-01-09']);
        $this->pay($other)->assertCreated()->assertJsonPath('hotel.subscription_ends_at', '2027-02-09');
    }

    public function test_quote_uses_the_plan_minimum_until_rooms_exist(): void
    {
        $hotel = Hotel::factory()->create();

        $this->actingAs($this->owner)
            ->getJson("/api/v1/admin/hotels/{$hotel->id}/payments/quote?plan_id={$this->plan->id}&billing_cycle=yearly&periods=1")
            ->assertOk()
            ->assertJsonPath('amount', '20000.00') // 2000 minimum × 10 months
            ->assertJsonPath('months', 12);
    }

    public function test_amount_must_be_positive(): void
    {
        $hotel = Hotel::factory()->create();

        $this->pay($hotel, ['amount' => '0'])->assertUnprocessable()->assertJsonValidationErrors('amount');
    }
}
