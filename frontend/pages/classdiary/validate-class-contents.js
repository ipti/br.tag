import $ from 'jquery';
import { onPage } from '../../core/page.js';
import { initClassContentsPage } from './shared/class-contents-page.js';

/**
 * Monta a tela de validação de aulas ministradas (`classdiary/classes/validateClassContents`).
 *
 * @param {HTMLElement} root
 * @param {Record<string, unknown>} [config]
 * @returns {void}
 */
export function mount(root, config = {}) {
    const mode = config.mode === 'edit' ? 'edit' : 'validate';
    initClassContentsPage($(root), mode);
}

onPage('classdiary/validate-class-contents', mount);
