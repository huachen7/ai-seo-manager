<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            $table->string('ga4_property_id', 64)->nullable()->after('notification_email');
            $table->string('serp_provider', 32)->default('google_custom_search')->after('ga4_property_id');
            $table->text('serp_api_key')->nullable()->after('serp_provider');
            $table->string('serp_cx', 64)->nullable()->after('serp_api_key');
        });
    }

    public function down(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            $table->dropColumn(['ga4_property_id', 'serp_provider', 'serp_api_key', 'serp_cx']);
        });
    }
};
