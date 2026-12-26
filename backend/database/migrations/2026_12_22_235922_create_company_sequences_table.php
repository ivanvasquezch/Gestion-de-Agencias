<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_sequences', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->string('sequence_name', 32)->primary();
            $table->unsignedBigInteger('next_value');
        });

        DB::table('company_sequences')->insert(['sequence_name' => 'companies', 'next_value' => 1]);
    }

    public function down(): void
    {
        Schema::dropIfExists('company_sequences');
    }
};
