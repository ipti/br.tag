import $ from 'jquery';

/**
 * @typedef {object} FormTabsOptions
 * @property {readonly string[]} tabs IDs dos itens `<li>` das abas (ex.: `['tab-student-imc', 'tab-student-diseases']`).
 *   O painel correspondente é inferido removendo o prefixo `tab-` (ex.: `student-imc`).
 * @property {boolean} [isUpdate] Quando `true`, o botão `.last` permanece visível em todas as abas (padrão: `globalThis.location.search.includes('update')`).
 * @property {() => void} [onScrollTop] Hook opcional para o scroll ao topo após trocar de aba.
 */

/**
 * @typedef {object} FormTabsController
 * @property {(index: number) => void} changeTab
 * @property {() => number} getCurrentIndex
 */

/**
 * Inicializa a navegação por abas (clique na aba, `.next` e `.prev`) dentro de `root`,
 * sem variáveis ou funções globais. Reaproveitado pelo formulário de IMC e pelo formulário de aluno.
 *
 * @param {HTMLElement} root
 * @param {FormTabsOptions} options
 * @returns {FormTabsController}
 */
export function initFormTabs(root, options) {
    const $root = $(root);
    const tabs = [...options.tabs];
    const isUpdate = options.isUpdate ?? globalThis.location.search.includes('update');
    const scrollTop =
        options.onScrollTop ??
        (() => {
            $('html, body').animate({ scrollTop: 0 }, 'fast');
        });

    /**
     * @returns {number}
     */
    function getCurrentIndex() {
        const activeId = $root.find('.js-tab-control li.active').attr('id') ?? '';
        return tabs.indexOf(activeId);
    }

    /**
     * @param {number} index
     * @returns {void}
     */
    function changeTab(index) {
        if (index < 0 || index >= tabs.length) {
            return;
        }

        const activeTab = $root.find('.js-tab-control li.active');
        const activePane = $root.find('.tab-pane.active');
        const lastIndex = tabs.length - 1;

        if (index === 0) {
            $root.find('.prev').hide();
            $root.find('.next').show();
            if (isUpdate) {
                $root.find('.last').show();
            } else {
                $root.find('.last').hide();
            }
        } else if (index === lastIndex) {
            $root.find('.prev').show();
            $root.find('.next').hide();
            $root.find('.last').show();
        } else {
            $root.find('.prev').show();
            $root.find('.next').show();
            if (isUpdate) {
                $root.find('.last').show();
            } else {
                $root.find('.last').hide();
            }
        }

        const newTab = tabs[index];
        const newPane = newTab.substring(4);

        activeTab.removeClass('active');
        activePane.removeClass('active');

        $root.find(`#${newTab}`).addClass('active');
        $root.find(`#${newPane}`).addClass('active');

        scrollTop();
    }

    $root.on('click', '.js-tab-control li a', (event) => {
        event.preventDefault();
        const clickedId = $(event.currentTarget).parent().attr('id') ?? '';
        const targetIndex = tabs.indexOf(clickedId);
        changeTab(targetIndex);
    });

    $root.on('click', '.next', () => {
        changeTab(getCurrentIndex() + 1);
    });

    $root.on('click', '.prev', () => {
        changeTab(getCurrentIndex() - 1);
    });

    return { changeTab, getCurrentIndex };
}
