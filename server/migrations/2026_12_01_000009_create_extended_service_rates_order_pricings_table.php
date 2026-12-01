<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * What happened when an order was priced: one row per order, written last, after the quote is bought.
     */
    public function up(): void
    {
        Schema::create('extended_service_rates_order_pricings', function (Blueprint $table) {
            $table->uuid('uuid')->primary();
            $table->char('company_uuid', 36);
            $table->char('order_uuid', 36);
            $table->string('status');
            $table->char('quote_uuid', 36)->nullable();
            $table->string('problem_key')->nullable();
            $table->json('problem_params')->nullable();
            $table->json('source')->nullable();
            $table->string('profile_key')->nullable();
            $table->unsignedInteger('profile_version')->nullable();
            $table->timestamps();

            $table->foreign('company_uuid', 'ep_order_pricings_company_fk')
                ->references('uuid')->on('companies')->cascadeOnDelete();
            $table->unique('order_uuid', 'ep_order_pricings_order_unique');
            $table->index(['company_uuid', 'status'], 'ep_order_pricings_company_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('extended_service_rates_order_pricings');
    }
};
