<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_assistant_requests', function (Blueprint $table): void {
            // false: kept in the log, but no longer counted against the limits (ai-assistant:reset-usage).
            $table->boolean('counts_toward_limits')->default(true)->after('cost');
        });
    }

    public function down(): void
    {
        Schema::table('ai_assistant_requests', function (Blueprint $table): void {
            $table->dropColumn('counts_toward_limits');
        });
    }
};
