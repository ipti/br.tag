import $ from 'jquery';
import { post } from '../../../core/http.js';

/**
 * Converte `<option>` devolvidas por endpoints do TAG (`getNations`, `getCities`, etc.)
 * em `HTMLOptionElement[]` usando `DOMParser` e `new Option`, ignorando qualquer outra tag (XSS-safe).
 *
 * @param {unknown} rawHtml
 * @returns {HTMLOptionElement[]}
 */
export function parseServerOptions(rawHtml) {
    if (typeof rawHtml !== 'string' || rawHtml.trim() === '') {
        return [];
    }

    const doc = new DOMParser().parseFromString(`<select>${rawHtml}</select>`, 'text/html');
    const select = doc.querySelector('select');
    if (!select) {
        return [];
    }

    return Array.from(select.options, (option) => new Option(option.textContent ?? '', option.value));
}

/**
 * Cria um carregador de opções para um `<select>` alvo via `core/http` (`post`),
 * com guarda contra respostas fora de ordem (`requestSeq`).
 *
 * @param {HTMLSelectElement} targetSelect
 * @returns {(endpointUrl: string, payload: Record<string, unknown>, onLoaded?: () => void) => Promise<void>}
 */
export function createSelectOptionsLoader(targetSelect) {
    let requestSeq = 0;

    return async (endpointUrl, payload, onLoaded) => {
        const currentSeq = ++requestSeq;

        try {
            const response = await post(endpointUrl, payload);
            if (currentSeq !== requestSeq) {
                return;
            }

            const options = parseServerOptions(response);
            targetSelect.replaceChildren(...options);
            $(targetSelect).trigger('change.select2');
            if (onLoaded) {
                onLoaded();
            }
        } catch {
            // `core/http` já exibe o toast de erro; preserva as opções atuais.
        }
    };
}
