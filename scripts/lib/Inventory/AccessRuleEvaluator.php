<?php

declare(strict_types=1);

namespace Tag\Scripts\Inventory;

/**
 * Avaliador heuristico de regras de acesso Yii 1.1 (CAccessControlFilter).
 *
 * Heuristicas documentadas:
 * - none: controller nao declara filters() com 'accessControl' (mesmo que tenha accessRules()).
 * - public: alguma regra 'allow' com users => ['*'] (ou sem restricao de users/roles/expression) cobre a action.
 * - authenticated: primeira regra aplicavel e 'allow' com users => ['@'] sem roles nem expression.
 * - restricted: primeira regra aplicavel e 'allow' com roles ou expression (ou usuarios nominais), ou 'deny' para '*'.
 * - unknown: regras nao puderam ser interpretadas estaticamente (ex.: actions/users montados por variavel ou chamada)
 *   ou nenhuma regra cobriu a action.
 * - publicRoute: verdadeiro apenas quando access e 'none' ou 'public'.
 */
final class AccessRuleEvaluator
{
    /**
     * @param list<array{0:int,1:string,2:int}|string> $methodTokens Tokens do corpo de accessRules()
     * @return array{parseable: bool, rules: list<array{
     *     directive: string,
     *     actions: ?list<string>,
     *     actionsDynamic: bool,
     *     users: ?list<string>,
     *     usersDynamic: bool,
     *     hasRoles: bool,
     *     hasExpression: bool
     * }>}
     */
    public static function parseAccessRules(array $methodTokens): array
    {
        $n = count($methodTokens);
        for ($i = 0; $i < $n; $i++) {
            $tok = $methodTokens[$i];
            if (!is_array($tok) || $tok[0] !== T_RETURN) {
                continue;
            }

            $j = self::nextSignificant($methodTokens, $i + 1);
            if ($j === null) {
                return ['parseable' => false, 'rules' => []];
            }

            $arr = self::extractArraySlice($methodTokens, $j);
            if ($arr === null) {
                return ['parseable' => false, 'rules' => []];
            }

            $elements = self::splitTopLevelItems($arr['inner']);
            $rules = [];
            foreach ($elements as $elTokens) {
                $elStart = self::nextSignificant($elTokens, 0);
                if ($elStart === null) {
                    continue;
                }
                $ruleArr = self::extractArraySlice($elTokens, $elStart);
                if ($ruleArr === null) {
                    return ['parseable' => false, 'rules' => []];
                }
                $parsed = self::parseSingleRule($ruleArr['inner']);
                if ($parsed === null) {
                    return ['parseable' => false, 'rules' => []];
                }
                $rules[] = $parsed;
            }

            return ['parseable' => true, 'rules' => $rules];
        }

        return ['parseable' => false, 'rules' => []];
    }

    /**
     * Classifica o acesso de uma action especifica.
     *
     * @param array{parseable: bool, rules: list<array{
     *     directive: string,
     *     actions: ?list<string>,
     *     actionsDynamic: bool,
     *     users: ?list<string>,
     *     usersDynamic: bool,
     *     hasRoles: bool,
     *     hasExpression: bool
     * }>} $parsedRules
     * @return array{access: string, publicRoute: bool}
     */
    public static function classifyAction(
        bool $hasAccessControl,
        bool $hasAccessRules,
        array $parsedRules,
        string $actionId
    ): array {
        if (!$hasAccessControl) {
            return ['access' => 'none', 'publicRoute' => true];
        }

        if (!$hasAccessRules) {
            // Sem accessRules(), CAccessControlFilter nao restringe; marcamos como unknown por seguranca heuristica.
            return ['access' => 'unknown', 'publicRoute' => false];
        }

        if (!$parsedRules['parseable']) {
            return ['access' => 'unknown', 'publicRoute' => false];
        }

        $needle = strtolower($actionId);

        foreach ($parsedRules['rules'] as $rule) {
            if ($rule['actionsDynamic']) {
                return ['access' => 'unknown', 'publicRoute' => false];
            }

            $matchesAction = $rule['actions'] === null || in_array($needle, $rule['actions'], true);
            if (!$matchesAction) {
                continue;
            }

            if ($rule['directive'] === 'deny') {
                if ($rule['usersDynamic']) {
                    return ['access' => 'unknown', 'publicRoute' => false];
                }
                if ($rule['users'] === null || in_array('*', $rule['users'], true)) {
                    return ['access' => 'restricted', 'publicRoute' => false];
                }
                continue;
            }

            if ($rule['directive'] === 'allow') {
                if ($rule['hasRoles'] || $rule['hasExpression']) {
                    return ['access' => 'restricted', 'publicRoute' => false];
                }
                if ($rule['usersDynamic']) {
                    return ['access' => 'unknown', 'publicRoute' => false];
                }
                if ($rule['users'] === null || in_array('*', $rule['users'], true)) {
                    return ['access' => 'public', 'publicRoute' => true];
                }
                if (in_array('@', $rule['users'], true)) {
                    return ['access' => 'authenticated', 'publicRoute' => false];
                }
                return ['access' => 'restricted', 'publicRoute' => false];
            }
        }

        return ['access' => 'unknown', 'publicRoute' => false];
    }

