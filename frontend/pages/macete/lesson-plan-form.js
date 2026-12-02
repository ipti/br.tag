import $ from 'jquery';
import { post } from '../../core/http.js';
import { onPage } from '../../core/page.js';
import { url } from '../../core/url.js';
import { LESSONSPLAN_GETDISCIPLINES } from '../../routes/macete.js';
import { initAbilities } from './shared/abilities.js';
import { initRichText, syncRichTextOnSubmit } from './shared/rich-text.js';
import { initTabs } from './shared/tabs.js';

/**
 * Configuração que a view entrega (`TFrontend::jsonScript`).
 *
 * @typedef {object} LessonPlanFormConfig
 * @property {string} [disciplinesRoute] rota que lista os componentes de uma etapa (a dos planos ou a dos modelos)
 */

/** Primeira opção da lista de componentes enquanto não há etapa. */
const NO_STAGE_LABEL = 'Selecione a etapa primeiro';
const PICK_DISCIPLINE_LABEL = 'Selecione o componente';
const PICK_STAGE_LABEL = 'Selecione a etapa';

/**
 * Inicia o select2 de um campo, uma vez só.
 *
 * @param {JQuery} select
 * @returns {void}
 */
function initSelect(select) {
    if (typeof select.select2 === 'function' && !select.data('select2')) {
        select.select2({ width: 'resolve' });
    }
}

/**
 * Formulário do plano de aula e do modelo de plano: abas, linhas de Ano/Série com Componente curricular (o componente
 * vem do servidor conforme a etapa), campos que só valem para as etapas escolhidas, resumo ao lado, habilidades e
 * editor de texto formatado.
 *
 * @param {HTMLElement} root o `<form>` da página
 * @param {LessonPlanFormConfig} config
 * @returns {void}
 */
