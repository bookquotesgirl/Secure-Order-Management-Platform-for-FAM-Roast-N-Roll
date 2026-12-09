<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Tamper-evident audit logging (requirements 2.1 to 2.3).
 *
 * Every row stores hash = HMAC-SHA256(key, canonical(row) ) where canonical() includes the
 * previous row's hash, forming a chain. Changing or deleting any row breaks every later
 * hash. The HMAC key is derived from APP_KEY, so someone with only database access cannot
 * recompute a valid chain. The MySQL triggers in the audit_logs migration additionally
 * reject UPDATE/DELETE. `php artisan audit:verify` re-walks the chain.
 *
 * Context values must be strings, ints, bools or null (no floats) so the JSON round-trip
 * through the database cannot change the hashed bytes.
 */
class AuditLogger
{
    public const GENESIS = '0000000000000000000000000000000000000000000000000000000000000000';

    /** Context keys that must never be written to the log. */
    private const SECRET_KEY_PATTERN = '/pass|token|secret|code|otp|authorization|cookie/i';

    public function record(
        string $event,
        string $outcome,
        ?int $userId = null,
        ?string $subjectType = null,
        ?int $subjectId = null,
        array $context = [],
    ): void {
        $context = self::sortRecursive(self::scrub($context));
        $occurredAt = now()->utc()->format('Y-m-d H:i:s.u');
        $ip = app()->runningInConsole() ? null : request()->ip();

        DB::transaction(function () use ($event, $outcome, $userId, $subjectType, $subjectId, $context, $occurredAt, $ip) {
            $prev = DB::table('audit_logs')->orderByDesc('id')->lockForUpdate()->value('hash') ?? self::GENESIS;

            $row = [
                'prev_hash' => $prev,
                'occurred_at' => $occurredAt,
                'user_id' => $userId,
                'ip_address' => $ip,
                'event' => $event,
                'outcome' => $outcome,
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'context' => $context,
            ];

            DB::table('audit_logs')->insert([
                ...$row,
                'context' => $context === [] ? null : json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'hash' => self::hashRow($row),
            ]);
        });

        $this->writeJsonLine($event, $outcome, $userId, $ip, $subjectType, $subjectId, $context, $occurredAt);
    }

    /** @param array<string, mixed> $row  keys as in the audit_logs table, context already decoded */
    public static function hashRow(array $row): string
    {
        $canonical = json_encode([
            $row['prev_hash'],
            $row['occurred_at'],
            $row['user_id'] === null ? null : (int) $row['user_id'],
            $row['ip_address'],
            $row['event'],
            $row['outcome'],
            $row['subject_type'],
            $row['subject_id'] === null ? null : (int) $row['subject_id'],
            self::sortRecursive($row['context'] ?? []),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return hash_hmac('sha256', $canonical, self::hmacKey());
    }

    private static function hmacKey(): string
    {
        return hash('sha256', 'audit-log|'.config('app.key'));
    }

    private static function scrub(array $context): array
    {
        $clean = [];
        foreach ($context as $key => $value) {
            if (is_string($key) && preg_match(self::SECRET_KEY_PATTERN, $key)) {
                $clean[$key] = '[redacted]';
            } elseif (is_array($value)) {
                $clean[$key] = self::scrub($value);
            } else {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }

    private static function sortRecursive(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = self::sortRecursive($value);
            }
        }
        if (! array_is_list($data)) {
            ksort($data);
        }

        return $data;
    }

    /** Best-effort JSON-lines copy for a future SIEM (Wazuh/Loki). The database row is the record of truth. */
    private function writeJsonLine(string $event, string $outcome, ?int $userId, ?string $ip, ?string $subjectType, ?int $subjectId, array $context, string $occurredAt): void
    {
        if (app()->environment('testing')) {
            return;
        }

        try {
            Log::build([
                'driver' => 'single',
                'path' => storage_path('logs/audit.jsonl'),
                'formatter' => \Monolog\Formatter\JsonFormatter::class,
                'formatter_with' => ['appendNewline' => true],
            ])->info($event, compact('outcome', 'userId', 'ip', 'subjectType', 'subjectId', 'context', 'occurredAt'));
        } catch (Throwable) {
            // File logging must never break the request; the database insert already succeeded.
        }
    }
}
