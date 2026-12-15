import $ from 'jquery';
import { fieldSelector, FORM_ENROLLMENT, FORM_IDENTIFICATION } from './form-ids.js';

/**
 * Sincroniza a classe `required` nos `.control-label` de `#transport_responsable` e `#transport_type`
 * quando `#StudentEnrollment_public_transport` está marcado (o mostrar/esconder/limpar pertence ao
 * `enrollment-form.js`).
 *
 * @param {HTMLElement} root
 * @returns {void}
 */
function syncTransportRequiredLabels(root) {
    const $root = $(root);
    if ($root.find(fieldSelector(FORM_ENROLLMENT, 'public_transport')).is(':checked')) {
        $root.find('#transport_responsable, #transport_type').find('.control-label').addClass('required');
    }
}

/**
 * Inicializa os toggles residuais do formulário do aluno:
 * - `#others-check` (há dois elementos com este id na view; estado inicial segue o primeiro e
 *   qualquer um dos dois alterna `.others-text-box`);
 * - `#show-student-civil-name` (nome social/civil: só exibe `.student-civil-name` e oculta a caixa);
 * - `#StudentIdentification_color_race` (valor `'5'` exibe `.js-is-indigenous`, sem disparo inicial);
 * - classe `required` nos rótulos de transporte público.
 *
 * @param {HTMLElement} root elemento `[data-page="student/student-form"]`
 * @returns {void}
 */
export function initFormToggles(root) {
    const $root = $(root);
    const colorRaceSel = fieldSelector(FORM_IDENTIFICATION, 'color_race');
    const indigenousSel = fieldSelector(FORM_IDENTIFICATION, 'id_indigenous_people');
    const publicTransportSel = fieldSelector(FORM_ENROLLMENT, 'public_transport');

    // Estado inicial dos checkboxes "Outros" (`.js-others-check` / `#others-check`).
    const $othersChecks = $root.find('.js-others-check, [id="others-check"]');
    if ($othersChecks.is(':checked')) {
        $root.find('.others-text-box').show();
    } else {
        $root.find('.others-text-box').hide();
    }

    $root.on('change', '.js-others-check, [id="others-check"]', (event) => {
        if ($(event.currentTarget).is(':checked')) {
            $root.find('.others-text-box').show();
        } else {
            $root.find('.others-text-box').hide();
        }
    });

    // Nome social/civil.
    if ($root.find('#show-student-civil-name').is(':checked')) {
        $root.find('.student-civil-name').show();
        $root.find('#show-student-civil-name-box').hide();
    }

    $root.on('change', '#show-student-civil-name', (event) => {
        if ($(event.currentTarget).is(':checked')) {
            $root.find('.student-civil-name').show();
            $root.find('#show-student-civil-name-box').hide();
        }
    });

    // Cor/raça -> etnia indígena (sincroniza também na abertura da edição quando color_race === '5').
    if (String($root.find(colorRaceSel).val() ?? '') === '5') {
        $root.find('.js-is-indigenous').show();
    } else {
        $root.find('.js-is-indigenous').hide();
    }

    $root.on('change', colorRaceSel, (event) => {
        if (String($(event.currentTarget).val() ?? '') === '5') {
            $root.find('.js-is-indigenous').show();
        } else {
            $root.find(indigenousSel).val('').trigger('change');
            $root.find('.js-is-indigenous').hide();
        }
    });

    // Transporte: mantém apenas a classe `required` nos `.control-label` (show/hide/clear é do `enrollment-form.js`).
    $root.on('change', publicTransportSel, () => {
        syncTransportRequiredLabels(root);
    });
    syncTransportRequiredLabels(root);
}
