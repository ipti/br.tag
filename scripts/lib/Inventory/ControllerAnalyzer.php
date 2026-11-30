<?php

declare(strict_types=1);

namespace Tag\Scripts\Inventory;

/**
 * Analisador baseado no tokenizador nativo do PHP (token_get_all) para controllers Yii 1.1.
 */
final class ControllerAnalyzer
{
    private const SUPERGLOBALS = [
        '$_POST',
        '$_GET',
        '$_REQUEST',
        '$_FILES',
        '$_SERVER',
        '$_SESSION',
        '$_COOKIE',
    ];

    private const SQL_METHODS = [
        'createcommand',
        'query',
        'queryall',
        'queryrow',
        'execute',
    ];

    /**
     * @return array{
     *     module: string,
     *     class: string,
     *     path: string,
     *     loc: int,
     *     hasFilters: bool,
     *     hasAccessControl: bool,
     *     hasAccessRules: bool,
     *     hasExternalActions: bool,
     *     actions: list<array<string, mixed>>
     * }
     */
    public function analyzeFile(string $absPath, string $relPath, string $module): array
    {
        $raw = file_get_contents($absPath);
        if ($raw === false) {
            throw new \RuntimeException("Nao foi possivel ler {$absPath}");
        }

        $normalized = str_replace(["\r\n", "\r"], "\n", $raw);
        $loc = $normalized === '' ? 0 : substr_count($normalized, "\n") + (str_ends_with($normalized, "\n") ? 0 : 1);
        $tokens = token_get_all($normalized);

        $classInfo = $this->extractControllerClass($tokens);
        $className = $classInfo['name'] ?? pathinfo($absPath, PATHINFO_FILENAME);
        $methods = $classInfo['methods'];

        $filtersMethod = $methods['filters'] ?? null;
        $accessRulesMethod = $methods['accessrules'] ?? null;
        $actionsMethod = $methods['actions'] ?? null;

        $hasFilters = $filtersMethod !== null;
        $hasAccessControl = $hasFilters && $this->containsAccessControl($filtersMethod['tokens']);
        $hasAccessRules = $accessRulesMethod !== null;
        $hasExternalActions = $actionsMethod !== null;

        $parsedRules = $hasAccessRules
            ? AccessRuleEvaluator::parseAccessRules($accessRulesMethod['tokens'])
            : ['parseable' => false, 'rules' => []];

        $controllerId = strtolower((string) preg_replace('/Controller$/i', '', $className));

        $actions = [];
        foreach ($methods as $method) {
            if (!$method['isPublic']) {
                continue;
            }
            if (!preg_match('/^action([A-Z][A-Za-z0-9_]*)$/', $method['name'], $m)) {
                continue;
            }

            $actionId = lcfirst($m[1]);
            $route = $module === 'root'
                ? "{$controllerId}/{$actionId}"
                : "{$module}/{$controllerId}/{$actionId}";

            $accessInfo = AccessRuleEvaluator::classifyAction(
                $hasAccessControl,
                $hasAccessRules,
                $parsedRules,
                $actionId
            );

            $metrics = $this->analyzeActionTokens($method['tokens']);

            $actions[] = [
                'name' => $method['name'],
                'route' => $route,
                'loc' => $method['endLine'] - $method['startLine'] + 1,
                'superglobals' => $metrics['superglobals'],
                'rawSql' => $metrics['rawSql'],
                'jsonOutput' => $metrics['jsonOutput'],
                'tagUtilsCalls' => $metrics['tagUtilsCalls'],
                'access' => $accessInfo['access'],
                'publicRoute' => $accessInfo['publicRoute'],
            ];
        }

        return [
            'module' => $module,
            'class' => $className,
            'path' => str_replace('\\', '/', $relPath),
            'loc' => $loc,
            'hasFilters' => $hasFilters,
            'hasAccessControl' => $hasAccessControl,
            'hasAccessRules' => $hasAccessRules,
            'hasExternalActions' => $hasExternalActions,
            'actions' => $actions,
        ];
    }

