<?php

namespace Tests\Performance;

use App\Models\User;
use App\Services\DemoHotel;
use Database\Seeders\PlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The busiest screens never read a whole big table (they grow every day, for every hotel):
 * each database question of the dashboard and the daily reports is checked with EXPLAIN.
 */
class QueryPlanTest extends TestCase
{
    use RefreshDatabase;

    /** Tables that grow with every stay; a full read of them gets slower every month. */
    private const BIG = ['invoice_items', 'invoice_item_taxes', 'reservation_room_rates', 'payments', 'invoices', 'reservations', 'reservation_rooms', 'activity_logs'];

    public function test_the_dashboard_and_daily_reports_use_indexes(): void
    {
        $this->seed(PlatformSeeder::class);
        app(DemoHotel::class)->reset();
        // Real table statistics (as on a live server), so MySQL plans like it does there.
        DB::statement('ANALYZE TABLE '.implode(', ', self::BIG));
        $this->actingAs(User::where('email', DemoHotel::email('hotel_admin'))->firstOrFail());

        $selects = [];
        DB::listen(function ($q) use (&$selects) {
            if (str_starts_with(strtolower(ltrim($q->sql)), 'select')) {
                $selects[] = [$q->sql, $q->bindings];
            }
        });
        foreach (['/api/v1/dashboard', '/api/v1/reports/daily', '/api/v1/reports/targets'] as $url) {
            $this->getJson($url)->assertOk();
        }

        $scans = [];
        foreach ($selects as [$sql, $bindings]) {
            // EXPLAIN names a table by its alias ("invoice_items as it" → it).
            preg_match_all('/`?(\w+)`?\s+as\s+`?(\w+)`?/i', $sql, $m, PREG_SET_ORDER);
            $alias = collect($m)->mapWithKeys(fn ($x) => [$x[2] => $x[1]])->all();
            foreach (DB::select('EXPLAIN '.$sql, $bindings) as $row) {
                $table = $alias[$row->table] ?? $row->table;
                if ($row->type === 'ALL' && in_array($table, self::BIG, true) && (int) $row->rows > 1000) {
                    $scans[] = "{$table} ({$row->rows} rows): ".mb_substr($sql, 0, 200);
                }
            }
        }
        $this->assertSame([], array_values(array_unique($scans)), implode("\n", array_unique($scans)));
    }
}
