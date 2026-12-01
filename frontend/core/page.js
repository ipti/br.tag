import $ from 'jquery';
import { parseJsonText, readJsonScript } from './config.js';

/**
 * @typedef {(element: Element) => void} ComponentInitializer
 */

/** @type {Array<{ selector: string, fn: ComponentInitializer, initialized: WeakSet<Element> }>} */
const registry = [];

/**
 * Registra um inicializador de componente (ex.: select2, máscara, datepicker, DataTable) para um seletor CSS.
 * Devolve uma função para desregistrar o inicializador.
 *
 * @param {string} selector
 * @param {ComponentInitializer} fn
 * @returns {() => void}
 */
export function registerInitializer(selector, fn) {
    const entry = { selector, fn, initialized: new WeakSet() };
    registry.push(entry);

    return () => {
        const index = registry.indexOf(entry);
        if (index !== -1) {
            registry.splice(index, 1);
        }
    };
}

/**
 * Executa todos os inicializadores registrados sobre os elementos correspondentes dentro de `container`
 * (incluindo o próprio `container` se casar com o seletor), garantindo que cada par `(inicializador, elemento)`
 * rode no máximo uma vez.
 *
 * @param {Document | Element} [container]
 * @returns {void}
 */
export function initWithin(container = document) {
    for (const entry of registry) {
        /** @type {Element[]} */
        const targets = [];

        if (container instanceof Element && container.matches(entry.selector)) {
            targets.push(container);
        }

        targets.push(...Array.from(container.querySelectorAll(entry.selector)));

        for (const el of targets) {
            if (entry.initialized.has(el)) {
                continue;
            }
            entry.initialized.add(el);
            entry.fn(el);
        }
    }
}

/**
 * Limpa os inicializadores registrados (útil em testes).
 *
 * @returns {void}
 */
export function resetInitializers() {
    registry.length = 0;
}

/**
 * Localiza o elemento `[data-page="<name>"]` sem interpolar `name` em seletor CSS.
 *
 * @param {string} name
 * @returns {HTMLElement | null}
 */
function findPageRoot(name) {
    const candidates = document.querySelectorAll('[data-page]');
    for (const el of candidates) {
        if (el instanceof HTMLElement && el.getAttribute('data-page') === name) {
            return el;
        }
    }
    return null;
}

/**
 * Lê a configuração JSON associada à página (emitida por `TFrontend::jsonScript`).
 * Procura nesta ordem:
 *   1. `data-config-id` no elemento raiz;
 *   2. `<script type="application/json">` filho do elemento raiz;
 *   3. `<script type="application/json" id="<name>-config">`;
 *   4. `<script type="application/json" id="tag-page-config">`.
 *
 * @param {HTMLElement} root
 * @param {string} name
 * @returns {Record<string, unknown>}
 */
function readPageConfig(root, name) {
    const configId = root.getAttribute('data-config-id');
    /** @type {unknown} */
    let parsed = null;

    if (configId) {
        parsed = readJsonScript(configId);
    }

    if (parsed === null) {
        const inlineScript = root.querySelector('script[type="application/json"]');
        if (inlineScript) {
            parsed = parseJsonText(inlineScript.textContent);
        }
    }

    if (parsed === null) {
        parsed = readJsonScript(`${name}-config`) ?? readJsonScript('tag-page-config');
    }

    if (parsed && typeof parsed === 'object' && !Array.isArray(parsed)) {
        return /** @type {Record<string, unknown>} */ (parsed);
    }

    return {};
}

/**
 * Registra o ponto de entrada de uma página migrada. Roda via `$(fn)` (depois dos scripts legados síncronos),
 * localiza `[data-page="<name>"]`, lê o JSON de `TFrontend::jsonScript`, executa `initWithin(root)` e chama `callback`.
 *
 * @param {string} name
 * @param {(root: HTMLElement, config: Record<string, unknown>) => void} callback
 * @returns {void}
 */
export function onPage(name, callback) {
    $(() => {
        const root = findPageRoot(name);
        if (!root) {
            return;
        }

        const config = readPageConfig(root, name);
        initWithin(root);
        callback(root, config);
    });
}
