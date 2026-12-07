<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReportStatus extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    protected $fillable = ['key', 'label', 'position', 'visible', 'notify'];

    protected $casts = ['visible' => 'boolean', 'notify' => 'boolean'];
}
