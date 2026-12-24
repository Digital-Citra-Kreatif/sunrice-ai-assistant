<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->nullable()->constrained('saas_workspaces')->restrictOnDelete();
            $table->string('inactive_reason', 20)->nullable();
            $table->string('name');
            $table->softDeletes();
            $table->timestamps();
        });
    }
};
