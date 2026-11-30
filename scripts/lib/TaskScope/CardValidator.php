<?php

declare(strict_types=1);

namespace Tag\Scripts\TaskScope;

use function array_diff;
use function basename;
use function dirname;
use function explode;
use function glob;
use function implode;
use function in_array;
use function is_array;
use function is_scalar;
use function pathinfo;
use function preg_match;
use function sort;
use function str_starts_with;
use function trim;

use const PATHINFO_FILENAME;

final class CardValidator
{
    /** @var list<string> */
    public const array EXPECTED_FIELDS = [
        'id',
        'title',
        'release',
        'module',
        'type',
        'skill',
        'agents',
        'status',
        'depends_on',
        'size',
        'risk',
        'human_review',
        'jira',
        'plan_ref',
        'write_scope',
        'read_only',
        'forbidden',
        'acceptance',
    ];

    /** @var list<string> */
    public const array ALLOWED_TYPES = [
        'seguranca',
        'fundacao',
        'refactor',
        'testes',
        'api',
        'frontend',
        'css',
        'docs',
        'epico',
        'refinamento',
    ];

    /** @var list<string> */
    public const array ALLOWED_STATUSES = [
        'rascunho',
        'pronto',
        'em-andamento',
        'em-revisao',
        'concluido',
        'bloqueado',
    ];

    /** @var list<string> */
    public const array ALLOWED_SIZES = ['P', 'M', 'G'];

    /** @var list<string> */
    public const array ALLOWED_RISKS = ['baixo', 'medio', 'alto'];

    /** @var list<string> */
    public const array ALLOWED_HUMAN_REVIEW = ['obrigatoria', 'recomendada'];

    /** @var list<string> */
    public const array REQUIRED_SECTIONS = [
        'Contexto',
        'Objetivo',
        'Passos',
        'Fora de escopo',
        'Critérios de aceite',
        'Como verificar',
        'Handoff',
    ];

    private readonly TaskCardParser $parser;

    public function __construct(?TaskCardParser $parser = null)
    {
        $this->parser = $parser ?? new TaskCardParser();
    }

    /**
     * Valida todos os cards em <tasksDir>/<lancamento>/<ID>.md (exceto _TEMPLATE.md e README.md).
     *
     * @return list<string> Lista de erros no formato "<arquivo>: <motivo>"
     */
    public function validateDirectory(string $tasksDir, string $repoRoot): array
    {
        $files = glob($tasksDir . '/*/*.md') ?: [];
        sort($files);

        $cards = [];
        foreach ($files as $file) {
            $base = basename($file);
            if ($base === '_TEMPLATE.md' || $base === 'README.md') {
                continue;
            }
            $cards[] = $this->parser->parseFile($file, $repoRoot);
        }

        return $this->validateCards($cards);
    }

    /**
     * @param list<TaskCard> $cards
     * @return list<string>
     */
    public function validateCards(array $cards): array
    {
        $knownIds = [];
        foreach ($cards as $card) {
            if ($card->parseError === null && $card->id !== '') {
                $knownIds[$card->id] = true;
            }
        }

        $errors = [];
        foreach ($cards as $card) {
            foreach ($this->validateSingleCard($card, $knownIds) as $reason) {
                $errors[] = $card->relativePath . ': ' . $reason;
            }
        }

        return $errors;
    }

