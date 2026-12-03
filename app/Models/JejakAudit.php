<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JejakAudit extends Model
{
    protected $table = 'jejak_audit';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'sebelum' => 'array',
        'sesudah' => 'array',
        'waktu' => 'datetime',
    ];
}
