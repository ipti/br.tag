// Entrada global do `fullmenu` (R3-FRONT-05): o menu lateral, os submenus, o botão de imprimir e o sino de
// notificações, que antes vinham de `js/layout/functions.js` e `js/notifications/notifications.js`. Sem globais.
//
// Os módulos ES executam deferidos, antes do `DOMContentLoaded`: tudo que mexe em elemento específico roda dentro de
// `$(fn)`, e os eventos que podem ser delegados são delegados em `document`.
import $ from 'jquery';
import { initDrawer } from '../components/layout/drawer.js';
import { initMenus } from '../components/layout/menus.js';
import { initPrint } from '../components/layout/print.js';
import { initNotificationBell } from '../components/notifications/bell.js';

$(() => {
    initDrawer();
    initMenus();
    initPrint();
    initNotificationBell();
});