    /**
     * @param array<string, true> $knownIds
     * @return list<string>
     */
    private function validateSingleCard(TaskCard $card, array $knownIds): array
    {
        if ($card->parseError !== null) {
            return [$card->parseError];
        }

        $errors = [];
        $fm = $card->frontmatter;

        $missingFields = array_diff(self::EXPECTED_FIELDS, $card->frontmatterKeys);
        if ($missingFields !== []) {
            $errors[] = 'campos obrigatorios ausentes no frontmatter: ' . implode(', ', $missingFields);
        }

        $extraFields = array_diff($card->frontmatterKeys, self::EXPECTED_FIELDS);
        if ($extraFields !== []) {
            $errors[] = 'campos desconhecidos no frontmatter: ' . implode(', ', $extraFields);
        }

        if ($missingFields === [] && $extraFields === [] && $card->frontmatterKeys !== self::EXPECTED_FIELDS) {
            $errors[] = 'ordem dos campos no frontmatter difere do modelo _TEMPLATE.md';
        }

        $expectedId = pathinfo($card->filePath, PATHINFO_FILENAME);
        if ($card->id === '' || $card->id !== $expectedId) {
            $errors[] = "campo 'id' ('{$card->id}') difere do nome do arquivo ('{$expectedId}')";
        }

        $parentDir = basename(dirname($card->filePath));
        $expectedRelease = explode('-', $parentDir)[0];
        $release = is_scalar($fm['release'] ?? null) ? trim((string) $fm['release']) : '';
        if ($release === '' || $release !== $expectedRelease) {
            $errors[] = "campo 'release' ('{$release}') difere do prefixo da pasta ('{$expectedRelease}')";
        }

        $this->checkEnum($fm, 'type', self::ALLOWED_TYPES, $errors);
        $this->checkEnum($fm, 'status', self::ALLOWED_STATUSES, $errors);
        $this->checkEnum($fm, 'size', self::ALLOWED_SIZES, $errors);
        $this->checkEnum($fm, 'risk', self::ALLOWED_RISKS, $errors);
        $this->checkEnum($fm, 'human_review', self::ALLOWED_HUMAN_REVIEW, $errors);

        if (!is_array($fm['depends_on'] ?? null)) {
            $errors[] = "campo 'depends_on' deve ser uma lista";
        } else {
            foreach ($card->dependsOn as $dep) {
                if (!isset($knownIds[$dep])) {
                    $errors[] = "dependencia inexistente em 'depends_on': {$dep}";
                }
            }
        }

        if (!is_array($fm['write_scope'] ?? null) || $card->writeScope === []) {
            $errors[] = "campo 'write_scope' nao pode ser vazio";
        } else {
            foreach ($card->writeScope as $entry) {
                if (str_starts_with($entry, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $entry) === 1) {
                    $errors[] = "campo 'write_scope' nao pode conter caminho absoluto: {$entry}";
                }
            }
        }

        $acceptance = $fm['acceptance'] ?? null;
        if (!is_array($acceptance) || $acceptance === []) {
            $errors[] = "campo 'acceptance' nao pode ser vazio";
        } else {
            $validItems = 0;
            foreach ($acceptance as $item) {
                if (is_scalar($item) && trim((string) $item) !== '') {
                    $validItems++;
                }
            }
            if ($validItems === 0) {
                $errors[] = "campo 'acceptance' nao pode conter apenas itens vazios";
            }
        }

        foreach (self::REQUIRED_SECTIONS as $section) {
            if (!$this->hasSection($card->headings, $section)) {
                $errors[] = "secao obrigatoria ausente: '## {$section}'";
            }
        }

        return $errors;
    }

    /**
     * Aceita titulo exato ("## Passos") ou com qualificador entre parenteses ("## Passos (...)").
     *
     * @param list<string> $headings
     */
    private function hasSection(array $headings, string $section): bool
    {
        foreach ($headings as $heading) {
            if ($heading === $section || str_starts_with($heading, $section . ' (')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $fm
     * @param list<string> $allowed
     * @param list<string> $errors
     */
    private function checkEnum(array $fm, string $field, array $allowed, array &$errors): void
    {
        $raw = $fm[$field] ?? null;
        $value = is_scalar($raw) ? trim((string) $raw) : '';
        if (!in_array($value, $allowed, true)) {
            $errors[] = "valor invalido para '{$field}': '{$value}' (aceitos: " . implode(' | ', $allowed) . ')';
        }
    }
}
