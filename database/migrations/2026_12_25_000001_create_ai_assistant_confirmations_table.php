<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per confirmed card that ran: the primary key lets each run once (ConfirmationGate).
        Schema::create('ai_assistant_confirmations', function (Blueprint $table) {
            $table->string('id', 40)->primary();
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_assistant_confirmations');
    }
};