    /**
     * Extrai a classe Controller principal e todos os seus metodos diretos com tokens e linhas exatas.
     *
     * @param list<array{0:int,1:string,2:int}|string> $tokens
     * @return array{name: ?string, methods: array<string, array{
     *     name: string,
     *     isPublic: bool,
     *     startLine: int,
     *     endLine: int,
     *     tokens: list<array{0:int,1:string,2:int}|string>
     * }>}
     */
    private function extractControllerClass(array $tokens): array
    {
        $n = count($tokens);
        $className = null;
        $methods = [];

        for ($i = 0; $i < $n; $i++) {
            $tok = $tokens[$i];
            if (!is_array($tok) || $tok[0] !== T_CLASS) {
                continue;
            }

            // Ignora ::class e classes anonimas (new class)
            $prev = $this->prevSignificant($tokens, $i - 1);
            if ($prev !== null && is_array($tokens[$prev]) && in_array($tokens[$prev][0], [T_DOUBLE_COLON, T_NEW], true)) {
                continue;
            }

            $nameIdx = $this->nextSignificant($tokens, $i + 1);
            if ($nameIdx === null || !is_array($tokens[$nameIdx]) || $tokens[$nameIdx][0] !== T_STRING) {
                continue;
            }

            $candidateName = $tokens[$nameIdx][1];
            $braceOpen = $this->findNextChar($tokens, $nameIdx + 1, '{');
            if ($braceOpen === null) {
                continue;
            }
            $braceClose = $this->findMatchingBrace($tokens, $braceOpen);
            if ($braceClose === null) {
                continue;
            }

            // Prefere a classe cujo nome termina em Controller (arquivos podem declarar enums auxiliares antes)
            if ($className !== null && !str_ends_with($candidateName, 'Controller')) {
                $i = $braceClose;
                continue;
            }

            $className = $candidateName;
            $methods = $this->extractClassMethods($tokens, $braceOpen + 1, $braceClose - 1);

            if (str_ends_with($candidateName, 'Controller')) {
                break;
            }
            $i = $braceClose;
        }

        return ['name' => $className, 'methods' => $methods];
    }

    /**
     * @param list<array{0:int,1:string,2:int}|string> $tokens
     * @return array<string, array{
     *     name: string,
     *     isPublic: bool,
     *     startLine: int,
     *     endLine: int,
     *     tokens: list<array{0:int,1:string,2:int}|string>
     * }>
     */
    private function extractClassMethods(array $tokens, int $start, int $end): array
    {
        $methods = [];
        $depth = 0;
        $visibility = 'public';

        for ($i = $start; $i <= $end; $i++) {
            $tok = $tokens[$i];

            if ($tok === '{' || (is_array($tok) && ($tok[0] === T_CURLY_OPEN || $tok[0] === T_DOLLAR_OPEN_CURLY_BRACES))) {
                $depth++;
                continue;
            }
            if ($tok === '}') {
                $depth--;
                continue;
            }
            if ($depth !== 0) {
                continue;
            }

            if (is_array($tok)) {
                if ($tok[0] === T_PUBLIC) {
                    $visibility = 'public';
                } elseif ($tok[0] === T_PROTECTED) {
                    $visibility = 'protected';
                } elseif ($tok[0] === T_PRIVATE) {
                    $visibility = 'private';
                } elseif ($tok[0] === T_FUNCTION) {
                    $nameIdx = $this->nextSignificant($tokens, $i + 1);
                    if ($nameIdx !== null && $tokens[$nameIdx] === '&') {
                        $nameIdx = $this->nextSignificant($tokens, $nameIdx + 1);
                    }
                    if ($nameIdx === null || !is_array($tokens[$nameIdx]) || $tokens[$nameIdx][0] !== T_STRING) {
                        $visibility = 'public';
                        continue;
                    }

                    $methodName = $tokens[$nameIdx][1];
                    $startLine = $tok[2];

                    $bodyOpen = $this->findMethodBodyStart($tokens, $nameIdx + 1, $end);
                    if ($bodyOpen === null) {
                        // Metodo abstrato (termina em ';')
                        $visibility = 'public';
                        continue;
                    }

                    $bodyClose = $this->findMatchingBrace($tokens, $bodyOpen);
                    if ($bodyClose === null || $bodyClose > $end) {
                        $visibility = 'public';
                        continue;
                    }

                    $bodySlice = array_slice($tokens, $bodyOpen, $bodyClose - $bodyOpen + 1);
                    $endLine = $this->lastLineInSlice($bodySlice, $startLine);

                    $methods[strtolower($methodName)] = [
                        'name' => $methodName,
                        'isPublic' => $visibility === 'public',
                        'startLine' => $startLine,
                        'endLine' => $endLine,
                        'tokens' => $bodySlice,
                    ];

                    $i = $bodyClose;
                    $visibility = 'public';
                }
            } elseif ($tok === ';') {
                $visibility = 'public';
            }
        }

        return $methods;
    }

