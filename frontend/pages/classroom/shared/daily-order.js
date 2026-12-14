// Aba "Ordem diária" do formulário da turma (`#daily`): ordem alfabética (`#js-alphabetic-order`) e arrastar
// (`sortupdate` do `#js-t-sortable`). Vem de `js/classroom/form/_initialization.js` e `functions.js` (R4-CLASSROOM-20).
import $ from 'jquery';
import { post } from '../../../core/http.js';
import { url } from '../../../core/url.js';
import { DEFAULT_CHANGEENROLLMENTS, DEFAULT_UPDATEDAILYORDER } from '../../../routes/classroom.js';

/**
 * Uma matrícula na resposta de `updateDailyOrder` e `changeEnrollments`.
 *
 * @typedef {object} DailyOrderItem
 * @property {string | number} id
 * @property {string} name
 * @property {string | number} daily_order
 */

/**
 * Monta os `<li>` da lista na ordem recebida. O texto entra por `textContent` (nome de aluno nunca vira HTML).
 *
 * @param {DailyOrderItem[]} items
 * @returns {HTMLLIElement[]}
 */
function buildItems(items) {
    return items.map((item) => {
        const li = document.createElement('li');
        li.id = String(item.id);
        li.className = 'ui-state-default';

        const icon = document.createElement('span');
        icon.className = 't-icon-slip';

        const label = document.createElement('span');
        label.textContent = `${item.daily_order} ${item.name}`;

        li.replaceChildren(icon, label);
        return li;
    });
}

/**
 * Liga a aba "Ordem diária". Os dois gatilhos compartilham o mesmo ciclo: lê a ordem atual, destrói o `sortable`
 * (e põe `opacity` 0,5 na aba), pede ao servidor, reescreve a lista na ordem da resposta, devolve a opacidade e recria
 * o `sortable`. Se o pedido falhar, o `core/http` mostra o toast e a lista fica como estava (com o `sortable` de volta).
 *
 * @param {HTMLElement} root `#mainPage` (`data-page="classroom/form"`).
 * @returns {void}
 */
export function initDailyOrder(root) {
    const $root = $(root);
    const $list = $root.find('#js-t-sortable');
    if ($list.length === 0) {
        return;
    }
    const $tab = $root.find('#daily');
    let busy = false;

    /**
     * @param {string} route Rota gerada (`DEFAULT_UPDATEDAILYORDER` ou `DEFAULT_CHANGEENROLLMENTS`).
     * @returns {Promise<void>}
     */
    async function reorder(route) {
        if (busy) {
            return;
        }
        busy = true;
        /** @type {string[]} */
        const list = $list.sortable('toArray');
        $list.sortable('destroy');
        $tab.css('opacity', 0.5);
        try {
            const result = await post(url(route), { list });
            if (Array.isArray(result)) {
                $list[0].replaceChildren(...buildItems(/** @type {DailyOrderItem[]} */ (result)));
            }
        } catch {
            // O `core/http` já mostrou o toast; a lista continua como estava.
        } finally {
            $tab.css('opacity', 1);
            $list.sortable();
            busy = false;
        }
    }

    $list.sortable();
    $root.on('click', '#js-alphabetic-order', () => {
        void reorder(DEFAULT_UPDATEDAILYORDER);
    });
    $root.on('sortupdate', '#js-t-sortable', () => {
        void reorder(DEFAULT_CHANGEENROLLMENTS);
    });
}
