import $ from 'jquery';

/**
 * @typedef {object} CovidVaccineInput
 * @property {boolean} c19du dose única
 * @property {boolean} c19pd primeira dose
 * @property {boolean} c19sd segunda dose
 */

/**
 * @typedef {object} CovidVaccineState
 * @property {{ c19du: boolean, c19pd: boolean, c19sd: boolean }} checked
 * @property {{ c19du: boolean, c19pd: boolean, c19sd: boolean }} disabled
 */

/**
 * Regra pura das combinações de vacina COVID-19:
 * - `c19du` (dose única) desmarca e desabilita `c19pd` e `c19sd`;
 * - `c19pd` (1ª dose) desmarca e desabilita `c19du` e habilita `c19sd`;
 * - sem `c19pd`, `c19sd` fica desmarcada e desabilitada.
 *
 * @param {CovidVaccineInput} input
 * @returns {CovidVaccineState}
 */
export function computeCovidVaccineState(input) {
    let c19du = Boolean(input.c19du);
    let c19pd = Boolean(input.c19pd);
    let c19sd = Boolean(input.c19sd);

    const pdDisabled = c19du;
    if (c19du) {
        c19pd = false;
        c19sd = false;
    }

    const duDisabled = c19pd;
    const sdDisabled = !c19pd;
    if (c19pd) {
        c19du = false;
    } else {
        c19sd = false;
    }

    return {
        checked: { c19du, c19pd, c19sd },
        disabled: { c19du: duDisabled, c19pd: pdDisabled, c19sd: sdDisabled },
    };
}

/**
 * Aplica o estado computado das vacinas COVID-19 ao DOM de `root`.
 *
 * @param {HTMLElement} root
 * @returns {void}
 */
function syncCovidVaccinesDom(root) {
    const $container = $(root).find('.vaccines-container');
    if ($container.length === 0) {
        return;
    }

    const $du = $container.find('.vaccine-checkbox[code="c19du"]');
    const $pd = $container.find('.vaccine-checkbox[code="c19pd"]');
    const $sd = $container.find('.vaccine-checkbox[code="c19sd"]');

    const state = computeCovidVaccineState({
        c19du: $du.is(':checked'),
        c19pd: $pd.is(':checked'),
        c19sd: $sd.is(':checked'),
    });

    $du.prop('checked', state.checked.c19du).prop('disabled', state.disabled.c19du);
    $pd.prop('checked', state.checked.c19pd).prop('disabled', state.disabled.c19pd);
    $sd.prop('checked', state.checked.c19sd).prop('disabled', state.disabled.c19sd);
}

/**
 * Inicializa os handlers de vacinas do formulário do aluno.
 *
 * @param {HTMLElement} root elemento `[data-page="student/student-form"]`
 * @returns {void}
 */
export function initFormVaccines(root) {
    const $root = $(root);

    $root.on('change', '.vaccine-checkbox', () => {
        syncCovidVaccinesDom(root);
    });

    syncCovidVaccinesDom(root);
}
