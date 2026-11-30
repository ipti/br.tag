<?php

declare(strict_types=1);

namespace Tag\Scripts\TaskScope;

use function preg_match;
use function trim;

final class ScopeChecker
{
    public static function extractCardIdFromBranch(string $branch): ?string
    {
        $trimmed = trim($branch);
        if (preg_match('#^task/([A-Z0-9][A-Z0-9_-]*)$#', $trimmed, $matches) === 1) {
            return $matches[1];
        }

        return null;
    }

    /**
     * @param list<string> $changedFiles
     * @return list<ScopeViolation>
     */
    public function check(TaskCard $card, array $changedFiles): array
    {
        $cardPath = GlobMatcher::normalize($card->relativePath);
        $violations = [];

        foreach ($changedFiles as $rawFile) {
            $file = GlobMatcher::normalize($rawFile);
            if ($file === '') {
                continue;
            }

            // O proprio arquivo do card e sempre permitido (status e Handoff).
            if ($file === $cardPath) {
                continue;
            }

            // forbidden tem precedencia sobre write_scope.
            $forbiddenMatch = GlobMatcher::matchesAny($card->forbidden, $file);
            if ($forbiddenMatch !== null) {
                $violations[] = new ScopeViolation(
                    file: $file,
                    reason: "proibido por forbidden ('{$forbiddenMatch}')",
                    matchedForbidden: $forbiddenMatch,
                );
                continue;
            }

            if (GlobMatcher::matchesAny($card->writeScope, $file) !== null) {
                continue;
            }

            $closest = GlobMatcher::findClosestPattern($file, $card->writeScope);
            $violations[] = new ScopeViolation(
                file: $file,
                reason: 'fora do write_scope',
                closestGlob: $closest,
            );
        }

        return $violations;
    }
}
