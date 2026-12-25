<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccessReviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        Storage::fake('local');
    }

    private function user(string $email, string $role, $lastLogin): User
    {
        return User::factory()->create([
            'email' => $email,
            'role_id' => Role::where('name', $role)->value('id'),
            'last_login_at' => $lastLogin,
        ]);
    }

    public function test_review_lists_everyone_and_flags_stale_accounts(): void
    {
        $this->user('admin1@demo.test', 'admin', now()->subDay());
        $this->user('old.staff@demo.test', 'order_staff', now()->subDays(200));
        $this->user('never@demo.test', 'customer', null);

        $this->artisan('access:review', ['--period' => '2026-Q4', '--reviewer' => 'admin1@demo.test'])
            ->assertSuccessful();

        $this->assertDatabaseHas('access_reviews', ['period' => '2026-Q4']);
        $this->assertSame(3, DB::table('access_review_items')->count());

        $csv = Storage::disk('local')->get('access-reviews/2026-Q4.csv');
        $this->assertStringContainsString('old.staff@demo.test', $csv);
        $this->assertStringContainsString('REVIEW: stale', $csv);
        $this->assertDatabaseHas('audit_logs', ['event' => 'access.review.generated']);
    }

    public function test_a_period_can_only_be_reviewed_once(): void
    {
        $this->user('admin1@demo.test', 'admin', now());

        $this->artisan('access:review', ['--period' => '2026-Q4', '--reviewer' => 'admin1@demo.test'])->assertSuccessful();
        $this->artisan('access:review', ['--period' => '2026-Q4', '--reviewer' => 'admin1@demo.test'])->assertFailed();
    }

    public function test_review_needs_a_real_reviewer(): void
    {
        $this->artisan('access:review', ['--period' => '2026-Q4', '--reviewer' => 'nobody@demo.test'])->assertFailed();
    }
}
