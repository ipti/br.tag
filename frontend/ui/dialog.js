/**
 * @typedef {object} ConfirmDialogOptions
 * @property {string} message
 * @property {string} [title]
 * @property {string} [confirmText]
 * @property {string} [cancelText]
 * @property {'primary' | 'danger'} [variant]
 */

/**
 * @typedef {object} AlertDialogOptions
 * @property {string} message
 * @property {string} [title]
 * @property {string} [confirmText]
 */

/** @type {number} */
let dialogIdCounter = 0;

/**
 * Abre um `<dialog>` acessível com suporte a `showModal()` e fallback com atributo `open` e classe
 * `t-dialog--fallback` quando `showModal` não está disponível.
 *
 * @param {{
 *   title: string,
 *   message: string,
 *   confirmText: string,
 *   cancelText?: string,
 *   showCancel: boolean,
 *   variant?: 'primary' | 'danger',
 * }} config
 * @returns {Promise<boolean>}
 */
function openDialog(config) {
    return new Promise((resolve) => {
        const previousFocus = document.activeElement instanceof HTMLElement ? document.activeElement : null;
        dialogIdCounter += 1;
        const titleId = `t-dialog-title-${dialogIdCounter}`;
        const bodyId = `t-dialog-body-${dialogIdCounter}`;

        const dialog = document.createElement('dialog');
        dialog.className = 't-dialog';
        dialog.setAttribute('aria-labelledby', titleId);
        dialog.setAttribute('aria-describedby', bodyId);

        const header = document.createElement('div');
        header.className = 't-dialog__header';

        const title = document.createElement('h3');
        title.id = titleId;
        title.className = 't-dialog__title';
        title.textContent = config.title;
        header.appendChild(title);

        const body = document.createElement('div');
        body.id = bodyId;
        body.className = 't-dialog__body';
        body.textContent = config.message;

        const footer = document.createElement('div');
        footer.className = 't-dialog__footer';

        /** @type {HTMLButtonElement | null} */
        let cancelBtn = null;
        if (config.showCancel) {
            cancelBtn = document.createElement('button');
            cancelBtn.type = 'button';
            cancelBtn.className = 't-button-secondary t-dialog__cancel';
            cancelBtn.textContent = config.cancelText ?? 'Cancelar';
            footer.appendChild(cancelBtn);
        }

        const confirmBtn = document.createElement('button');
        confirmBtn.type = 'button';
        confirmBtn.className =
            config.variant === 'danger'
                ? 't-button-primary t-dialog__confirm t-dialog__confirm--danger'
                : 't-button-primary t-dialog__confirm';
        confirmBtn.textContent = config.confirmText;
        footer.appendChild(confirmBtn);

        dialog.appendChild(header);
        dialog.appendChild(body);
        dialog.appendChild(footer);
        document.body.appendChild(dialog);

        let settled = false;
        const usesNativeModal = typeof dialog.showModal === 'function';

        /**
         * Fecha o diálogo, limpa listeners e resolve a Promise uma única vez.
         *
         * @param {boolean} accepted
         * @returns {void}
         */
        function finish(accepted) {
            if (settled) {
                return;
            }
            settled = true;

            document.removeEventListener('keydown', onFallbackKeydown);
            if (usesNativeModal && typeof dialog.close === 'function' && dialog.open) {
                dialog.close();
            } else {
                dialog.removeAttribute('open');
            }
            dialog.remove();

            if (previousFocus && previousFocus.isConnected) {
                previousFocus.focus();
            }

            resolve(accepted);
        }

        /**
         * Cancela o diálogo ao pressionar ESC no modo fallback (sem `showModal`).
         *
         * @param {KeyboardEvent} event
         * @returns {void}
         */
        function onFallbackKeydown(event) {
            if (event.key === 'Escape') {
                event.preventDefault();
                finish(false);
            }
        }

        dialog.addEventListener('cancel', (event) => {
            event.preventDefault();
            finish(false);
        });

        if (cancelBtn) {
            cancelBtn.addEventListener('click', () => finish(false));
        }
        confirmBtn.addEventListener('click', () => finish(true));

        if (usesNativeModal) {
            dialog.showModal();
        } else {
            dialog.classList.add('t-dialog--fallback');
            dialog.setAttribute('open', '');
            document.addEventListener('keydown', onFallbackKeydown);
        }

        // Foco inicial no botão seguro (Cancelar em confirm; OK em alert).
        (cancelBtn ?? confirmBtn).focus();
    });
}

/**
 * Abre um diálogo de confirmação acessível sobre `<dialog>` (substitui `window.confirm`).
 * Foca o botão seguro ("Cancelar") por padrão; ESC cancela e resolve `false`.
 *
 * @param {string | ConfirmDialogOptions} options
 * @returns {Promise<boolean>}
 */
export function confirmDialog(options) {
    const normalized = typeof options === 'string' ? { message: options } : options;

    return openDialog({
        title: normalized.title ?? 'Confirmação',
        message: normalized.message,
        confirmText: normalized.confirmText ?? 'Confirmar',
        cancelText: normalized.cancelText ?? 'Cancelar',
        showCancel: true,
        variant: normalized.variant ?? 'primary',
    });
}

/**
 * Abre um diálogo informativo acessível sobre `<dialog>` (substitui `window.alert`).
 * ESC ou botão de confirmação encerram o diálogo.
 *
 * @param {string | AlertDialogOptions} options
 * @returns {Promise<void>}
 */
export async function alertDialog(options) {
    const normalized = typeof options === 'string' ? { message: options } : options;

    await openDialog({
        title: normalized.title ?? 'Aviso',
        message: normalized.message,
        confirmText: normalized.confirmText ?? 'OK',
        showCancel: false,
        variant: 'primary',
    });
}
