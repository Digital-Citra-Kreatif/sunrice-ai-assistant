<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per chat request: who, from where, which model served it, what it cost.
        Schema::create('ai_assistant_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('user_name')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->string('conversation_id', 36)->nullable()->index();
            $table->string('status', 20)->default('pending');   // ok, error, refused, blocked
            $table->string('provider')->nullable();
            $table->string('model')->nullable();
            $table->string('requested_model')->nullable();
            $table->unsignedTinyInteger('fallback_index')->default(0);   // 0: the chosen model served it; 1…: that fallback
            $table->mediumText('prompt')->nullable();
            $table->mediumText('response')->nullable();
            $table->json('tool_calls')->nullable();
            $table->text('error')->nullable();
            $table->unsignedInteger('tokens_in')->default(0);
            $table->unsignedInteger('tokens_out')->default(0);
            $table->decimal('cost', 12, 6)->default(0);
            $table->unsignedInteger('latency_ms')->nullable();
            $table->timestamps();

            $table->index(['created_at']);
            $table->index(['user_id', 'created_at']);
        });

        // One row per change the assistant made, with what it was before, so it can be undone.
        Schema::create('ai_assistant_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_id')->nullable()->constrained('ai_assistant_requests')->nullOnDelete();
            $table->string('conversation_id', 36)->nullable()->index();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('area', 20);       // products, content, layout, settings
            $table->string('kind', 40);       // entry, menu, settings, template, stylesheet
            $table->string('tool', 60);
            $table->string('subject')->nullable();   // entry id, menu handle, section key, file path
            $table->string('label');
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->longText('snapshot')->nullable();   // what undo puts back (JSON; a file's old content)
            $table->timestamp('reverted_at')->nullable();
            $table->unsignedBigInteger('reverted_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_assistant_changes');
        Schema::dropIfExists('ai_assistant_requests');
    }
};
