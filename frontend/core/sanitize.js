import DOMPurify from 'dompurify';

// Sanitização de HTML não confiável (DOMPurify). Fica fora de `core/html.js` para que quem só escapa texto (a tag `html`,
// `escapeHtml`, `raw`) não leve o DOMPurify junto no bundle: `entries/app.js` caiu de 39,6 kB para 10,2 kB com essa
// separação (issue #1331).

/**
 * Sanitiza HTML não confiável usando DOMPurify e devolve uma string segura.
 *
 * @param {string} dirtyHtml
 * @param {import('dompurify').Config} [config]
 * @returns {string}
 */
export function sanitize(dirtyHtml, config) {
    return String(DOMPurify.sanitize(String(dirtyHtml), { ...config, RETURN_DOM: false, RETURN_DOM_FRAGMENT: false }));
}
