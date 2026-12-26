<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_events', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignUuid('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('operation', 64);
            $table->string('result', 32);
            $table->uuid('trace_id');
            $table->dateTime('occurred_at', 6);
            $table->json('protected_changes')->nullable();
            $table->index(['company_id', 'occurred_at'], 'ix_audit');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_events');
    }
};
