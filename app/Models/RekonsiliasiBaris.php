<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RekonsiliasiBaris extends Model
{
    protected $table = 'rekonsiliasi_baris';

    public $timestamps = false;

    protected $guarded = [];

    public const LABEL = [
        'selisih' => 'Selisih',
        'satuan_beda' => 'Satuan beda',
        'hanya_sakti' => 'Hanya di SAKTI',
        'hanya_simba' => 'Hanya di SIMBA',
        'cocok' => 'Cocok',
    ];
}
