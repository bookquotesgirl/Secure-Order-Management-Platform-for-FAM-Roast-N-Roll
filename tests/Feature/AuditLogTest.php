<?php

namespace Tests\Feature;

use App\Services\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    private function logger(): AuditLogger
    {
        return app(AuditLogger::class);
    }

    public function test_events_form_a_verifiable_chain(): void
    {
        $this->logger()->record('auth.login.success', 'success', 1, 'user', 1, ['method' => 'password']);
        $this->logger()->record('auth.login.failed', 'failure', null, null, null, ['email' => 'a@demo.test']);
        $this->logger()->record('role.change.approved', 'success', 2, 'role_change_request', 7);

        $rows = DB::table('audit_logs')->orderBy('id')->get();

        $this->assertCount(3, $rows);
        $this->assertSame(AuditLogger::GENESIS, $rows[0]->prev_hash);
        $this->assertSame($rows[0]->hash, $rows[1]->prev_hash);
        $this->assertSame($rows[1]->hash, $rows[2]->prev_hash);
        $this->artisan('audit:verify')->assertSuccessful();
    }

    public function test_empty_log_verifies(): void
    {
        $this->artisan('audit:verify')->assertSuccessful();
    }

    public function test_editing_a_row_is_detected(): void
    {
        $this->logger()->record('a', 'success', 1);
        $this->logger()->record('b', 'success', 1);
        $this->logger()->record('c', 'success', 1);

        // SQLite has no append-only trigger, so the tamper reaches the row; on MySQL the trigger blocks it.
        DB::table('audit_logs')->where('id', 2)->update(['outcome' => 'failure']);

        $this->artisan('audit:verify')->assertFailed();
    }

    public function test_deleting_a_row_is_detected(): void
    {
        $this->logger()->record('a', 'success', 1);
        $this->logger()->record('b', 'success', 1);
        $this->logger()->record('c', 'success', 1);

        DB::table('audit_logs')->where('id', 2)->delete();

        $this->artisan('audit:verify')->assertFailed();
    }

    public function test_secrets_are_redacted_from_context(): void
    {
        $this->logger()->record('auth.password.change', 'success', 1, null, null, [
            'password' => 'hunter2hunter2',
            'refresh_token' => 'abc',
            'mfa_code' => '123456',
            'note' => 'ok',
        ]);

        $stored = json_decode(DB::table('audit_logs')->value('context'), true);

        $this->assertSame('[redacted]', $stored['password']);
        $this->assertSame('[redacted]', $stored['refresh_token']);
        $this->assertSame('[redacted]', $stored['mfa_code']);
        $this->assertSame('ok', $stored['note']);
    }
}
