<?php

namespace App\Models;

use Jenssegers\Mongodb\Eloquent\Model as Eloquent;

class UserCourseLock extends Eloquent
{
    protected $connection = 'mongodb';
    protected $collection = 'user_course_locks';

    protected $fillable = [
        'user_id',
        'course_id',
        'course_lock',
    ];

    protected $hidden = [
        'updated_at',
        'created_at'
    ];

    public $timestamps = true;

    protected $casts = [
        'course_lock' => 'boolean',
    ];
}