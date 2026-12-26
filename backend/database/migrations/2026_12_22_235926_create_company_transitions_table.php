<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_transitions', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignUuid('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('previous_status', 12)->nullable();
            $table->string('next_status', 12);
            $table->string('reason', 500)->nullable();
            $table->dateTime('occurred_at', 6);
            $table->index(['company_id', 'occurred_at'], 'ix_hist');
        });

        DB::statement("ALTER TABLE company_transitions ADD CONSTRAINT ck_transition_reason CHECK (next_status NOT IN ('SUSPENDED','INACTIVE') OR CHAR_LENGTH(TRIM(COALESCE(reason,''))) > 0)");
    }

    public function down(): void
    {
        Schema::dropIfExists('company_transitions');
    }
};
