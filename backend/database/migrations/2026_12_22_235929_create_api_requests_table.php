<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_requests', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->foreignUuid('actor_id')->constrained('users')->restrictOnDelete();
            $table->uuid('request_key');
            $table->char('request_hash', 64);
            $table->foreignUuid('company_id')->nullable()->constrained('companies')->restrictOnDelete();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('result_ref', 150)->nullable();
            $table->dateTime('expires_at', 6);
            $table->primary(['actor_id', 'request_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_requests');
    }
};
