import $ from 'jquery';
import { onPage } from '../../core/page.js';
import { confirmDialog } from '../../ui/dialog.js';

export const DELETE_CONFIRM_MESSAGE = 'Tem certeza que deseja excluir? Essa ação não pode ser desfeita!';

/**
 * @typedef {object} StudentListConfig
 * @property {string} [csrfTokenName]
 * @property {string} [csrfToken]
 */

/**
 * Submete um formulário POST real com o token CSRF para preservar o redirect com flash do servidor.
 *
 * @param {string} action URL de destino da exclusão
 * @param {string} csrfTokenName nome do campo CSRF
 * @param {string} csrfToken valor do token CSRF
 * @param {Document} [doc] documento onde o formulário é inserido
 * @returns {void}
 */
export function submitPostForm(action, csrfTokenName, csrfToken, doc = document) {
    const form = doc.createElement('form');
    form.method = 'POST';
    form.action = action;

    if (csrfTokenName !== '' && csrfToken !== '') {
        const csrfInput = doc.createElement('input');
        csrfInput.type = 'hidden';
        csrfInput.name = csrfTokenName;
        csrfInput.value = csrfToken;
        form.appendChild(csrfInput);
    }

    doc.body.appendChild(form);
    form.submit();
}

/**
 * Inicializa a lista de alunos: intercepta cliques em `#student-delete` (gerados pelo DataTable server-side),
 * solicita confirmação pelo diálogo do design system e envia um formulário POST real com o token CSRF.
 *
 * @param {HTMLElement} root elemento raiz `[data-page="student/student-list"]`
 * @param {StudentListConfig} [config] configuração JSON emitida pela view
 * @returns {void}
 */
export function initStudentList(root, config = {}) {
    const csrfTokenName = typeof config.csrfTokenName === 'string' ? config.csrfTokenName : '';
    const csrfToken = typeof config.csrfToken === 'string' ? config.csrfToken : '';

    $(root).on('click', '#student-delete', async (event) => {
        event.preventDefault();

        const target = event.currentTarget;
        if (!(target instanceof HTMLAnchorElement)) {
            return;
        }

        const href = target.getAttribute('href');
        if (!href) {
            return;
        }

        const confirmed = await confirmDialog({
            message: DELETE_CONFIRM_MESSAGE,
            variant: 'danger',
        });

        if (confirmed) {
            submitPostForm(target.href, csrfTokenName, csrfToken, root.ownerDocument);
        }
    });
}

onPage('student/student-list', (root, config) => {
    initStudentList(root, /** @type {StudentListConfig} */ (config));
});
