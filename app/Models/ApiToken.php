<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApiToken extends Model
{
    protected $connection = 'oracle';

    protected $table = 'stlbas.SALARY_TOKEN';

    protected $primaryKey = 'TOKEN';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'USERCODE',
        'TOKEN',
        'CREATED_AT',
    ];

    protected $casts = [
        'CREATED_AT' => 'datetime',
    ];

    public $timestamps = false;

    public function user()
    {
        return $this->belongsTo(SyusrmasUser::class, 'USERCODE', 'USERCODE');
    }
}
