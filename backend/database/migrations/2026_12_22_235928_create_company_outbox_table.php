<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_outbox', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('event_name', 60);
            $table->unsignedBigInteger('company_version');
            $table->dateTime('created_at', 6);
            $table->dateTime('sent_at', 6)->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->unique(['company_id', 'event_name', 'company_version'], 'uq_delivery');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_outbox');
    }
};
