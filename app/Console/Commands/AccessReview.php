<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Requirement 1.1: periodic (e.g. quarterly) review of role assignments to remove stale access.
 * Creates the review record for the period, lists every account with its role and last sign-in,
 * flags accounts that look stale, and writes a CSV report for the reviewer to sign off.
 */
class AccessReview extends Command
{
    protected $signature = 'access:review {--period= : e.g. 2026-Q4 (default: current quarter)} {--reviewer= : email of the admin doing the review} {--stale-days=90}';

    protected $description = 'Generate the periodic access review and its report';

    public function handle(AuditLogger $audit): int
    {
        $period = $this->option('period') ?: now()->year.'-Q'.(int) ceil(now()->month / 3);

        $reviewer = $this->option('reviewer')
            ? User::where('email', $this->option('reviewer'))->first()
            : User::where('is_active', true)->whereHas('role', fn ($q) => $q->where('name', 'admin'))->orderBy('id')->first();

        if (! $reviewer) {
            $this->error('No reviewer found. Pass --reviewer=email of an administrator.');

            return self::FAILURE;
        }

        if (DB::table('access_reviews')->where('period', $period)->exists()) {
            $this->error("An access review for {$period} already exists.");

            return self::FAILURE;
        }

        $staleBefore = now()->subDays((int) $this->option('stale-days'));
        $users = User::with('role')->orderBy('id')->get();
        $now = now()->toDateTimeString();
        $rows = [];
        $staleCount = 0;

        $reviewId = DB::transaction(function () use ($period, $reviewer, $users, $staleBefore, $now, &$rows, &$staleCount) {
            $reviewId = DB::table('access_reviews')->insertGetId([
                'period' => $period,
                'reviewer_id' => $reviewer->id,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach ($users as $user) {
                $stale = $user->last_login_at === null || $user->last_login_at->lt($staleBefore);
                $staleCount += $stale ? 1 : 0;

                DB::table('access_review_items')->insert([
                    'access_review_id' => $reviewId,
                    'user_id' => $user->id,
                    'role_id' => $user->role_id,
                    'last_login_at' => $user->last_login_at?->toDateTimeString(),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $rows[] = [
                    $user->email,
                    $user->role?->name ?? '(none)',
                    $user->is_active ? 'active' : 'inactive',
                    $user->last_login_at?->format('Y-m-d') ?? 'never',
                    $stale ? 'REVIEW: stale' : 'ok',
                ];
            }

            return $reviewId;
        });

        $this->table(['Account', 'Role', 'State', 'Last sign-in', 'Flag'], $rows);

        $csv = fopen('php://temp', 'r+');
        fputcsv($csv, ['account', 'role', 'state', 'last_sign_in', 'flag', 'decision (keep/revoke/change)']);
        foreach ($rows as $row) {
            fputcsv($csv, [...$row, '']);
        }
        rewind($csv);
        $path = "access-reviews/{$period}.csv";
        Storage::disk('local')->put($path, stream_get_contents($csv));
        fclose($csv);

        $audit->record('access.review.generated', 'success', $reviewer->id, 'access_review', $reviewId, [
            'period' => $period,
            'accounts' => count($rows),
            'flagged' => $staleCount,
        ]);

        $this->info("Review {$period} created for ".count($rows)." accounts ({$staleCount} flagged). Report: storage/app/private/{$path}");

        return self::SUCCESS;
    }
}
