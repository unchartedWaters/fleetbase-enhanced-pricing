<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * One row per company: the default profile that prices orders of customers without a profile of
     * their own, and whether orders are priced at all.
     */
    public function up(): void
    {
        Schema::create('extended_service_rates_settings', function (Blueprint $table) {
            $table->uuid('uuid')->primary();
            $table->char('company_uuid', 36);
            $table->char('default_profile_uuid', 36)->nullable();
            $table->boolean('order_pricing_enabled')->default(false);
            $table->timestamps();

            $table->foreign('company_uuid', 'ep_settings_company_fk')
                ->references('uuid')->on('companies')->cascadeOnDelete();
            $table->foreign('default_profile_uuid', 'ep_settings_profile_fk')
                ->references('uuid')->on('extended_service_rates_profiles')->restrictOnDelete();
            $table->unique('company_uuid', 'ep_settings_company_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('extended_service_rates_settings');
    }
};
