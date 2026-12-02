<?php

// Import CGridView from Yii Zii library
Yii::import('zii.widgets.grid.CGridView');

/**
 * DataTableGridView
 *
 * Wrapper component for CGridView that automatically integrates DataTables.
 *
 * The behaviour of each table (action column, search placeholder, server-side paging...) travels in the
 * `data-tag-table` attribute (a JSON object), emitted on the `div.grid-view` that wraps the table. The JavaScript
 * that initializes the `js-tag-table` tables reads that attribute instead of looking at the page URL (see the
 * contract at the top of `frontend/components/datatable.js`). Without the attribute the default applies: last
 * column holds the actions, responsive table.
 *
 * The attribute is built from the controller route (the rules that used to live in `js/datatables/init.js` as
 * `window.location.search` checks) and overridden by `$tableOptions`.
 *
 * Usage:
 * ```php
 * $this->widget('application.components.widgets.DataTableGridView', [
 *     'dataProvider' => $dataProvider,
 *     'filter' => $model,  // Optional: enables CGridView filters
 *     'columns' => [...],
 *     'tableOptions' => ['actionColumns' => [3]], // Optional: overrides the route defaults
 * ]);
 * ```
 */
class DataTableGridView extends CGridView
{
    /**
     * Attribute that carries the table contract.
     */
    public const TABLE_ATTRIBUTE = 'data-tag-table';

    /**
     * Action column by route: the first rule with a fragment found in the route wins. Same order and fragments the
     * `init.js` used to test against the URL; routes that match nothing keep the default (last column).
     *
     * @var list<array{0: list<string>, 1: list<int>}>
     */
    private const ACTION_COLUMN_RULES = [
        [['school', 'activeDisableUser'], [2]],
        [['instructor', 'gradestructure', 'courseplan', 'manageUsers'], [3]],
        [['classroom', 'student', 'curricularmatrix', 'professional'], [4]],
    ];

    /**
     * Search field placeholder by route: the first fragment found in the route wins (same order as the `init.js`).
     *
     * @var array<string, string>
     */
    private const SEARCH_PLACEHOLDERS = [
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
     * @var bool Whether to enable DataTables (default: true)
     */
    public $enableDataTable = true;

    /**
     * @var array Additional HTML options for the table
     */
    public $htmlOptions = [];

    /**
     * @var array<string, mixed> Table contract (`data-tag-table`) overrides, merged over the route defaults.
     *                           Keys: actionColumns, nonOrderableColumns, searchPlaceholder, serverSide, ajax,
     *                           ordering, filterRow, assets.
     */
    public $tableOptions = [];

    /**
     * Initialize the widget
     */
    public function init()
    {
        // Set default CSS classes for DataTables
        if ($this->enableDataTable) {
            // js-tag-table class marks the tables the DataTables initializer picks up
            $defaultClasses = 'js-tag-table tag-table-primary table table-condensed table-striped table-hover table-primary table-vertical-center checkboxs';

            if (!isset($this->htmlOptions['width'])) {
                $this->htmlOptions['width'] = '100%';
            }

            if (!isset($this->itemsCssClass)) {
                $this->itemsCssClass = $defaultClasses;
            } else {
                // Replace default 'items' class with our classes
                if ($this->itemsCssClass === 'items') {
                    $this->itemsCssClass = $defaultClasses;
                } elseif (strpos($this->itemsCssClass, 'js-tag-table') === false) {
                    // Append our classes if js-tag-table is not present
                    $this->itemsCssClass = trim($this->itemsCssClass . ' ' . $defaultClasses);
                }
            }

            // The table contract goes on the wrapper (CGridView only lets the table carry a class)
            if (!isset($this->htmlOptions[self::TABLE_ATTRIBUTE])) {
                // (object): sem opções o JSON sai `{}` (um objeto), e não `[]`, que o componente recusa
                $this->htmlOptions[self::TABLE_ATTRIBUTE] = CJSON::encode((object) $this->buildTableSpec());
            }

            // Set afterAjaxUpdate to re-initialize DataTables after AJAX updates
            if (!isset($this->afterAjaxUpdate)) {
                $this->afterAjaxUpdate = 'js:function(id, data){ if(typeof initDatatable === "function") initDatatable(); }';
            }
        }

        if (!isset($this->enableSorting)) {
            $this->enableSorting = true;
        }

        parent::init();
    }

    /**
     * Static helper method to render the widget cleanly.
     * Usage: DataTableGridView::show($this, ['dataProvider' => $model->search(), ...]);
     *
     * @param CController $controller The controller instance (usually $this in views)
     * @param array $options The widget configuration options
     * @param bool $captureOutput Whether to return the output instead of echoing it
     * @return mixed string|void
     */
    public static function show($controller, $options = [], $captureOutput = false)
    {
        return $controller->widget('application.components.widgets.DataTableGridView', $options, $captureOutput);
    }

    /**
     * Run the widget
     * No need to register custom scripts - the DataTables initializer handles every `js-tag-table` table
     */
    public function run()
    {
        parent::run();
    }

    /**
     * Build the `data-tag-table` contract: route defaults, the theme images and `$tableOptions` on top.
     *
     * @return array<string, mixed>
     */
    protected function buildTableSpec(): array
    {
        $route = $this->currentRoute();
        $spec = [];

        $actionColumns = self::actionColumnsFor($route);
        if ($actionColumns !== null) {
            $spec['actionColumns'] = $actionColumns;
        }

        $placeholder = self::searchPlaceholderFor($route);
        if ($placeholder !== null) {
            $spec['searchPlaceholder'] = $placeholder;
        }

        // CGridView with filters in the inventory screens: order by the first header row
        if (strpos($route, 'inventory') !== false) {
            $spec['filterRow'] = true;
        }

        $assets = $this->themeAssets();
        $overrides = $this->tableOptions;
        if (isset($overrides['assets']) && is_array($overrides['assets'])) {
            $assets = array_replace($assets, $overrides['assets']);
            unset($overrides['assets']);
        }
        if ($assets !== []) {
            $spec['assets'] = $assets;
        }

        return array_replace($spec, $overrides);
    }

    /**
     * Action column(s) for the route, or null for the default (last column).
     *
     * @return list<int>|null
     */
    protected static function actionColumnsFor(string $route): ?array
    {
        foreach (self::ACTION_COLUMN_RULES as [$fragments, $columns]) {
            foreach ($fragments as $fragment) {
                if (strpos($route, $fragment) !== false) {
                    return $columns;
                }
            }
        }

        return null;
    }

    /**
     * Search placeholder for the route, or null to keep the DataTables text.
     */
    protected static function searchPlaceholderFor(string $route): ?string
    {
        foreach (self::SEARCH_PLACEHOLDERS as $fragment => $placeholder) {
            if (strpos($route, $fragment) !== false) {
                return $placeholder;
            }
        }

        return null;
    }

    /**
     * Route of the running controller action (`module/controller/action`), empty outside a web request.
     */
    protected function currentRoute(): string
    {
        $controller = Yii::app()->getController();

        return $controller instanceof CController ? (string) $controller->getRoute() : '';
    }

    /**
     * Search and loading icons from the theme images (absolute, not relative to the page URL).
     *
     * @return array<string, string>
     */
    protected function themeAssets(): array
    {
        $theme = Yii::app()->getTheme();
        if ($theme === null) {
            return [];
        }

        return [
            'searchIcon' => $theme->getBaseUrl() . '/img/search-icon.svg',
            'loadingIcon' => $theme->getBaseUrl() . '/img/loadingTag.gif',
        ];
    }
}
