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
import { buildFrequencyTableHtml, initFrequency } from './frequency.js';

vi.mock('../../core/http.js', () => ({ post: vi.fn(), get: vi.fn() }));

const PAGE = `
<div id="root" data-page="classdiary/frequency">
    <select id="classroom">
        <option value="">Selecione a turma</option>
        <option value="9001" fundamentalmaior="0">1º Ano A</option>
        <option value="9002" fundamentalmaior="1">6º Ano A</option>
    </select>
    <div class="month-container" style="display:none">
        <select id="month"></select>
    </div>
    <div class="disciplines-container" style="display:none">
        <select id="disciplines"></select>
    </div>
    <span class="loading-frequency" style="display:none"></span>
    <div class="alert-incomplete-data" style="display:none"></div>
    <div id="frequency-container" style="display:none"></div>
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
const tooltipSpy = vi.fn();
const modalSpy = vi.fn();

const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

beforeAll(() => {
    loadPlugins();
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
    tooltipSpy.mockReset();
    modalSpy.mockReset();
    setBody(document, PAGE);
});

afterEach(() => {
    document.body.replaceChildren();
});

describe('classdiary/frequency.js: buildFrequencyTableHtml', () => {
    it('escapa nome do aluno, rótulo de status e justificativa com HTML e aspas', () => {
        const markup = buildFrequencyTableHtml(
            [
                {
                    studentId: 50,
                    studentName: 'Maria <script>alert(1)</script>',
                    status: 2,
                    statusLabel: 'Transferido <b>X</b>',
                    schedules: [
                        {
                            day: 3,
                            schedule: 1,
                            available: true,
                            valid: true,
                            fault: true,
                            justification: 'Atestado "ok" <img src=x onerror=alert(1)>',
                        },
                    ],
                },
            ],
            { classroomId: '9001', month: '3', year: '2026', fundamentalMaior: 0 },
        );

        setBody(document, markup);
        expect($('script, img, b')).toHaveLength(0);
        expect($('thead .day-row th').eq(1).text()).toBe('03/03/2026');
        expect($('td.student-name').text()).toContain('Maria <script>alert(1)</script>');
        expect($('td.student-name label').text()).toBe('Transferido <b>X</b>');
        expect($('.frequency-justification-icon').attr('title')).toBe('Atestado "ok" <img src=x onerror=alert(1)>');
    });
});

describe('classdiary/frequency.js: fluxos completos', () => {
    it('carrega grade, lança falta individual, salva justificativa e marca turma toda', async () => {
        mockedPost
            .mockResolvedValueOnce({
                valid: true,
                isMinor: true,
                months: [{ id: '2026-3', name: 'Março/2026' }],
                disciplines: [],
            })
            .mockResolvedValueOnce({
                valid: true,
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
                    {
                        studentId: 51,
                        studentName: 'Aluno 2',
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
            .mockResolvedValueOnce({});

        initFrequency(/** @type {HTMLElement} */ (document.getElementById('root')));

        $('#classroom').val('9001').trigger('change');
        await flush();
        expect(mockedPost).toHaveBeenNthCalledWith(1, url(CLASSES_GETMONTHSANDDISCIPLINES), { classroom: '9001' });

        $('#month').val('2026-3').trigger('change');
        await flush();
        expect(mockedPost).toHaveBeenNthCalledWith(2, url(CLASSES_GETFREQUENCY), {
            classroom: '9001',
            discipline: '',
            fundamentalMaior: 0,
            month: '3',
            year: '2026',
        });
        expect($('.table-frequency tbody tr')).toHaveLength(2);

        // Falta individual
        const firstStudentCb = $('.table-frequency tbody .frequency-checkbox').first();
        firstStudentCb.prop('checked', true).trigger('change');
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
        expect(firstStudentCb.parent().find('.frequency-justification-icon')).toHaveLength(1);

        // Justificativa via modal
        firstStudentCb.parent().find('.frequency-justification-icon').trigger('click');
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
        expect(firstStudentCb.parent().find('.frequency-justification-icon').attr('data-original-title')).toBe(
            'Atestado <b>médico</b>',
        );

        // Checkbox geral (sem studentId) marca os 2 alunos
        const generalCb = $('.frequency-checkbox-general .frequency-checkbox').first();
        generalCb.prop('checked', true).trigger('change');
        await flush();
        expect(mockedPost).toHaveBeenNthCalledWith(5, url(CLASSES_SAVEFREQUENCY), {
            classroomId: '9001',
            day: '3',
            month: '3',
            year: '2026',
            schedule: '1',
            fault: 1,
        });
        expect($('.table-frequency tbody .frequency-checkbox:checked')).toHaveLength(2);
    });

    it('exibe erro quando getFrequency retorna valid:false', async () => {
        mockedPost
            .mockResolvedValueOnce({
                valid: true,
                isMinor: false,
                months: [{ id: '2026-3', name: 'Março/2026' }],
                disciplines: [{ id: 3, name: 'Matemática' }],
            })
            .mockResolvedValueOnce({
                valid: false,
                error: 'Sem aulas no período.',
            });

        initFrequency(/** @type {HTMLElement} */ (document.getElementById('root')));

        $('#classroom').val('9002').trigger('change');
        await flush();
        $('#month').val('2026-3').trigger('change');
        $('#disciplines').val('3').trigger('change');
        await flush();

        expect($('.alert-incomplete-data').text()).toBe('Sem aulas no período.');
        expect($('#frequency-container').css('display')).toBe('none');
    });

    it('reverte checkbox e não altera ícones quando saveFrequency falha (#1423)', async () => {
        mockedPost
            .mockResolvedValueOnce({
                valid: true,
                isMinor: true,
                months: [{ id: '2026-3', name: 'Março/2026' }],
            })
            .mockResolvedValueOnce({
                valid: true,
                students: [
                    {
                        studentId: 50,
                        studentName: 'Maria',
                        status: 1,
                        statusLabel: 'MATRICULADO',
                        schedules: [
                            { day: 3, schedule: 1, available: true, valid: true, fault: false, justification: null },
                        ],
                    },
                ],
            })
            .mockRejectedValueOnce(new Error('HTTP 500'));

        initFrequency(/** @type {HTMLElement} */ (document.getElementById('root')));

        $('#classroom').val('9001').trigger('change');
        await flush();
        $('#month').val('2026-3').trigger('change');
        await flush();

        const studentCb = $('.table-frequency tbody .frequency-checkbox').first();
        studentCb.prop('checked', true).trigger('change');
        await flush();

        expect(studentCb.prop('checked')).toBe(false);
        expect(studentCb.parent().find('.frequency-justification-icon')).toHaveLength(0);
    });
});
