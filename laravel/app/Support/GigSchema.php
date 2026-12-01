<?php

namespace App\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class GigSchema
{
    public static function ensure(): void
    {
        if (!Schema::hasTable('gigs')) {
            Schema::create('gigs', function (Blueprint $table) {
                $table->id();
                $table->date('gigDate');
                $table->string('startsAt', 5);
                $table->string('endsAt', 5);
                $table->string('venue', 200);
                $table->string('location', 200)->nullable();
                $table->text('description')->nullable();
                $table->string('flyer')->nullable();
                $table->timestamp('instagramPostedAt')->nullable();
                $table->string('instagramError', 500)->nullable();
                $table->timestamp('facebookPostedAt')->nullable();
                $table->string('facebookError', 500)->nullable();
                $table->timestamp('createdAt')->nullable();
                $table->timestamp('updatedAt')->nullable();
            });
        }

        if (!Schema::hasColumn('gigs', 'instagramPostedAt')) {
            Schema::table('gigs', function (Blueprint $table) {
                $table->timestamp('instagramPostedAt')->nullable();
            });
        }
        if (!Schema::hasColumn('gigs', 'instagramError')) {
            Schema::table('gigs', function (Blueprint $table) {
                $table->string('instagramError', 500)->nullable();
            });
        }
        if (!Schema::hasColumn('gigs', 'facebookPostedAt')) {
            Schema::table('gigs', function (Blueprint $table) {
                $table->timestamp('facebookPostedAt')->nullable();
            });
        }
        if (!Schema::hasColumn('gigs', 'facebookError')) {
            Schema::table('gigs', function (Blueprint $table) {
                $table->string('facebookError', 500)->nullable();
            });
        }
        if (!Schema::hasColumn('gigs', 'location')) {
            Schema::table('gigs', function (Blueprint $table) {
                $table->string('location', 200)->nullable();
            });
        }
    }
}
