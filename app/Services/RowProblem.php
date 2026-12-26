<?php

namespace App\Services;

/** Why one row of a product file cannot be saved. The reason is a message key. */
class RowProblem extends \Exception
{
    public function __construct(public string $reason, public mixed $value = null)
    {
        parent::__construct($reason);
    }
}
