<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Gig extends Model
{
    protected $table = 'gigs';

    const CREATED_AT = 'createdAt';

    const UPDATED_AT = 'updatedAt';

    protected $fillable = [
        'gigDate',
        'startsAt',
        'endsAt',
        'venue',
        'location',
        'description',
        'flyer',
        'instagramPostedAt',
        'instagramError',
        'facebookPostedAt',
        'facebookError',
    ];
}
