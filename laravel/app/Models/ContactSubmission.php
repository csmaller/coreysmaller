<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class ContactSubmission extends Model
{
    const CREATED_AT = 'createdAt';

    const UPDATED_AT = null;

    protected $fillable = [
        'name',
        'email',
        'message',
        'readAt',
    ];

    protected $casts = [
        'createdAt' => 'datetime',
        'readAt' => 'datetime',
    ];

    public static function ensureSchema(): void
    {
        if (!Schema::hasTable('contact_submissions')) {
            Schema::create('contact_submissions', function ($table) {
                $table->id();
                $table->string('name', 120);
                $table->string('email', 255);
                $table->text('message');
                $table->timestamp('readAt', 6)->nullable();
                $table->timestamp('createdAt', 6)->useCurrent();
                $table->index('createdAt');
            });

            return;
        }

        if (!Schema::hasColumn('contact_submissions', 'readAt')) {
            Schema::table('contact_submissions', function ($table) {
                $table->timestamp('readAt', 6)->nullable();
            });
        }
    }
}