export function initLessonPlanForm(root, config) {
    const $root = $(root);
    const disciplinesRoute =
        typeof config.disciplinesRoute === 'string' ? config.disciplinesRoute : LESSONSPLAN_GETDISCIPLINES;

    initTabs(root);
    initAbilities(root);
    syncRichTextOnSubmit(root);
    initRichText(root);

    /** @returns {string[]} os ids das etapas escolhidas nas linhas */
    function getStageIds() {
        /** @type {string[]} */
        const ids = [];
        $root.find('select.js-macete-stage-component-stage').each((_, element) => {
            const value = $(element).val();
            if (value) {
                ids.push(String(value));
            }
        });
        return ids;
    }

    /**
     * Mostra e habilita os campos das etapas escolhidas; esconde e desabilita os das outras (um campo desabilitado
     * não vai no envio e não ganha editor).
     *
     * @returns {void}
     */
    function refreshStageFields() {
        const selected = new Set(getStageIds());

        $root.find('.js-macete-stage-field').each((_, element) => {
            const field = $(element);
            const active = selected.has(String(field.data('stage-id')));
            field.toggleClass('hide', !active);
            field.find('input, select, textarea, button').prop('disabled', !active);
        });

        $root.find('.js-macete-stage-empty').toggleClass('hide', selected.size > 0);

        initRichText(root);
    }

    /**
     * Resumo ao lado do formulário (etapas e componentes, unidade e número de habilidades).
     *
     * @returns {void}
     */
    function updateSidebar() {
        const unitInput = $root.find('input.js-macete-unit');
        const abilitiesCount = $root.find('.js-macete-abilities-selected .ability-panel-option').length;
        /** @type {string[]} */
        const associations = [];

        $root.find('.js-macete-stage-component-row').each((_, element) => {
            const row = $(element);
            const stage = row.find('select.js-macete-stage-component-stage option:selected').text().trim();
            const discipline = row.find('select.js-macete-stage-component-discipline option:selected').text().trim();
            if (stage && stage !== PICK_STAGE_LABEL) {
                associations.push(
                    stage + (discipline && discipline !== PICK_DISCIPLINE_LABEL ? ` — ${discipline}` : ''),
                );
            }
        });

        $root.find('.js-macete-summary-discipline').text(associations.join(', ') || '—');
        $root
            .find('.js-macete-summary-stage')
            .text(associations.length + (associations.length === 1 ? ' etapa' : ' etapas'));
        const unit = String(unitInput.val() ?? '');
        $root.find('.js-macete-summary-unit').text(unit ? unit.trim() : '—');
        $root
            .find('.js-macete-summary-abilities')
            .text(abilitiesCount + (abilitiesCount === 1 ? ' habilidade' : ' habilidades'));
    }

    /**
     * Carrega no select de componentes da linha os componentes da etapa escolhida. Cada pedido leva um número por
     * linha: se a pessoa trocar a etapa antes da resposta chegar, a resposta velha é descartada.
     *
     * @param {JQuery} row linha `.js-macete-stage-component-row`
     * @param {string | null} selectedValue componente a deixar marcado quando a lista chegar
     * @param {string | number | string[] | undefined} selectedStageId etapa escolhida (ou a do select, se faltar)
     * @returns {Promise<void>}
     */
    async function loadDisciplines(row, selectedValue, selectedStageId) {
        const stage = row.find('select.js-macete-stage-component-stage').first();
        const discipline = row.find('select.js-macete-stage-component-discipline').first();
        const stageId = String(selectedStageId || stage.val() || '');

        if (!selectedValue && row.data('macete-loaded-stage-id') === stageId) {
            return;
        }
        row.data('macete-loaded-stage-id', stageId);

        if (discipline.data('select2')) {
            discipline.select2('destroy');
        }
        discipline[0].replaceChildren(new Option(NO_STAGE_LABEL, ''));
        discipline.val('');
        if (!stageId) {
            return;
        }

        const requestToken = Number(row.data('macete-discipline-request-token') || 0) + 1;
        row.data('macete-discipline-request-token', requestToken);

        /** @type {unknown} */
        let response;
        try {
            response = await post(url(disciplinesRoute), { stage: [stageId] });
        } catch {
            return; // o core/http já avisou a pessoa
        }
        if (row.data('macete-discipline-request-token') !== requestToken) {
            return;
        }

        const options = [new Option(PICK_DISCIPLINE_LABEL, '')];
        for (const item of Array.isArray(response) ? response : []) {
            const selected = String(selectedValue || '') === String(item.id);
            options.push(new Option(String(item.name ?? ''), String(item.id), selected, selected));
        }
        discipline[0].replaceChildren(...options);
        initSelect(discipline);
        discipline.select2('val', selectedValue || '');
        updateSidebar();
    }

    /**
     * Acrescenta uma linha de Ano/Série e Componente a partir do `<script type="text/template">` da view.
     *
     * @returns {void}
     */
    function addStageComponent() {
        const template = root.querySelector('#macete-stage-component-template');
        if (!template) {
            return;
        }

        const index = $root.find('.js-macete-stage-component-row').length;
        const row = $((template.textContent ?? '').replaceAll('__index__', String(index)).trim());
        row.appendTo($root.find('.js-macete-stage-components'));
        initSelect(row.find('select.js-macete-stage-component-stage'));
        initSelect(row.find('select.js-macete-stage-component-discipline'));
        updateSidebar();
    }

    $root.on('change', 'select.js-macete-stage-component-stage', (event) => {
        const stage = $(event.currentTarget);
        void loadDisciplines(stage.closest('.js-macete-stage-component-row'), null, stage.val());
        refreshStageFields();
        updateSidebar();
    });
    $root.on('change', 'select.js-macete-stage-component-discipline', updateSidebar);

    if ($root.find('.js-macete-stage-component-row').length === 0) {
        addStageComponent();
    }

    $root.on('click', '.js-macete-add-stage-component', addStageComponent);
    $root.on('click', '.js-macete-remove-stage-component', (event) => {
        $(event.currentTarget).closest('.js-macete-stage-component-row').remove();
        refreshStageFields();
        updateSidebar();
    });

    $root.find('input.js-macete-unit').on('input', updateSidebar);
    $root.on('click', '.js-macete-remove-ability', () => {
        setTimeout(updateSidebar, 0);
    });

    const abilitiesContainer = $root.find('.js-macete-abilities-selected')[0];
    if (abilitiesContainer && typeof MutationObserver === 'function') {
        new MutationObserver(updateSidebar).observe(abilitiesContainer, { childList: true });
    }

    refreshStageFields();
    updateSidebar();
}

onPage('macete/lesson-plan-form', (root, config) => {
    initLessonPlanForm(root, /** @type {LessonPlanFormConfig} */ (config));
});
