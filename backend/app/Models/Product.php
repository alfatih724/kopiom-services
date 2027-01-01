<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'temps' => 'array',
            'visual' => 'array',
            'addons' => 'array',
            'has_sugar' => 'boolean',
            'is_available' => 'boolean',
        ];
    }
}
