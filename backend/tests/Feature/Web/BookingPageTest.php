<?php

namespace Tests\Feature\Web;

use App\Models\AppNotification;
use App\Models\BookingRequest;
use App\Models\Branch;
use App\Models\FeatureSwitch;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\Plan;
use App\Models\RateRule;
use App\Models\Reservation;
use App\Models\RoomType;
use App\Models\User;
use App\Services\HotelDefaults;
use App\Services\HotelSettings;
use App\Services\Switches;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** A hotel's public booking page (owner, 14 Nov 2026, "2a"): off by default, requests only, no cookies, "Powered by" on Free. */
class BookingPageTest extends TestCase
{
    use RefreshDatabase;

    private Hotel $hotel;

    private User $admin;

    private Branch $branch;

    private RoomType $type;

    protected function setUp(): void
    {
        parent::setUp();
        $this->hotel = Hotel::factory()->create(['name' => 'Lake Tana Lodge', 'status' => 'active', 'plan_id' => Plan::where('code', 'free')->value('id')]);
        app(HotelDefaults::class)->apply($this->hotel);
        $this->branch = Branch::factory()->for($this->hotel)->create();
        $this->type = app(TenantContext::class)->runAs($this->hotel, fn () => RoomType::create(['branch_id' => $this->branch->id, 'name' => 'Lake view', 'base_capacity' => 2, 'max_capacity' => 3, 'nightly_price' => '2500', 'currency' => 'ETB']));
        $this->admin = User::factory()->withRole($this->hotel, 'hotel_admin')->create();
    }

    private function turnOn(array $extra = []): string
    {
        return $this->actingAs($this->admin)->putJson('/api/v1/settings/booking-page', $extra + ['enabled' => true, 'note' => 'Breakfast included.'])
            ->assertOk()->assertJsonPath('data.enabled', true)->json('data.slug');
    }

    private function body(array $extra = []): array
    {
        return $extra + [
            'branch_id' => $this->branch->id, 'room_type_id' => $this->type->id, 'check_in' => now()->addDays(3)->toDateString(), 'check_out' => now()->addDays(5)->toDateString(),
            'adults' => 2, 'children' => 0, 'name' => 'Abebe Kebede', 'phone' => '+251 911 223 344', 'email' => '', 'note' => 'Late arrival',
            'form_token' => Crypt::encryptString((string) (now()->timestamp - 20)), 'website' => '',
        ];
    }

    public function test_the_page_is_off_until_the_hotel_turns_it_on(): void
    {
        $this->get('/h/lake-tana-lodge')->assertNotFound();
        $slug = $this->turnOn();
        $this->assertSame('lake-tana-lodge', $slug);
        $r = $this->get("/h/{$slug}")->assertOk();
        $this->assertEmpty($r->headers->getCookies());
        $this->assertStringContainsString("form-action 'self'", $r->headers->get('Content-Security-Policy'));
        $r->assertSee('Lake view')->assertSee('ETB 2,500')->assertSee('Breakfast included.')->assertSee('Powered by');
        $this->assertStringNotContainsString('<script', $r->getContent());
    }

    public function test_a_guest_sends_a_request_and_reception_is_told(): void
    {
        $slug = $this->turnOn();
        $receptionist = User::factory()->withRole($this->hotel, 'receptionist')->create();
        $receptionist->branches()->attach($this->branch);
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.77'])->post("/h/{$slug}", $this->body())->assertRedirect("/h/{$slug}?sent=1&lang=en");
        $this->get("/h/{$slug}?sent=1")->assertSee('Your request was sent.');

        $req = BookingRequest::withoutGlobalScope('hotel')->firstOrFail();
        $this->assertSame([$this->hotel->id, 'new', 'Abebe Kebede', $this->type->id], [$req->hotel_id, $req->status, $req->name, $req->room_type_id]);
        // No network address is kept for guests.
        $this->assertFalse(Schema::hasColumn('booking_requests', 'ip'));
        $this->assertStringNotContainsString('127.0.0.1', json_encode(DB::table('booking_requests')->first()));
        $this->assertTrue(AppNotification::where('user_id', $receptionist->id)->where('source', 'booking_request')->exists());
        $this->assertSame([], $this->whereStored('203.0.113.77'), 'the guest\'s network address was saved');

        $this->actingAs($receptionist)->getJson('/api/v1/booking-requests')->assertOk()->assertJsonPath('data.0.name', 'Abebe Kebede')->assertJsonPath('new', 1);
        $this->postJson("/api/v1/booking-requests/{$req->id}/decline")->assertOk()->assertJsonPath('data.status', 'declined');
        $this->postJson("/api/v1/booking-requests/{$req->id}/decline")->assertJsonValidationErrors('status'); // once
    }

