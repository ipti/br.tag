// Comportamentos de layout que o `themes/default/js/common.js` ligava ao carregar: modais, menu, tooltips, tabelas
// com seleção, tabela ordenável, select2 padrão e o botão do menu. Porte fiel; só mudam as chamadas depreciadas do
// jQuery (`.size()` → `.length`, `.bind`/`.hover`/`.click(fn)` → `.on`, `e.srcElement` → `e.target`) e o `$.ui.keyCode`.
//
// `installModalDefaults` e `installMenuToggle` rodam na carga do script (como o `common.js`); as demais, no `ready`.
import $ from 'jquery';
import { html } from '../core/html.js';
import { SELECT2_PRESETS, buildSelect2Options } from '../components/select2.js';

/**
 * Modais do Bootstrap 2 estáticos (não fecham no clique de fora nem no ESC) e fechados no início.
 *
 * @returns {void}
 */
export function installModalDefaults() {
    $('.modal').modal({ backdrop: 'static', show: false, keyboard: false });
}

/**
 * Botão do menu lateral (`#button-menu`): alterna a margem do `#content` e o estado `window.isOpen`. Começa aberto em
 * telas com mais de 425px.
 *
 * @returns {void}
 */
export function installMenuToggle() {
    window.isOpen = window.screen.width > 425;
    $(document).on('click', '#button-menu', () => {
        if (window.isOpen) {
            $('#content').css('margin', '0');
        } else {
            $('#content').css('margin', '0 0 0 191px');
        }
        window.isOpen = !window.isOpen;
    });
}

/**
 * Menu lateral e menu superior em vários níveis.
 *
 * @returns {void}
 */
function installMenus() {
    $('#menu .collapse')
        .on('show', function (e) {
            e.stopPropagation();
            $(this).parents('.hasSubmenu').first().addClass('active');
        })
        .on('hidden', function (e) {
            e.stopPropagation();
            $(this).parents('.hasSubmenu').first().removeClass('active');
        });

    $('.submenu')
        .on('mouseenter', function () {
            $(this).children('ul').removeClass('submenu-hide').addClass('submenu-show');
        })
        .on('mouseleave', function () {
            // O ponto em ".submenu-show" é um defeito do legado (o seletor não casa nenhuma classe, então a classe
            // `submenu-show` fica): mantido porque corrigir muda o menu. Vai para as pendências do Handoff.
            $(this).children('ul').removeClass('.submenu-show').addClass('submenu-hide');
        })
        .each(function () {
            $(this).find('a').first().append(' &raquo; ');
        });
}

/**
 * Tooltips, popovers e o botão de imprimir.
 *
 * @returns {void}
 */
function installWidgets() {
    $('[data-toggle="tooltip"]').tooltip();
    $('[data-toggle="popover"]').popover();
    $('[data-toggle="print"]').on('click', (e) => {
        e.preventDefault();
        window.print();
    });
}

/**
 * Tabelas `.checkboxs` (linhas selecionáveis com checkbox e o marcador do cabeçalho) e `.radioboxs`.
 *
 * @returns {void}
 */
