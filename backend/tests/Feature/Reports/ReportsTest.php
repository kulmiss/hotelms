<?php

namespace Tests\Feature\Reports;

use App\Models\Branch;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\PaymentMethod;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use App\Services\HotelDefaults;
use App\Services\Reports\Insights;
use App\Support\Money;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Every report number is checked against known data (build-plan.md risk 4). */
class ReportsTest extends TestCase
{
    use RefreshDatabase;

    private Hotel $hotel;

    private Branch $branch;

    private User $admin;

    private int $cash;

    private int $reservationId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->at('2026-11-12 09:00');
        $this->hotel = Hotel::factory()->create(['plan_id' => Plan::factory()->create(['max_rooms' => null, 'modules' => []])->id, 'default_currency' => 'ETB']);
        $this->branch = Branch::factory()->for($this->hotel)->create(['name' => 'Bole', 'check_in_time' => '14:00', 'check_out_time' => '12:00']);
        app(HotelDefaults::class)->apply($this->hotel);
        $this->admin = User::factory()->withRole($this->hotel, 'hotel_admin')->create();

        [$type, $guest, $room] = $this->inHotel(function () {
            $type = RoomType::create(['branch_id' => $this->branch->id, 'name' => 'Standard', 'base_capacity' => 2, 'max_capacity' => 2, 'nightly_price' => '2000', 'currency' => 'ETB']);
            $room = Room::create(['branch_id' => $this->branch->id, 'room_type_id' => $type->id, 'number' => '101', 'status' => 'available']);
            Room::create(['branch_id' => $this->branch->id, 'room_type_id' => $type->id, 'number' => '102', 'status' => 'available']);
            $this->cash = PaymentMethod::where('name', 'Cash')->value('id');

            return [$type, Guest::create(['first_name' => 'Abebe', 'nationality' => 'Ethiopian']), $room];
        });

        // One stay 12 → 14 Nov with laundry, fully paid; one booking cancelled late.
        $this->actingAs($this->admin);
        $book = fn (string $in, string $out) => $this->postJson('/api/v1/reservations', ['branch_id' => $this->branch->id, 'stay_type' => 'nightly', 'check_in' => $in, 'check_out' => $out, 'guest_id' => $guest->id, 'source' => 'phone', 'rooms' => [['room_type_id' => $type->id]]])->json('data.id');
        $this->reservationId = $book('2026-11-12', '2026-11-14');
        $cancelled = $book('2026-11-13', '2026-11-14');
        $this->postJson("/api/v1/reservations/$cancelled/cancel", ['reason' => 'Changed plans'])->assertOk(); // inside 48 h: 1 night fee

