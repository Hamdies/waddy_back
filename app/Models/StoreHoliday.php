<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Days a store is closed, first and last included, in Cairo days. See StoreHolidayService. */
class StoreHoliday extends Model
{
    protected $fillable = ['store_id', 'first_day', 'last_day', 'closed_at'];

    protected $casts = ['store_id' => 'integer', 'closed_at' => 'datetime'];
}
