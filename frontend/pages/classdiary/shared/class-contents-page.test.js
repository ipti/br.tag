// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import $ from 'jquery';

const mockPost = vi.fn();

vi.mock('../../../core/http.js', () => ({
    /** @param {...unknown} args */
    post: (...args) => mockPost(...args),
}));

import {
    buildEditTableHtml,
    buildStudentsAccordionHtml,
    buildValidateTableHtml,
    initClassContentsPage,
} from './class-contents-page.js';

function createFixture(isValidate = false) {
    document.body.innerHTML = `
        <div id="content" style="width: 800px;"></div>
        <div class="heading-buttons"></div>
        <div class="main" data-page="classdiary/class-contents">
            <a id="print-button" class="hide"></a>
            <a id="save" class="hide"></a>
            <a id="save-button-mobile" class="hide"></a>
            <div id="classroomValue"></div>
            <div id="monthValue"></div>
            <div id="disciplinesValue"></div>
            <div id="month_text"></div>
            <div id="discipline_text"></div>
            <div class="alert-save" style="display: none;"></div>
            <div class="alert-incomplete-data" style="display: none;"></div>
            <select id="classroom">
                <option value="">Selecione a turma</option>
                <option value="9001" fundamentalmaior="0">1º Ano A</option>
                <option value="9002" fundamentalmaior="1">6º Ano B</option>
            </select>
            <div class="month-container" style="display: none;">
                <select id="month"></select>
            </div>
            <div class="disciplines-container" style="display: none;">
                <select id="disciplines"></select>
            </div>
            <img class="loading-class-contents" style="display: none;" />
            <div id="given-classes"></div>
            <div id="widget-class-contents" style="display: none;">
                <table id="class-contents">
                    <thead></thead>
                    <tbody></tbody>
                </table>
            </div>
            <div id="error-badge"></div>
            <div id="js-classroomdiary" class="modal">
                <input type="hidden" class="classroom-diary-day" />
                <textarea class="classroom-diary-textarea"></textarea>
                <div class="classroom-diary-no-students" style="display: none;"></div>
                <div class="accordion-students"></div>
                <button type="button" class="js-add-classroom-diary">Salvar</button>
            </div>
        </div>
    `;
    const $root = $('.main');
    if (isValidate) {
        $root.attr('data-page', 'classdiary/validate-class-contents');
        $root.find('#save, .js-add-classroom-diary').remove();
        $root.find('.classroom-diary-textarea').prop('readOnly', true);
    }
    return $root;
}

describe('class-contents-page builders', () => {
    it('buildStudentsAccordionHtml escapa nome do aluno e aplica readonly só no modo validate', () => {
        const students = [{ id: 7, name: 'Ana <b>"Silva"</b>', diary: '' }];
        const editHtml = buildStudentsAccordionHtml(students, false);
        expect(editHtml).toContain('Ana &lt;b&gt;&quot;Silva&quot;&lt;/b&gt;');
        expect(editHtml).not.toContain('readonly');
        expect(editHtml).not.toContain('style=');

        const validateHtml = buildStudentsAccordionHtml(students, true);
        expect(validateHtml).toContain('readonly');
        expect(validateHtml).not.toContain('style=');
    });

    it('buildEditTableHtml agrupa courseClasses por disciplina, reinicia contador por cpid e escapa XSS', () => {
        const { tbodyHtml, accordionStudents, hasStudents } = buildEditTableHtml(
            {
                valid: true,
                courseClasses: [
                    { id: 1, cpid: 10, cpname: 'Plano A', order: 1, content: 'Tema 1', edid: 5, edname: 'Matemática' },
                    { id: 2, cpid: 10, cpname: 'Plano A', order: 2, content: 'Tema 2', edid: 5, edname: 'Matemática' },
                    { id: 3, cpid: 20, cpname: 'Plano B', order: 1, content: 'Tema 3', edid: null, edname: null },
                ],
                classContents: {
                    3: {
                        available: true,
                        diary: 'Diário <script>x</script> "ok"',
                        contents: ['2'],
                        students: {
                            g1: [{ id: 100, name: 'João', diary: 'Obs <b>1</b>' }],
                        },
                    },
                },
            },
            false,
        );

        expect(hasStudents).toBe(true);
        expect(accordionStudents).toHaveLength(1);
        expect(tbodyHtml).toContain('optgroup value="5" label="Matemática"');
        expect(tbodyHtml).toContain('optgroup value="" label="Multidisciplinar"');
        expect(tbodyHtml).toContain('Plano A|1|Tema 1|Matemática');
        expect(tbodyHtml).toContain('Plano A|2|Tema 2|Matemática');
        expect(tbodyHtml).toContain('Plano B|1|Tema 3|');
        expect(tbodyHtml).toContain('selected="selected"');
        expect(tbodyHtml).toContain('&lt;script&gt;x&lt;/script&gt; &quot;ok&quot;');
        expect(tbodyHtml).toContain('Obs &lt;b&gt;1&lt;/b&gt;');
        expect(tbodyHtml).not.toContain('style=');
    });

    it('buildValidateTableHtml renderiza badges com order, mensagem de dia vazio e diário geral oculto (#1435)', () => {
        const { tbodyHtml } = buildValidateTableHtml({
            valid: true,
            courseClasses: [
                {
                    id: 201,
                    cpid: 20,
                    cpname: 'Plano <b>B</b>',
                    order: 4,
                    content: 'Leitura <img onerror=1>',
                    edid: 7,
                    edname: 'Português',
                },
            ],
            classContents: {
                5: { available: true, diary: 'Diário geral "valid"', contents: ['201'], students: {} },
                6: { available: false, diary: '', contents: [], students: {} },
            },
        });

        expect(tbodyHtml).toContain('<b>Aula:</b> 4');
        expect(tbodyHtml).toContain('Plano &lt;b&gt;B&lt;/b&gt;');
        expect(tbodyHtml).toContain('Leitura &lt;img onerror=1&gt;');
        expect(tbodyHtml).toContain('Nenhuma aula ministrada neste dia');
        expect(tbodyHtml).not.toContain('<select');
        expect(tbodyHtml).toContain('classroom-diary-of-the-day');
        expect(tbodyHtml).toContain('Diário geral &quot;valid&quot;');
        expect(tbodyHtml).not.toContain('style=');
    });
});

