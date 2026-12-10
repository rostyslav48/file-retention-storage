<?php

namespace Tests\Feature;

use Illuminate\Auth\RequestGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The app has no user accounts: no user tables, and a guard that never resolves a user,
 * while database sessions (needed for CSRF) keep working.
 */
class NoAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_the_sessions_table_is_left_from_the_user_scaffold(): void
    {
        $this->assertTrue(Schema::hasTable('sessions'));
        $this->assertFalse(Schema::hasTable('users'));
        $this->assertFalse(Schema::hasTable('password_reset_tokens'));
    }

    public function test_the_default_guard_never_resolves_a_user(): void
    {
        $this->assertInstanceOf(RequestGuard::class, Auth::guard());
        $this->assertNull(Auth::user());
        $this->assertNull(Auth::id());
    }

    public function test_a_database_session_is_stored_without_a_user(): void
    {
        config(['session.driver' => 'database']);

        $this->get(route('upload'))->assertOk();

        $sessions = DB::table('sessions')->get();
        $this->assertCount(1, $sessions);
        $this->assertNull($sessions->first()->user_id);
    }
}
