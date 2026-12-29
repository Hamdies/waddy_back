<?php

namespace App\Services\AdminPanel;

/** What is wrong, in words for the person who filled in the form, and the field it is about. */
class WordListError extends \RuntimeException
{
    public function __construct(string $message, public readonly ?string $field = null)
    {
        parent::__construct($message);
    }
}
