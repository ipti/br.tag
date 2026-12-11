import $ from 'jquery';
import { html, raw } from '../../../core/html.js';
import { post } from '../../../core/http.js';
import { url } from '../../../core/url.js';
import {
    CLASSES_GETCLASSCONTENTS,
    CLASSES_GETMONTHSANDDISCIPLINES,
    CLASSES_SAVECLASSCONTENTS,
} from '../../../routes/classdiary.js';
import { REPORTS_CLASSCONTENTSREPORT } from '../../../routes/schoolreport.js';
import { formatResult, formatSelection } from './course-class-select.js';

/**
 * Modo de operação da tela de aulas ministradas.
 * - `'edit'`: edição (`classContents.php`, select2 de planos de curso e botão salvar)
 * - `'validate'`: validação somente leitura (`validateClassContents.php`, badges sem select2)
 *
 * @typedef {'edit' | 'validate'} ClassContentsMode
 */

/**
 * Configuração injetada via `TFrontend::jsonScript('classdiary-class-contents', ...)`.
 *
 * @typedef {object} ClassContentsConfig
 * @property {ClassContentsMode} [mode]
 */

/**
 * @typedef {object} MonthsAndDisciplinesResponse
 * @property {boolean} valid
 * @property {boolean} [isMinor]
 * @property {string} [error]
 * @property {Array<{ id: string, name: string }>} [months]
 * @property {Array<{ id: string | number, name: string }>} [disciplines]
 */

/**
 * @typedef {object} CourseClassRecord
 * @property {string | number} id
 * @property {string | number} [cpid]
 * @property {string} [cpname]
 * @property {string | number} [order]
 * @property {string} [content]
 * @property {string | number | null} [edid]
 * @property {string | null} [edname]
 */

/**
 * @typedef {object} StudentDiaryEntry
 * @property {string | number} id
 * @property {string} name
 * @property {string} [diary]
 */

/**
 * @typedef {object} DayClassContent
 * @property {boolean} available
 * @property {string} [diary]
 * @property {Array<string | number> | Record<string, string | number>} [contents]
 * @property {Record<string, StudentDiaryEntry[]>} [students]
 */

/**
 * @typedef {object} ClassContentsResponse
 * @property {boolean} valid
 * @property {string} [error]
 * @property {number | string} [totalClasses]
 * @property {number | string} [totalClassContents]
 * @property {CourseClassRecord[]} [courseClasses]
 * @property {Record<string, DayClassContent>} [classContents]
 */

/**
 * Formata o número do dia com dois dígitos (`3` -> `'03'`).
 *
 * @param {string | number} day
 * @returns {string}
 */
function formatDay(day) {
    return String(day).padStart(2, '0');
}

/**
 * Extrai a lista linear de alunos de um dia (`classContent.students` vem agrupado em sub-arrays).
 *
 * @param {Record<string, StudentDiaryEntry[]> | undefined} studentsMap
 * @returns {StudentDiaryEntry[]}
 */
function flattenStudents(studentsMap) {
    if (!studentsMap || typeof studentsMap !== 'object') {
        return [];
    }
    /** @type {StudentDiaryEntry[]} */
    const list = [];
    for (const studentArray of Object.values(studentsMap)) {
        if (Array.isArray(studentArray)) {
            for (const student of studentArray) {
                list.push(student);
            }
        }
    }
    return list;
}

/**
 * Monta os `<input type="hidden" class="student-diary-of-the-day">` de uma linha do dia.
 *
 * @param {StudentDiaryEntry[]} students
 * @returns {string}
 */
function buildStudentInputsHtml(students) {
    return students
        .map(
            (student) =>
                html`<input
                    type="hidden"
                    class="student-diary-of-the-day"
                    studentid="${String(student.id)}"
                    value="${student.diary ?? ''}"
                />`,
        )
        .join('');
}

/**
 * Monta o HTML do acordeão `#accordion` de diário por aluno dentro do modal `#js-classroomdiary`.
 *
 * @param {StudentDiaryEntry[]} students
 * @param {boolean} isValidate
 * @returns {string}
 */
