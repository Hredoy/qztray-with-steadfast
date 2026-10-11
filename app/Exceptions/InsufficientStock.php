<?php

namespace App\Exceptions;

use App\Models\ProductVariant;
use RuntimeException;

class InsufficientStock extends RuntimeException
{
    public function __construct(public readonly ProductVariant $variant, public readonly int $requested, public readonly int $available)
    {
        parent::__construct("Insufficient stock for variant #{$variant->id}: requested {$requested}, available {$available}.");
    }
}
