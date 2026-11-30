<?php

declare(strict_types=1);

namespace Tag\Scripts\TaskScope;

use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

use function array_keys;
use function array_map;
use function array_values;
use function file_get_contents;
use function is_array;
use function is_scalar;
use function ltrim;
use function preg_match;
use function preg_match_all;
use function preg_replace;
use function rtrim;
use function str_replace;
use function str_starts_with;
use function strlen;
use function substr;
use function trim;

final class TaskCardParser
{
    public function parseFile(string $filePath, string $repoRoot): TaskCard
    {
        $relativePath = $this->toRelativePath($filePath, $repoRoot);
        $raw = file_get_contents($filePath);

        if ($raw === false) {
            return new TaskCard(
                filePath: $filePath,
                relativePath: $relativePath,
                id: '',
                frontmatter: [],
                frontmatterKeys: [],
                headings: [],
                writeScope: [],
                forbidden: [],
                dependsOn: [],
                parseError: 'nao foi possivel ler o arquivo',
            );
        }

        return $this->parseContent($raw, $filePath, $relativePath);
    }

    public function parseContent(string $content, string $filePath, string $relativePath): TaskCard
    {
        // Remove BOM UTF-8 se presente e normaliza quebras de linha
        $normalized = str_replace("\r\n", "\n", $content);
        if (str_starts_with($normalized, "\xEF\xBB\xBF")) {
            $normalized = substr($normalized, 3);
        }

        if (preg_match('/\A---\n(.*?)\n---(?:\n|\z)(.*)\z/s', $normalized, $matches) !== 1) {
            return new TaskCard(
                filePath: $filePath,
                relativePath: $relativePath,
                id: '',
                frontmatter: [],
                frontmatterKeys: [],
                headings: [],
                writeScope: [],
                forbidden: [],
                dependsOn: [],
                parseError: 'frontmatter YAML ausente ou mal delimitado por ---',
            );
        }

        $yamlBlock = $matches[1];
        $body = $matches[2];

        try {
            $parsed = Yaml::parse($yamlBlock);
        } catch (ParseException $exception) {
            return new TaskCard(
                filePath: $filePath,
                relativePath: $relativePath,
                id: '',
                frontmatter: [],
                frontmatterKeys: [],
                headings: [],
                writeScope: [],
                forbidden: [],
                dependsOn: [],
                parseError: 'YAML invalido no frontmatter: ' . $exception->getMessage(),
            );
        }

        if (!is_array($parsed)) {
            return new TaskCard(
                filePath: $filePath,
                relativePath: $relativePath,
                id: '',
                frontmatter: [],
                frontmatterKeys: [],
                headings: [],
                writeScope: [],
                forbidden: [],
                dependsOn: [],
                parseError: 'frontmatter YAML deve ser um mapeamento chave-valor',
            );
        }

        /** @var array<string, mixed> $frontmatter */
        $frontmatter = [];
        foreach ($parsed as $key => $value) {
            $frontmatter[(string) $key] = $value;
        }

        $headings = $this->extractH2Headings($body);

        $idValue = $frontmatter['id'] ?? '';
        $id = is_scalar($idValue) ? trim((string) $idValue) : '';

        return new TaskCard(
            filePath: $filePath,
            relativePath: $relativePath,
            id: $id,
            frontmatter: $frontmatter,
            frontmatterKeys: array_keys($frontmatter),
            headings: $headings,
            writeScope: $this->toStringList($frontmatter['write_scope'] ?? null),
            forbidden: $this->toStringList($frontmatter['forbidden'] ?? null),
            dependsOn: $this->toStringList($frontmatter['depends_on'] ?? null),
        );
    }

    /**
     * @return list<string>
     */
    private function extractH2Headings(string $body): array
    {
        // Ignora blocos cercados por ``` para nao confundir comentarios/exemplos com secoes reais.
        $withoutCodeBlocks = preg_replace('/^```.*?^```/ms', '', $body) ?? $body;
        preg_match_all('/^##\s+(.+?)\s*$/m', $withoutCodeBlocks, $matches);

        return array_values(array_map(static fn (string $h): string => trim($h), $matches[1]));
    }

    /**
     * @return list<string>
     */
    private function toStringList(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $result = [];
        foreach ($value as $item) {
            if (is_scalar($item)) {
                $trimmed = trim((string) $item);
                if ($trimmed !== '') {
                    $result[] = $trimmed;
                }
            }
        }

        return $result;
    }

    private function toRelativePath(string $filePath, string $repoRoot): string
    {
        $normFile = str_replace('\\', '/', $filePath);
        $normRoot = rtrim(str_replace('\\', '/', $repoRoot), '/') . '/';

        if (str_starts_with($normFile, $normRoot)) {
            return substr($normFile, strlen($normRoot));
        }

        return ltrim($normFile, '/');
    }
}