    /**
     * @param list<array{0:int,1:string,2:int}|string> $ruleInnerTokens
     * @return ?array{
     *     directive: string,
     *     actions: ?list<string>,
     *     actionsDynamic: bool,
     *     users: ?list<string>,
     *     usersDynamic: bool,
     *     hasRoles: bool,
     *     hasExpression: bool
     * }
     */
    private static function parseSingleRule(array $ruleInnerTokens): ?array
    {
        $items = self::splitTopLevelItems($ruleInnerTokens);
        if (count($items) === 0) {
            return null;
        }

        $directive = null;
        $actions = null;
        $actionsDynamic = false;
        $users = null;
        $usersDynamic = false;
        $hasRoles = false;
        $hasExpression = false;

        foreach ($items as $itemTokens) {
            $arrowIdx = self::findTopLevelDoubleArrow($itemTokens);
            if ($arrowIdx === null) {
                $first = self::nextSignificant($itemTokens, 0);
                if ($first !== null && $directive === null) {
                    $str = self::extractStringLiteral($itemTokens[$first]);
                    if ($str !== null) {
                        $directive = strtolower($str);
                    }
                }
                continue;
            }

            $keySlice = array_slice($itemTokens, 0, $arrowIdx);
            $valSlice = array_slice($itemTokens, $arrowIdx + 1);
            $kIdx = self::nextSignificant($keySlice, 0);
            if ($kIdx === null) {
                continue;
            }
            $key = self::extractStringLiteral($keySlice[$kIdx]);
            if ($key === null) {
                continue;
            }

            $keyLower = strtolower($key);
            if ($keyLower === 'actions') {
                $parsedList = self::parseStringList($valSlice);
                if ($parsedList === null) {
                    $actionsDynamic = true;
                } else {
                    $actions = array_map('strtolower', $parsedList);
                }
            } elseif ($keyLower === 'users') {
                $parsedList = self::parseStringList($valSlice);
                if ($parsedList === null) {
                    $usersDynamic = true;
                } else {
                    $users = $parsedList;
                }
            } elseif ($keyLower === 'roles') {
                $hasRoles = true;
            } elseif ($keyLower === 'expression') {
                $hasExpression = true;
            }
        }

        if ($directive !== 'allow' && $directive !== 'deny') {
            return null;
        }

        return [
            'directive' => $directive,
            'actions' => $actions,
            'actionsDynamic' => $actionsDynamic,
            'users' => $users,
            'usersDynamic' => $usersDynamic,
            'hasRoles' => $hasRoles,
            'hasExpression' => $hasExpression,
        ];
    }

    /**
     * @param list<array{0:int,1:string,2:int}|string> $tokens
     * @return ?list<string>
     */
    private static function parseStringList(array $tokens): ?array
    {
        $start = self::nextSignificant($tokens, 0);
        if ($start === null) {
            return null;
        }
        $arr = self::extractArraySlice($tokens, $start);
        if ($arr === null) {
            return null;
        }
        $items = self::splitTopLevelItems($arr['inner']);
        $result = [];
        foreach ($items as $item) {
            $idx = self::nextSignificant($item, 0);
            if ($idx === null) {
                continue;
            }
            $str = self::extractStringLiteral($item[$idx]);
            if ($str === null) {
                return null;
            }
            $after = self::nextSignificant($item, $idx + 1);
            if ($after !== null) {
                return null;
            }
            $result[] = $str;
        }

        return $result;
    }

