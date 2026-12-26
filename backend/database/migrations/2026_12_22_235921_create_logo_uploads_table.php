<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('logo_uploads', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->uuid('id')->primary();
            $table->foreignUuid('owner_id')->constrained('users')->restrictOnDelete();
            $table->string('object_key', 255)->unique();
            $table->string('media_type', 32);
            $table->unsignedInteger('size_bytes');
            $table->dateTime('expires_at', 6);
            $table->dateTime('claimed_at', 6)->nullable();
        });

        DB::statement('ALTER TABLE logo_uploads ADD CONSTRAINT ck_logo_size CHECK (size_bytes BETWEEN 1 AND 5242880)');
    }

    public function down(): void
    {
        Schema::dropIfExists('logo_uploads');
    }
};
