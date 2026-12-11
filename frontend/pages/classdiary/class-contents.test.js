// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest';

const mockInit = vi.fn();

vi.mock('./shared/class-contents-page.js', () => ({
    /** @param {...unknown} args */
    initClassContentsPage: (...args) => mockInit(...args),
}));

import { mount } from './class-contents.js';

describe('classdiary/class-contents entry', () => {
    beforeEach(() => {
        mockInit.mockReset();
        document.body.innerHTML = '';
    });

    it('monta em modo edit a partir do config injetado por onPage', () => {
        document.body.innerHTML = `<div class="main" data-page="classdiary/class-contents"></div>`;
        const root = /** @type {HTMLElement} */ (document.querySelector('.main'));
        mount(root, { mode: 'edit' });
        expect(mockInit).toHaveBeenCalledTimes(1);
        expect(mockInit.mock.calls[0][1]).toBe('edit');
    });

    it('assume modo edit como padrão quando config não informa mode', () => {
        document.body.innerHTML = `<div class="main" data-page="classdiary/class-contents"></div>`;
        const root = /** @type {HTMLElement} */ (document.querySelector('.main'));
        mount(root);
        expect(mockInit).toHaveBeenCalledTimes(1);
        expect(mockInit.mock.calls[0][1]).toBe('edit');
    });
});
