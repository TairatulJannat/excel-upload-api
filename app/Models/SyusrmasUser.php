<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

class SyusrmasUser extends Authenticatable
{
    protected $connection = 'oracle';

    protected $table = 'stlbas.syusrmas';

    protected $primaryKey = 'USERCODE';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'USERCODE',
        'USERNAME',
    ];

    protected $hidden = [
        'USERPAWD',
    ];

    public function getAuthPasswordName(): string
    {
        return 'USERPAWD';
    }

    public function getAuthIdentifier(): mixed
    {
        return $this->getAttribute($this->getKeyName());
    }

    public function apiTokens()
    {
        return $this->hasMany(ApiToken::class, 'USERCODE', 'USERCODE');
    }
}