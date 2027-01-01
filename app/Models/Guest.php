<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class Guest extends Model
{
    use HasFactory;

    protected $fillable = ['ip_address', 'token'];

    /**
     * The token is the guest's actual credential — keep it out of anything
     * that serialises a guest into a response.
     */
    protected $hidden = ['token'];

    public static function newToken(): string
    {
        return Str::random(64);
    }

    /**
     * Is this request from that guest? The id is a counter, so the token has to
     * match once one is sent or required; older apps send only the id.
     */
    public static function sentBy(Request $request, $guestId): bool
    {
        $token = $request->header('guest-token') ?: $request->input('guest_token');
        if (!is_string($token) || $token === '') {
            return !config('guest.require_token');
        }

        return static::where('id', $guestId)->where('token', $token)->exists();
    }

    public function orders()
    {
        return $this->hasMany(Order::class,'user_id','id');
    }
}
