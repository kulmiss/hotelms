<?php

namespace Tests;

use App\Support\SafeHost;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Requests look like they come from the React app (Sanctum cookie session).
        $this->withHeader('Referer', 'http://localhost:5173/');
        // Internet names: the real look-up unless a test says otherwise.
        SafeHost::resolveUsing(null);
    }

    /**
     * Sanctum remembers the user of the first request; forget it so a test
     * can switch between users.
     */
    public function actingAs(Authenticatable $user, $guard = null)
    {
        // auth:sanctum switches the default guard to "sanctum" during a request;
        // put it back and start fresh so the next request sees this user.
        // Also start a new session: Sanctum signs out a session whose stored
        // password does not match the user (a real safety feature).
        config(['auth.defaults.guard' => 'web']);
        $this->app['auth']->forgetGuards();
        $this->flushSession();

        return parent::actingAs($user, $guard ?? 'web');
    }

    /** The tables (and columns) where this text is stored anywhere in the database. @return list<string> */
    protected function whereStored(string $text): array
    {
        $found = [];
        $columns = DB::select("SELECT TABLE_NAME AS t, COLUMN_NAME AS c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND DATA_TYPE IN ('varchar','char','text','mediumtext','longtext','json','varbinary')");
        foreach ($columns as $col) {
            if (DB::table($col->t)->where($col->c, 'like', '%'.$text.'%')->exists()) {
                $found[] = "{$col->t}.{$col->c}";
            }
        }

        return $found;
    }
}
