// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest';

const mockInit = vi.fn();

vi.mock('./shared/class-contents-page.js', () => ({
    /** @param {...unknown} args */
    initClassContentsPage: (...args) => mockInit(...args),
}));

import { mount } from './validate-class-contents.js';

describe('classdiary/validate-class-contents entry', () => {
    beforeEach(() => {
        mockInit.mockReset();
        document.body.innerHTML = '';
    });

    it('monta em modo validate a partir do config injetado por onPage', () => {
        document.body.innerHTML = `<div class="main" data-page="classdiary/validate-class-contents"></div>`;
        const root = /** @type {HTMLElement} */ (document.querySelector('.main'));
        mount(root, { mode: 'validate' });
        expect(mockInit).toHaveBeenCalledTimes(1);
        expect(mockInit.mock.calls[0][1]).toBe('validate');
    });

    it('assume modo validate como padrão quando config não informa mode', () => {
        document.body.innerHTML = `<div class="main" data-page="classdiary/validate-class-contents"></div>`;
        const root = /** @type {HTMLElement} */ (document.querySelector('.main'));
        mount(root);
        expect(mockInit).toHaveBeenCalledTimes(1);
        expect(mockInit.mock.calls[0][1]).toBe('validate');
    });
});
