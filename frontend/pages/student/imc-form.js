import $ from 'jquery';
import { onPage } from '../../core/page.js';
import { initFormTabs } from './shared/tabs.js';

export const IMC_TABS = Object.freeze(['tab-student-imc', 'tab-student-diseases']);

/**
 * Calcula o IMC a partir da altura (cm) e do peso (kg).
 * Devolve string vazia quando algum valor está ausente, inválido ou resulta em altura zero (não finito).
 *
 * @param {string} heightRaw altura em centímetros
 * @param {string} weightRaw peso em quilogramas
 * @returns {string}
 */
export function calculateImc(heightRaw, weightRaw) {
    const heightMeters = Number.parseFloat(heightRaw) / 100;
    const weight = Number.parseFloat(weightRaw);
    const imc = weight / (heightMeters * heightMeters);

    return Number.isFinite(imc) ? imc.toFixed(2) : '';
}

/**
 * Inicializa o formulário de acompanhamento de saúde/IMC do aluno:
 * - filtra caracteres não numéricos em altura (`.js-height`) e peso (`.js-weight`) e recalcula `.js-imc`;
 * - alterna visibilidade dos detalhes de alergias alimentares e do campo "Outras";
 * - ativa a navegação entre abas via `shared/tabs.js`.
 *
 * @param {HTMLElement} root elemento `[data-page="student/imc-form"]`
 * @returns {void}
 */
export function initStudentImcForm(root) {
    const $root = $(root);

    function syncImc() {
        const heightVal = String($root.find('.js-height').val() ?? '');
        const weightVal = String($root.find('.js-weight').val() ?? '');
        $root.find('.js-imc').val(calculateImc(heightVal, weightVal));
    }

    $root.on('input', '.js-height', (event) => {
        const input = event.currentTarget;
        if (input instanceof HTMLInputElement) {
            input.value = input.value.replace(/[^0-9]/g, '');
        }
        syncImc();
    });

    $root.on('input', '.js-weight', (event) => {
        const input = event.currentTarget;
        if (input instanceof HTMLInputElement) {
            input.value = input.value.replace(/[^0-9.]/g, '');
        }
        syncImc();
    });

    $root.on('change', '.js-food-allergies-toggle', (event) => {
        const checked = event.currentTarget instanceof HTMLInputElement && event.currentTarget.checked;
        $root.find('.js-food-allergies-detail').toggleClass('hide', !checked);
    });

    $root.on('change', '#food_allergy_type_OUTRAS', (event) => {
        const checked = event.currentTarget instanceof HTMLInputElement && event.currentTarget.checked;
        $root.find('.js-food-allergy-other').toggleClass('hide', !checked);
    });

    initFormTabs(root, { tabs: IMC_TABS });
}

onPage('student/imc-form', initStudentImcForm);
