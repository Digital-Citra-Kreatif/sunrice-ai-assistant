<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Files attached in the chat, kept on a private disk; messages name them by id.
        Schema::create('ai_assistant_attachments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('user_id', 64)->index();
            $table->string('conversation_id', 36)->nullable()->index();
            $table->string('name');
            $table->string('extension', 10);
            $table->string('mime', 100);
            $table->unsignedBigInteger('size');
            $table->string('disk', 50);
            $table->string('path');
            $table->timestamps();
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_assistant_attachments');
    }
};
