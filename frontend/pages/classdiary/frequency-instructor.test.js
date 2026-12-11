import $ from 'jquery';
import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { loadPlugins } from '../../components/testing/plugins.js';
import { post } from '../../core/http.js';
import { url } from '../../core/url.js';
import { setBody } from '../../legacy-bridge/testing/dom.js';
import {
    CLASSES_GETFREQUENCY,
    CLASSES_GETMONTHSANDDISCIPLINES,
    CLASSES_SAVEFREQUENCY,
    CLASSES_SAVEJUSTIFICATION,
} from '../../routes/classdiary.js';
import { buildInstructorAccordionHtml, initFrequencyInstructor } from './frequency-instructor.js';

vi.mock('../../core/http.js', () => ({ post: vi.fn(), get: vi.fn() }));

const PAGE = `
<div id="root" data-page="classdiary/frequency-instructor">
    <div class="alert-required-fields" style="display:none">Os Campos com * são obrigatórios.</div>
    <select id="classroom">
        <option value="">Selecione a turma</option>
        <option value="9001">1º Ano A</option>
    </select>
    <div class="month-container" style="display:none">
        <select id="month" class="js-load-frequency"></select>
    </div>
    <div class="disciplines-container" style="display:none">
        <div class="js-load-frequency">
            <select id="disciplines"></select>
        </div>
    </div>
    <span class="loading-frequency" style="display:none"></span>
    <div class="alert-incomplete-data" style="display:none"></div>
    <div id="frequency-container" class="table-frequency" style="display:none"></div>
    <div id="save-justification-modal">
        <div class="centered-loading-gif" style="display:none"></div>
        <div class="modal-body">
            <input type="hidden" id="justification-classroomid" />
            <input type="hidden" id="justification-studentid" />
            <input type="hidden" id="justification-day" />
            <input type="hidden" id="justification-month" />
            <input type="hidden" id="justification-year" />
            <input type="hidden" id="justification-schedule" />
            <textarea class="justification-text"></textarea>
            <button type="button" class="btn-save-justification">Adicionar</button>
        </div>
    </div>
</div>`;

const mockedPost = /** @type {import('vitest').Mock} */ (/** @type {unknown} */ (post));
const accordionSpy = vi.fn();
const tooltipSpy = vi.fn();
const modalSpy = vi.fn();

const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

beforeAll(() => {
    loadPlugins();
    $.fn.accordion = function (arg) {
        accordionSpy(arg);
        return this;
    };
    $.fn.tooltip = function (arg) {
        tooltipSpy(arg);
        return this;
    };
    $.fn.modal = function (arg) {
        modalSpy(arg);
        return this;
    };
});

beforeEach(() => {
    mockedPost.mockReset();
    accordionSpy.mockReset();
    tooltipSpy.mockReset();
    modalSpy.mockReset();
    setBody(document, PAGE);
});

afterEach(() => {
    document.body.replaceChildren();
});

describe('classdiary/frequency-instructor.js: buildInstructorAccordionHtml', () => {
    it('escapa nome, rótulo de matrícula e justificativa maliciosa com aspas e gera atributos com aspas', () => {
        const markup = buildInstructorAccordionHtml(
            {
                valid: true,
                isMinor: false,
                scheduleDays: [{ day: 3, date: '03/03/2026' }],
                students: [
                    {
                        studentId: 50,
                        studentName: 'João <script>alert(1)</script>',
                        status: 2,
                        statusLabel: 'Transferido <b>X</b>',
                        schedules: [
                            {
                                day: 3,
                                schedule: 2,
                                available: true,
                                valid: true,
                                fault: true,
                                justification: 'Atestado "ok" <img src=x onerror=alert(1)>',
                            },
                        ],
                    },
                ],
            },
            { classroomId: '9001', month: '3', year: '2026' },
        );

        setBody(document, markup);
        expect($('script, img, b')).toHaveLength(0);
        expect($('.ui-accordion-header').text()).toContain('Aula do dia 03/03/2026');
        expect($('.ui-accordion-content').text()).toContain('João <script>alert(1)</script>');
        expect($('.ui-accordion-content').text()).toContain('2°');
        expect($('.frequency-checkbox').attr('title')).toBe('Atestado "ok" <img src=x onerror=alert(1)>');
        expect($('.frequency-justification-icon').attr('studentid')).toBe('50');
        expect($('.frequency-justification-icon').hasClass('hide')).toBe(false);
    });
});

