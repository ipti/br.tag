import $ from 'jquery';
import { get, post } from '../../core/http.js';
import { onPage } from '../../core/page.js';
import { url } from '../../core/url.js';
import { LESSONSPLAN_GETPLAN } from '../../routes/macete.js';
import { toast } from '../../ui/toast.js';
import { confirmDialog } from '../../ui/dialog.js';
import { addAbility, initAbilities } from './shared/abilities.js';
import { initRichText, syncRichTextOnSubmit } from './shared/rich-text.js';

/**
 * O que `LessonsplanController::actionGetPlan` devolve.
 *
 * @typedef {object} PlanSummary
 * @property {string} [theme]
 * @property {string} [stage]
 * @property {string} [discipline]
 * @property {string} [abilities]
 * @property {import('./shared/abilities.js').MaceteAbility[]} [abilityList]
 */

/**
 * Formulário do registro de aula: resumo do plano e da turma ao lado, habilidades, máscara da data, editor de texto
 * formatado e exclusão do registro.
 *
 * @param {HTMLElement} root o `<form>` da página
 * @returns {void}
 */
export function initLessonRecordForm(root) {
    const $root = $(root);

    initAbilities(root);
    syncRichTextOnSubmit(root);
    initRichText(root);

    /**
     * O campo "Turma" do resumo reflete a turma escolhida aqui no próprio registro (`classroom_fk` do registro), não a
     * turma do plano MACETE selecionado: o plano pode nem ter turma vinculada.
     *
     * @returns {void}
     */
    function updateClassroomSummary() {
        const data = /** @type {{ text?: unknown } | null} */ (
            $root.find('.js-macete-record-classroom').select2('data')
        );
        const name = typeof data?.text === 'string' ? data.text : '';
        $root.find(".js-macete-plan-summary [data-summary-field='classroom']").text(name);
    }

    /**
     * Mostra no resumo os dados do plano escolhido.
     *
     * `syncAbilities` só deve ser `true` quando o professor troca o plano à mão: no carregamento inicial da edição de um
     * registro já existente, as habilidades marcadas são as do próprio registro (podem já ter sido ajustadas pelo
     * professor) e não devem ser substituídas pelas do plano só porque a tela abriu com um plano pré-selecionado.
     *
     * @param {string} planId
     * @param {boolean} syncAbilities
     * @returns {Promise<void>}
     */
    async function updatePlanSummary(planId, syncAbilities) {
        const summary = $root.find('.js-macete-plan-summary');

        if (!planId) {
            summary.find('[data-summary-field]').not("[data-summary-field='classroom']").text('');
            return;
        }

        /** @type {PlanSummary} */
        let data;
        try {
            data = /** @type {PlanSummary} */ (await get(url(LESSONSPLAN_GETPLAN, { id: planId })));
        } catch {
            return; // o core/http já avisou a pessoa
        }

        const fields = { theme: data.theme, stage: data.stage, discipline: data.discipline, abilities: data.abilities };
        for (const [field, value] of Object.entries(fields)) {
            summary.find(`[data-summary-field='${field}']`).text(value || '');
        }

        if (syncAbilities) {
            $root.find('.js-macete-abilities-selected').empty();
            for (const ability of data.abilityList ?? []) {
                addAbility(root, ability);
            }
        }
    }

    $root.on('change', '.js-macete-plan-select', (event) => {
        void updatePlanSummary(String($(event.currentTarget).val() ?? ''), true);
    });

    $root.on('change', '.js-macete-record-classroom', updateClassroomSummary);

    // Excluir não pode ser um <form> aninhado (a tela inteira já está dentro do form de salvar/editar o registro), então
    // a exclusão é um POST a partir de um link comum.
    $root.on('click', '.js-macete-delete-record', async (event) => {
        event.preventDefault();
        const link = $(event.currentTarget);

        const accepted = await confirmDialog({
            message: 'Excluir este registro de aula? Essa ação não pode ser desfeita.',
            confirmText: 'Excluir',
            variant: 'danger',
        });
        if (!accepted) {
            return;
        }

        try {
            await post(String(link.data('url')), undefined, { silent: true });
        } catch {
            toast.error('Não foi possível excluir o registro.');
            return;
        }

        const redirect = link.data('redirect');
        if (redirect) {
            window.location.assign(String(redirect));
        } else {
            window.location.reload();
        }
    });

    const date = $root.find('.js-macete-date');
    if (typeof date.mask === 'function') {
        date.mask('99/99/9999', { placeholder: 'DD/MM/AAAA' });
    }

    // Mantido como o legado: com o select2 já aplicado (é o caso na página), o primeiro elemento com esta classe é o
    // container que o select2 cria (ele copia as classes do <select>), cujo `.val()` é vazio. Então, na prática, a
    // abertura de um registro com plano já escolhido não pede o plano de novo: o resumo é o que o servidor desenhou.
    const selectedPlan = $root.find('.js-macete-plan-select').val();
    if (selectedPlan) {
        void updatePlanSummary(String(selectedPlan), false);
    }

    updateClassroomSummary();
}

onPage('macete/lesson-record-form', (root) => {
    initLessonRecordForm(root);
});
