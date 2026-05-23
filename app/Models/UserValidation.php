<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserValidation extends Model
{
    protected $connection = 'oracle';

    protected $table = 'stlbas.USER_VALIDATION';

    protected $primaryKey = 'USERCODE';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = [
        'USERCODE',
        'STATUS',
        'DATETIME',
    ];
}
