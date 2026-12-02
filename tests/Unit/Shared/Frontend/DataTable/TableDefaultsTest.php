<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Shared\Frontend\DataTable;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tag\Shared\Frontend\DataTable\TableDefaults;

/**
 * As expectativas abaixo são o que o `js/datatables/init.js` decidia pela URL (as `action.includes`), medidas antes da
 * mudança: a mesma rota tem de dar a mesma coluna de ações e o mesmo texto de busca.
 */
final class TableDefaultsTest extends TestCase
{
    private const string STUDENT_AJAX = '/?r=student/student/getstudentajax';

    /**
     * @return iterable<string, array{0: string, 1: ?list<int>, 2: ?string}>
     */
    public static function legacyRoutes(): iterable
    {
        // [rota, coluna de ações (null = a última), placeholder (null = o do DataTables)]
        yield 'escola' => ['school/school/index', [2], '  Pesquisar escola'];
        yield 'usuários ativos' => ['systemadmin/default/activeDisableUser', [2], '  Pesquisar usuário'];
        yield 'professor' => ['instructor/default/index', [3], '  Pesquisar professor'];
        yield 'estrutura de notas (o trecho "gradestructure" não casa "grades/structure")' => [
            'grades/structure/index', null, null,
        ];
        yield 'trecho gradestructure' => ['gradestructure/default/index', [3], null];
        yield 'plano de curso' => ['courseplan/courseplan/index', [3], '  Pesquisar plano de aula'];
        yield 'gerenciar usuários' => ['systemadmin/default/manageUsers', [3], '  Pesquisar usuário'];
        yield 'turma' => ['classroom/default/index', [4], '  Pesquisar turma'];
        yield 'aluno' => ['student/student/index', [4], '  Pesquisar aluno'];
        yield 'matrícula de aluno' => ['student/enrollment/index', [4], '  Pesquisar aluno'];
        yield 'matriz curricular' => ['curricularmatrix/curricularmatrix/index', [4], '  Pesquisar matriz'];
        yield 'profissional' => ['professional/default/index', [4], '  Pesquisar profissional'];
        yield 'profissional (edição)' => ['professional/default/update', [4], '  Pesquisar profissional'];
        yield 'inventário: item' => ['inventory/item/index', null, '  Pesquisar registros'];
        yield 'inventário: histórico' => ['inventory/movement/history', null, '  Pesquisar registros'];
        yield 'inventário: fornecedor' => ['inventory/supplier/index', null, '  Pesquisar registros'];
        yield 'pré-matrícula' => ['enrollmentonline/default/index', null, '  Pesquisar pre-matrícula'];
        yield 'componente curricular' => ['curricularcomponents/default/index', null, ' Pesquisar componente'];
        yield 'cardápios' => ['lunch/lunch/index', null, '  Pesquisar cardápios'];
        yield 'cardápio (foods)' => ['foods/foodmenu/index', null, null];
        yield 'macete' => ['macete/lessonsplan/index', null, null];
        yield 'etapas' => ['stages/default/index', null, null];
        yield 'rota vazia (fora de uma requisição web)' => ['', null, null];
    }

    /**
     * @param list<int>|null $columns
     */
    #[DataProvider('legacyRoutes')]
    public function testSameActionColumnAndPlaceholderAsTheLegacyUrlMap(string $route, ?array $columns, ?string $placeholder): void
    {
        $spec = TableDefaults::forRoute($route, self::STUDENT_AJAX);

        self::assertSame($columns, $spec['actionColumns'] ?? null);
        self::assertSame($placeholder, $spec['searchPlaceholder'] ?? null);
    }

    public function testFirstMatchingRuleWinsWhenARouteMatchesMoreThanOne(): void
    {
        // "school" vem antes de "classroom" nas colunas de ação; o placeholder também começa por "school"
        $spec = TableDefaults::forRoute('school/classroom/index');

        self::assertSame([2], $spec['actionColumns']);
        self::assertSame('  Pesquisar escola', $spec['searchPlaceholder']);
    }

