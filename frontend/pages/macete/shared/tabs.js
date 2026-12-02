import $ from 'jquery';

/**
 * Abas do formulário do plano (Identificação, Metodologia e Complementar): os links `.js-macete-tab-link`, os painéis
 * `.js-macete-tab-panel` e os botões Voltar (`.js-macete-prev`), Próximo (`.js-macete-next`) e Salvar
 * (`.js-macete-save`). Voltar some na primeira aba, Próximo some na última e Salvar só aparece na última.
 *
 * Tudo é buscado e escutado a partir de `root`; nada é global.
 *
 * @param {HTMLElement} root elemento da página (`[data-page]`)
 * @returns {void}
 */
export function initTabs(root) {
    const $root = $(root);
    const tabOrder = $root
        .find('.js-macete-tab-link')
        .map((_, link) => link.getAttribute('href') ?? '')
        .get();

    /**
     * @returns {string | undefined} o `href` da aba ativa
     */
    function currentTab() {
        return $root.find('.t-tabs__item.active .js-macete-tab-link').attr('href');
    }

    /**
     * @param {string} target `href` da aba (`#id` do painel)
     * @returns {void}
     */
    function activateTab(target) {
        const items = $root.find('.js-macete-tab-link').closest('.t-tabs__item');
        items.removeClass('active');
        $root
            .find('.js-macete-tab-link')
            .filter((_, link) => link.getAttribute('href') === target)
            .closest('.t-tabs__item')
            .addClass('active');

        $root.find('.js-macete-tab-panel').addClass('hide');
        document.getElementById(target.replace(/^#/, ''))?.classList.remove('hide');

        const index = tabOrder.indexOf(target);
        const isFirstTab = index === 0;
        const isLastTab = index === tabOrder.length - 1;
        $root.find('.js-macete-prev').toggleClass('hide', isFirstTab);
        $root.find('.js-macete-next').toggleClass('hide', isLastTab);
        $root.find('.js-macete-save').toggleClass('hide', !isLastTab);
    }

    $root.on('click', '.js-macete-tab-link', (event) => {
        event.preventDefault();
        activateTab(event.currentTarget.getAttribute('href') ?? '');
    });

    $root.on('click', '.js-macete-next', (event) => {
        event.preventDefault();
        const index = tabOrder.indexOf(currentTab() ?? '');
        if (index > -1 && index < tabOrder.length - 1) {
            activateTab(tabOrder[index + 1]);
        }
    });

    $root.on('click', '.js-macete-prev', (event) => {
        event.preventDefault();
        const index = tabOrder.indexOf(currentTab() ?? '');
        if (index > 0) {
            activateTab(tabOrder[index - 1]);
        }
    });

    if (tabOrder.length > 0) {
        activateTab(tabOrder[0]);
    }
}
