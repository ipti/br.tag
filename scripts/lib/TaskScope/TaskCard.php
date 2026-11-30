<?php

declare(strict_types=1);

namespace Tag\Scripts\TaskScope;

final class TaskCard
{
    /**
     * @param array<string, mixed> $frontmatter
     * @param list<string> $frontmatterKeys
     * @param list<string> $headings
     * @param list<string> $writeScope
     * @param list<string> $forbidden
     * @param list<string> $dependsOn
     */
    public function __construct(
        public readonly string $filePath,
        public readonly string $relativePath,
        public readonly string $id,
        public readonly array $frontmatter,
        public readonly array $frontmatterKeys,
        public readonly array $headings,
        public readonly array $writeScope,
        public readonly array $forbidden,
        public readonly array $dependsOn,
        public readonly ?string $parseError = null,
    ) {
    }
}
