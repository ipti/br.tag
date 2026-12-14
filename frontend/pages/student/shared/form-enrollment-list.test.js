import $ from 'jquery';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { post } from '../../../core/http.js';
import { setBody } from '../../../legacy-bridge/testing/dom.js';
import { STUDENT_GETGRADESANDFREQUENCY, url } from '../../../routes/student.js';
import { initEnrollmentList } from './form-enrollment-list.js';

vi.mock('../../../core/http.js', () => ({ post: vi.fn() }));

const mockedPost = /** @type {import('vitest').Mock} */ (/** @type {unknown} */ (post));
const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

const ENROLLMENT_LIST_DOM = `
<form id="student">
    <div class="alert student-alert js-remove-enrollment-alert hide"></div>
    <div id="accordion">
        <div class="ui-accordion-header">
            <a href="/enrollment/55">Editar</a>
            <span class="js-remove-enrollment" enrollment-id="55">Remover</span>
            <span class="accordion-arrow-icon"></span>
        </div>
        <div class="ui-accordion-content">Detalhes 55</div>
    </div>
</form>`;

describe('student/shared/form-enrollment-list.js', () => {
    beforeEach(() => {
        mockedPost.mockReset();
        setBody(document, ENROLLMENT_LIST_DOM);
    });

    afterEach(() => {
        document.body.replaceChildren();
    });

    it('navega pelo link do cabeçalho, alterna classe rotate na seta e trata sucesso/erro da lixeira como texto puro', async () => {
        const navSpy = vi.fn();
        const form = /** @type {HTMLElement} */ (document.getElementById('student'));
        initEnrollmentList(form, { onNavigate: navSpy });

        $('.ui-accordion-header a').trigger('click');
        expect(navSpy).toHaveBeenCalledWith('/enrollment/55');

        // Simula o estado pós-toggle do jQuery UI Accordion (handler direto atualiza `ui-accordion-header-active` antes de borbulhar até `root`).
        $('.ui-accordion-header').addClass('ui-accordion-header-active').trigger('click');
        expect($('.accordion-arrow-icon').hasClass('rotate')).toBe(true);
        $('.ui-accordion-header').removeClass('ui-accordion-header-active').trigger('click');
        expect($('.accordion-arrow-icon').hasClass('rotate')).toBe(false);

        // Falha retornada pelo servidor -> alert-error com texto puro (sem interpretar HTML).
        mockedPost.mockResolvedValueOnce(JSON.stringify({ success: false, message: 'Não é possível <b>excluir</b>.' }));
        $('.js-remove-enrollment').trigger('click');
        await flush();

        expect(mockedPost).toHaveBeenCalledWith(url(STUDENT_GETGRADESANDFREQUENCY), { enrollmentId: '55' });
        const $alert = $('.js-remove-enrollment-alert');
        expect($alert.hasClass('alert-error')).toBe(true);
        expect($alert.text()).toBe('Não é possível <b>excluir</b>.');
        expect($alert.find('b').length).toBe(0);
        expect($('.ui-accordion-header').hasClass('hide')).toBe(false);

        // Sucesso -> alert-success e oculta cabeçalho + conteúdo da matrícula.
        mockedPost.mockResolvedValueOnce({ success: true, message: 'Matrícula removida.' });
        $('.js-remove-enrollment').trigger('click');
        await flush();

        expect($alert.hasClass('alert-success')).toBe(true);
        expect($('.ui-accordion-header').hasClass('hide')).toBe(true);
        expect($('.ui-accordion-content').hasClass('hide')).toBe(true);
    });
});
