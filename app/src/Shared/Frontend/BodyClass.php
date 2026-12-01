<?php

declare(strict_types=1);

namespace Tag\Shared\Frontend;

use function mb_scrub;
use function mb_strtolower;
use function preg_replace;

/**
 * Classes do `<body>` que dizem em que módulo e em que página o usuário está (R3-CSS-01).
 *
 * `tag-m-<módulo>` marca o módulo (os controllers da raiz, sem módulo, são o módulo `app`) e
 * `tag-p-<módulo>-<controller>-<ação>` marca a página. O CSS de cada módulo vive em `sass/scss/pages/_<módulo>.scss` e
 * se restringe por `.tag-m-<módulo>`, sem tocar em layout nem em `main.scss`.
 *
 * Puro: recebe o que o layout já tem (`module->id`, `id`, `action->id`), sem Yii nem globais, para testar sem aplicação.
 */
final class BodyClass
{
    private const string FALLBACK_MODULE = 'app';

    /**
     * @param string|null $module     id do módulo, ou null/vazio em controller da raiz
     * @param string      $controller id do controller
     * @param string|null $action     id da ação, ou null quando o erro acontece antes de a rota ser resolvida
     *
     * @return string classes separadas por espaço (sem escape: o layout aplica `CHtml::encode`)
     */
    public static function forRoute(?string $module, string $controller, ?string $action): string
    {
        $moduleSlug = self::slug($module ?? '');
        if ($moduleSlug === '') {
            $moduleSlug = self::FALLBACK_MODULE;
        }

        $classes = 'tag-m-' . $moduleSlug;

        if ($action === null) {
            return $classes;
        }

        return $classes . ' tag-p-' . $moduleSlug . '-' . self::slug($controller) . '-' . self::slug($action);
    }

    /**
     * Minúsculas; cada caractere que não for `a-z`, `0-9` ou `-` vira um `-` (uma letra acentuada, que tem mais de um byte,
     * vira um só). UTF-8 inválido é limpo antes (`mb_scrub`) para o `preg_replace` não devolver null.
     */
    private static function slug(string $value): string
    {
        return (string) preg_replace('/[^a-z0-9-]/u', '-', mb_strtolower(mb_scrub($value)));
    }
}
