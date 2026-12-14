import $ from 'jquery';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { setBody } from '../../../legacy-bridge/testing/dom.js';
import { initStudentFormTabs, STUDENT_FORM_TABS } from './form-tabs.js';

const FORM_TABS_DOM = `
<form id="student" data-page="student/student-form">
    <div class="tab-student" style="display:none;">
        <div class="js-tab-control">
            <ul>
                ${STUDENT_FORM_TABS.map(
                    (id, i) =>
                        `<li id="${id}" class="${i === 0 ? 'active' : ''}"><a href="#${id.slice(4)}">${i + 1}</a></li>`,
                ).join('\n')}
            </ul>
        </div>
    </div>
    <div class="tab-content" style="display:none;">
        ${STUDENT_FORM_TABS.map(
            (id, i) => `<div class="tab-pane ${i === 0 ? 'active' : ''}" id="${id.slice(4)}">Pane ${i + 1}</div>`,
        ).join('\n')}
    </div>
    <a class="prev" style="display:none;">Anterior</a>
    <a class="next">Próximo</a>
    <button class="last" type="button">Salvar</button>
</form>`;

describe('student/shared/form-tabs.js', () => {
    beforeEach(() => {
        setBody(document, FORM_TABS_DOM);
    });

    afterEach(() => {
        document.body.replaceChildren();
    });

    it('exibe .tab-student/.tab-content, oculta .last em create e navega pelas 6 abas', () => {
        const root = /** @type {HTMLElement} */ (document.getElementById('student'));
        const controller = initStudentFormTabs(root, { isUpdate: false, onScrollTop: vi.fn() });

        expect($(root).find('.tab-student').css('display')).not.toBe('none');
        expect($(root).find('.tab-content').css('display')).not.toBe('none');
        expect($(root).find('.last').css('display')).toBe('none');
        expect(controller.getCurrentIndex()).toBe(0);

        $(root).find('#tab-student-health a').trigger('click');
        expect(controller.getCurrentIndex()).toBe(5);
        expect($(root).find('.last').css('display')).not.toBe('none');
        expect($(root).find('.next').css('display')).toBe('none');
    });

    it('exibe .last com display:flex desde a abertura quando isUpdate=true', () => {
        const root = /** @type {HTMLElement} */ (document.getElementById('student'));
        initStudentFormTabs(root, { isUpdate: true, onScrollTop: vi.fn() });

        expect($(root).find('.last').css('display')).toBe('flex');
    });
});
