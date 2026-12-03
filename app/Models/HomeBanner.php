<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HomeBanner extends Model
{
    protected $attributes = ['is_hidden' => false];

    protected $casts = ['is_hidden' => 'boolean'];

    protected $fillable = ['image_path', 'redirect_url', 'destination_module', 'destination_reference'];
}
