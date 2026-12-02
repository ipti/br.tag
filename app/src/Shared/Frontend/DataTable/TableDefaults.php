<?php

declare(strict_types=1);

namespace Tag\Shared\Frontend\DataTable;

use function str_contains;

/**
 * Padrões das tabelas `.js-tag-table` por rota (R4-FRONT-01): o que o antigo `init.js` dos DataTables decidia olhando
 * `window.location.search` (`action.includes(...)`) agora é decidido aqui, no servidor, e viaja no contrato
 * `data-tag-table` lido por `frontend/components/datatable.js`.
 *
 * O resultado vale para a PÁGINA (todas as tabelas dela sem contrato próprio) e é a base do atributo que o
 * `DataTableGridView` emite; uma tabela pode sobrepor qualquer chave com o seu próprio `data-tag-table`.
 *
 * Chaves devolvidas (todas opcionais; sem elas vale o padrão: última coluna de ações, responsiva):
 * `actionColumns`, `nonOrderableColumns`, `searchPlaceholder`, `serverSide` + `ajax`, `ordering`, `filterRow` e `tables`
 * (contratos por seletor CSS, para as tabelas da página que precisam de um contrato diferente sem editar a view).
 *
 * Puro: sem Yii nem globais, para testar sem aplicação.
 */
final class TableDefaults
{
    /**
     * Coluna de ações por rota: a primeira regra com um trecho presente na rota vence. Mesma ordem e mesmos trechos do
     * `init.js`; sem regra, vale a última coluna.
     *
     * @var list<array{fragments: list<string>, columns: list<int>}>
     */
    private const array ACTION_COLUMN_RULES = [
        ['fragments' => ['school', 'activeDisableUser'], 'columns' => [2]],
        ['fragments' => ['instructor', 'gradestructure', 'courseplan', 'manageUsers'], 'columns' => [3]],
        ['fragments' => ['classroom', 'student', 'curricularmatrix', 'professional'], 'columns' => [4]],
    ];

    /**
     * Texto do campo de busca por rota: o primeiro trecho presente na rota vence (mesma ordem do `init.js`).
     *
     * @var array<string, string>
     */
    private const array SEARCH_PLACEHOLDERS = [
        'school' => '  Pesquisar escola',
        'activeDisableUser' => '  Pesquisar usuário',
        'enrollmentonline' => '  Pesquisar pre-matrícula',
        'classroom' => '  Pesquisar turma',
        'instructor' => '  Pesquisar professor',
        'manageUsers' => '  Pesquisar usuário',
        'student' => '  Pesquisar aluno',
        'curricularmatrix' => '  Pesquisar matriz',
        'courseplan' => '  Pesquisar plano de aula',
        'professional' => '  Pesquisar profissional',
        'curricularcomponents' => ' Pesquisar componente',
        'inventory' => '  Pesquisar registros',
        'lunch/index' => '  Pesquisar cardápios',
    ];

    /**
     * A listagem de alunos, a única tela que usa o modo servidor (`getstudentajax`). O legado aplicava esse modo a
     * QUALQUER tabela numa URL com "student" (menos `studentimc`, `enrollmentonline` e `studentAllergies`); aqui é a rota
     * exata, para outra tela com "student" no nome (como `student/enrollment/index`, de linhas de matrícula) não ser
     * trocada pelo endpoint de alunos.
     */
    private const string STUDENT_LIST_ROUTE = 'student/student/index';

    /** Linhas da tabela de alunos que não ordenam no desktop: a coluna 6 (as ações). */
    private const array STUDENT_NON_ORDERABLE_COLUMNS = [6];

    /**
     * @param string $route          rota do controller (`módulo/controller/ação`); vazia fora de uma requisição web
     * @param string $studentAjaxUrl URL que devolve as páginas de alunos (a tela de alunos não existe sem ela)
     *
     * @return array<string, mixed> o contrato `data-tag-table` da página (sem as imagens do tema, que dependem do Yii)
     */
    public static function forRoute(string $route, string $studentAjaxUrl = ''): array
    {
        $spec = [];
        $route = strtolower($route);

        $columns = self::actionColumnsFor($route);
        if ($columns !== null) {
            $spec['actionColumns'] = $columns;
        }

        $isStudentList = $route === self::STUDENT_LIST_ROUTE && $studentAjaxUrl !== '';
        $isStock = str_contains($route, 'stock');

        // O estoque põe o placeholder por tabela (cada contêiner tem o seu); nas outras rotas vale o mapa
        $placeholder = $isStock ? null : self::searchPlaceholderFor($route);
        if ($placeholder !== null) {
            $spec['searchPlaceholder'] = $placeholder;
        }

        if ($isStudentList) {
            $spec['nonOrderableColumns'] = self::STUDENT_NON_ORDERABLE_COLUMNS;
            $spec['serverSide'] = true;
            $spec['ajax'] = ['url' => $studentAjaxUrl, 'method' => 'POST', 'pages' => 5];
        } elseif ($isStock) {
            $spec['ordering'] = false;
            // Cada contêiner do estoque tem a sua tabela e o seu texto de busca (o legado escolhia pelo contêiner)
            $spec['tables'] = [
                '.stock-container .js-tag-table' => ['searchPlaceholder' => '  Pesquisar Itens'],
                '.transactions-container .js-tag-table' => ['searchPlaceholder' => '  Pesquisar Movimentações'],
            ];
        } elseif (str_contains($route, 'inventory')) {
            // CGridView com filtros: ordena pela primeira linha do cabeçalho
            $spec['filterRow'] = true;
        }

        return $spec;
    }

    /**
     * @return list<int>|null a coluna de ações da rota, ou null para o padrão (a última)
     */
    public static function actionColumnsFor(string $route): ?array
    {
        foreach (self::ACTION_COLUMN_RULES as $rule) {
            foreach ($rule['fragments'] as $fragment) {
                if (self::contains($route, $fragment)) {
                    return $rule['columns'];
                }
            }
        }

        return null;
    }

    /**
     * @return string|null o texto do campo de busca da rota, ou null para manter o do DataTables
     */
    public static function searchPlaceholderFor(string $route): ?string
    {
        foreach (self::SEARCH_PLACEHOLDERS as $fragment => $placeholder) {
            if (self::contains($route, $fragment)) {
                return $placeholder;
            }
        }

        return null;
    }

    /**
     * A rota tem o trecho? Sem diferenciar maiúsculas: o `getRoute()` do Yii devolve a ação em minúsculas
     * (`activedisableuser`), e o `init.js` testava a URL como foi digitada (`activeDisableUser`).
     */
    private static function contains(string $route, string $fragment): bool
    {
        return str_contains(strtolower($route), strtolower($fragment));
    }
}
