<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * laravel/ai's conversation tables, for apps that haven't published its
 * migrations. Skipped when they're there already.
 */
return new class extends Migration
{
    public function up(): void
    {
        $conversations = (string) config('ai.conversations.tables.conversations', 'agent_conversations');
        $messages = (string) config('ai.conversations.tables.messages', 'agent_conversation_messages');

        if (! Schema::hasTable($conversations)) {
            Schema::create($conversations, function (Blueprint $table) {
                $table->string('id', 36)->primary();
                $table->string('participant_type')->nullable();
                $table->unsignedBigInteger('participant_id')->nullable();
                $table->string('title');
                $table->timestamps();

                $table->index(['participant_type', 'participant_id', 'updated_at'], 'participant_updated_at_index');
            });
        }

        if (! Schema::hasTable($messages)) {
            Schema::create($messages, function (Blueprint $table) {
                $table->string('id', 36)->primary();
                $table->string('conversation_id', 36)->index();
                $table->string('participant_type')->nullable();
                $table->unsignedBigInteger('participant_id')->nullable();
                $table->string('agent');
                $table->string('role', 25);
                $table->text('content');
                $table->text('attachments');
                $table->longText('steps');
                $table->text('usage');
                $table->text('meta');
                $table->string('status', 25);
                $table->timestamps();

                $table->index(['conversation_id', 'participant_type', 'participant_id', 'updated_at'], 'conversation_index');
                $table->index(['participant_type', 'participant_id', 'agent'], 'participant_index');
            });
        }
    }

    public function down(): void
    {
        // Left alone: they may be laravel/ai's own.
    }
};
