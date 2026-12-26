<?php

namespace App\Support;

use App\Models\Store;
use Illuminate\Support\HtmlString;

/** The store dashboard's design: the Waddy look of the store app. */
class VendorDesign
{
    /** The styles of a page that still has the old markup, in this order. */
    public const STYLES = ['icons.css', 'pages.css', 'shell.css', 'look.css', 'motion.css'];

    /** Every store has it, except rental providers: their dashboard comes with the Rental add-on. */
    public static function covers(?Store $store): bool
    {
        return $store && $store->module?->module_type !== 'rental';
    }

    /** One of the app's line icons, by its name in icons.svg. */
    public static function icon(string $name): HtmlString
    {
        return new HtmlString('<svg class="wd-i" aria-hidden="true"><use href="' . e(self::asset('icons.svg') . "#$name") . '"></use></svg>');
    }

    /** A file of the design; its address changes with its content, so browsers can keep it. */
    public static function asset(string $file): string
    {
        return asset("public/assets/vendor/$file") . '?v=' . @filemtime(public_path("assets/vendor/$file"));
    }
}