    public function test_a_request_is_linked_only_to_a_booking_of_your_own_branches(): void
    {
        $slug = $this->turnOn();
        $this->post("/h/{$slug}", $this->body())->assertRedirect();
        $req = BookingRequest::withoutGlobalScope('hotel')->firstOrFail();
        $other = Branch::factory()->for($this->hotel)->create(['name' => 'Other']);
        $booking = app(TenantContext::class)->runAs($this->hotel, function () use ($other) {
            $guest = Guest::create(['first_name' => 'Other', 'last_name' => 'Branch']);

            return Reservation::create(['branch_id' => $other->id, 'code' => 'OT-26-00001', 'guest_id' => $guest->id, 'source' => 'phone', 'stay_type' => 'nightly',
                'check_in_at' => now()->addDays(3), 'check_out_at' => now()->addDays(5), 'status' => 'confirmed', 'currency' => 'ETB']);
        });
        $receptionist = User::factory()->withRole($this->hotel, 'receptionist')->create();
        $receptionist->branches()->attach($this->branch);

        $this->actingAs($receptionist)->postJson("/api/v1/booking-requests/{$req->id}/accept", ['reservation_id' => $booking->id])->assertJsonValidationErrors('reservation_id');
        $this->assertSame('new', $req->fresh()->status);
        // An id that is not a number is "not found", never a server error.
        $this->getJson('/api/v1/booking-requests/abc')->assertNotFound();
        $this->postJson('/api/v1/booking-requests/abc/decline')->assertNotFound();
    }

    public function test_the_page_speaks_amharic_by_link_or_by_the_hotel_default(): void
    {
        $slug = $this->turnOn();
        $r = $this->get("/h/{$slug}?lang=am")->assertOk();
        $html = $r->getContent();
        $this->assertStringContainsString('<html lang="am">', $html);
        $this->assertStringContainsString('ክፍል ያስይዙ', $html);
        $this->assertStringContainsString('action="/h/'.$slug.'?lang=am"', $html);
        $this->assertStringContainsString('hreflang="en"', $html);
        $this->assertStringContainsString('noto-sans-ethiopic-400.woff2', $html); // the font, only for Amharic
        $this->assertStringContainsString("font-src 'self'", $r->headers->get('Content-Security-Policy'));
        $this->assertEmpty($r->headers->getCookies());

        // Amharic errors, and the answer page stays in Amharic.
        $this->post("/h/{$slug}?lang=am", $this->body(['check_in' => now()->subDay()->toDateString()]))->assertStatus(422)->assertSee('ዛሬን ወይም ከዚያ በኋላ ያለ ቀን ይምረጡ።');
        $this->post("/h/{$slug}?lang=am", $this->body(['name' => '']))->assertStatus(422)->assertSee('ስም ያስፈልጋል።');
        $this->post("/h/{$slug}?lang=am", $this->body())->assertRedirect("/h/{$slug}?sent=1&lang=am");

        // A hotel whose default is Amharic: Amharic without ?lang, English with ?lang=en.
        app(TenantContext::class)->runAs($this->hotel, fn () => app(HotelSettings::class)->put(['language' => 'am']));
        $this->assertStringContainsString('<html lang="am">', $this->get("/h/{$slug}")->getContent());
        $en = $this->get("/h/{$slug}?lang=en")->getContent();
        $this->assertStringContainsString('<html lang="en">', $en);
        $this->assertStringNotContainsString('noto-sans-ethiopic', $en);
        $this->get("/h/{$slug}?lang=xx")->assertOk(); // unknown: the default, never an error
    }

    public function test_guests_see_the_price_night_by_night_and_the_minimum_stay(): void
    {
        $slug = $this->turnOn();
        app(TenantContext::class)->runAs($this->hotel, fn () => RateRule::create(['name' => 'Weekend', 'rule_type' => 'weekend', 'days_of_week' => [6, 7], 'adjustment' => 'amount', 'value' => '500', 'priority' => 10, 'is_active' => true]));
        $sat = now()->next(Carbon::SATURDAY)->toDateString();
        $mon = now()->next(Carbon::SATURDAY)->addDays(2)->toDateString();
        $r = $this->get("/h/{$slug}?check_in={$sat}&check_out={$mon}&room_type_id={$this->type->id}")->assertOk();
        $r->assertSee('Price night by night')->assertSee('ETB 3,000.00')->assertSee('ETB 6,000.00')->assertSee('Weekend');
        $this->assertStringContainsString('value="'.$sat.'"', $r->getContent()); // the request form keeps the dates
        $this->assertEmpty($r->headers->getCookies());
        $this->get("/h/{$slug}?check_in=2020-01-01&check_out=2020-01-02")->assertOk()->assertSee('Choose an arrival from today');

        // Minimum stay: Starter and up.
        app(TenantContext::class)->runAs($this->hotel, fn () => RateRule::create(['name' => 'High season', 'rule_type' => 'season', 'start_date' => now()->toDateString(), 'end_date' => now()->addMonth()->toDateString(), 'adjustment' => 'percent', 'value' => '0', 'min_stay' => 3, 'priority' => 1, 'is_active' => true]));
        $this->get("/h/{$slug}?check_in={$sat}&check_out={$mon}&room_type_id={$this->type->id}")->assertDontSee('stays of at least');
        $this->hotel->update(['plan_id' => Plan::where('code', 'starter')->value('id')]);
        app(Switches::class)->flush();
        $this->get("/h/{$slug}?check_in={$sat}&check_out={$mon}&room_type_id={$this->type->id}")->assertSee('High season: stays of at least 3 nights.');
        $this->post("/h/{$slug}", $this->body(['check_in' => $sat, 'check_out' => $mon]))->assertStatus(422)->assertSee('stays of at least 3 nights');
    }

