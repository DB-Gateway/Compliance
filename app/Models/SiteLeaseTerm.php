<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SiteLeaseTerm extends Model
{
    protected $fillable = ['terms'];

    protected function casts(): array
    {
        return ['terms' => 'array'];
    }
}
