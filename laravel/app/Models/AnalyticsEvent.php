<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AnalyticsEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'name',
        'createdAt',
    ];

    protected $casts = [
        'createdAt' => 'datetime',
    ];
}
