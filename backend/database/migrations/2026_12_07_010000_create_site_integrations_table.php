<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_integrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->unique();
            $table->string('provider', 32)->default('wordpress');
            $table->string('base_url', 500)->nullable();
            $table->string('username', 120)->nullable();
            $table->text('app_password')->nullable();
            $table->boolean('enabled')->default(false);
            $table->boolean('auto_apply_low_risk')->default(false);
            $table->boolean('auto_publish')->default(false);
            $table->boolean('auto_internal_links')->default(true);
            $table->boolean('auto_schema')->default(true);
            $table->boolean('auto_submit_index')->default(false);
            $table->string('indexnow_key', 128)->nullable();
            $table->string('status', 32)->default('unconfigured');
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_integrations');
    }
};