describe('initClassContentsPage', () => {
    const select2Spy = vi.fn();
    const tooltipSpy = vi.fn();
    const accordionSpy = vi.fn();
    const modalSpy = vi.fn();

    beforeEach(() => {
        mockPost.mockReset();
        select2Spy.mockReset();
        tooltipSpy.mockReset();
        accordionSpy.mockReset();
        modalSpy.mockReset();

        $.fn.select2 = /** @type {any} */ (
            /** @param {...unknown} args */
            function (...args) {
                select2Spy(...args);
                return this;
            }
        );
        $.fn.tooltip = /** @type {any} */ (
            /** @param {...unknown} args */
            function (...args) {
                tooltipSpy(...args);
                return this;
            }
        );
        $.fn.accordion = /** @type {any} */ (
            /** @param {...unknown} args */
            function (...args) {
                accordionSpy(...args);
                return this;
            }
        );
        $.fn.modal = /** @type {any} */ (
            /** @param {...unknown} args */
            function (...args) {
                modalSpy(...args);
                return this;
            }
        );
    });

    afterEach(() => {
        vi.restoreAllMocks();
    });

    it('carrega meses/disciplinas, renderiza grade de edição, salva diário no modal e envia POST saveClassContents', async () => {
        const $root = createFixture(false);
        initClassContentsPage($root, 'edit');

        mockPost.mockResolvedValueOnce({
            valid: true,
            isMinor: true,
            months: [{ id: '2026-3', name: 'Março/2026' }],
        });

        $root.find('#classroom').val('9001').trigger('change');
        await vi.waitFor(() => {
            expect($root.find('#month option[value="2026-3"]').text()).toBe('Março/2026');
        });
        expect($root.find('.disciplines-container').css('display')).toBe('none');

        mockPost.mockResolvedValueOnce({
            valid: true,
            totalClasses: 8,
            totalClassContents: 2,
            courseClasses: [
                { id: '101', cpid: '10', cpname: 'Plano A', order: 1, content: 'Frações', edid: '5', edname: 'Mat' },
            ],
            classContents: {
                3: {
                    available: true,
                    diary: 'Inicial',
                    contents: ['101'],
                    students: {
                        s: [{ id: '50', name: 'Maria', diary: 'Obs inicial' }],
                    },
                },
            },
        });

        $root.find('#month').val('2026-3').trigger('change');
        await vi.waitFor(() => {
            expect($root.find('#class-contents tbody tr.day-row')).toHaveLength(1);
        });

        expect(select2Spy).toHaveBeenCalledWith(
            expect.objectContaining({
                width: 'calc(100% - 40px)',
                formatSelection: expect.any(Function),
                formatResult: expect.any(Function),
            }),
        );
        expect(accordionSpy).toHaveBeenCalledWith(
            expect.objectContaining({ active: false, collapsible: true, icons: false, heightStyle: 'content' }),
        );
        expect(tooltipSpy).toHaveBeenCalledWith({ container: 'body' });

        // Abre modal, altera diário geral e do aluno e aplica
        $root.find('.classroom-diary-button').trigger('click');
        expect(modalSpy).toHaveBeenCalledWith('show');
        expect($root.find('.classroom-diary-textarea').val()).toBe('Inicial');
        expect($root.find('.js-student-classroom-diary[studentid="50"]').val()).toBe('Obs inicial');

        $root.find('.classroom-diary-textarea').val('Diário <b>novo</b>');
        $root.find('.js-student-classroom-diary[studentid="50"]').val('Obs aluno "novo"');
        $root.find('.js-add-classroom-diary').trigger('click');

        mockPost.mockResolvedValueOnce({});
        $root.find('#save').trigger('click');

        await vi.waitFor(() => {
            expect(mockPost).toHaveBeenCalledTimes(3);
        });

        const [saveUrl, savePayload] = mockPost.mock.calls[2];
        expect(saveUrl).toContain('classdiary/classes/saveClassContents');
        expect(savePayload).toEqual({
            classroom: '9001',
            month: '3',
            year: '2026',
            discipline: '',
            classContents: [
                {
                    day: '3',
                    diary: 'Diário <b>novo</b>',
                    contents: ['101'],
                    students: [{ id: '50', diary: 'Obs aluno "novo"' }],
                },
            ],
        });
        expect($root.find('.alert-save').css('display')).not.toBe('none');

        // Botão imprimir
        const openSpy = vi.spyOn(window, 'open').mockReturnValue(null);
        $root.find('#print-button').trigger('click');
        expect(openSpy).toHaveBeenCalledTimes(1);
        expect(openSpy.mock.calls[0][0]).toContain('schoolreport/reports/classContentsReport');
        expect(openSpy.mock.calls[0][0]).toContain('classroomId=9001');
        expect(openSpy.mock.calls[0][0]).toContain('month=3');
        expect(openSpy.mock.calls[0][0]).toContain('year=2026');
        expect(openSpy.mock.calls[0][1]).toBe('_blank');
    });

    it('trata etapa maior (isMinor: false) e valid: false no getClassContents', async () => {
        const $root = createFixture(false);
        initClassContentsPage($root, 'edit');

        mockPost.mockResolvedValueOnce({
            valid: true,
            isMinor: false,
            months: [{ id: '2026-3', name: 'Março/2026' }],
            disciplines: [{ id: '7', name: 'Português' }],
        });

        $root.find('#classroom').val('9002').trigger('change');
        await vi.waitFor(() => {
            expect($root.find('#disciplines option[value="7"]').text()).toBe('Português');
        });
        expect($root.find('.disciplines-container').css('display')).not.toBe('none');

        // Selecionar só o mês não dispara getClassContents sem disciplina
        $root.find('#month').val('2026-3').trigger('change');
        expect(mockPost).toHaveBeenCalledTimes(1);

        mockPost.mockResolvedValueOnce({
            valid: false,
            error: 'Sem aulas <script>x</script>',
        });

        $root.find('#disciplines').val('7').trigger('change');
        await vi.waitFor(() => {
            expect($root.find('#error-badge').text()).toContain('Sem aulas <script>x</script>');
        });
        expect($root.find('#error-badge').html()).not.toContain('<script>');
        expect($root.find('#save').hasClass('hide')).toBe(true);
    });

    it('no modo validate renderiza badges sem select2 e mantém textareas readonly', async () => {
        const $root = createFixture(true);
        initClassContentsPage($root, 'validate');

        mockPost.mockResolvedValueOnce({
            valid: true,
            isMinor: true,
            months: [{ id: '2026-3', name: 'Março/2026' }],
        });
        $root.find('#classroom').val('9001').trigger('change');
        await vi.waitFor(() => {
            expect($root.find('#month option[value="2026-3"]').length).toBe(1);
        });

        mockPost.mockResolvedValueOnce({
            valid: true,
            totalClasses: 2,
            totalClassContents: 1,
            courseClasses: [{ id: '1', cpid: '1', cpname: 'Plano', order: 2, content: 'Conteúdo X', edid: '1' }],
            classContents: {
                4: {
                    available: true,
                    diary: '',
                    contents: ['1'],
                    students: { s: [{ id: '11', name: 'Pedro', diary: 'ok' }] },
                },
            },
        });
        $root.find('#month').val('2026-3').trigger('change');
        await vi.waitFor(() => {
            expect($root.find('#class-contents tbody tr[day="4"]').text()).toContain('Conteúdo X');
        });

        expect(select2Spy).not.toHaveBeenCalled();
        expect($root.find('.js-student-classroom-diary[studentid="11"]').prop('readOnly')).toBe(true);
    });
});
