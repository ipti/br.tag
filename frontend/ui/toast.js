/** @type {number} */
const MAX_TOASTS = 5;

/** @type {number} */
const DEFAULT_DURATION_MS = 5000;

/**
 * @typedef {'success' | 'error' | 'warning' | 'info'} ToastVariant
 */

/**
 * @typedef {object} ToastOptions
 * @property {ToastVariant} [variant]
 * @property {number} [duration] Tempo em ms até fechar sozinho (0 desativa o fechamento automático).
 */

/**
 * @typedef {object} ToastHandle
 * @property {HTMLElement} element
 * @property {() => void} dismiss
 */

/** @type {Array<{ element: HTMLElement, timerId: ReturnType<typeof setTimeout> | null }>} */
const activeToasts = [];

/**
 * Obtém ou cria a região `aria-live` de toasts no `document.body`.
 *
 * @returns {HTMLElement}
 */
function ensureContainer() {
    const existing = document.querySelector('.t-toast-container');
    if (existing instanceof HTMLElement) {
        return existing;
    }

    const container = document.createElement('div');
    container.className = 't-toast-container';
    container.setAttribute('aria-live', 'polite');
    container.setAttribute('aria-atomic', 'false');
    document.body.appendChild(container);

    return container;
}

/**
 * Remove uma entrada ativa do DOM e cancela seu timer.
 *
 * @param {{ element: HTMLElement, timerId: ReturnType<typeof setTimeout> | null }} entry
 * @returns {void}
 */
function removeEntry(entry) {
    if (entry.timerId !== null) {
        clearTimeout(entry.timerId);
        entry.timerId = null;
    }

    const index = activeToasts.indexOf(entry);
    if (index !== -1) {
        activeToasts.splice(index, 1);
    }

    entry.element.remove();
}

/**
 * Exibe um toast acessível (`textContent`, região `aria-live`, no máximo 5 simultâneos).
 *
 * @param {string} message
 * @param {ToastOptions} [options]
 * @returns {ToastHandle}
 */
export function showToast(message, options = {}) {
    const variant = options.variant ?? 'info';
    const duration = options.duration ?? DEFAULT_DURATION_MS;
    const container = ensureContainer();

    while (activeToasts.length >= MAX_TOASTS) {
        const oldest = activeToasts[0];
        if (!oldest) {
            break;
        }
        removeEntry(oldest);
    }

    const item = document.createElement('div');
    item.className = `t-toast t-toast--${variant}`;
    item.setAttribute('role', variant === 'error' ? 'alert' : 'status');

    const text = document.createElement('span');
    text.className = 't-toast__message';
    text.textContent = String(message);

    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 't-toast__close';
    closeBtn.setAttribute('aria-label', 'Fechar notificação');
    closeBtn.textContent = '×';

    item.appendChild(text);
    item.appendChild(closeBtn);
    container.appendChild(item);

    /** @type {{ element: HTMLElement, timerId: ReturnType<typeof setTimeout> | null }} */
    const entry = { element: item, timerId: null };
    activeToasts.push(entry);

    const dismiss = () => removeEntry(entry);
    closeBtn.addEventListener('click', dismiss);

    if (duration > 0) {
        entry.timerId = setTimeout(dismiss, duration);
    }

    return { element: item, dismiss };
}

/**
 * Remove todos os toasts visíveis e cancela os timers pendentes.
 *
 * @returns {void}
 */
export function clearToasts() {
    while (activeToasts.length > 0) {
        const entry = activeToasts[0];
        if (entry) {
            removeEntry(entry);
        }
    }
}

/**
 * Atalhos por variante (`toast.success`, `toast.error`, `toast.warning`, `toast.info`).
 */
export const toast = {
    /**
     * Exibe um toast de sucesso.
     *
     * @param {string} message
     * @param {Omit<ToastOptions, 'variant'>} [options]
     * @returns {ToastHandle}
     */
    success(message, options = {}) {
        return showToast(message, { ...options, variant: 'success' });
    },

    /**
     * Exibe um toast de erro.
     *
     * @param {string} message
     * @param {Omit<ToastOptions, 'variant'>} [options]
     * @returns {ToastHandle}
     */
    error(message, options = {}) {
        return showToast(message, { ...options, variant: 'error' });
    },

    /**
     * Exibe um toast de aviso.
     *
     * @param {string} message
     * @param {Omit<ToastOptions, 'variant'>} [options]
     * @returns {ToastHandle}
     */
    warning(message, options = {}) {
        return showToast(message, { ...options, variant: 'warning' });
    },

    /**
     * Exibe um toast informativo.
     *
     * @param {string} message
     * @param {Omit<ToastOptions, 'variant'>} [options]
     * @returns {ToastHandle}
     */
    info(message, options = {}) {
        return showToast(message, { ...options, variant: 'info' });
    },
};