export function buildStudentsAccordionHtml(students, isValidate) {
    const readonlyAttr = isValidate ? 'readonly' : '';
    const items = students
        .map(
            (student) =>
                html`<div class="align-items--center">
                        <h4 class="t-title">
                            <span class="t-icon-person icon-color"></span>
                            ${student.name}
                        </h4>
                    </div>
                    <div class="ui-accordion-content js-std-classroom-diaries">
                        <textarea
                            ${raw(readonlyAttr)}
                            class="t-field-tarea__input js-student-classroom-diary"
                            studentid="${String(student.id)}"
                        ></textarea>
                    </div>`,
        )
        .join('');

    return html`<div id="accordion" class="t-accordeon-primary">${raw(items)}</div>`;
}

/**
 * Agrupa as aulas de plano de curso por disciplina (`edid`) e retorna o HTML de `<optgroup>` + `<option>`.
 * Mantém a contagem 1-based por `cpid` (`i = pivotChanger !== cpid ? 1 : i`) do legado `functions.js`.
 *
 * @param {CourseClassRecord[]} courseClasses
 * @param {Set<string>} selectedIds
 * @returns {string}
 */
function buildGroupedOptionsHtml(courseClasses, selectedIds) {
    /** @type {Map<string, { label: string, options: string[] }>} */
    const groups = new Map();
    let counter = 1;
    /** @type {string | number | undefined} */
    let pivotChanger = '';

    for (const courseClass of courseClasses) {
        if (pivotChanger !== courseClass.cpid) {
            counter = 1;
        }
        pivotChanger = courseClass.cpid;

        const disciplineId = String(courseClass.edid ?? '');
        const disciplineName =
            courseClass.edname === undefined || courseClass.edname === null || courseClass.edname === ''
                ? 'Multidisciplinar'
                : String(courseClass.edname);
        const optionId = String(courseClass.id);
        const selectedAttr = selectedIds.has(optionId) ? ' selected="selected"' : '';
        const optionOrder = String(counter++);
        const optionText = `${courseClass.cpname ?? ''}|${optionOrder}|${courseClass.content ?? ''}|${courseClass.edname ?? ''}`;

        let group = groups.get(disciplineId);
        if (!group) {
            group = { label: disciplineName, options: [] };
            groups.set(disciplineId, group);
        }

        group.options.push(
            html`<option
                value="${optionId}"
                disciplineid="${disciplineId}"
                disciplinename="${String(courseClass.edname ?? '')}"
                data-plan-name="${String(courseClass.cpname ?? '')}"
                data-order="${optionOrder}"
                data-content="${String(courseClass.content ?? '')}"
                ${raw(selectedAttr)}
            >
                ${optionText}
            </option>`,
        );
    }

    return Array.from(groups.entries())
        .map(
            ([disciplineId, group]) =>
                html`<optgroup value="${disciplineId}" label="${group.label}">
                    ${raw(group.options.join(''))}
                </optgroup>`,
        )
        .join('');
}

/**
 * Extrai um `Set<string>` com os IDs de conteúdos selecionados em um dia.
 *
 * @param {DayClassContent['contents']} contents
 * @returns {Set<string>}
 */
function extractSelectedContentIds(contents) {
    if (!contents) {
        return new Set();
    }
    const values = Array.isArray(contents) ? contents : Object.values(contents);
    return new Set(values.map((value) => String(value)));
}

/**
 * Monta as linhas da tabela de edição (`classContents.php` — equivalente ao legado `createTable`).
 * Mantida separada de `buildValidateTableHtml` porque a marcação e os campos divergem da tela de validação.
 *
 * @param {ClassContentsResponse} data
 * @param {boolean} isValidate
 * @returns {{ tbodyHtml: string, accordionStudents: StudentDiaryEntry[] | null, hasStudents: boolean }}
 */
export function buildEditTableHtml(data, isValidate) {
    const courseClasses = Array.isArray(data.courseClasses) ? data.courseClasses : [];
    const entries = Object.entries(data.classContents ?? {});
    /** @type {StudentDiaryEntry[] | null} */
    let accordionStudents = null;
    let hasStudents = false;

    const rows = entries.map(([day, classContent]) => {
        const students = flattenStudents(classContent.students);
        if (students.length > 0) {
            hasStudents = true;
            if (accordionStudents === null) {
                accordionStudents = students;
            }
        } else {
            hasStudents = false;
        }

        const studentInputsHtml = buildStudentInputsHtml(students);
        const selectedIds = extractSelectedContentIds(classContent.contents);
        const optionsHtml = buildGroupedOptionsHtml(courseClasses, selectedIds);
        const buttonDisabledClass = !classContent.available ? 'disabled' : '';
        const selectDisabledAttr = isValidate || !classContent.available ? 'disabled' : '';

        return html`<tr class="center day-row" day="${day}">
            <th class="center vmiddle contents-day ">${formatDay(day)}</th>
            <td class="t-multiselect">
                <input type="hidden" class="classroom-diary-of-the-day" value="${classContent.diary ?? ''}" />
                ${raw(studentInputsHtml)}
                <span
                    class="t-icon-annotation t-icon classroom-diary-button ${buttonDisabledClass}"
                    data-toggle="tooltip"
                    title="Diário"
                ></span>
                <select
                    ${raw(selectDisabledAttr)}
                    id="day[${day}]"
                    name="day[${day}][]"
                    class=" course-classes-select vmiddle"
                    multiple="multiple"
                >
                    ${raw(optionsHtml)}
                </select>
            </td>
        </tr>`;
    });

    return {
        tbodyHtml: rows.join(''),
        accordionStudents,
        hasStudents,
    };
}

