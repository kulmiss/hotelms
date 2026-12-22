<?php

namespace Tests\Feature\Front;

use App\Models\Guest;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Reservation;
use App\Models\ReservationRoom;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use App\Services\DemoHotel;
use App\Services\HotelSettings;
use App\Support\Money;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\PlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Many front-desk actions in a random order on the demo hotel (split, stay longer, move, charge, discount,
 * pay, leave early or on time). After every action the money must still add up:
 * each bill's totals, the payments, and the nights on the bills = the booked nights.
 */
class MoneyInvariantsTest extends TestCase
{
    use RefreshDatabase;

    public function test_bills_always_add_up_after_any_front_desk_action(): void
    {
        $this->seed(PlatformSeeder::class);
        $hotel = app(DemoHotel::class)->reset(80);
        $admin = User::where('email', DemoHotel::email('hotel_admin'))->firstOrFail();
        $this->actingAs($admin);
        $seed = (int) (getenv('MONEY_SEED') ?: 20261222);
        mt_srand($seed);
        $in = fn (callable $fn) => app(TenantContext::class)->runAs($hotel, $fn);
        $cash = $in(fn () => PaymentMethod::where('type', 'cash')->value('id') ?? PaymentMethod::value('id'));
        $stays = $in(fn () => Reservation::where('status', 'checked_in')->where('stay_type', 'nightly')->orderBy('id')->limit(6)->pluck('id')->all());
        // Group stays too (2 rooms, 4 nights, some with a discount): the demo has none in the house.
        $branch = $admin->accessibleBranches()->first();
        $in(fn () => app(HotelSettings::class)->put(['allow_pay_later' => true]));
        $guest = $in(fn () => Guest::where('is_blacklisted', false)->value('id'));
        foreach ([0, 10, 0, 5, 0, 10] as $discount) {
            $free = collect($this->getJson('/api/v1/front-desk/walk-in/rooms?'.http_build_query(['branch_id' => $branch->id, 'stay_type' => 'nightly', 'check_out' => now('Africa/Addis_Ababa')->addDays(3)->toDateString()]))->json('data'))
                ->groupBy('room_type_id')->first(fn ($g) => $g->count() >= 2);
            if (! $free) {
                break;
            }
            $res = $this->postJson('/api/v1/front-desk/walk-in', ['branch_id' => $branch->id, 'stay_type' => 'nightly', 'check_out' => now('Africa/Addis_Ababa')->addDays(3)->toDateString(),
                'guest_id' => $guest, 'discount_percent' => (string) $discount, 'pay_later' => true,
                'rooms' => [['room_type_id' => $free[0]['room_type_id'], 'room_id' => $free[0]['id']], ['room_type_id' => $free[1]['room_type_id'], 'room_id' => $free[1]['id']]]]);
            if ($res->getStatusCode() === 422 && $res->json('errors.rooms')) {
                continue; // fewer rooms of that type left than the two asked (promised to other bookings)
            }
            $res->assertCreated();
            $id = $res->json('data.id');
            $stays[] = $id;
        }
        // Hourly stays (2 rooms, 3 hours): extend by hours, split, charge, pay, check out.
        foreach ([0, 10] as $discount) {
            $free = collect($this->getJson('/api/v1/front-desk/walk-in/rooms?'.http_build_query(['branch_id' => $branch->id, 'stay_type' => 'hourly', 'hours' => 3]))->json('data'))
                ->filter(fn ($r) => $in(fn () => RoomType::whereKey($r['room_type_id'])->whereNotNull('hourly_price')->exists()))
                ->groupBy('room_type_id')->first(fn ($g) => $g->count() >= 2);
            if (! $free) {
                break;
            }
            $free = $free->values();
            $res = $this->postJson('/api/v1/front-desk/walk-in', ['branch_id' => $branch->id, 'stay_type' => 'hourly', 'hours' => 3,
                'guest_id' => $guest, 'discount_percent' => (string) $discount, 'pay_later' => true,
                'rooms' => [['room_type_id' => $free[0]['room_type_id'], 'room_id' => $free[0]['id']], ['room_type_id' => $free[1]['room_type_id'], 'room_id' => $free[1]['id']]]]);
            if ($res->getStatusCode() === 422 && $res->json('errors.rooms')) {
                continue; // fewer rooms of that type left than the two asked (promised to other bookings)
            }
            $res->assertCreated();
            $stays[] = $res->json('data.id');
        }
        $this->assertGreaterThanOrEqual(8, count($stays));

        $errors = [];
        foreach ($stays as $id) {
            $actions = ['extend', 'move', 'charge', 'discount', 'pay', 'extend', 'charge'];
            shuffle($actions);
            foreach (array_merge(['split'], array_slice($actions, 0, 5), ['checkout']) as $action) {
                $res = $this->act($action, $id, $cash, $in);
                if ($res && $res->getStatusCode() >= 500) {
                    $errors[] = "{$action} on {$id}: ".mb_substr((string) $res->json('message'), 0, 200);
                }
                app(TenantContext::class)->set(null);
                foreach ($in(fn () => $this->problems($id)) as $p) {
                    $errors[] = "after {$action} on {$id}: {$p}";
                }
            }
        }

        $this->assertSame([], $errors, "seed {$seed}\n".implode("\n", array_slice($errors, 0, 30)));
    }