    /**
     * @param list<array{0:int,1:string,2:int}|string> $tokens
     * @return ?array{inner: list<array{0:int,1:string,2:int}|string>, end: int}
     */
    private static function extractArraySlice(array $tokens, int $start): ?array
    {
        $tok = $tokens[$start] ?? null;
        if ($tok === null) {
            return null;
        }

        $open = null;
        $close = null;
        $openIdx = null;

        if ($tok === '[') {
            $open = '[';
            $close = ']';
            $openIdx = $start;
        } elseif (is_array($tok) && $tok[0] === T_ARRAY) {
            $next = self::nextSignificant($tokens, $start + 1);
            if ($next === null || $tokens[$next] !== '(') {
                return null;
            }
            $open = '(';
            $close = ')';
            $openIdx = $next;
        } else {
            return null;
        }

        $depth = 0;
        $n = count($tokens);
        for ($i = $openIdx; $i < $n; $i++) {
            $t = $tokens[$i];
            if ($t === $open) {
                $depth++;
            } elseif ($t === $close) {
                $depth--;
                if ($depth === 0) {
                    return [
                        'inner' => array_slice($tokens, $openIdx + 1, $i - $openIdx - 1),
                        'end' => $i,
                    ];
                }
            }
        }

        return null;
    }

    /**
     * @param list<array{0:int,1:string,2:int}|string> $tokens
     * @return list<list<array{0:int,1:string,2:int}|string>>
     */
    private static function splitTopLevelItems(array $tokens): array
    {
        $items = [];
        $current = [];
        $paren = 0;
        $bracket = 0;
        $brace = 0;

        foreach ($tokens as $tok) {
            if ($tok === '(') {
                $paren++;
            } elseif ($tok === ')') {
                $paren--;
            } elseif ($tok === '[') {
                $bracket++;
            } elseif ($tok === ']') {
                $bracket--;
            } elseif ($tok === '{' || (is_array($tok) && ($tok[0] === T_CURLY_OPEN || $tok[0] === T_DOLLAR_OPEN_CURLY_BRACES))) {
                $brace++;
            } elseif ($tok === '}') {
                $brace--;
            }

            if ($tok === ',' && $paren === 0 && $bracket === 0 && $brace === 0) {
                if (self::nextSignificant($current, 0) !== null) {
                    $items[] = $current;
                }
                $current = [];
                continue;
            }

            $current[] = $tok;
        }

        if (self::nextSignificant($current, 0) !== null) {
            $items[] = $current;
        }

        return $items;
    }

    /**
     * @param list<array{0:int,1:string,2:int}|string> $tokens
     */
    private static function findTopLevelDoubleArrow(array $tokens): ?int
    {
        $paren = 0;
        $bracket = 0;
        $brace = 0;

        foreach ($tokens as $i => $tok) {
            if ($tok === '(') {
                $paren++;
            } elseif ($tok === ')') {
                $paren--;
            } elseif ($tok === '[') {
                $bracket++;
            } elseif ($tok === ']') {
                $bracket--;
            } elseif ($tok === '{') {
                $brace++;
            } elseif ($tok === '}') {
                $brace--;
            } elseif ($paren === 0 && $bracket === 0 && $brace === 0 && is_array($tok) && $tok[0] === T_DOUBLE_ARROW) {
                return $i;
            }
        }

        return null;
    }

    /**
     * @param list<array{0:int,1:string,2:int}|string> $tokens
     */
    private static function nextSignificant(array $tokens, int $from): ?int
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
     * @param array{0:int,1:string,2:int}|string $tok
     */
    private static function extractStringLiteral(array|string $tok): ?string
    {
        if (!is_array($tok) || $tok[0] !== T_CONSTANT_ENCAPSED_STRING) {
            return null;
        }
        $raw = $tok[1];
        if (strlen($raw) < 2) {
            return null;
        }
        return substr($raw, 1, -1);
    }
}
