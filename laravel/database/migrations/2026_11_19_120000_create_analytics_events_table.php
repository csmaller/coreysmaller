<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('analytics_events')) {
            return;
        }

        Schema::create('analytics_events', function (Blueprint $table) {
            $table->id();
            $table->string('name', 64);
            $table->timestamp('createdAt', 6)->useCurrent();
            $table->index('createdAt');
            $table->index('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_events');
    }
};
