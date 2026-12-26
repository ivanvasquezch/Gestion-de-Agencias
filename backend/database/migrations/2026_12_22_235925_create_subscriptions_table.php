<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->foreignUuid('company_id')->primary()->constrained('companies')->restrictOnDelete();
            $table->string('plan_code', 40);
            $table->string('status', 20);
            $table->dateTime('valid_until', 6)->nullable();
            $table->json('limits_json');
        });

        DB::statement("ALTER TABLE subscriptions ADD CONSTRAINT ck_subscription_status CHECK (status IN ('PENDING','ACTIVE','TRIAL','GRACE','EXPIRED','CANCELLED'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
    }
};
