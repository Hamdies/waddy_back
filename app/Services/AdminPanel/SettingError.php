<?php

namespace App\Services\AdminPanel;

use RuntimeException;

/** A setting that cannot be saved like this: what is wrong, and where. */
class SettingError extends RuntimeException
{
    public function __construct(string $message, public readonly string $field)
    {
        parent::__construct($message);
    }
}
