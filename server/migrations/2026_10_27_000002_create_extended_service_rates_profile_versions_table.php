<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Every saved version of a profile, never changed once saved. definition is the profile as saved.
     */
    public function up(): void
    {
        Schema::create('extended_service_rates_profile_versions', function (Blueprint $table) {
            $table->uuid('uuid')->primary();
            $table->char('company_uuid', 36);
            $table->char('profile_uuid', 36);
            $table->unsignedInteger('version');
            $table->json('definition');
            $table->json('meta')->nullable();
            $table->char('created_by_uuid', 36)->nullable();
            $table->timestamps();

            $table->foreign('company_uuid', 'ep_versions_company_fk')
                ->references('uuid')->on('companies')->cascadeOnDelete();
            $table->foreign('profile_uuid', 'ep_versions_profile_fk')
                ->references('uuid')->on('extended_service_rates_profiles')->restrictOnDelete();
            $table->unique(['profile_uuid', 'version'], 'ep_versions_profile_version_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('extended_service_rates_profile_versions');
    }
};