    private function act(string $action, int $id, int $cash, callable $in)
    {
        $r = $this->getJson("/api/v1/reservations/{$id}")->json('data');
        if (($r['status'] ?? null) !== 'checked_in') {
            return null;
        }
        $bill = collect($r['invoices'] ?? [])->firstWhere('status', '!=', 'void');

        return match ($action) {
            'split' => $bill ? $this->postJson("/api/v1/invoices/{$bill['id']}/split") : null,
            'extend' => $this->postJson("/api/v1/reservations/{$id}/extend", $r['stay_type'] === 'nightly'
                ? ['check_out' => date('Y-m-d', strtotime(substr((string) $r['check_out_at'], 0, 10).' +1 day'))] : ['hours' => 2]),
            'move' => ($free = $in(fn () => Room::where('branch_id', $r['branch']['id'])->where('status', 'available')
                ->whereNotIn('id', ReservationRoom::whereIn('status', Reservation::ACTIVE)->where('blocked_until', '>', now())->whereNotNull('room_id')->select('room_id'))->orderBy('id')->skip(mt_rand(0, 3))->value('id')))
                ? $this->postJson("/api/v1/reservations/{$id}/rooms/{$r['rooms'][0]['id']}/move", ['room_id' => $free]) : null,
            'charge' => $bill ? $this->postJson("/api/v1/invoices/{$bill['id']}/items", ['type' => 'extra', 'description' => 'Minibar', 'quantity' => '2', 'unit_price' => '123.45']) : null,
            'discount' => $bill ? $this->postJson("/api/v1/invoices/{$bill['id']}/items", ['type' => 'discount', 'discount_percent' => '5']) : null,
            'pay' => $this->postJson("/api/v1/reservations/{$id}/payments", ['type' => 'payment', 'payment_method_id' => $cash, 'amount' => '500.00']),
            'checkout' => $this->postJson("/api/v1/reservations/{$id}/check-out", ['approve_balance' => true]),
        };
    }

    /** @return list<string> */
    private function problems(int $id): array
    {
        $out = [];
        $reservation = Reservation::with('rooms.rates')->find($id);
        $bills = Invoice::where('reservation_id', $id)->where('status', '!=', 'void')->with('items.taxes')->get();
        foreach ($bills as $b) {
            $items = $b->items;
            $sub = Money::sum($items->where('type', '!=', 'discount')->pluck('amount')->map(fn ($v) => (string) $v));
            $disc = Money::sub('0', Money::sum($items->where('type', 'discount')->pluck('amount')->map(fn ($v) => (string) $v)));
            $tax = Money::sum($items->flatMap(fn (InvoiceItem $i) => $i->taxes->where('is_inclusive', false)->pluck('amount'))->map(fn ($v) => (string) $v));
            $total = Money::add(Money::sub($sub, $disc), $tax);
            $pays = Payment::where('invoice_id', $b->id)->get();
            $paid = Money::sub(Money::sum($pays->where('type', '!=', 'refund')->pluck('amount_in_base')->map(fn ($v) => (string) $v)), Money::sum($pays->where('type', 'refund')->pluck('amount_in_base')->map(fn ($v) => (string) $v)));
            foreach (['total' => $total, 'paid_total' => $paid, 'balance' => Money::sub($total, $paid)] as $k => $want) {
                if (Money::compare((string) $b->{$k}, $want) !== 0) {
                    $out[] = "bill {$b->number} {$k} {$b->{$k}} ≠ {$want}";
                }
            }
        }
        // The nights on the bills are the booked nights, once each.
        $ids = $bills->pluck('id');
        foreach ($reservation->rooms as $rr) {
            /** @var ReservationRoom $rr */
            // Every booked rate (night or block of hours) is on a bill once, at its price.
            $booked = $rr->rates->map(fn ($x) => $x->date->toDateString().'='.Money::round((string) $x->amount))->sort()->values()->all();
            $billed = InvoiceItem::whereIn('invoice_id', $ids)->where('reservation_room_id', $rr->id)->where('type', 'room')->get()
                ->map(fn ($i) => $i->service_date->toDateString().'='.Money::round((string) $i->unit_price))->sort()->values()->all();
            if ($bills->isNotEmpty() && $booked !== $billed) {
                $out[] = "room {$rr->id}: nights booked ".implode(',', $booked).' but billed '.implode(',', $billed);
            }
        }
        $paidAll = Payment::where('reservation_id', $id)->get();
        $net = Money::sub(Money::sum($paidAll->where('type', '!=', 'refund')->pluck('amount_in_base')->map(fn ($v) => (string) $v)), Money::sum($paidAll->where('type', 'refund')->pluck('amount_in_base')->map(fn ($v) => (string) $v)));
        if (Money::compare((string) $reservation->paid_total, $net) !== 0) {
            $out[] = "booking paid_total {$reservation->paid_total} ≠ {$net}";
        }

        return $out;
    }
}
