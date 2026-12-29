<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

final class TenantRequiredException extends RuntimeException
{
    public function __construct(string $model)
    {
        parent::__construct(sprintf('Cannot create %s without a tenant in context.', class_basename($model)));
    }
}
