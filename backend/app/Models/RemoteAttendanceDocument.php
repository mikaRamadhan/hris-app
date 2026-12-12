<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RemoteAttendanceDocument extends Model
{
    public const KIND_DOCUMENT = 'document';
    public const KIND_PHOTO = 'live_photo';

    protected $guarded = ['id'];
    protected $hidden = ['path'];
    protected $casts = ['captured_at' => 'datetime'];
}