    /**
     * Verifica se o corpo de filters() inclui 'accessControl'.
     *
     * @param list<array{0:int,1:string,2:int}|string> $tokens
     */
    private function containsAccessControl(array $tokens): bool
    {
        foreach ($tokens as $tok) {
            if (is_array($tok) && $tok[0] === T_CONSTANT_ENCAPSED_STRING) {
                $val = substr($tok[1], 1, -1);
                if (strcasecmp($val, 'accessControl') === 0 || stripos($val, 'accessControl') !== false) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * @param list<array{0:int,1:string,2:int}|string> $tokens
     * @return array{
     *     superglobals: array{
     *         total: int,
     *         counts: array<string, int>
     *     },
     *     rawSql: array{
     *         count: int,
     *         hasDynamicInterpolation: bool
     *     },
     *     jsonOutput: int,
     *     tagUtilsCalls: int
     * }
     */
    private function analyzeActionTokens(array $tokens): array
    {
        $sgCounts = array_fill_keys(self::SUPERGLOBALS, 0);
        $rawSqlCount = 0;
        $hasDynamicSql = false;
        $jsonOutput = 0;
        $tagUtilsCalls = 0;

        $n = count($tokens);

        for ($i = 0; $i < $n; $i++) {
            $tok = $tokens[$i];

            if (!is_array($tok)) {
                continue;
            }

            // 1. Superglobais
            if ($tok[0] === T_VARIABLE && array_key_exists($tok[1], $sgCounts)) {
                $sgCounts[$tok[1]]++;
                continue;
            }

            // 2. Chamadas estaticas: CJSON::encode e TagUtils::*
            if ($tok[0] === T_STRING && strcasecmp($tok[1], 'CJSON') === 0) {
                $op = $this->nextSignificant($tokens, $i + 1);
                if ($op !== null && is_array($tokens[$op]) && $tokens[$op][0] === T_DOUBLE_COLON) {
                    $m = $this->nextSignificant($tokens, $op + 1);
                    if ($m !== null && is_array($tokens[$m]) && $tokens[$m][0] === T_STRING && strcasecmp($tokens[$m][1], 'encode') === 0) {
                        $jsonOutput++;
                    }
                }
                continue;
            }

            if ($tok[0] === T_STRING && strcasecmp($tok[1], 'TagUtils') === 0) {
                $op = $this->nextSignificant($tokens, $i + 1);
                if ($op !== null && is_array($tokens[$op]) && $tokens[$op][0] === T_DOUBLE_COLON) {
                    $tagUtilsCalls++;
                }
                continue;
            }

            // 3. json_encode(...)
            if ($tok[0] === T_STRING && strcasecmp($tok[1], 'json_encode') === 0) {
                $prev = $this->prevSignificant($tokens, $i - 1);
                $next = $this->nextSignificant($tokens, $i + 1);
                $isMethod = $prev !== null && is_array($tokens[$prev]) && in_array($tokens[$prev][0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON], true);
                if (!$isMethod && $next !== null && $tokens[$next] === '(') {
                    $jsonOutput++;
                }
                continue;
            }

            // 4. Metodos de SQL cru e CDbCriteria->condition
            if (in_array($tok[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], true)) {
                $memberIdx = $this->nextSignificant($tokens, $i + 1);
                if ($memberIdx === null || !is_array($tokens[$memberIdx]) || $tokens[$memberIdx][0] !== T_STRING) {
                    continue;
                }
                $memberName = strtolower($tokens[$memberIdx][1]);
                $afterMember = $this->nextSignificant($tokens, $memberIdx + 1);

                // createCommand(...), query(...), queryAll(...), queryRow(...), execute(...)
                if (in_array($memberName, self::SQL_METHODS, true) && $afterMember !== null && $tokens[$afterMember] === '(') {
                    $rawSqlCount++;
                    $argClose = $this->findMatchingParen($tokens, $afterMember);
                    if ($argClose !== null) {
                        $argTokens = array_slice($tokens, $afterMember + 1, $argClose - $afterMember - 1);
                        if ($this->containsDynamicSqlExpression($argTokens, $memberName === 'createcommand')) {
                            $hasDynamicSql = true;
                        }
                    }
                    continue;
                }

                // $criteria->condition = '...' ou .= '...'
                if ($memberName === 'condition' && $afterMember !== null) {
                    $opTok = $tokens[$afterMember];
                    $isAssign = $opTok === '=' || (is_array($opTok) && $opTok[0] === T_CONCAT_EQUAL);
                    if ($isAssign) {
                        $exprTokens = $this->sliceUntilSemicolon($tokens, $afterMember + 1);
                        if ($this->containsStringToken($exprTokens)) {
                            $rawSqlCount++;
                            if ($this->containsDynamicSqlExpression($exprTokens, false)) {
                                $hasDynamicSql = true;
                            }
                        }
                    }
                }
            }
        }

        $nonZeroSg = array_filter($sgCounts, static fn (int $c): bool => $c > 0);
        ksort($nonZeroSg, SORT_STRING);

        return [
            'superglobals' => [
                'total' => array_sum($sgCounts),
                'counts' => $nonZeroSg,
            ],
            'rawSql' => [
                'count' => $rawSqlCount,
                'hasDynamicInterpolation' => $hasDynamicSql,
            ],
            'jsonOutput' => $jsonOutput,
            'tagUtilsCalls' => $tagUtilsCalls,
        ];
    }

    /**
     * Detecta concatenacao ('.') ou interpolacao de variavel dentro de string ("...$var...")
     * ou passagem de variavel SQL direta (ex.: createCommand($sql)) onde ha construcao dinamica.
     *
     * @param list<array{0:int,1:string,2:int}|string> $exprTokens
     */
    private function containsDynamicSqlExpression(array $exprTokens, bool $isCreateCommand): bool
    {
        $hasString = false;
        $hasConcat = false;
        $hasVar = false;
        $hasInterpolated = false;

        foreach ($exprTokens as $tok) {
            if ($tok === '.') {
                $hasConcat = true;
            } elseif (is_array($tok)) {
                if ($tok[0] === T_CONSTANT_ENCAPSED_STRING) {
                    $hasString = true;
                } elseif ($tok[0] === T_ENCAPSED_AND_WHITESPACE || $tok[0] === T_CURLY_OPEN || $tok[0] === T_DOLLAR_OPEN_CURLY_BRACES) {
                    $hasInterpolated = true;
                } elseif ($tok[0] === T_VARIABLE) {
                    $hasVar = true;
                }
            }
        }

        if ($hasInterpolated) {
            return true;
        }
        if ($hasConcat && ($hasString || $hasVar)) {
            return true;
        }
        // Em createCommand($sql), passar variavel simples sem string literal pode vir de SQL montado antes;
        // aqui marcamos apenas se houver concatenacao ou interpolacao direta nos argumentos (conforme o card).
        if ($isCreateCommand && $hasVar && $hasString && $hasConcat) {
            return true;
        }

        return false;
    }

    /**
     * @param list<array{0:int,1:string,2:int}|string> $tokens
     */
    private function containsStringToken(array $tokens): bool
    {
        foreach ($tokens as $tok) {
            if (is_array($tok) && in_array($tok[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param list<array{0:int,1:string,2:int}|string> $tokens
     * @return list<array{0:int,1:string,2:int}|string>
     */
    private function sliceUntilSemicolon(array $tokens, int $from): array
    {
        $out = [];
        $paren = 0;
        $bracket = 0;
        $n = count($tokens);
        for ($i = $from; $i < $n; $i++) {
            $t = $tokens[$i];
            if ($t === '(') {
                $paren++;
            } elseif ($t === ')') {
                $paren--;
            } elseif ($t === '[') {
                $bracket++;
            } elseif ($t === ']') {
                $bracket--;
            } elseif ($t === ';' && $paren === 0 && $bracket === 0) {
                break;
            }
            $out[] = $t;
        }
        return $out;
    }

    /**
     * @param list<array{0:int,1:string,2:int}|string> $tokens
     */
    private function findMethodBodyStart(array $tokens, int $from, int $limit): ?int
    {
        $paren = 0;
        for ($i = $from; $i <= $limit; $i++) {
            $t = $tokens[$i];
            if ($t === '(') {
                $paren++;
            } elseif ($t === ')') {
                $paren--;
            } elseif ($paren === 0) {
                if ($t === '{') {
                    return $i;
                }
                if ($t === ';') {
                    return null;
                }
            }
        }
        return null;
    }

    /**
     * @param list<array{0:int,1:string,2:int}|string> $tokens
     */
    private function findNextChar(array $tokens, int $from, string $char): ?int
    {
        $n = count($tokens);
        for ($i = $from; $i < $n; $i++) {
            if ($tokens[$i] === $char) {
                return $i;
            }
        }
        return null;
    }

    /**
     * @param list<array{0:int,1:string,2:int}|string> $tokens
     */
    private function findMatchingBrace(array $tokens, int $openIdx): ?int
    {
        $depth = 0;
        $n = count($tokens);
        for ($i = $openIdx; $i < $n; $i++) {
            $t = $tokens[$i];
            if ($t === '{' || (is_array($t) && ($t[0] === T_CURLY_OPEN || $t[0] === T_DOLLAR_OPEN_CURLY_BRACES))) {
                $depth++;
            } elseif ($t === '}') {
                $depth--;
                if ($depth === 0) {
                    return $i;
                }
            }
        }
        return null;
    }

    /**
     * @param list<array{0:int,1:string,2:int}|string> $tokens
     */
    private function findMatchingParen(array $tokens, int $openIdx): ?int
    {
        $depth = 0;
        $n = count($tokens);
        for ($i = $openIdx; $i < $n; $i++) {
            $t = $tokens[$i];
            if ($t === '(') {
                $depth++;
            } elseif ($t === ')') {
                $depth--;
                if ($depth === 0) {
                    return $i;
                }
            }
        }
        return null;
    }

    /**
     * @param list<array{0:int,1:string,2:int}|string> $tokens
     */
    private function nextSignificant(array $tokens, int $from): ?int
    {
        $n = count($tokens);
        for ($i = $from; $i < $n; $i++) {
            $t = $tokens[$i];
            if (is_array($t) && in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            return $i;
        }
        return null;
    }

    /**
     * @param list<array{0:int,1:string,2:int}|string> $tokens
     */
    private function prevSignificant(array $tokens, int $from): ?int
    {
        for ($i = $from; $i >= 0; $i--) {
            $t = $tokens[$i];
            if (is_array($t) && in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            return $i;
        }
        return null;
    }

    /**
     * @param list<array{0:int,1:string,2:int}|string> $slice
     */
    private function lastLineInSlice(array $slice, int $fallback): int
    {
        $line = $fallback;
        foreach ($slice as $tok) {
            if (is_array($tok)) {
                $line = $tok[2] + substr_count($tok[1], "\n");
            }
        }
        return $line;
    }
}
