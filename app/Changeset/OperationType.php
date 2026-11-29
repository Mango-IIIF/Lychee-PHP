<?php

declare(strict_types=1);

namespace App\Changeset;

enum OperationType: string
{
    case Create = 'created';
    case Update = 'updated';
    case Delete = 'deleted';
}
