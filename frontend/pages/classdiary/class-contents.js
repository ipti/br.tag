import $ from 'jquery';
import { onPage } from '../../core/page.js';
import { initClassContentsPage } from './shared/class-contents-page.js';

/**
 * Monta a tela de aulas ministradas (`classdiary/classes/classContents`).
 *
 * @param {HTMLElement} root
 * @param {Record<string, unknown>} [config]
 * @returns {void}
 */
export function mount(root, config = {}) {
    const mode = config.mode === 'validate' ? 'validate' : 'edit';
    initClassContentsPage($(root), mode);
}

onPage('classdiary/class-contents', mount);