describe('classdiary/frequency-instructor.js: fluxos completos', () => {
    it('carrega acordeão, marca/desmarca falta, salva justificativa no title e inicializa accordion', async () => {
        mockedPost
            .mockResolvedValueOnce({
                valid: true,
                isMinor: true,
                months: [{ id: '2026-3', name: 'Março/2026' }],
                disciplines: [],
            })
            .mockResolvedValueOnce({
                valid: true,
                isMinor: true,
                scheduleDays: [{ day: 3, date: '03/03/2026' }],
                students: [
                    {
                        studentId: 50,
                        studentName: 'Aluno 1',
                        status: 1,
                        statusLabel: 'Matriculado',
                        schedules: [
                            { day: 3, schedule: 1, available: true, valid: true, fault: false, justification: null },
                        ],
                    },
                ],
            })
            .mockResolvedValueOnce({})
            .mockResolvedValueOnce({})
            .mockRejectedValueOnce(new Error('Erro de rede'));

        initFrequencyInstructor(/** @type {HTMLElement} */ (document.getElementById('root')));

        $('#classroom').val('9001').trigger('change');
        await flush();
        expect(mockedPost).toHaveBeenNthCalledWith(1, url(CLASSES_GETMONTHSANDDISCIPLINES), { classroom: '9001' });

        $('#month').val('2026-3').trigger('change');
        await flush();
        expect(mockedPost).toHaveBeenNthCalledWith(2, url(CLASSES_GETFREQUENCY), {
            classroom: '9001',
            discipline: '',
            month: '3',
            year: '2026',
        });
        expect(accordionSpy).toHaveBeenCalledWith({ collapsible: true, icons: null });

        // Marcar falta -> mostra ícone
        const cb = $('.frequency-checkbox').first();
        const icon = $('.frequency-justification-icon').first();
        expect(icon.hasClass('hide')).toBe(true);

        cb.prop('checked', true).trigger('change');
        await flush();
        expect(mockedPost).toHaveBeenNthCalledWith(3, url(CLASSES_SAVEFREQUENCY), {
            classroomId: '9001',
            day: '3',
            month: '3',
            year: '2026',
            schedule: '1',
            studentId: '50',
            fault: 1,
        });
        expect(icon.hasClass('hide')).toBe(false);

        // Justificativa via modal -> grava em title do checkbox e do ícone
        icon.trigger('click');
        $('.justification-text').val('Atestado <b>médico</b>');
        $('.btn-save-justification').trigger('click');
        await flush();
        expect(mockedPost).toHaveBeenNthCalledWith(4, url(CLASSES_SAVEJUSTIFICATION), {
            classroomId: '9001',
            studentId: '50',
            day: '3',
            month: '3',
            year: '2026',
            schedule: '1',
            justification: 'Atestado <b>médico</b>',
        });
        expect(cb.attr('title')).toBe('Atestado <b>médico</b>');
        expect(icon.attr('title')).toBe('Atestado <b>médico</b>');

        // Desmarcar falta com erro de rede -> reverte checkbox e mantém ícone visível (#1423)
        cb.prop('checked', false).trigger('change');
        await flush();
        expect(cb.prop('checked')).toBe(true);
        expect(icon.hasClass('hide')).toBe(false);
    });

    it('exibe .alert-required-fields quando mês está vazio e .alert-incomplete-data quando valid:false', async () => {
        mockedPost
            .mockResolvedValueOnce({
                valid: true,
                isMinor: true,
                months: [{ id: '2026-3', name: 'Março/2026' }],
                disciplines: [],
            })
            .mockResolvedValueOnce({
                valid: false,
                error: 'Sem aulas cadastradas.',
            });

        initFrequencyInstructor(/** @type {HTMLElement} */ (document.getElementById('root')));

        $('#classroom').val('9001').trigger('change');
        await flush();

        $('#month').val('').trigger('change');
        expect($('.alert-required-fields').css('display')).not.toBe('none');

        $('#month').val('2026-3').trigger('change');
        await flush();
        expect($('.alert-incomplete-data').text()).toBe('Sem aulas cadastradas.');
        expect($('#frequency-container').children()).toHaveLength(0);
    });
});
