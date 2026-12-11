import $ from 'jquery';
import { html, raw } from '../../core/html.js';
import { get, post } from '../../core/http.js';
import { onPage } from '../../core/page.js';
import { sanitize } from '../../core/sanitize.js';
import { url } from '../../core/url.js';
import {
    DEFAULT_GETCLASSESCONTENTS,
    DEFAULT_RENDERACCORDION,
    DEFAULT_RENDERFREQUENCYELEMENTMOBILE,
    DEFAULT_SAVECLASSCONTENTS,
    DEFAULT_SAVEFRESQUENCY,
} from '../../routes/classdiary.js';
import { buildCourseClassOption, formatResult, formatSelection } from './shared/course-class-select.js';

/**
 * Resposta de `DefaultController::actionGetClassesContents`.
 *
 * @typedef {object} ClassesContentsResponse
 * @property {boolean} valid
 * @property {import('./shared/course-class-select.js').CourseClassItem[]} [courseClasses]
 * @property {Array<string | number>} [classContents]
 */

/**
 * Página do diário do dia do professor (`classdiary/default/classDiary`):
 * carrega frequência do dia e conteúdos ministrados, permite lançar faltas, salvar aulas ministradas,
 * cadastrar nova aula com habilidades e expandir planos no acordeão.
 *
 * @param {HTMLElement} root elemento raiz `[data-page="classdiary/class-diary"]`
 * @param {string} [search] query string da URL (padrão: `window.location.search`)
 * @returns {void}
 */
