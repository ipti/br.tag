/**
 * Leitura segura de configuração injetada pelo PHP (`TFrontend::jsonScript` / `TFrontend::layoutConfig`)
 * e do token CSRF (`<meta name="csrf-token">`).
 */

/**
 * @typedef {object} TagLayoutConfig
 * @property {string} baseUrl
 * @property {string} [buildUrl]
 * @property {string} [csrfToken]
 */

/**
 * Lê e interpreta o JSON de uma tag `<script type="application/json" id="...">`.
 * Devolve `null` se o elemento não existir ou contiver JSON inválido.
 *
 * @param {string} id
 * @param {Document | ParentNode} [root]
 * @returns {unknown}
 */
export function readJsonScript(id, root = document) {
    const element =
        root === document
            ? document.getElementById(id)
            : (Array.from(root.querySelectorAll('script[type="application/json"]')).find((el) => el.id === id) ?? null);

    if (!element || element.tagName !== 'SCRIPT') {
        return null;
    }

    const type = element.getAttribute('type');
    if (type !== 'application/json') {
        return null;
    }

    return parseJsonText(element.textContent);
}

/**
 * Faz o parse seguro de um texto JSON; devolve `null` quando vazio ou inválido.
 *
 * @param {string | null | undefined} text
 * @returns {unknown}
 */
export function parseJsonText(text) {
    if (typeof text !== 'string' || text.trim() === '') {
        return null;
    }

    try {
        return JSON.parse(text);
    } catch {
        return null;
    }
}

/**
 * Lê a configuração global do layout emitida por `TFrontend::layoutConfig()` (`#tag-layout-config`),
 * com fallback para `#tag-config` e valores padrão seguros.
 *
 * @returns {TagLayoutConfig}
 */
export function getLayoutConfig() {
    const raw = readJsonScript('tag-layout-config') ?? readJsonScript('tag-config');
    if (raw && typeof raw === 'object' && !Array.isArray(raw)) {
        const record = /** @type {Record<string, unknown>} */ (raw);
        const baseUrl = typeof record.baseUrl === 'string' ? record.baseUrl.replace(/\/+$/, '') : '';
        const buildUrl = typeof record.buildUrl === 'string' ? record.buildUrl : undefined;
        const csrfToken = typeof record.csrfToken === 'string' ? record.csrfToken : undefined;

        return { baseUrl, buildUrl, csrfToken };
    }

    return { baseUrl: '' };
}

/**
 * Lê o token CSRF da página a partir de `<meta name="csrf-token">` (emitido pelos layouts desde R2-SEC-03),
 * com fallback para `csrfToken` no JSON de configuração do layout.
 *
 * @returns {string}
 */
export function getCsrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    const fromMeta = meta?.getAttribute('content');
    if (typeof fromMeta === 'string' && fromMeta !== '') {
        return fromMeta;
    }

    return getLayoutConfig().csrfToken ?? '';
}