        $this->at('2026-11-12 15:00');
        $stay = $this->getJson("/api/v1/reservations/{$this->reservationId}")->json('data.rooms.0.id');
        $this->postJson("/api/v1/reservations/{$this->reservationId}/check-in", ['rooms' => [['id' => $stay, 'room_id' => $room->id]], 'payment' => ['payment_method_id' => $this->cash, 'amount' => '1380']])->assertOk();
        $invoice = $this->getJson("/api/v1/reservations/{$this->reservationId}")->json('data.invoices.0.id');
        $this->postJson("/api/v1/invoices/$invoice/items", ['type' => 'extra', 'description' => 'Laundry', 'quantity' => '2', 'unit_price' => '150'])->assertCreated();
        $this->at('2026-11-14 11:00');
        $this->postJson("/api/v1/reservations/{$this->reservationId}/check-out", ['payment' => ['payment_method_id' => $this->cash, 'amount' => '3565']])->assertOk();
    }

    private function at(string $time): void
    {
        $this->travelTo(Carbon::parse($time, 'Africa/Addis_Ababa'));
    }

    private function inHotel(callable $fn): mixed
    {
        return app(TenantContext::class)->runAs($this->hotel, $fn);
    }

    public function test_kpis_match_the_stay(): void
    {
        $k = $this->getJson('/api/v1/reports/overview?from=2026-11-12&to=2026-11-14')->assertOk()->json('data.kpis');

        $this->assertSame(6, $k['available_nights']); // 2 rooms × 3 days
        $this->assertSame(2, $k['room_nights']);
        $this->assertEquals(33.3, $k['occupancy']);
        $this->assertSame('4000.00', $k['room_revenue']);
        $this->assertSame('2000.00', $k['adr']);
        $this->assertSame('666.67', $k['revpar']);
        $this->assertSame('300.00', $k['extras']);
        $this->assertSame('2000.00', $k['cancellation_fees']);
        $this->assertSame('6300.00', $k['revenue']); // 4000 rooms + 300 laundry + 2000 cancellation fee
        $this->assertSame('645.00', $k['tax']);
        $this->assertSame('4945.00', $k['payments']);
        $this->assertSame(2, $k['bookings']);
        $this->assertEquals(50, $k['cancellation_rate']);
        $this->assertEquals(2, $k['average_stay']);
    }

    public function test_daily_series_room_types_and_compare(): void
    {
        $res = $this->getJson('/api/v1/reports/performance?from=2026-11-12&to=2026-11-14&compare=prev')->assertOk();
        $daily = collect($res->json('data.daily'))->keyBy('date');
        $this->assertSame(1, $daily['2026-11-12']['room_nights']);
        $this->assertEquals(50, $daily['2026-11-13']['occupancy']);
        $this->assertSame(0, $daily['2026-11-14']['room_nights']);
        $this->assertSame('1380.00', $daily['2026-11-12']['payments']);
        $this->assertSame('3565.00', $daily['2026-11-14']['payments']);
        // The days add up to the Revenue total (12 Nov: night 2000 + laundry 300 + the cancellation fee 2000, cancelled that day).
        $this->assertSame('2000.00', $daily['2026-11-12']['room_revenue']);
        $this->assertSame(['4300.00', '2000.00', '0.00'], [$daily['2026-11-12']['revenue'], $daily['2026-11-13']['revenue'], $daily['2026-11-14']['revenue']]);
        $this->assertSame($res->json('data.kpis.revenue'), Money::sum($daily->pluck('revenue')->all()));
        $res->assertJsonPath('data.room_types.0.room_nights', 2)->assertJsonPath('data.compare_range', ['2026-11-09', '2026-11-11'])->assertJsonPath('data.compare.room_nights', 0);
    }

    public function test_money_reports(): void
    {
        $this->getJson('/api/v1/reports/payments?from=2026-11-01&to=2026-11-30')->assertJsonPath('data.total', '4945.00')->assertJsonPath('data.by_method.0.method', 'Cash');
        $tax = $this->getJson('/api/v1/reports/tax?from=2026-11-01&to=2026-11-30')->json('data.rows.0');
        $this->assertSame(['VAT', '4300.00', '645.00'], [$tax['name'], $tax['base'], $tax['tax']]);
        $this->getJson('/api/v1/reports/outstanding')->assertJsonCount(0, 'data.rows');
        $this->getJson('/api/v1/reports/cancellations?from=2026-11-01&to=2026-11-30')->assertJsonPath('data.cancelled', 1)->assertJsonPath('data.fees', '2000.00');
        $this->getJson('/api/v1/reports/guests?from=2026-11-01&to=2026-11-30')->assertJsonPath('data.nationalities.0.nationality', 'Ethiopian')->assertJsonPath('data.top.0.spent', '4945.00');
    }

    public function test_drilldown_shows_the_bookings_behind_a_number(): void
    {
        $this->getJson('/api/v1/reports/drilldown?metric=room_nights&date=2026-11-13')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.room', '101');
        $this->getJson('/api/v1/reports/drilldown?metric=payments&date=2026-11-14')->assertJsonPath('data.0.amount', '3565.00');
    }

    public function test_drilldown_follows_the_report_permission_of_each_number(): void
    {
        $role = $this->inHotel(function () {
            $role = Role::create(['name' => 'Occupancy only', 'max_discount_percent' => '0']);
            $role->syncPermissions(['reports.occupancy']);

            return $role;
        });
        $user = User::factory()->create(['hotel_id' => $this->hotel->id, 'role_id' => $role->id]);
        $user->branches()->attach($this->branch->id);
        $this->actingAs($user)->getJson('/api/v1/reports/drilldown?metric=room_nights&date=2026-11-13')->assertOk();
        $this->getJson('/api/v1/reports/drilldown?metric=payments&date=2026-11-14')->assertForbidden(); // money needs the payments report
    }

    public function test_export_to_csv_and_excel(): void
    {
        $csv = $this->get('/api/v1/reports/performance?from=2026-11-12&to=2026-11-14&format=csv')->assertOk()->getContent();
        $this->assertStringContainsString('2026-11-13', (string) $csv);
        $this->assertStringStartsWith('PK', $this->get('/api/v1/reports/tax?from=2026-11-01&to=2026-11-30&format=xlsx')->assertOk()->getContent());
    }

    public function test_dashboard_booking_pace_and_few_database_questions(): void
    {
        // QA #120 speed: the 7-day pace is one question, revenue today is not a full KPI set, rooms are counted once.
        $this->at('2026-11-12 16:00');
        DB::flushQueryLog();
        DB::enableQueryLog();
        $data = $this->getJson('/api/v1/dashboard')->assertOk()->json('data');
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertCount(7, $data['next_7_days']);
        $this->assertEquals(['date' => '2026-11-12', 'occupancy' => 50], $data['next_7_days'][0]); // 1 of 2 rooms booked tonight
        $this->assertEquals(['date' => '2026-11-13', 'occupancy' => 50], $data['next_7_days'][1]); // the cancelled booking does not count
        $this->assertEquals(['date' => '2026-11-14', 'occupancy' => 0], $data['next_7_days'][2]); // check-out day
        $this->assertLessThan(40, $queries, "The dashboard asked the database $queries times.");
    }

    public function test_dashboard_trend_sends_money_only_to_roles_allowed_to_see_it(): void
    {
        $this->at('2026-11-15 10:00');
        $money = ['revenue', 'room_revenue', 'adr', 'revpar', 'payments'];
        $user = function (string $role) {
            $u = User::factory()->withRole($this->hotel, $role)->create();
            $u->branches()->attach($this->branch->id);

            return $u;
        };
        $url = '/api/v1/dashboard/trend?from=2026-11-12&to=2026-11-14';

        // Hotel Admin: counts + money.
        $rows = $this->actingAs($this->admin)->getJson($url)->assertOk()->assertJsonPath('rooms', 2)->json('data');
        $this->assertCount(3, $rows);
        $this->assertSame([1, 0, 0], array_column($rows, 'arrivals')); // the cancelled booking is not an arrival
        $this->assertSame([0, 0, 1], array_column($rows, 'departures'));
        $this->assertSame([1, 1, 0], array_column($rows, 'in_house'));
        foreach ($money as $k) {
            $this->assertArrayHasKey($k, $rows[0]);
        }

        // Branch Manager and Accountant have dashboard.view_revenue: money too.
        foreach (['branch_manager', 'accountant'] as $role) {
            $rows = $this->actingAs($user($role))->getJson($url)->assertOk()->json('data');
            $this->assertArrayHasKey('revenue', $rows[0], $role);
        }

        // Receptionist: the same counts, and NO money field at all (not just hidden on screen).
        $res = $this->actingAs($user('receptionist'))->getJson($url)->assertOk();
        $this->assertSame([1, 1, 0], array_column($res->json('data'), 'in_house'));
        foreach ($money as $k) {
            $this->assertArrayNotHasKey($k, $res->json('data.0'), "receptionist got $k");
        }
        $this->assertStringNotContainsString('revenue', $res->getContent());

        // No dashboard at all: Housekeeping and Restaurant / Bar.
        foreach (['housekeeping', 'restaurant'] as $role) {
            $this->actingAs($user($role))->getJson($url)->assertForbidden();
        }
    }

    public function test_dashboard_pace_covers_14_days(): void
    {
        $this->at('2026-11-12 16:00');
        $data = $this->getJson('/api/v1/dashboard')->assertOk()->json('data');
        $this->assertCount(14, $data['next_days']);
        $this->assertSame('2026-11-25', $data['next_days'][13]['date']);
        $this->assertSame(array_slice($data['next_days'], 0, 7), $data['next_7_days']);
    }

    public function test_dashboard_today(): void
    {
        $this->at('2026-11-14 11:30');
        $this->getJson('/api/v1/dashboard')->assertOk()
            ->assertJsonPath('data.departed', 1)->assertJsonPath('data.in_house', 0)
            ->assertJsonPath('data.payments_today', '3565.00')->assertJsonPath('data.unpaid_balances', '0.00');
    }

    public function test_permissions_and_hotel_isolation(): void
    {
        $receptionist = User::factory()->withRole($this->hotel, 'receptionist')->create();
        $receptionist->branches()->attach($this->branch->id);
        $this->actingAs($receptionist)->getJson('/api/v1/reports/overview')->assertForbidden();
        $this->getJson('/api/v1/dashboard')->assertOk()->assertJsonMissingPath('data.revenue_today'); // no money figures

        $accountant = User::factory()->withRole($this->hotel, 'accountant')->create();
        $accountant->branches()->attach($this->branch->id);
        $this->actingAs($accountant)->getJson('/api/v1/reports/tax?from=2026-11-01&to=2026-11-30')->assertOk();
        $this->getJson('/api/v1/reports/guests')->assertForbidden(); // no guest details for accountants

        $other = Hotel::factory()->create(['plan_id' => $this->hotel->plan_id]);
        Branch::factory()->for($other)->create();
        $stranger = User::factory()->withRole($other, 'hotel_admin')->create();
        $this->actingAs($stranger)->getJson('/api/v1/reports/overview?from=2026-11-12&to=2026-11-14')->assertJsonPath('data.kpis.room_nights', 0)->assertJsonPath('data.kpis.payments', '0.00');
    }

    public function test_daily_manager_report(): void
    {
        $d = $this->getJson('/api/v1/reports/daily?date=2026-11-12')->assertOk()->json('data');
        $this->assertSame(1, $d['arrivals']);
        $this->assertSame(1, $d['kpis']['room_nights']);
        $this->assertSame('1380.00', $d['payments'][0]['amount_in_base']);
        $this->assertSame('2026-11-13', $d['tomorrow']['date']);
        $this->assertSame(0, $d['last_week']['room_nights']);
    }

    public function test_forecast_and_targets(): void
    {
        $type = $this->inHotel(fn () => RoomType::first());
        $guest = $this->inHotel(fn () => Guest::first());
        $this->postJson('/api/v1/reservations', ['branch_id' => $this->branch->id, 'stay_type' => 'nightly', 'check_in' => '2026-11-20', 'check_out' => '2026-11-22', 'guest_id' => $guest->id, 'rooms' => [['room_type_id' => $type->id]]])->assertCreated();

        $days = collect($this->getJson('/api/v1/reports/forecast?days=14')->assertOk()->json('data.days'))->keyBy('date');
        $this->assertSame(1, $days['2026-11-20']['room_nights']);
        $this->assertEquals(50, $days['2026-11-20']['occupancy']);
        $this->assertSame(1, $days['2026-11-20']['arrivals']);

        $this->putJson('/api/v1/reports/targets', ['branch_id' => $this->branch->id, 'month' => '2026-11', 'revenue_target' => '10000'])->assertOk();
        $row = $this->getJson('/api/v1/reports/targets?month=2026-11')->assertOk()->json('data.rows.0');
        $this->assertSame('6300.00', $row['earned']);
        $this->assertSame('4000.00', $row['booked']);
        $this->assertSame('10300.00', $row['projection']);
        $this->assertEquals(103, $row['revenue_progress']);
    }

    public function test_staff_audit_and_timeline(): void
    {
        $invoice = $this->getJson("/api/v1/reservations/{$this->reservationId}")->json('data.invoices.0.id');
        $this->postJson("/api/v1/invoices/$invoice/payments", ['type' => 'refund', 'payment_method_id' => $this->cash, 'amount' => '100', 'refund_reason' => 'Goodwill'])->assertCreated();

        $row = $this->getJson('/api/v1/reports/audit?from=2026-11-01&to=2026-11-30')->assertOk()->json('data.rows.0');
        $this->assertSame($this->admin->id, $row['user_id']);
        $this->assertSame('100.00', $row['refunds']);
        $this->assertSame(1, $row['refund_count']);
        $this->getJson("/api/v1/reports/audit/{$this->admin->id}/timeline?from=2026-11-01&to=2026-11-30")->assertOk()->assertJsonPath('data.user.id', $this->admin->id);
    }

    public function test_my_shift_is_always_my_own(): void
    {
        $d = $this->getJson('/api/v1/reports/my-shift')->assertOk()->json('data');
        $this->assertSame(1, $d['check_outs']);
        $this->assertSame('3565.00', $d['payments_total']);

        $receptionist = User::factory()->withRole($this->hotel, 'receptionist')->create();
        $receptionist->branches()->attach($this->branch->id);
        $this->actingAs($receptionist)->getJson('/api/v1/reports/my-shift')->assertOk()->assertJsonPath('data.check_outs', 0)->assertJsonPath('data.payments_total', '0.00');
        $this->getJson('/api/v1/reports/audit')->assertForbidden();
        $this->getJson('/api/v1/reports/my-work')->assertForbidden(); // housekeeping module is off
    }

    public function test_accounting_journal_balances(): void
    {
        $accounts = collect($this->getJson('/api/v1/reports/accounting?from=2026-11-01&to=2026-11-30')->assertOk()->json('data.accounts'))->keyBy('account');
        $debit = $accounts->sum(fn ($l) => (float) $l['debit']);
        $credit = $accounts->sum(fn ($l) => (float) $l['credit']);
        $this->assertEqualsWithDelta($debit, $credit, 0.001);
        $this->assertSame('4000.00', $accounts['Room revenue']['credit']);
        $this->assertSame('645.00', $accounts['Tax payable']['credit']);
        // The database's totals match the journal's lines exactly.
        $lines = $this->inHotel(fn () => Insights::for($this->hotel, [$this->branch->id])->journal('2026-11-01', '2026-11-30'));
        foreach (collect($lines)->groupBy('account') as $account => $rows) {
            $this->assertSame(Money::sum($rows->pluck('debit')), $accounts[$account]['debit'], $account);
            $this->assertSame(Money::sum($rows->pluck('credit')), $accounts[$account]['credit'], $account);
        }
        $csv = (string) $this->get('/api/v1/reports/accounting?from=2026-11-01&to=2026-11-30&format=csv')->assertOk()->getContent();
        $this->assertStringContainsString('Room revenue', $csv); // every line is in the download
        $this->assertStringStartsWith('PK', $this->get('/api/v1/reports/accounting?from=2026-11-01&to=2026-11-30&format=xlsx')->assertOk()->getContent());
    }
}
