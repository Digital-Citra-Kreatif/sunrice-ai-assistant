<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * For the assistant of customers. Empty in an app without them. No foreign
 * keys: the workspaces are sunrice/saas's, which an app needn't have.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Whose a conversation is and what it may reach. Its messages are in laravel/ai's tables, under the same id.
        Schema::create('ai_customer_conversations', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedBigInteger('workspace_id')->index();
            $table->json('things')->nullable();   // chosen things: {"sites": [12, 15]}. null: the whole workspace
            $table->timestamp('unreachable_since')->nullable()->index();   // the person lost the workspace or a chosen thing
            $table->timestamps();
        });

        // One row per step of an answer: what was held for it, and what it used. Numbers only, never text.
        Schema::create('ai_customer_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('conversation_id', 36)->nullable()->index();
            $table->unsignedBigInteger('user_id')->nullable()->index();   // null once the person is gone
            $table->unsignedBigInteger('owner_id');   // who owned the workspace then, and pays
            $table->unsignedBigInteger('workspace_id');
            $table->char('month', 7);   // of the hold: 2027-01
            $table->string('status', 20);   // held, settled, expired
            $table->string('provider')->nullable();
            $table->string('model')->nullable();
            $table->unsignedTinyInteger('fallback_index')->default(0);
            $table->unsignedInteger('tokens_in')->default(0);
            $table->unsignedInteger('tokens_out')->default(0);
            $table->unsignedBigInteger('held')->default(0);
            $table->unsignedBigInteger('credits')->default(0);
            $table->decimal('cost', 14, 6)->nullable();   // null: no price is known for the model
            $table->string('error')->nullable();   // the class of an error, never its message
            $table->timestamps();
            $table->index(['owner_id', 'month']);
            $table->index(['workspace_id', 'month']);
            $table->index(['status', 'created_at']);
            $table->index('created_at');
        });

        // A change that waits for its person. The server runs these values and no others.
        Schema::create('ai_customer_confirmations', function (Blueprint $table): void {
            $table->string('id', 40)->primary();
            $table->string('conversation_id', 36)->index();
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedBigInteger('workspace_id');
            $table->json('things')->nullable();
            $table->string('tool');
            $table->json('arguments');
            $table->string('fingerprint', 64);   // of the record and the values as the card showed them
            $table->json('shown');   // the text of the card: what was old isn't known any more later
            $table->string('status', 20)->default('waiting');
            $table->string('said', 500)->nullable();   // why it was refused
            $table->string('message_id', 36)->nullable()->index();   // the answer it belongs to
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });

        // Credits per owner and month. Owner 0 is the whole app, for the ceiling.
        Schema::create('ai_customer_usage', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('owner_id');
            $table->char('month', 7);
            $table->unsignedBigInteger('used')->default(0);
            $table->unsignedBigInteger('held')->default(0);
            $table->unique(['owner_id', 'month']);
        });

        // Where the owner turned the assistant on. It counts only while the one who did is still the owner.
        Schema::create('ai_customer_workspaces', function (Blueprint $table): void {
            $table->unsignedBigInteger('workspace_id')->primary();
            $table->unsignedBigInteger('enabled_by')->nullable();
            $table->boolean('others')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['workspaces', 'usage', 'confirmations', 'requests', 'conversations'] as $table) {
            Schema::dropIfExists("ai_customer_{$table}");
        }
    }
};
