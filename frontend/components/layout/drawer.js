import $ from 'jquery';

/**
 * Menu lateral (drawer) do `fullmenu`: o botão `.js-toggle-drawer` e a película `.menu-cover` alternam
 * `t-drawer--mobile-hidden` em `.js-drawer` e `sidebar-cover` em `.menu-cover`. Porte de `js/layout/functions.js`.
 *
 * Evento delegado em `document`: não depende de os elementos existirem no instante em que o módulo roda (módulos ES
 * executam deferidos). É um superconjunto do legado, que ligava o clique só aos elementos presentes no `ready`.
 *
 * @returns {() => void} função que remove o evento (usada pelos testes)
 */
export function initDrawer() {
    const onClick = () => {
        $('.js-drawer').toggleClass('t-drawer--mobile-hidden');
        $('.menu-cover').toggleClass('sidebar-cover');
    };
    $(document).on('click', '.js-toggle-drawer, .menu-cover', onClick);

    return () => {
        $(document).off('click', '.js-toggle-drawer, .menu-cover', onClick);
    };
}
