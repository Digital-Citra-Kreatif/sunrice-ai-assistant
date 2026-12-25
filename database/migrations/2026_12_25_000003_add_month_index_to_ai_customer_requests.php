<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** For the page of staff, which reads one month of all customers, the newest first. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_customer_requests', fn (Blueprint $table) => $table->index(['month', 'id']));
    }

    public function down(): void
    {
        Schema::table('ai_customer_requests', fn (Blueprint $table) => $table->dropIndex(['month', 'id']));
    }
};
