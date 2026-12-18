<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_routes', function (Blueprint $table) {
            $table->id();
            $table->string('role', 64)->unique();
            $table->unsignedBigInteger('primary_model_id')->nullable();
            $table->unsignedBigInteger('fallback_model_id')->nullable();
            $table->boolean('require_json')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_routes');
    }
};
