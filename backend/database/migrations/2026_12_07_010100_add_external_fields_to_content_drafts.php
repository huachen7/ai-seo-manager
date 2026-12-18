<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('content_drafts', function (Blueprint $table) {
            $table->unsignedBigInteger('external_post_id')->nullable()->after('publication_status');
            $table->string('external_url', 1000)->nullable()->after('external_post_id');
            $table->string('external_status', 32)->nullable()->after('external_url');
        });
    }

    public function down(): void
    {
        Schema::table('content_drafts', function (Blueprint $table) {
            $table->dropColumn(['external_post_id', 'external_url', 'external_status']);
        });
    }
};