/**
 * Monta as linhas da tabela de validação (`validateClassContents.php` — equivalente ao legado `createValidateTable`).
 * Preserva as diferenças intencionais do legado: sem `<select>`/`select2`, badges `.t-badge-info` usando
 * `courseClass.order` (ou mensagem `"Nenhuma aula ministrada neste dia"`), e sem `.classroom-diary-of-the-day`.
 *
 * @param {ClassContentsResponse} data
 * @returns {{ tbodyHtml: string, accordionStudents: StudentDiaryEntry[] | null, hasStudents: boolean }}
 */
export function buildValidateTableHtml(data) {
    const courseClasses = Array.isArray(data.courseClasses) ? data.courseClasses : [];
    const entries = Object.entries(data.classContents ?? {});
    /** @type {StudentDiaryEntry[] | null} */
    let accordionStudents = null;
    let hasStudents = false;

    const rows = entries.map(([day, classContent]) => {
        const students = flattenStudents(classContent.students);
        if (students.length > 0) {
            hasStudents = true;
            if (accordionStudents === null) {
                accordionStudents = students;
            }
        } else {
            hasStudents = false;
        }

        const studentInputsHtml = buildStudentInputsHtml(students);
        const selectedIds = extractSelectedContentIds(classContent.contents);
        let isContentsEmpty = false;
        /** @type {string[]} */
        const badgeParts = [];

        for (const courseClass of courseClasses) {
            if (selectedIds.size > 0) {
                if (selectedIds.has(String(courseClass.id))) {
                    badgeParts.push(
                        html`<div
                            class="t-badge-info column text-align--left t-padding-medium--x js-validate-content-badge"
                        >
                            <div>
                                <b>Aula:</b> ${String(courseClass.order ?? '')}
                                <b>Plano de aula:</b> ${courseClass.cpname ?? ''}<br /><b>Conteúdo:</b>
                                ${courseClass.content ?? ''}
                            </div>
                        </div>`,
                    );
                }
            } else {
                isContentsEmpty = true;
            }
        }

        if (isContentsEmpty) {
            badgeParts.push(
                html`<div class="t-badge-info column text-align--left t-padding-medium--x">
                    Nenhuma aula ministrada neste dia
                </div>`,
            );
        }

        const buttonClass = `t-icon t-icon-annotation t-margin-large--left classroom-diary-button${!classContent.available ? ' disabled' : ''}`;

        return html`<tr class="center day-row" day="${day}">
            <th class="center vmiddle contents-day ">${formatDay(day)}</th>
            <td class="row align-items--center">
                <input type="hidden" class="classroom-diary-of-the-day" value="${classContent.diary ?? ''}" />
                ${raw(studentInputsHtml)}
                <span class="${buttonClass}" data-toggle="tooltip" title="Diário"></span>
                <div class="column clearfix" id="day[${day}]" name="day[${day}][]">${raw(badgeParts.join(''))}</div>
            </td>
        </tr>`;
    });

    return {
        tbodyHtml: rows.join(''),
        accordionStudents,
        hasStudents,
    };
}

/**
 * Conecta todos os fluxos das páginas de aulas ministradas (`edit` e `validate`).
 *
 * @param {JQuery} $root elemento raiz da página (`<div class="main" data-page="...">`)
 * @param {ClassContentsMode} mode
 * @returns {void}
 */