export function initClassDiary(root, search = window.location.search) {
    const $root = $(root);
    const urlParams = new URLSearchParams(search);
    const date = urlParams.get('date') ?? '';
    const classroomFk = urlParams.get('classroomFk') ?? '';
    const stageFk = urlParams.get('stageFk') ?? '';
    const disciplineFk = urlParams.get('disciplineFk') ?? '';

    // A view legada repete `id="coursePlan"` em 3 selects; `.first()` preserva o alvo original de `$("#coursePlan")`.
    const coursePlanSelect = $root.find('select[name="coursePlan[]"], select#coursePlan').first();

    /**
     * Comportamento preservado do legado: `w` não é usado e o parcial mobile é sempre carregado.
     *
     * @param {number} _width
     * @returns {Promise<void>}
     */
    async function renderFrequencyElement(_width) {
        void _width;
        let response;
        try {
            response = await get(
                url(DEFAULT_RENDERFREQUENCYELEMENTMOBILE, {
                    classroomFk,
                    stageFk,
                    disciplineFk,
                    date,
                }),
            );
        } catch {
            return; // o core/http já exibe o toast de erro
        }

        $root.find('.js-frequency-element').html(html`${raw(sanitize(String(response ?? '')))}`);
    }

    /** @returns {Promise<void>} */
    async function updateClassesContents() {
        /** @type {ClassesContentsResponse} */
        let response;
        try {
            response = /** @type {ClassesContentsResponse} */ (
                await get(
                    url(DEFAULT_GETCLASSESCONTENTS, {
                        classroomFk,
                        stageFk,
                        date,
                        disciplineFk,
                    }),
                )
            );
        } catch {
            return; // o core/http já exibe o toast de erro
        }

        if (!response || response.valid !== true) {
            return;
        }

        const options = (response.courseClasses ?? []).map((item) => buildCourseClassOption(item));
        if (coursePlanSelect[0]) {
            coursePlanSelect[0].replaceChildren(...options);
        }

        coursePlanSelect.select2({
            formatSelection,
            formatResult,
        });
        coursePlanSelect.select2('val', response.classContents ?? []);
        $root.find('.js-hide-is-not-valid').show();
    }

    /** @returns {boolean} */
    function validateNewClassContent() {
        const content = $root.find('.js-class-content-textarea').val();
        const methodology = $root.find('.js-class-content-methodology').val();
        const coursePlanId = $root.find('select.js-course-plan-id').val();
        const abilitiesCount = $root.find('.ability-panel-option-id').length;

        /** @type {string[]} */
        const messages = [];
        if (!content) {
            messages.push('O campo de conteúdo é obrigatório ');
        }
        if (!methodology) {
            messages.push('O campo de metodologia é obrigatório ');
        }
        if (!coursePlanId) {
            messages.push('O campo de plano de aula é obrigatório ');
        }
        if (abilitiesCount === 0) {
            messages.push('Selecione pelo menos uma habilidade ');
        }

        const validateBox = $root.find('.js-validate');
        if (messages.length > 0) {
            const parts = messages.map((msg) => raw(html`${msg}<br />`));
            validateBox.html(html`${parts}`).removeClass('hide');
            return false;
        }

        validateBox.empty().addClass('hide');
        return true;
    }

    // Acordeão de planos de aula
    $root.on('change', '.js-add-course-classes-accordion', async (event) => {
        const select = $(event.currentTarget);
        const optionSelected = String(select.val() ?? '');
        const planName = select.find('option:selected').text();

        let response;
        try {
            response = await post(url(DEFAULT_RENDERACCORDION), {
                plan_name: planName,
                id: optionSelected,
            });
        } catch {
            return;
        }

        const accordion = $root.find('.js-course-classes-accordion');
        accordion.append(html`${raw(sanitize(String(response ?? '')))}`);
        if (accordion.data('uiAccordion')) {
            accordion.accordion('destroy');
        }
        accordion.accordion({
            active: false,
            collapsible: true,
            icons: false,
        });
    });

    // Salvar aulas ministradas / nova aula
    $root.on('click', '.js-save-course-plan', async () => {
        const classContent = coursePlanSelect.val();

        /** @type {string | number | string[] | null} */
        let content = null;
        /** @type {string | number | string[] | null} */
        let methodology = null;
        /** @type {string | number | string[] | null} */
        let coursePlanId = null;
        /** @type {string[]} */
        let abilities = [];

        const hasNewClassContent = $root.find('.js-new-class-content').text().trim() === 'Cancelar';
        if (hasNewClassContent) {
            if (!validateNewClassContent()) {
                return;
            }
            content = $root.find('.js-class-content-textarea').val() ?? null;
            methodology = $root.find('.js-class-content-methodology').val() ?? null;
            coursePlanId = $root.find('select.js-course-plan-id').val() ?? null;
            abilities = $root
                .find('.ability-panel-option-id')
                .map((_, el) => String($(el).val() ?? ''))
                .get();
        }

        try {
            await post(url(DEFAULT_SAVECLASSCONTENTS), {
                stageFk,
                date,
                disciplineFk,
                classroomFk,
                classContent,
                hasNewClassContent,
                content,
                methodology,
                coursePlanId,
                abilities,
            });
        } catch {
            return;
        }

        void updateClassesContents();
        $root.find('.js-class-content-textarea, .js-class-content-methodology').val('');
        $root.find('.js-course-plan-id').val('').trigger('change');
        $root.find('.courseplan-abilities-selected').empty();
        $root.find('.js-add-new-class-content-form').addClass('hide');
        $root.find('.js-new-class-content').text('Nova Aula');
    });

    // Lançamento de falta individual
    $root.on('change', '.js-frequency-checkbox', async (event) => {
        const checkbox = $(event.currentTarget);
        const table = $root.find('.js-table-frequency');
        const dateControls = $root.find('.js-date, .js-change-date');

        table.css('opacity', 0.3).css('pointer-events', 'none');
        dateControls.prop('disabled', true);

        try {
            await post(url(DEFAULT_SAVEFRESQUENCY), {
                classroom_id: checkbox.attr('data-classroom_id') ?? '',
                date,
                schedule: checkbox.attr('data-schedule') ?? '',
                studentId: checkbox.attr('data-studentId') ?? '',
                fault: checkbox.is(':checked') ? 1 : 0,
                stageFk: checkbox.attr('data-stage_fk') ?? '',
            });
        } catch {
            // o core/http já exibe o toast de erro
        } finally {
            table.css('opacity', 1).css('pointer-events', 'auto');
            dateControls.prop('disabled', false);
        }
    });

    // Adicionar habilidade à nova aula
    $root.on('change', 'select.js-add-abilities', (event) => {
        const select = $(event.currentTarget);
        const selectedText = select.find('option:selected').text();
        const value = String(select.val() ?? '');

        const selectedContainer = $root.find('.courseplan-abilities-selected');
        const exists =
            selectedContainer.find('.ability-panel-option span').filter((_, el) => $(el).text().trim() === selectedText)
                .length > 0;

        if (!exists) {
            // prettier-ignore
            selectedContainer.append(
                html`<div class="ability-panel-option"><i class="fa fa-check-square"></i><span>${selectedText}</span><i class="fa fa-remove remove-abilitie js-remove-abilitie"></i></div><input type="hidden" class="ability-panel-option-id" value="${value}">`,
            );
        }

        select.select2('val', '');
    });

    // Remover habilidade
    $root.on('click', '.js-remove-abilitie', (event) => {
        const optionEl = $(event.currentTarget).parent();
        optionEl.next().remove();
        optionEl.remove();
    });

    // Alternar painel "Nova Aula"
    $root.on('click', '.js-new-class-content', (event) => {
        const button = $(event.currentTarget);
        if (button.text().trim() === 'Nova Aula') {
            $root.find('.js-add-new-class-content-form').removeClass('hide');
            button.text('Cancelar');
            return;
        }

        $root.find('.js-add-new-class-content-form').addClass('hide');
        button.text('Nova Aula');
    });

    // Recarregar ao trocar de data
    $root.on('click', '.js-change-date', () => {
        void renderFrequencyElement(widthWindow);
        void updateClassesContents();
    });

    // Comportamento preservado do legado: widthWindow calculado mas não usado por renderFrequencyElement.
    const widthWindow = window.innerWidth || document.documentElement.clientWidth || document.body.clientWidth;
    void renderFrequencyElement(widthWindow);
    void updateClassesContents();
}

onPage('classdiary/class-diary', (root) => initClassDiary(root));
