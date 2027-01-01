<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One answer: an option or a score. One per account and post. */
class CommunityVote extends Model
{
    protected $guarded = ['id'];
}