    public function test_bad_input_and_bots_are_refused_without_saving(): void
    {
        $slug = $this->turnOn();
        $this->post("/h/{$slug}", $this->body(['website' => 'spam']))->assertRedirect("/h/{$slug}?sent=1&lang=en");
        $this->post("/h/{$slug}", $this->body(['form_token' => Crypt::encryptString((string) now()->timestamp)]))->assertStatus(422)->assertSee('check the form');
        $this->post("/h/{$slug}", $this->body(['check_in' => now()->subDay()->toDateString()]))->assertStatus(422)->assertSee('Choose today or a later day.');
        $this->post("/h/{$slug}", $this->body(['phone' => 'call me']))->assertStatus(422);
        $this->post("/h/{$slug}", $this->body(['check_out' => now()->addDays(90)->toDateString()]))->assertStatus(422)->assertSee('please call the hotel');
        $this->assertSame(0, BookingRequest::withoutGlobalScope('hotel')->count());
    }

    public function test_another_hotels_room_or_branch_cannot_be_used(): void
    {
        $slug = $this->turnOn();
        $other = Hotel::factory()->create();
        app(HotelDefaults::class)->apply($other);
        $otherBranch = Branch::factory()->for($other)->create();
        $otherType = app(TenantContext::class)->runAs($other, fn () => RoomType::create(['branch_id' => $otherBranch->id, 'name' => 'Theirs', 'base_capacity' => 2, 'max_capacity' => 2, 'nightly_price' => '100', 'currency' => 'ETB']));
        $this->post("/h/{$slug}", $this->body(['branch_id' => $otherBranch->id]))->assertStatus(422);
        $this->post("/h/{$slug}", $this->body(['room_type_id' => $otherType->id]))->assertStatus(422);
        $this->assertSame(0, BookingRequest::withoutGlobalScope('hotel')->count());
        // And other hotels' staff never see the requests.
        $this->post("/h/{$slug}", $this->body())->assertRedirect();
        $this->actingAs(User::factory()->withRole($other, 'hotel_admin')->create())->getJson('/api/v1/booking-requests')->assertJsonCount(0, 'data');
    }

    public function test_accepting_links_the_booking_made_with_the_normal_form(): void
    {
        $slug = $this->turnOn();
        $this->post("/h/{$slug}", $this->body())->assertRedirect();
        $req = BookingRequest::withoutGlobalScope('hotel')->firstOrFail();
        $reservationId = DB::table('reservations')->insertGetId([
            'hotel_id' => $this->hotel->id, 'branch_id' => $this->branch->id, 'code' => 'RES-T-1', 'guest_id' => app(TenantContext::class)->runAs($this->hotel, fn () => Guest::create(['first_name' => 'Abebe'])->id),
            'source' => 'other', 'stay_type' => 'nightly', 'check_in_at' => now()->addDays(3), 'check_out_at' => now()->addDays(5), 'status' => 'confirmed', 'currency' => 'ETB',
            'subtotal' => '5000', 'total' => '5000', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($this->admin)->postJson("/api/v1/booking-requests/{$req->id}/accept", ['reservation_id' => $reservationId])->assertOk()
            ->assertJsonPath('data.status', 'accepted')->assertJsonPath('data.reservation_id', $reservationId);
    }

    public function test_powered_by_goes_away_with_branding_and_locked_or_suspended_hotels_have_no_page(): void
    {
        $slug = $this->turnOn();
        FeatureSwitch::create(['key' => 'feature.branding', 'level' => 'hotel', 'target_id' => $this->hotel->id, 'value' => true]);
        app(Switches::class)->flush();
        $this->get("/h/{$slug}")->assertOk()->assertDontSee('Powered by');

        $this->hotel->forceFill(['signup_status' => 'pending'])->save();
        $this->get("/h/{$slug}")->assertNotFound();
        $this->hotel->forceFill(['signup_status' => null, 'status' => 'suspended', 'suspended_at' => now()])->save();
        $this->get("/h/{$slug}")->assertNotFound();
    }

    public function test_only_settings_staff_change_the_page_and_the_link_is_unique(): void
    {
        $receptionist = User::factory()->withRole($this->hotel, 'receptionist')->create();
        $this->actingAs($receptionist)->putJson('/api/v1/settings/booking-page', ['enabled' => true])->assertForbidden();
        $other = Hotel::factory()->create(['booking_slug' => 'taken']);
        $this->actingAs($this->admin)->putJson('/api/v1/settings/booking-page', ['enabled' => true, 'slug' => 'taken'])->assertJsonValidationErrors('slug');
        $this->putJson('/api/v1/settings/booking-page', ['enabled' => true, 'slug' => 'My Lodge'])->assertOk()->assertJsonPath('data.slug', 'my-lodge')
            ->assertJsonPath('data.url', rtrim((string) config('app.url'), '/').'/h/my-lodge');
        $this->assertNotNull($other);
    }
}
