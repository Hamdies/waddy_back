<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What somebody of Waddy wrote down about a store. The store never sees it. */
class StoreNote extends Model
{
    public const LONGEST = 2000;

    protected $fillable = ['store_id', 'admin_id', 'words'];

    /** May this person delete it: who wrote it, or the main admin. */
    public function isOf(?Admin $admin): bool
    {
        return $admin && ((int) $admin->role_id === 1 || (int) $this->admin_id === (int) $admin->id);
    }
}
