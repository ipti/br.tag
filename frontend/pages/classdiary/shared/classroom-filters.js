import { post } from '../../../core/http.js';
import { url } from '../../../core/url.js';
import { CLASSES_GETMONTHSANDDISCIPLINES } from '../../../routes/classdiary.js';

/**
 * Resposta de `ClassesController::actionGetMonthsAndDisciplines`.
 *
 * @typedef {object} MonthsAndDisciplinesResponse
 * @property {boolean} valid
 * @property {boolean} [isMinor]
 * @property {string} [error]
 * @property {Array<{ id: string, name: string }>} [months]
 * @property {Array<{ id: string | number, name: string }>} [disciplines]
 */

/**
 * Conecta o seletor `#classroom` para carregar `#month` e `#disciplines` via
 * `ClassesController::actionGetMonthsAndDisciplines`, alternando visibilidade dos contêineres
 * e estado de carregamento. Reutilizado pelas telas de gestor (`frequency.js`) e professor (`frequency-instructor.js`).
 *
 * @param {JQuery} $root elemento raiz da página
 * @returns {void}
 */
export function initClassroomFilters($root) {
    const classroomSelect = $root.find('#classroom');
    const monthSelect = $root.find('#month');
    const disciplineSelect = $root.find('#disciplines');
    const loading = $root.find('.loading-frequency');
    const alertBox = $root.find('.alert-incomplete-data');
    const frequencyContainer = $root.find('#frequency-container');
    const monthContainer = $root.find('.month-container');
    const disciplinesContainer = $root.find('.disciplines-container');

    $root.on('change', '#classroom', async () => {
        frequencyContainer.hide();
        alertBox.hide();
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
            return; // o core/http já exibe o toast de erro
        } finally {
            loading.hide();
            classroomSelect.prop('disabled', false);
            monthSelect.prop('disabled', false);
            disciplineSelect.prop('disabled', false);
        }

        if (!data || !data.valid) {
            alertBox.text(data?.error ?? '').show();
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
}
