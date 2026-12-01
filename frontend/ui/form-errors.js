/**
 * @typedef {Element | string | JQuery | null | undefined} FieldTarget
 */

const CONTAINER_SELECTOR = [
    '.t-field-text',
    '.t-field-select',
    '.t-field-tarea',
    '.t-field-number',
    '.t-field-checkbox',
    '.t-field-radio',
    '.t-field-file',
    '.t-multiselect',
    '.control-group',
].join(', ');

/** @type {number} */
let anonymousCounter = 0;

/** @type {WeakMap<Element, string>} */
const anonymousIds = new WeakMap();

/**
 * Resolve elemento DOM a partir de um elemento, seletor CSS ou objeto jQuery.
 *
 * @param {FieldTarget} target
 * @returns {HTMLElement | null}
 */
function resolveElement(target) {
    if (!target) {
        return null;
    }
    if (typeof target === 'string') {
        const found = document.querySelector(target);
        return found instanceof HTMLElement ? found : null;
    }
    if (target instanceof HTMLElement) {
        return target;
    }
    if (typeof target === 'object' && '0' in target && target[0] instanceof HTMLElement) {
        return target[0];
    }
    return null;
}

/**
 * Encontra o contêiner do campo (wrapper do design system ou `parentElement`).
 *
 * @param {HTMLElement} element
 * @returns {HTMLElement | null}
 */
function findContainer(element) {
    const closest = element.closest(CONTAINER_SELECTOR);
    if (closest instanceof HTMLElement) {
        return closest;
    }
    return element.parentElement;
}

/**
 * Obtém a base estável para o id do `<span>` de erro/aviso (`<id>_error` ou `<id>_warn`).
 *
 * @param {HTMLElement} element
 * @returns {string}
 */
function fieldBaseId(element) {
    if (element.id !== '') {
        return element.id;
    }
    const existing = anonymousIds.get(element);
    if (existing) {
        return existing;
    }
    anonymousCounter += 1;
    const generated = `tag-field-${anonymousCounter}`;
    anonymousIds.set(element, generated);
    return generated;
}

/**
 * Adiciona um id à lista de tokens em `aria-describedby` sem duplicar.
 *
 * @param {HTMLElement} element
 * @param {string} id
 * @returns {void}
 */
function addDescribedBy(element, id) {
    const current = (element.getAttribute('aria-describedby') ?? '').split(/\s+/).filter(Boolean);
    if (!current.includes(id)) {
        current.push(id);
        element.setAttribute('aria-describedby', current.join(' '));
    }
}

/**
 * Remove um id de `aria-describedby`, removendo o atributo se ficar vazio.
 *
 * @param {HTMLElement} element
 * @param {string} id
 * @returns {void}
 */
function removeDescribedBy(element, id) {
    const remaining = (element.getAttribute('aria-describedby') ?? '')
        .split(/\s+/)
        .filter((token) => token !== '' && token !== id);

    if (remaining.length === 0) {
        element.removeAttribute('aria-describedby');
    } else {
        element.setAttribute('aria-describedby', remaining.join(' '));
    }
}

/**
 * Exibe uma mensagem de erro acessível no campo (substitui `addError` de `util.js`):
 * marca o contêiner com `t-field--error`, define `aria-invalid="true"` e `aria-describedby`,
 * e insere `<span id="<id>_error" role="alert">` usando `textContent`.
 *
 * @param {FieldTarget} field
 * @param {string} message
 * @returns {void}
 */
export function showFieldError(field, message) {
    const element = resolveElement(field);
    if (!element) {
        return;
    }

    clearFieldError(element);

    const container = findContainer(element);
    const spanId = `${fieldBaseId(element)}_error`;

    if (container) {
        container.classList.add('t-field--error');
    }
    element.setAttribute('aria-invalid', 'true');
    addDescribedBy(element, spanId);

    const span = document.createElement('span');
    span.id = spanId;
    span.className = 't-field__error';
    span.setAttribute('role', 'alert');
    span.textContent = String(message);

    (container ?? element.parentElement)?.appendChild(span);
}

/**
 * Remove o estado e a mensagem de erro de um campo (substitui `removeError` de `util.js`).
 *
 * @param {FieldTarget} field
 * @returns {void}
 */
export function clearFieldError(field) {
    const element = resolveElement(field);
    if (!element) {
        return;
    }

    const container = findContainer(element);
    const spanId = `${fieldBaseId(element)}_error`;

    if (container) {
        container.classList.remove('t-field--error');
    }
    element.removeAttribute('aria-invalid');
    removeDescribedBy(element, spanId);

    const span = document.getElementById(spanId);
    if (span) {
        span.remove();
    }
}

/**
 * Exibe uma mensagem de aviso acessível no campo (substitui `addWarning` de `util.js`):
 * marca o contêiner com `t-field--warning`, vincula `aria-describedby` e insere
 * `<span id="<id>_warn" role="status">` usando `textContent`.
 *
 * @param {FieldTarget} field
 * @param {string} message
 * @returns {void}
 */
export function showFieldWarning(field, message) {
    const element = resolveElement(field);
    if (!element) {
        return;
    }

    clearFieldWarning(element);

    const container = findContainer(element);
    const spanId = `${fieldBaseId(element)}_warn`;

    if (container) {
        container.classList.add('t-field--warning');
    }
    addDescribedBy(element, spanId);

    const span = document.createElement('span');
    span.id = spanId;
    span.className = 't-field__warning';
    span.setAttribute('role', 'status');
    span.textContent = String(message);

    (container ?? element.parentElement)?.appendChild(span);
}

/**
 * Remove o estado e a mensagem de aviso de um campo (substitui `removeWarning` de `util.js`).
 *
 * @param {FieldTarget} field
 * @returns {void}
 */
export function clearFieldWarning(field) {
    const element = resolveElement(field);
    if (!element) {
        return;
    }

    const container = findContainer(element);
    const spanId = `${fieldBaseId(element)}_warn`;

    if (container) {
        container.classList.remove('t-field--warning');
    }
    removeDescribedBy(element, spanId);

    const span = document.getElementById(spanId);
    if (span) {
        span.remove();
    }
}
