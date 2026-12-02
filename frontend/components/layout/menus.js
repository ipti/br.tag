import $ from 'jquery';

const DIARY_TRIGGER = '#menu-electronic-diary-trigger';
const INTEGRATIONS_TRIGGER = '.toggle-menu-js';

/**
 * Submenus do `fullmenu` que abrem e fecham pela classe `active`: o diário eletrônico
 * (`#menu-electronic-diary-trigger`, em `layouts/menus/_superuser_menu.php`) e as integrações (`.toggle-menu-js`, em
 * `TMenu.php`). Porte de `js/layout/functions.js`; o clique não cancela a ação padrão do link, como no legado.
 *
 * @returns {() => void} função que remove os eventos (usada pelos testes)
 */
export function initMenus() {
    const toggleDiary = () => {
        $('#menu-electronic-diary').toggleClass('active');
    };
    const toggleIntegrations = () => {
        $('#menu-integrations').toggleClass('active');
    };
    $(document).on('click', DIARY_TRIGGER, toggleDiary);
    $(document).on('click', INTEGRATIONS_TRIGGER, toggleIntegrations);

    return () => {
        $(document).off('click', DIARY_TRIGGER, toggleDiary);
        $(document).off('click', INTEGRATIONS_TRIGGER, toggleIntegrations);
    };
}
