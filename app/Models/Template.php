<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Template extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'design' => 'array',
        ];
    }
}
