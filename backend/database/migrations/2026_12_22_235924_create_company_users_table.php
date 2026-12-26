<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_users', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->foreignUuid('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->restrictOnDelete();
            $table->string('role_code', 32);
            $table->boolean('enabled')->default(true);
            $table->primary(['company_id', 'user_id', 'role_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_users');
    }
};
