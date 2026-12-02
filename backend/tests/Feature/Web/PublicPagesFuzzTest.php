<?php

namespace Tests\Feature\Web;

use App\Models\User;
use App\Services\DemoHotel;
use Database\Seeders\PlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Public pages (no sign-in): odd inputs from anyone on the internet never break a page (no 500),
 * and never show a stack trace.
 */
class PublicPagesFuzzTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<mixed> */
    private function odd(): array
    {
        return ['', ' ', '0', '-1', '9999-99-99', '2026-02-31', '0000-00-00', '2026-13-01', 'abc', str_repeat('x', 5000), ['a' => 'b'], ['1'], '1e9', '١٢٣', "'; DROP TABLE x;--", '<script>alert(1)</script>', "\0", '%00', '../../etc/passwd'];
    }

    private function assertNotBroken(int $status, string $what): void
    {
        $this->assertLessThan(500, $status, $what);
    }

    public function test_the_booking_page_survives_odd_inputs(): void
    {
        $this->seed(PlatformSeeder::class);
        $hotel = app(DemoHotel::class)->reset();
        $admin = User::where('hotel_id', $hotel->id)->where('email', DemoHotel::email('hotel_admin'))->firstOrFail();
        $slug = $this->actingAs($admin)->putJson('/api/v1/settings/booking-page', ['enabled' => true])->assertOk()->json('data.slug');
        app('auth')->forgetGuards();

        foreach ($this->odd() as $v) {
            foreach (['check_in', 'check_out', 'room_type_id', 'lang', 'sent'] as $field) {
                $q = ['check_in' => now()->addDay()->toDateString(), 'check_out' => now()->addDays(3)->toDateString(), $field => $v];
                $this->assertNotBroken($this->get("/h/{$slug}?".http_build_query($q))->getStatusCode(), "GET {$field}=".json_encode($v));
            }
            $form = ['form_token' => Crypt::encryptString((string) (now()->timestamp - 60)), 'branch_id' => $v, 'room_type_id' => $v, 'check_in' => $v, 'check_out' => $v,
                'adults' => $v, 'children' => $v, 'name' => $v, 'phone' => $v, 'email' => $v, 'note' => $v, 'feedback_consent' => $v, 'lang' => $v];
            $this->assertNotBroken($this->post("/h/{$slug}", $form)->getStatusCode(), 'POST '.json_encode($v));
            $this->assertNotBroken($this->post("/h/{$slug}", ['form_token' => $v])->getStatusCode(), 'POST form_token '.json_encode($v));
            app('cache')->flush(); // the limit per network
        }
        foreach (['x', str_repeat('a', 300), '%E2%80%8B', 'SHEGER-DEMO'] as $bad) {
            $this->assertNotBroken($this->get('/h/'.$bad)->getStatusCode(), "slug {$bad}");
        }
    }

    public function test_the_feedback_page_and_calendar_link_survive_odd_inputs(): void
    {
        $this->seed(PlatformSeeder::class);
        $hotel = app(DemoHotel::class)->reset();
        $res = DB::table('reservations')->where('hotel_id', $hotel->id)->where('status', 'checked_out')->orderByDesc('id')->first();
        $secret = str_repeat('Fz', 20);
        DB::table('guest_feedback')->where('reservation_id', $res->id)->delete();
        DB::table('guest_feedback')->insert(['hotel_id' => $hotel->id, 'reservation_id' => $res->id, 'guest_id' => $res->guest_id, 'branch_id' => $res->branch_id,
            'token' => hash('sha256', $secret), 'secret' => Crypt::encryptString($secret), 'expires_at' => now()->addDays(30), 'created_at' => now(), 'updated_at' => now()]);

        $this->get("/f/{$secret}")->assertOk();
        foreach ($this->odd() as $v) {
            $this->assertNotBroken($this->get("/f/{$secret}?".http_build_query(['lang' => $v, 'sent' => $v]))->getStatusCode(), 'GET '.json_encode($v));
            $form = ['overall' => $v, 'cleanliness' => $v, 'staff' => $v, 'comfort' => $v, 'value' => $v, 'comment' => $v, 'public_ok' => $v, 'lang' => $v];
            $this->assertNotBroken($this->post("/f/{$secret}", $form)->getStatusCode(), 'POST '.json_encode($v));
            app('cache')->flush();
        }
        foreach (['x', str_repeat('a', 500), '..%2F..%2Fetc', '%00'] as $bad) {
            $this->assertNotBroken($this->get("/f/{$bad}")->getStatusCode(), "feedback {$bad}");
            $this->assertNotBroken($this->get("/ical/{$bad}.ics")->getStatusCode(), "ical {$bad}");
        }
        foreach (['/', '/privacy', '/terms', '/robots.txt', '/sitemap.xml'] as $page) {
            foreach ($this->odd() as $v) {
                $this->assertNotBroken($this->get($page.'?'.http_build_query(['lang' => $v]))->getStatusCode(), "{$page} lang=".json_encode($v));
            }
        }
    }

    public function test_public_pages_have_a_limit_against_floods(): void
    {
        $this->seed(PlatformSeeder::class);
        $hotel = app(DemoHotel::class)->reset();
        $admin = User::where('hotel_id', $hotel->id)->where('email', DemoHotel::email('hotel_admin'))->firstOrFail();
        $slug = $this->actingAs($admin)->putJson('/api/v1/settings/booking-page', ['enabled' => true])->assertOk()->json('data.slug');
        app('auth')->forgetGuards();

        // People: 60 page views a minute from one network; the next one waits.
        $q = '?check_in='.now()->addDay()->toDateString().'&check_out='.now()->addDays(3)->toDateString();
        for ($i = 0; $i < 60; $i++) {
            $this->get("/h/{$slug}{$q}")->assertOk();
        }
        $this->get("/h/{$slug}{$q}")->assertStatus(429);
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.9'])->get("/h/{$slug}")->assertOk(); // another network is not blocked
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->get('/f/'.str_repeat('A', 40))->assertStatus(429); // same network, other page

        // Calendar sites poll many rooms from one address: the limit is per link, not per network.
        $links = [str_repeat('1', 40), str_repeat('2', 40)];
        foreach ($links as $link) {
            for ($i = 0; $i < 30; $i++) {
                $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])->get("/ical/{$link}.ics")->assertNotFound();
            }
        }
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])->get("/ical/{$links[0]}.ics")->assertStatus(429);
    }
}