    public function testStudentListIsServerSideThroughTheGivenUrlWithPipelineOfFivePages(): void
    {
        $spec = TableDefaults::forRoute('student/student/index', self::STUDENT_AJAX);

        self::assertSame([4], $spec['actionColumns']);
        self::assertSame([6], $spec['nonOrderableColumns']);
        self::assertTrue($spec['serverSide']);
        self::assertSame(['url' => self::STUDENT_AJAX, 'method' => 'POST', 'pages' => 5], $spec['ajax']);
        self::assertArrayNotHasKey('filterRow', $spec);
        self::assertArrayNotHasKey('ordering', $spec);
    }

    public function testStudentListNeedsTheAjaxUrlToBeServerSide(): void
    {
        $spec = TableDefaults::forRoute('student/student/index');

        self::assertArrayNotHasKey('serverSide', $spec);
        self::assertArrayNotHasKey('ajax', $spec);
        self::assertSame([4], $spec['actionColumns']);
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function otherStudentRoutes(): iterable
    {
        // O legado trocava por server-side qualquer tabela numa URL com "student" (menos as exclusões abaixo)
        yield 'matrículas do aluno (linhas de matrícula, não de aluno)' => ['student/enrollment/index'];
        yield 'IMC (excluída no legado)' => ['student/studentimc/index'];
        yield 'alergias (excluída no legado)' => ['foods/foodmenu/studentAllergies'];
        yield 'pré-matrícula (excluída no legado)' => ['enrollmentonline/enrollmentonlinestudentidentification/index'];
        yield 'outra ação de aluno' => ['student/student/update'];
    }

    #[DataProvider('otherStudentRoutes')]
    public function testOnlyTheStudentListIsServerSide(string $route): void
    {
        $spec = TableDefaults::forRoute($route, self::STUDENT_AJAX);

        self::assertArrayNotHasKey('serverSide', $spec);
        self::assertArrayNotHasKey('ajax', $spec);
        self::assertArrayNotHasKey('nonOrderableColumns', $spec);
    }

    public function testStockTurnsOffOrderingAndGivesEachContainerItsOwnPlaceholder(): void
    {
        $spec = TableDefaults::forRoute('lunch/stock/index', self::STUDENT_AJAX);

        self::assertFalse($spec['ordering']);
        // Sem placeholder para a página: o texto é por contêiner (o `init.js` escolhia por `.stock-container` e
        // `.transactions-container`)
        self::assertArrayNotHasKey('searchPlaceholder', $spec);
        self::assertSame(
            [
                '.stock-container .js-tag-table' => ['searchPlaceholder' => '  Pesquisar Itens'],
                '.transactions-container .js-tag-table' => ['searchPlaceholder' => '  Pesquisar Movimentações'],
            ],
            $spec['tables'],
        );
        self::assertArrayNotHasKey('actionColumns', $spec);
        self::assertArrayNotHasKey('filterRow', $spec);
    }

    public function testInventoryTreatsTheFilterRowOfCGridView(): void
    {
        $spec = TableDefaults::forRoute('inventory/item/index', self::STUDENT_AJAX);

        self::assertTrue($spec['filterRow']);
        self::assertArrayNotHasKey('ordering', $spec);
        self::assertArrayNotHasKey('serverSide', $spec);
    }

    public function testNoRuleMeansAnEmptyContractAndTheDefaultBehaviour(): void
    {
        self::assertSame([], TableDefaults::forRoute('foods/foodmenu/index', self::STUDENT_AJAX));
        self::assertSame([], TableDefaults::forRoute(''));
    }

    public function testRouteMatchingIgnoresCaseBecauseYiiLowercasesTheActionId(): void
    {
        // O `getRoute()` do Yii devolve `activedisableuser`; o legado testava a URL como digitada (`activeDisableUser`)
        foreach (['systemadmin/default/activedisableuser', 'systemadmin/default/activeDisableUser'] as $route) {
            self::assertSame([2], TableDefaults::actionColumnsFor($route));
            self::assertSame('  Pesquisar usuário', TableDefaults::searchPlaceholderFor($route));
        }

        $users = TableDefaults::forRoute('systemadmin/default/manageusers');
        self::assertSame([3], $users['actionColumns']);
        self::assertSame('  Pesquisar usuário', $users['searchPlaceholder']);
    }

    public function testStudentListIsRecognisedInAnyCase(): void
    {
        $spec = TableDefaults::forRoute('Student/Student/Index', self::STUDENT_AJAX);

        self::assertTrue($spec['serverSide']);
    }
}
