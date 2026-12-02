// TRANSIÇÃO (R4-FRONT-01): este arquivo continua carregado pelo layout `fullmenu.php` (arquivo com dono) até o card de
// contrato trocar a tag pelo componente `frontend/components/datatable.js`, que faz o mesmo pelo atributo
// `data-tag-table`. Enquanto isso:
//  - a tabela cujo contêiner (ou ela mesma) tem `data-tag-table` é configurada por ele (`readTagTableSpec` e
//    `buildSpecOptions`, o mesmo contrato do componente);
//  - as demais (as views que ainda não emitem o atributo) seguem o mapa por URL abaixo (`action.includes`), que sai com
//    este arquivo.
const action = window.location.search;
$(initDatatable);

function initDatatable() {

    /**
     * Contrato `data-tag-table` da tabela (na tabela ou no contêiner mais próximo), ou `null` se não houver ou for inválido
     * (aí vale o mapa por URL).
     *
     * @param {JQuery} $table
     * @returns {object|null}
     */
    function readTagTableSpec($table) {
        const raw = $table.closest('[data-tag-table]').attr('data-tag-table');
        if (!raw) {
            return null;
        }
        try {
            const spec = JSON.parse(raw);
            return spec !== null && typeof spec === 'object' && !Array.isArray(spec) ? spec : null;
        } catch (e) {
            return null;
        }
    }

    /**
     * Lista de índices de coluna válida (inteiros >= 0) ou `undefined`.
     *
     * @param {*} value
     * @returns {number[]|undefined}
     */
    function tagTableColumnList(value) {
        return Array.isArray(value) && value.every(function (item) { return Number.isInteger(item) && item >= 0; })
            ? value
            : undefined;
    }

    /**
     * Opções do DataTables a partir do contrato (as mesmas regras de `buildTableOptions` no componente).
     *
     * @param {JQuery} $table
     * @param {object} spec
     * @returns {object}
     */
    function buildSpecOptions($table, spec) {
        const numColumns = $table.find("th").length;
        const lastColumn = Math.max(numColumns - 1, 0);
        const isMobile = window.innerWidth <= 768;
        const columnsIndex = new Array(lastColumn).fill(1).map((_, i) => i + 1);

        let actionColumns = tagTableColumnList(spec.actionColumns) || [lastColumn];
        if (actionColumns.length > 0 && actionColumns[0] >= numColumns) {
            actionColumns = [lastColumn];
        }
        const nonOrderable = tagTableColumnList(spec.nonOrderableColumns) || actionColumns;

        const options = {
            columnDefs: [isMobile ? { "className": "none", "targets": columnsIndex } : { orderable: false, targets: nonOrderable }],
        };

        if (spec.ordering === false) {
            options.ordering = false;
        }

        if (spec.serverSide && spec.ajax && spec.ajax.url) {
            options.serverSide = true;
            options.searching = true;
            options.ajax = $.fn.dataTable.pipeline({
                url: spec.ajax.url,
                pages: spec.ajax.pages || 5,
                method: spec.ajax.method || "GET",
                data: function (d) {
                    d.page = parseInt(d.start / d.length) + 1;
                    d.perPage = d.length;
                    d.search = { value: $('input[type="search"]').val() };
                    return d;
                }
            });
        }

        if (spec.filterRow && $table.find('thead tr').length > 1) {
            options.orderCellsTop = true;
            options.searching = true;
            options.paging = true;
        }

        return options;
    }

    /**
     * URL de uma imagem da pasta `img/` do tema, deduzida de onde o layout carrega o `datatablesptbr.js` (absoluta, não
     * relativa à URL da página). Cai no caminho relativo antigo se o script não estiver na página.
     *
     * @param {string} fileName
     * @returns {string}
     */
    function themeImg(fileName) {
        const source = $('script[src*="/js/datatablesptbr.js"]').first().attr('src');
        return source
            ? source.replace(/\/js\/datatablesptbr\.js.*$/, '/img/' + fileName)
            : '../../../themes/default/img/' + fileName;
    }

    /**
     * Põe uma `<img>` como primeiro filho do elemento (DOM, sem montar HTML em texto).
     *
     * @param {Element} element
     * @param {Object<string, string>} attributes atributos da imagem
     * @returns {void}
     */
    function insertImageFirst(element, attributes) {
        const image = document.createElement('img');
        Object.keys(attributes).forEach(function (name) {
            image.setAttribute(name, attributes[name]);
        });
        element.insertBefore(image, element.firstChild);
    }

    /**
     * Atributos do indicador de carregamento da busca em modo servidor (o `pipeline` o mostra e esconde).
     *
     * @param {string} source URL da imagem
     * @returns {Object<string, string>}
     */
    function loadingImageAttributes(source) {
        return {
            'class': 'loading-datatable-search',
            'style': 'display:none; margin-top: 1.2%; height: 30px; width: 30px; padding: 4px',
            'height': '30px',
            'width': '30px',
            'src': source,
            'alt': 'TAG Loading'
        };
    }

    //
    // Pipelining function for DataTables. To be used to the `ajax` option of DataTables
    //
    $.fn.dataTable.pipeline = function (opts) {
        // Configuration options
        let conf = $.extend(
            {
                pages: 5, // number of pages to cache
                url: '', // script url
                data: null, // function or object with parameters to send to the server
                // matching how `ajax.data` works in DataTables
                method: 'GET', // Ajax HTTP method
            },
            opts
        );

        // Private variables for storing the cache
        let cacheLower = -1;
        let cacheUpper = null;
        let cacheLastRequest = null;
        let cacheLastJson = null;

        return function (request, drawCallback, settings) {
            let ajax = false;
            let requestStart = request.start;
            let drawStart = request.start;
            let requestLength = request.length;
            let requestEnd = requestStart + requestLength;

            if (settings.clearCache) {
                // API requested that the cache be cleared
                ajax = true;
                settings.clearCache = false;
            } else if (cacheLower < 0 || requestStart < cacheLower || requestEnd > cacheUpper) {
                // outside cached data - need to make a request
                ajax = true;
            } else if (
                JSON.stringify(request.order) !== JSON.stringify(cacheLastRequest.order) ||
                JSON.stringify(request.columns) !== JSON.stringify(cacheLastRequest.columns) ||
                JSON.stringify(request.search) !== JSON.stringify(cacheLastRequest.search)
            ) {
                // properties changed (ordering, columns, searching)
                ajax = true;
            }

            // Store the request for checking next time around
            cacheLastRequest = $.extend(true, {}, request);

            if (ajax) {
                // Need data from the server
                if (requestStart < cacheLower) {
                    requestStart = requestStart - requestLength * (conf.pages - 1);

                    if (requestStart < 0) {
                        requestStart = 0;
                    }
                }

                cacheLower = requestStart;
                cacheUpper = requestStart + requestLength * conf.pages;

                request.start = requestStart;
                request.length = requestLength * conf.pages;

                // Provide the same `data` options as DataTables.
                if (typeof conf.data === 'function') {
                    // As a function it is executed with the data object as an arg
                    // for manipulation. If an object is returned, it is used as the
                    // data object to submit
                    let d = conf.data(request);
                    if (d) {
                        $.extend(request, d);
                    }
                } else if ($.isPlainObject(conf.data)) {
                    // As an object, the data given extends the default
                    $.extend(request, conf.data);
                }

                return $.ajax({
                    type: conf.method,
                    url: conf.url,
                    data: request,
                    dataType: 'json',
                    cache: false,
                    beforeSend: function () {
                        $(".loading-datatable-search").show();
                    },
                    success: function (json) {
                        $(".loading-datatable-search").hide();
                        cacheLastJson = $.extend(true, {}, json);

                        if (cacheLower != drawStart) {
                            json.data.splice(0, drawStart - cacheLower);
                        }
                        if (requestLength >= -1) {
                            json.data.splice(requestLength, json.data.length);
                        }

                        drawCallback(json);
                    },
                });
            } else {
                json = $.extend(true, {}, cacheLastJson);
                json.draw = request.draw; // Update the echo for each response
                json.data.splice(0, requestStart - cacheLower);
                json.data.splice(requestLength, json.data.length);

                drawCallback(json);
            }
        };
    };

    // Register an API method that will empty the pipelined data, forcing an Ajax
    // fetch on the next draw (i.e. `table.clearPipeline().draw()`)
    $.fn.dataTable.Api.register('clearPipeline()', function () {
        return this.iterator('table', function (settings) {
            settings.clearCache = true;
        });
    });

    if ($(".js-tag-table").has(".empty").length > 0) {
        return;
    }

    if ($(".js-tag-table").length) {
        const initTables = function () {
            $(".js-tag-table").each(function () {
                const $table = $(this);
                if ($table.hasClass('dataTable') || $table.hasClass('initialized')) {
                    return;
                }

                // Contrato `data-tag-table` (R4-FRONT-01): manda no lugar da URL
                const tagSpec = readTagTableSpec($table);
                if (tagSpec) {
                    $table.DataTable($.extend(
                        { language: getLanguagePtbr(), responsive: true, select: { items: 'cell' } },
                        buildSpecOptions($table, tagSpec)
                    ));
                    $table.addClass('initialized');

                    const $wrapper = $table.closest('.dataTables_wrapper');
                    if (tagSpec.searchPlaceholder) {
                        // `data-tag-placeholder` protege o texto do contrato do mapa por URL, mais abaixo
                        $wrapper.find('.dataTables_filter input[type="search"]')
                            .attr('placeholder', tagSpec.searchPlaceholder)
                            .attr('data-tag-placeholder', '1');
                    }
                    if (tagSpec.serverSide) {
                        const loadingIcon = (tagSpec.assets && tagSpec.assets.loadingIcon) || themeImg('loadingTag.gif');
                        $wrapper.find('.dataTables_filter').css("display", "flex").each(function () {
                            insertImageFirst(this, loadingImageAttributes(loadingIcon));
                        });
                    }
                    return;
                }

                const isMobile = window.innerWidth <= 768;
                const numColumns = $table.find("th").length;
                const columnsIndex = new Array(numColumns - 1).fill(1).map((_, i) => i + 1);

                let indexActionButtons;
                if (action.includes("school") || action.includes("activeDisableUser")) {
                    indexActionButtons = [2];
                } else if (action.includes("instructor") || action.includes("gradestructure") || action.includes("courseplan") || action.includes("manageUsers")) {
                    indexActionButtons = [3];
                } else if (action.includes("classroom") || action.includes("student") || action.includes("curricularmatrix") || action.includes("professional")) {
                    indexActionButtons = [4];
                } else if (action.includes("inventory")) {
                    indexActionButtons = [numColumns - 1];
                } else {
                    indexActionButtons = [numColumns - 1]; // Default to last column
                }

                // Safety check: if indexActionButtons targets a non-existent column, default to last
                if (indexActionButtons && indexActionButtons.length > 0 && indexActionButtons[0] >= numColumns) {
                    indexActionButtons = [numColumns - 1];
                }

                if (action.includes("student") && !action.includes("studentimc") && !action.includes("enrollmentonline") && !action.includes("studentAllergies")) {
                    $table.DataTable({
                        language: getLanguagePtbr(),
                        serverSide: true,
                        responsive: true,
                        ajax: $.fn.dataTable.pipeline({
                            url: `?r=student/student/getstudentajax`,
                            pages: 5,
                            method: "POST",
                            data: function (d) {
                                d.page = parseInt(d.start / d.length) + 1;
                                d.perPage = d.length;
                                d.search = { value: $('input[type="search"]').val() };
                                return d;
                            }
                        }),
                        select: { items: 'cell' },
                        columnDefs: [isMobile ? { "className": "none", "targets": columnsIndex } : { orderable: false, targets: [6] }],
                        searching: true,
                    });
                } else if (action.includes("stock")) {
                    // Specific handling for stock items table should match its classes
                    if ($table.hasClass("stock-items-table") || $table.hasClass("transactions-table") || $table.hasClass("js-tag-table")) {
                        $table.dataTable({
                            language: getLanguagePtbr(),
                            responsive: true,
                            select: { items: 'cell' },
                            ordering: false,
                            columnDefs: [isMobile ? { "className": "none", "targets": columnsIndex } : { orderable: false, targets: indexActionButtons }],
                        });
                    }
                } else if (action.includes("inventory")) {
                    // Special handling for inventory tables with CGridView filters
                    const hasFilters = $table.find('thead tr').length > 1;

                    const datatableConfig = {
                        language: getLanguagePtbr(),
                        responsive: true,
                        select: { items: 'cell' },
                        columnDefs: [
                            isMobile ? { "className": "none", "targets": columnsIndex } : { orderable: false, targets: indexActionButtons }
                        ],
                    };

                    // If table has filters (CGridView), configure DataTables to skip filter row
                    if (hasFilters) {
                        datatableConfig.orderCellsTop = true; // Use top row for ordering
                        datatableConfig.searching = true; // Enable global search
                        datatableConfig.paging = true; // Enable pagination
                    }

                    $table.dataTable(datatableConfig);
                } else {
                    $table.dataTable({
                        language: getLanguagePtbr(),
                        responsive: true,
                        select: { items: 'cell' },
                        columnDefs: [isMobile ? { "className": "none", "targets": columnsIndex } : { orderable: false, targets: indexActionButtons }],
                    });
                }
                $table.addClass('initialized');
            });


            // Search placeholder configuration map
            const searchPlaceholders = {
                'school': '  Pesquisar escola',
                'activeDisableUser': '  Pesquisar usuário',
                'enrollmentonline': '  Pesquisar pre-matrícula',
                'classroom': '  Pesquisar turma',
                'instructor': '  Pesquisar professor',
                'manageUsers': '  Pesquisar usuário',
                'student': '  Pesquisar aluno',
                'curricularmatrix': '  Pesquisar matriz',
                'courseplan': '  Pesquisar plano de aula',
                'professional': '  Pesquisar profissional',
                'curricularcomponents': ' Pesquisar componente',
                'inventory': '  Pesquisar registros',
                'lunch/index': '  Pesquisar cardápios',
            };

            // Special handling for stock (multiple containers)
            // (as tabelas com `data-tag-table` já têm o placeholder do contrato: `data-tag-placeholder` as protege)
            if (action.includes("stock")) {
                $('.stock-container .dataTables_filter input[type="search"]').not('[data-tag-placeholder]').attr('placeholder', '  Pesquisar Itens');
                $('.transactions-container .dataTables_filter input[type="search"]').not('[data-tag-placeholder]').attr('placeholder', '  Pesquisar Movimentações');
            } else {
                // Find matching placeholder
                const matchedKey = Object.keys(searchPlaceholders).find(key => action.includes(key));
                if (matchedKey) {
                    $('.dataTables_filter input[type="search"]').not('[data-tag-placeholder]').attr('placeholder', searchPlaceholders[matchedKey]);
                }
            }

            //Remove o texto da label original do datatable
            $(".dataTables_filter label").contents().filter(function () {
                return this.nodeType === 3;
            }).remove();

            //adiciona o ícone de pesquisa e loading (URLs absolutas do tema, não relativas à URL da página)
            $('.dataTables_filter label').each(function () {
                insertImageFirst(this, { 'src': themeImg('search-icon.svg') });
            });

            $('#student-identification-table_filter').css("display", "flex").each(function () {
                insertImageFirst(this, loadingImageAttributes(themeImg('loadingTag.gif')));
            });

        };

        // O layout já carrega o themes/default/js/datatablesptbr.js (antes do DOM pronto): só o baixa de novo se faltar.
        if (typeof getLanguagePtbr === 'function') {
            initTables();
        } else {
            $.getScript('themes/default/js/datatablesptbr.js', initTables);
        }
    }
}
