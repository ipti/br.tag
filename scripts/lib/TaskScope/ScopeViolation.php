<?php

declare(strict_types=1);

namespace Tag\Scripts\TaskScope;

final class ScopeViolation
{
    public function __construct(
        public readonly string $file,
        public readonly string $reason,
        public readonly ?string $matchedForbidden = null,
        public readonly ?string $closestGlob = null,
    ) {
    }
}
