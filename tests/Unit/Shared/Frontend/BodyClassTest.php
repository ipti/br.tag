<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Shared\Frontend;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tag\Shared\Frontend\BodyClass;

final class BodyClassTest extends TestCase
{
    /**
     * @return iterable<string, array{0: ?string, 1: string, 2: ?string, 3: string}>
     */
    public static function routes(): iterable
    {
        yield 'módulo, controller e ação' => [
            'macete', 'lessonsplan', 'create',
            'tag-m-macete tag-p-macete-lessonsplan-create',
        ];
        yield 'controller da raiz (sem módulo) vira app' => [
            null, 'site', 'index',
            'tag-m-app tag-p-app-site-index',
        ];
        yield 'módulo vazio também é app' => [
            '', 'censo', 'export',
            'tag-m-app tag-p-app-censo-export',
        ];
        yield 'caixa mista vira minúscula' => [
            'SchoolReport', 'Reports', 'ClassContentsReport',
            'tag-m-schoolreport tag-p-schoolreport-reports-classcontentsreport',
        ];
        yield 'ação nula omite a classe da página' => [
            'foods', 'foodmenu', null,
            'tag-m-foods',
        ];
        yield 'ação nula na raiz' => [
            null, 'site', null,
            'tag-m-app',
        ];
        yield 'barra, espaço, ponto e acento viram hífen' => [
            'tools', 'sub/ctrl one', 'a.b_c-d',
            'tag-m-tools tag-p-tools-sub-ctrl-one-a-b-c-d',
        ];
        yield 'cada letra acentuada vira um hífen só' => [
            'calendário', 'ação', 'índice',
            'tag-m-calend-rio tag-p-calend-rio-a--o--ndice',
        ];
        yield 'UTF-8 inválido é limpo, sem derrubar' => [
            "m\xFF", 'c', 'a',
            'tag-m-m- tag-p-m--c-a',
        ];
        yield 'o hífen e os dígitos ficam' => [
            'enrollmentonline', 'student-identification', 'step2',
            'tag-m-enrollmentonline tag-p-enrollmentonline-student-identification-step2',
        ];
        yield 'aspas e sinais não passam para o atributo class' => [
            'a"b', '<x>', "z'",
            'tag-m-a-b tag-p-a-b--x--z-',
        ];
    }

    #[DataProvider('routes')]
    public function testClassesDoBody(?string $module, string $controller, ?string $action, string $expected): void
    {
        self::assertSame($expected, BodyClass::forRoute($module, $controller, $action));
    }

    public function testNaoDeixaCaracterPerigosoParaOAtributo(): void
    {
        $classes = BodyClass::forRoute('m"><script>', 'c', 'a');

        self::assertSame(1, preg_match('/^[a-z0-9 -]+$/', $classes), $classes);
    }
}
