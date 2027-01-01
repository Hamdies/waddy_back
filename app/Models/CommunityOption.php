<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CommunityOption extends Model
{
    protected $guarded = ['id'];

    public function say(): string
    {
        return (string) (app()->getLocale() === 'ar' ? ($this->name_ar ?: $this->name_en) : ($this->name_en ?: $this->name_ar));
    }
}
