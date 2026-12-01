<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('contact_submissions') || Schema::hasColumn('contact_submissions', 'readAt')) {
            return;
        }

        Schema::table('contact_submissions', function (Blueprint $table) {
            $table->timestamp('readAt', 6)->nullable();
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('contact_submissions') || !Schema::hasColumn('contact_submissions', 'readAt')) {
            return;
        }

        Schema::table('contact_submissions', function (Blueprint $table) {
            $table->dropColumn('readAt');
        });
    }
};
