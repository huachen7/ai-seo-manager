<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('competitors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->index();
            $table->string('url', 500);
            $table->string('label')->nullable();
            $table->string('title')->nullable();
            $table->string('meta_description', 1000)->nullable();
            $table->json('h1')->nullable();
            $table->unsignedInteger('word_count')->default(0);
            $table->boolean('has_schema')->default(false);
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamps();
            $table->unique(['site_id', 'url']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('competitors');
    }
};
