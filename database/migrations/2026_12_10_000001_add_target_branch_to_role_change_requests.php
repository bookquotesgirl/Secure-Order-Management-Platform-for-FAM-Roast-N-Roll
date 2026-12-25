<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A request to make someone branch staff must say which branch. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('role_change_requests', function (Blueprint $table) {
            $table->foreignId('to_branch_id')->nullable()->constrained('branches');
        });
    }

    public function down(): void
    {
        Schema::table('role_change_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('to_branch_id');
        });
    }
};
