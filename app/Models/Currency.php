<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Currency extends Model
{
    protected $primaryKey = 'code';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['code', 'name', 'first_seen_at', 'last_synced_at'];

    protected function casts(): array
    {
        return ['first_seen_at' => 'date', 'last_synced_at' => 'datetime'];
    }
}
