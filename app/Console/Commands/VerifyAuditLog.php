<?php

namespace App\Console\Commands;

use App\Services\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class VerifyAuditLog extends Command
{
    protected $signature = 'audit:verify';

    protected $description = 'Recompute the audit-log hash chain and report the first row that was altered or removed';

    public function handle(): int
    {
        $prev = AuditLogger::GENESIS;
        $count = 0;
        $broken = null;

        DB::table('audit_logs')->orderBy('id')->chunk(500, function ($rows) use (&$prev, &$count, &$broken) {
            foreach ($rows as $r) {
                $context = $r->context === null ? [] : json_decode($r->context, true, 512, JSON_THROW_ON_ERROR);

                $expected = AuditLogger::hashRow([
                    'prev_hash' => $prev,
                    'occurred_at' => $r->occurred_at,
                    'user_id' => $r->user_id,
                    'ip_address' => $r->ip_address,
                    'event' => $r->event,
                    'outcome' => $r->outcome,
                    'subject_type' => $r->subject_type,
                    'subject_id' => $r->subject_id,
                    'context' => $context,
                ]);

                if (! hash_equals($r->prev_hash, $prev) || ! hash_equals($r->hash, $expected)) {
                    $broken = $r->id;

                    return false; // stop chunking
                }

                $prev = $r->hash;
                $count++;
            }
        });

        if ($broken !== null) {
            $this->error("Audit log INTEGRITY FAILURE at row id {$broken} ({$count} rows verified before it).");

            return self::FAILURE;
        }

        $this->info("Audit log intact: {$count} rows verified. Head hash: {$prev}");

        return self::SUCCESS;
    }
}
