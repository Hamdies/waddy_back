<?php

namespace App\Traits;

/**
 * Translations, taxes, photo storage and carts are saved under the full class
 * name, by relations and by hand. The morph map in AppServiceProvider is only
 * for reading cart lines that say "Item" or "ItemCampaign"; without this it
 * also makes every relation of the model look for that short name.
 */
trait SavedUnderClassName
{
    public function getMorphClass()
    {
        return self::class;
    }
}
