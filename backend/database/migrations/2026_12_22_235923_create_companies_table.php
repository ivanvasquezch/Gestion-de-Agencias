<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->uuid('id')->primary();
            $table->string('code', 20)->unique('uq_companies_code');
            $table->string('legal_name', 200);
            $table->string('trade_name', 150)->nullable();
            $table->string('tax_type', 40)->nullable();
            $table->string('tax_number', 50)->nullable();
            $table->string('organization_type', 40);
            $table->char('incorporation_country', 2);
            $table->date('incorporation_date')->nullable();
            $table->char('country', 2);
            $table->string('region', 80)->nullable();
            $table->string('county', 100)->nullable();
            $table->string('city', 100);
            $table->string('address_line1', 255);
            $table->string('address_line2', 255)->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->string('phone', 16);
            $table->string('secondary_phone', 16)->nullable();
            $table->string('email', 254);
            $table->string('website', 2048)->nullable();
            $table->foreignUuid('logo_id')->nullable()->unique('uq_logo')->constrained('logo_uploads')->restrictOnDelete();
            $table->string('description', 2000)->nullable();
            $table->string('contact_first_name', 100);
            $table->string('contact_last_name', 100);
            $table->string('contact_position', 100)->nullable();
            $table->string('contact_phone', 16);
            $table->string('contact_email', 254);
            $table->string('status', 12);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->foreignUuid('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignUuid('updated_by')->constrained('users')->restrictOnDelete();
            $table->char('tax_key', 64)->charset('ascii')->collation('ascii_bin')->nullable()->unique('uq_tax_key');
            $table->unsignedBigInteger('version')->default(1);
            $table->index(['status', 'country', 'id'], 'ix_state_country');
            $table->index('legal_name', 'ix_name');
            $table->index('trade_name', 'ix_trade');
        });

        DB::statement("ALTER TABLE companies ADD CONSTRAINT ck_companies_status CHECK (status IN ('PENDING','ACTIVE','SUSPENDED','INACTIVE'))");
        DB::statement('ALTER TABLE companies ADD CONSTRAINT ck_companies_version CHECK (version > 0)');
        DB::statement('ALTER TABLE companies ADD CONSTRAINT ck_companies_tax_identity CHECK ((tax_type IS NULL AND tax_number IS NULL AND tax_key IS NULL) OR (tax_type IS NOT NULL AND tax_number IS NOT NULL AND tax_key IS NOT NULL))');
    }

    public function down(): void
    {
        Schema::dropIfExists('companies');
    }
};