function installSelectableTables() {
    $('.checkboxs tbody').on('click', 'tr.selectable', function (e) {
        const row = $(this);
        const checkbox = row.find(':checkbox');
        const nodeName = /** @type {Element} */ (e.target).nodeName;

        if (nodeName === 'INPUT') {
            if (checkbox.is(':checked')) {
                row.addClass('selected');
            } else {
                row.removeClass('selected');
            }
        } else if (nodeName !== 'TD' && nodeName !== 'TR' && nodeName !== 'DIV') {
            return;
        } else if (checkbox.is(':checked')) {
            checkbox.prop('checked', false).parent().removeClass('checked');
            row.removeClass('selected');
        } else {
            checkbox.prop('checked', true).parent().addClass('checked');
            row.addClass('selected');
        }

        if ($('.checkboxs tr.selectable :checked').length === $('.checkboxs tr.selectable :checkbox').length) {
            $('.checkboxs thead :checkbox').prop('checked', true).parent().addClass('checked');
        } else {
            $('.checkboxs thead :checkbox').prop('checked', false).parent().removeClass('checked');
        }

        if ($('.checkboxs tr.selectable :checked').length >= 1) {
            $('.checkboxs_actions').show();
        } else {
            $('.checkboxs_actions').hide();
        }
    });

    if (
        $('.checkboxs tbody :checked').length === $('.checkboxs tbody :checkbox').length &&
        $('.checkboxs tbody :checked').length
    ) {
        $('.checkboxs thead :checkbox').prop('checked', true).parent().addClass('checked');
    }

    if ($('.checkboxs tbody :checked').length) {
        $('.checkboxs_actions').show();
    }

    $('.radioboxs tbody tr.selectable').on('click', function (e) {
        const row = $(this);
        const radio = row.find(':radio');
        const nodeName = /** @type {Element} */ (e.target).nodeName;

        if (nodeName === 'INPUT') {
            if (radio.is(':checked')) {
                row.addClass('selected');
            } else {
                row.removeClass('selected');
            }
        } else if (nodeName !== 'TD' && nodeName !== 'TR') {
            return;
        } else if (radio.is(':checked')) {
            radio.removeAttr('checked');
            row.removeClass('selected');
        } else {
            radio.attr('checked', 'checked');
            $('.radioboxs tbody tr.selectable').removeClass('selected');
            row.addClass('selected');
        }
    });
}

/**
 * Tabelas `.js-table-sortable` (jQuery UI sortable, arrastando pela `.js-sortable-handle`).
 *
 * @returns {void}
 */
function installSortableTables() {
    if (!$('.js-table-sortable').length) {
        return;
    }

    $('.js-table-sortable').sortable({
        placeholder: 'ui-state-highlight',
        items: 'tbody tr',
        handle: '.js-sortable-handle',
        forcePlaceholderSize: true,
        helper(_event, ui) {
            ui.children().each(function () {
                $(this).width($(this).width() ?? 0);
            });
            return ui;
        },
        start(_event, ui) {
            window.mainYScroller?.disable?.();
            // O prettier reformata o conteúdo de html`...` como HTML e mudaria o markup; por isso o `prettier-ignore`.
            // prettier-ignore
            ui.placeholder.html(html`<td colspan="${$(this).find('tbody tr').first().find('td').length}">&nbsp;</td>`);
        },
        stop() {
            window.mainYScroller?.enable?.();
        },
    });
}

/**
 * Tudo o que o `common.js` ligava no `$(function () {...})` de cima: menus, tooltips, tabelas selecionáveis e ordenáveis.
 *
 * @returns {void}
 */
export function installLayoutBehaviors() {
    installMenus();
    installWidgets();
    installSelectableTables();
    installSortableTables();
}

/**
 * select2 padrão da página, com os seletores e as opções do `common.js` (`SELECT2_PRESETS`, a fonte única que os
 * componentes novos também usam). Mantém o comportamento do legado: o container `div#s2id_*` que o select2 cria fica de
 * fora, e um campo com classes de mais de um preset é recriado pelo último (o select2 3 destrói e recria).
 *
 * @returns {void}
 */
export function installSelect2Defaults() {
    for (const preset of /** @type {Array<keyof typeof SELECT2_PRESETS>} */ (Object.keys(SELECT2_PRESETS))) {
        $(SELECT2_PRESETS[preset].selector).not('div[id^="s2id_"]').select2(buildSelect2Options(preset));
    }
}

/**
 * Seletor de escola do topo: ao trocar, envia o formulário `.school`.
 *
 * @returns {void}
 */
export function installSchoolSelector() {
    $("[id2='school']").on('change', () => {
        $('.school').trigger('submit');
    });
}
