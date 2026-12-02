<?php

// Import CGridView from Yii Zii library
Yii::import('zii.widgets.grid.CGridView');

/**
 * DataTableGridView
 *
 * Wrapper component for CGridView that automatically integrates DataTables.
 *
 * The behaviour of each table (action column, search placeholder, server-side paging...) travels in the
 * `data-tag-table` attribute (a JSON object), emitted on the `div.grid-view` that wraps the table. The component that
 * initializes the `js-tag-table` tables (`frontend/components/datatable.js`) reads that attribute instead of looking
 * at the page URL; see the contract at the top of that file. Without the attribute the page default applies
 * (`TFrontend::tableDefaults()`, emitted by the layout), and without that the plain default: last column holds the
 * actions, responsive table.
 *
 * The attribute starts from the same route defaults the layout emits (`TFrontend::tableDefaults()`, computed by
 * `Tag\Shared\Frontend\DataTable\TableDefaults`) and is overridden by `$tableOptions`.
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
                // (object): without options the JSON is `{}` (an object), not `[]`, which the component refuses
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
     * Build the `data-tag-table` contract: the route defaults with the theme images, and `$tableOptions` on top.
     *
     * @return array<string, mixed>
     */
    protected function buildTableSpec(): array
    {
        $spec = TFrontend::tableDefaults();

        $overrides = $this->tableOptions;
        if (isset($overrides['assets']) && is_array($overrides['assets'])) {
            $currentAssets = isset($spec['assets']) && is_array($spec['assets']) ? $spec['assets'] : [];
            $spec['assets'] = array_replace($currentAssets, $overrides['assets']);
            unset($overrides['assets']);
        }

        return array_replace($spec, $overrides);
    }
}