export function initClassContentsPage($root, mode) {
    const isValidate = mode === 'validate';
    const classroomSelect = $root.find('#classroom');
    const monthSelect = $root.find('#month');
    const disciplineSelect = $root.find('#disciplines');
    const loading = $root.find('.loading-class-contents');
    const widget = $root.find('#widget-class-contents');
    const table = $root.find('#class-contents');
    const givenClasses = $root.find('#given-classes');
    const errorBadge = $root.find('#error-badge');
    const alertSave = $root.find('.alert-save');
    const alertIncomplete = $root.find('.alert-incomplete-data');
    const monthContainer = $root.find('.month-container');
    const disciplinesContainer = $root.find('.disciplines-container');
    const printButton = $root.find('#print-button, #print');
    const saveButtons = $root.find('#save, #save-button-mobile');
    const modal = $root.find('#js-classroomdiary');

    table.hide();

    const contentWidth = $('#content').width();
    if (typeof contentWidth === 'number') {
        $('.heading-buttons').css('width', contentWidth);
    }

    /**
     * @param {boolean} disabled
     */
    function setControlsDisabled(disabled) {
        $root.find('#classroom, #month, #disciplines, #classesSearch, #classesSearchMobile').prop('disabled', disabled);
    }

    /**
     * @param {ClassContentsResponse} data
     */
    function renderTable(data) {
        const monthSplit = String(monthSelect.val() ?? '').split('-');
        const classroomId = String(classroomSelect.val() ?? '');
        const disciplineId = String(disciplineSelect.val() ?? '');
        const fundamentalMaior = String(classroomSelect.find('option:selected').attr('fundamentalmaior') ?? '');

        givenClasses.html(
            html`<div class="t-badge-info t-margin-none--left">
                    <b>Total de carga horária do mês: </b>${String(data.totalClasses ?? 0)}
                </div>
                <div class="t-badge-info t-margin-none--left">
                    <b>Total de aulas ministradas do mês: </b>${String(data.totalClassContents ?? 0)}
                </div>`,
        );

        table
            .attr('classroom', classroomId)
            .attr('month', monthSplit[1] ?? '')
            .attr('year', monthSplit[0] ?? '')
            .attr('discipline', disciplineId)
            .attr('fundamentalmaior', fundamentalMaior);

        table.children('thead').html(
            html`<tr>
                <th class="center">Dias</th>
                <th class="text-align--left">Conteúdo ministrado em sala de aula</th>
            </tr>`,
        );

        const result = isValidate ? buildValidateTableHtml(data) : buildEditTableHtml(data, false);
        table.children('tbody').html(html`${raw(result.tbodyHtml)}`);

        if (result.accordionStudents !== null) {
            $root
                .find('.accordion-students')
                .html(html`${raw(buildStudentsAccordionHtml(result.accordionStudents, isValidate))}`);
        }
        if (result.hasStudents) {
            $root.find('.classroom-diary-no-students').hide();
        } else {
            $root.find('.classroom-diary-no-students').show();
        }

        $root.find('#accordion').css({ overflow: 'auto', height: '400px' });
        $root.find('.js-student-classroom-diary').css({ resize: 'vertical', height: '37px' });

        if (isValidate) {
            $root.find('.js-validate-content-badge').css('width', '80%');
            $root.find('.classroom-diary-button').css('font-size', '24px');
        } else if (typeof $.fn.select2 === 'function') {
            table.find('select.course-classes-select').select2({
                width: 'calc(100% - 40px)',
                formatSelection,
                formatResult,
            });
        }

        if (typeof $.fn.tooltip === 'function') {
            $root.find('[data-toggle="tooltip"]').tooltip({ container: 'body' });
        }

        widget.show();
        table.show();

        const accordionEl = $root.find('#accordion');
        if (accordionEl.length > 0 && typeof accordionEl.accordion === 'function') {
            accordionEl.accordion({
                active: false,
                collapsible: true,
                icons: false,
                heightStyle: 'content',
            });
        }
    }

    async function loadClassContents() {
        const monthSplit = String(monthSelect.val() ?? '').split('-');

        loading.css('display', 'flex');
        widget.css('opacity', 0.3).css('pointer-events', 'none');
        setControlsDisabled(true);

        /** @type {ClassContentsResponse} */
        let data;
        try {
            data = /** @type {ClassContentsResponse} */ (
                await post(url(CLASSES_GETCLASSCONTENTS), {
                    classroom: String(classroomSelect.val() ?? ''),
                    month: monthSplit[1] ?? '',
                    year: monthSplit[0] ?? '',
                    discipline: String(disciplineSelect.val() ?? ''),
                })
            );
        } catch {
            return;
        } finally {
            loading.hide();
            widget.css('opacity', 1).css('pointer-events', 'auto').show();
            setControlsDisabled(false);
        }

        if (data && data.valid) {
            renderTable(data);
            printButton.addClass('show').removeClass('hide');
            $root.find('#save').addClass('show--desktop').removeClass('hide');
            $root.find('#save-button-mobile').addClass('show--tablet').removeClass('hide');
            errorBadge.text('');
        } else {
            errorBadge.html(
                html`<div class="t-badge-info">
                    <span class="t-info_positive t-badge-info__icon"></span>${data?.error ?? ''}
                </div>`,
            );
            table.children('thead').text('');
            table.children('tbody').text('');
            table.show();
            saveButtons.addClass('hide');
        }

        const disciplinesVisible = disciplinesContainer.css('display') !== 'none';
        $root.find('#month_text').text(monthSelect.find('option:selected').text());
        $root
            .find('#discipline_text')
            .text(disciplinesVisible ? disciplineSelect.find('option:selected').text() : 'Todas as Disciplinas');
    }

    $root.on('change', '#classroom', async () => {
        widget.hide();
        alertIncomplete.hide();
        disciplineSelect.val('').trigger('change.select2');

        const classroomId = String(classroomSelect.val() ?? '');
        if (classroomId === '') {
            disciplinesContainer.hide();
            monthContainer.hide();
            return;
        }

        loading.css('display', 'inline-block');
        classroomSelect.prop('disabled', true);
        monthSelect.prop('disabled', true);
        disciplineSelect.prop('disabled', true);

        /** @type {MonthsAndDisciplinesResponse} */
        let data;
        try {
            data = /** @type {MonthsAndDisciplinesResponse} */ (
                await post(url(CLASSES_GETMONTHSANDDISCIPLINES), { classroom: classroomId })
            );
        } catch {
            return;
        } finally {
            loading.hide();
            classroomSelect.prop('disabled', false);
            monthSelect.prop('disabled', false);
            disciplineSelect.prop('disabled', false);
        }

        if (!data || !data.valid) {
            alertIncomplete.text(data?.error ?? '').show();
            disciplinesContainer.hide();
            monthContainer.hide();
            return;
        }

        const monthOptions = [
            new Option('Selecione o Mês/Ano', ''),
            ...(data.months ?? []).map((item) => new Option(item.name, item.id)),
        ];
        if (monthSelect[0]) {
            monthSelect[0].replaceChildren(...monthOptions);
        }
        monthSelect.val('').trigger('change.select2');

        if (data.isMinor === false) {
            const disciplineOptions = [
                new Option('Selecione a Disciplina', ''),
                ...(data.disciplines ?? []).map((item) => new Option(item.name, String(item.id))),
            ];
            if (disciplineSelect[0]) {
                disciplineSelect[0].replaceChildren(...disciplineOptions);
            }
            disciplineSelect.val('').trigger('change.select2');
            disciplinesContainer.show();
        } else {
            disciplinesContainer.hide();
        }

        monthContainer.show();
    });

    $root.on('change', '#month, #disciplines', () => {
        const classroomVal = String(classroomSelect.val() ?? '');
        const monthVal = String(monthSelect.val() ?? '');
        const disciplineVal = String(disciplineSelect.val() ?? '');
        const disciplinesVisible = disciplinesContainer.css('display') !== 'none';

        if (classroomVal !== '' && monthVal !== '' && (!disciplinesVisible || disciplineVal !== '')) {
            void loadClassContents();
            $root.find('#disciplinesValue').text(disciplineSelect.find('option:selected').text());
            $root.find('#monthValue').text(monthSelect.find('option:selected').text());
            $root.find('#classroomValue').text(classroomSelect.find('option:selected').text());
        } else {
            widget.hide();
            printButton.addClass('hide');
            saveButtons.addClass('hide');
        }
    });

    $root.on('click', '#print-button', (event) => {
        event.preventDefault();
        const monthSplit = String(monthSelect.val() ?? '').split('-');
        const reportUrl = url(REPORTS_CLASSCONTENTSREPORT, {
            classroomId: String(classroomSelect.val() ?? ''),
            month: monthSplit[1] ?? '',
            year: monthSplit[0] ?? '',
            disciplineId: String(disciplineSelect.val() ?? ''),
        });
        window.open(reportUrl, '_blank');
    });

    $root.on('click', '#save, #save-button-mobile', async () => {
        alertSave.hide();

        /** @type {Array<{ day: string, diary: string, contents: string[] | null, students: Array<{ id: string, diary: string }> }>} */
        const classContents = [];
        table.find('.day-row').each((_, rowEl) => {
            const $row = $(rowEl);
            /** @type {Array<{ id: string, diary: string }>} */
            const students = [];
            $row.find('.student-diary-of-the-day').each((__, studentEl) => {
                const $student = $(studentEl);
                students.push({
                    id: String($student.attr('studentid') ?? ''),
                    diary: String($student.val() ?? ''),
                });
            });
            const rawContents = $row.find('select.course-classes-select').val();
            const contents = Array.isArray(rawContents) ? rawContents.map(String) : null;
            classContents.push({
                day: String($row.attr('day') ?? ''),
                diary: String($row.find('.classroom-diary-of-the-day').val() ?? ''),
                contents,
                students,
            });
        });

        loading.css('display', 'flex');
        widget.css('opacity', 0.3).css('pointer-events', 'none');
        setControlsDisabled(true);

        try {
            await post(url(CLASSES_SAVECLASSCONTENTS), {
                classroom: String(table.attr('classroom') ?? ''),
                month: String(table.attr('month') ?? ''),
                year: String(table.attr('year') ?? ''),
                discipline: String(table.attr('discipline') ?? ''),
                classContents,
            });
            alertSave.show();
        } catch {
            return;
        } finally {
            loading.hide();
            widget.css('opacity', 1).css('pointer-events', 'auto');
            setControlsDisabled(false);
        }
    });

    $root.on('click', '.classroom-diary-button', (event) => {
        const $button = $(event.currentTarget);
        const $cell = $button.parent();
        const day = String($button.closest('tr').attr('day') ?? '');

        modal.find('.classroom-diary-day').val(day);
        modal.find('.classroom-diary-textarea').val(String($cell.find('.classroom-diary-of-the-day').val() ?? ''));

        modal.find('.js-std-classroom-diaries').each((_, containerEl) => {
            const $container = $(containerEl);
            const $textarea = $container.find('.js-student-classroom-diary');
            const studentId = String($textarea.attr('studentid') ?? '');
            const $hidden = $cell
                .find('.student-diary-of-the-day')
                .filter((__, el) => String(el.getAttribute('studentid') ?? '') === studentId);
            const value = String($hidden.val() ?? '');

            $textarea.val(value);
            const $icon = $container.find('.accordion-title').find('.fa');
            if (value !== '') {
                $icon.removeClass('fa-file-o').addClass('fa-file-text-o');
            } else {
                $icon.removeClass('fa-file-text-o').addClass('fa-file-o');
            }
        });

        if (typeof modal.modal === 'function') {
            modal.modal('show');
        }
    });

    $root.on('click', '.js-add-classroom-diary', () => {
        const day = String(modal.find('.classroom-diary-day').val() ?? '');
        const $tr = table.find('tbody tr.day-row').filter((_, el) => String(el.getAttribute('day') ?? '') === day);

        $tr.find('.classroom-diary-of-the-day').val(String(modal.find('.classroom-diary-textarea').val() ?? ''));

        modal.find('.js-student-classroom-diary').each((_, textareaEl) => {
            const $textarea = $(textareaEl);
            const studentId = String($textarea.attr('studentid') ?? '');
            $tr.find('.student-diary-of-the-day')
                .filter((__, el) => String(el.getAttribute('studentid') ?? '') === studentId)
                .val(String($textarea.val() ?? ''));
        });
    });

    $root.on('keypress', '.js-classroom-diary, .js-student-classroom-diary', (event) => {
        if (event.which === 13) {
            event.preventDefault();
            const target = /** @type {HTMLTextAreaElement} */ (event.currentTarget);
            target.value = `${target.value}\n`;
        }
    });

    $root.on('input', '.js-student-classroom-diary', (event) => {
        const $textarea = $(event.currentTarget);
        const $icon = $textarea.closest('.accordion-group').find('.accordion-title').find('.fa');
        if (String($textarea.val() ?? '') === '') {
            $icon.removeClass('fa-file-text-o').addClass('fa-file-o');
        } else {
            $icon.removeClass('fa-file-o').addClass('fa-file-text-o');
        }
    });
}
