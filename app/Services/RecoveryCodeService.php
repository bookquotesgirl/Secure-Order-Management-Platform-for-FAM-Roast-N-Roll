<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * One-time MFA recovery (backup) codes. Plain codes are shown to the user exactly once.
 * The database keeps only an HMAC of each code, keyed from APP_KEY, so a database leak alone
 * cannot be brute-forced offline. Each code works once.
 */
class RecoveryCodeService
{
    private const ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789'; // no i, l, o, 0, 1
    private const COUNT = 10;

    /** Replaces any existing codes. @return array<int, string> the new plain codes (show once) */
    public function generate(User $user): array
    {
        $codes = [];
        $rows = [];
        $now = now()->toDateTimeString();

        for ($i = 0; $i < self::COUNT; $i++) {
            $raw = '';
            for ($j = 0; $j < 12; $j++) {
                $raw .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
            $codes[] = implode('-', str_split($raw, 4));
            $rows[] = [
                'user_id' => $user->id,
                'code_hash' => $this->hash($raw),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::transaction(function () use ($user, $rows) {
            DB::table('mfa_recovery_codes')->where('user_id', $user->id)->delete();
            DB::table('mfa_recovery_codes')->insert($rows);
        });

        return $codes;
    }

    /** True once per code. */
    public function consume(User $user, string $input): bool
    {
        $normalized = $this->normalize($input);
        if (strlen($normalized) !== 12) {
            return false;
        }

        return DB::transaction(function () use ($user, $normalized) {
            $row = DB::table('mfa_recovery_codes')
                ->where('user_id', $user->id)
                ->where('code_hash', $this->hash($normalized))
                ->whereNull('used_at')
                ->lockForUpdate()
                ->first();

            if (! $row) {
                return false;
            }

            DB::table('mfa_recovery_codes')->where('id', $row->id)->update(['used_at' => now()->toDateTimeString()]);

            return true;
        });
    }

    public function remaining(User $user): int
    {
        return DB::table('mfa_recovery_codes')->where('user_id', $user->id)->whereNull('used_at')->count();
    }

    public function deleteAll(User $user): void
    {
        DB::table('mfa_recovery_codes')->where('user_id', $user->id)->delete();
    }

    private function normalize(string $code): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower($code)) ?? '';
    }

    private function hash(string $normalized): string
    {
        return hash_hmac('sha256', $normalized, hash('sha256', 'mfa-recovery|'.config('app.key')));
    }
}
