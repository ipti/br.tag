import $ from 'jquery';
import {
    applyDeficiencyRule,
    applyResourceNoneRule,
    DEFICIENCY_KEYS,
    isResourcesRequired,
    RESOURCE_NONE_KEY,
    RESOURCES_LABEL_OPTIONAL,
    RESOURCES_LABEL_REQUIRED,
    shouldShowResources,
} from './deficiency-rules.js';
import { fieldSelector, FORM_IDENTIFICATION } from './form-ids.js';

/**
 * Lê o mapa `chave -> checked` de todas as caixas de deficiência em `root`.
 *
 * @param {HTMLElement} root
 * @returns {Record<string, boolean>}
 */
function readCheckedDeficiencies(root) {
    const $root = $(root);
    /** @type {Record<string, boolean>} */
    const checked = {};
    for (const key of DEFICIENCY_KEYS) {
        checked[key] = $root.find(fieldSelector(FORM_IDENTIFICATION, key)).is(':checked');
    }
    return checked;
}

/**
 * Aplica o resultado de `applyDeficiencyRule` ao DOM de `root` e atualiza o rótulo obrigatório de recursos.
 *
 * @param {HTMLElement} root
 * @param {string | null} [changedKey]
 * @returns {void}
 */
function syncDeficienciesDom(root, changedKey = null) {
    const $root = $(root);
    const hasDeficiency = $root.find(fieldSelector(FORM_IDENTIFICATION, 'deficiency')).is(':checked');
    const hasDisorders = $root.find('.js-disorders-impact-learning').is(':checked');

    if (hasDeficiency) {
        $root
            .find('#StudentIdentification_deficiencies')
            .parent('.js-change-required')
            .show()
            .find('label')
            .addClass('required');
    } else if (!hasDisorders) {
        $root.find('#StudentIdentification_deficiencies').parent('.js-visibility-deficiencies').hide();
        $root.find('#StudentIdentification_resource_aid_lector').closest('.js-visibility-dresource').hide();
    }

    const result = applyDeficiencyRule(
        {
            hasDeficiency: hasDeficiency || hasDisorders ? hasDeficiency : false,
            checked: readCheckedDeficiencies(root),
        },
        changedKey,
    );

    if (hasDeficiency || !hasDisorders) {
        for (const key of DEFICIENCY_KEYS) {
            const $box = $root.find(fieldSelector(FORM_IDENTIFICATION, key));
            $box.prop('checked', result.checked[key]);
            $box.prop('disabled', result.disabled[key]);
        }
    }

    if (shouldShowResources(hasDeficiency, hasDisorders)) {
        $root.find('.resources-container').show();
    } else {
        $root.find('.resources-container').hide();
        $root.find('.resources-container input[type=checkbox]').prop('checked', false);
    }

    const required = isResourcesRequired(result.checked);
    const $label = $root.find('.resources-container').find('.control-label');
    if (required) {
        $label.addClass('required').text(RESOURCES_LABEL_REQUIRED);
    } else {
        $label.removeClass('required').text(RESOURCES_LABEL_OPTIONAL);
    }
}

/**
 * Inicializa as regras de deficiências, recursos de avaliação e transtornos no formulário do aluno
 * (fatia L324–760 do `validations.js` + L81–190, L245–257 e L303–314 do `_initialization.js`).
 *
 * @param {HTMLElement} root elemento `[data-page="student/student-form"]`
 * @returns {void}
 */
export function initFormDeficiency(root) {
    const $root = $(root);
    const deficiencySel = fieldSelector(FORM_IDENTIFICATION, 'deficiency');

    // Caixa principal "Possui deficiência?".
    $root.on('change', deficiencySel, () => {
        syncDeficienciesDom(root, null);
    });

    // Caixas individuais de tipo de deficiência.
    $root.on('change', '.deficiencies-container input[type=checkbox]', (event) => {
        const id = event.currentTarget instanceof HTMLInputElement ? event.currentTarget.id : '';
        const prefix = FORM_IDENTIFICATION.slice(1); // "StudentIdentification_"
        const changedKey = id.startsWith(prefix) ? id.slice(prefix.length) : null;
        syncDeficienciesDom(root, changedKey);
    });

    // Recursos de avaliação: "Nenhum" (`resource_none`) exclui os demais e vice-versa.
    $root.on('change', '.resources-container input[type=checkbox]', (event) => {
        if (!(event.currentTarget instanceof HTMLInputElement)) {
            return;
        }
        const prefix = FORM_IDENTIFICATION.slice(1);
        const changedKey = event.currentTarget.id.startsWith(prefix)
            ? event.currentTarget.id.slice(prefix.length)
            : event.currentTarget.id;

        /** @type {Record<string, boolean>} */
        const current = {};
        $root.find('.resources-container input[type=checkbox]').each((_, el) => {
            if (el instanceof HTMLInputElement) {
                const key = el.id.startsWith(prefix) ? el.id.slice(prefix.length) : el.id;
                current[key] = el.checked;
            }
        });

        const next = applyResourceNoneRule(current, changedKey);
        $root.find('.resources-container input[type=checkbox]').each((_, el) => {
            if (el instanceof HTMLInputElement) {
                const key = el.id.startsWith(prefix) ? el.id.slice(prefix.length) : el.id;
                if (key in next) {
                    el.checked = next[key];
                }
            }
        });
    });

    // Transtornos que impactam a aprendizagem.
    $root.on('change', '.js-disorder-impact-learning', () => {
        const hasDisorders = $root.find('.js-disorder-impact-learning:checked').length > 0;
        $root.find('.js-disorders-impact-learning').prop('checked', hasDisorders);

        if (hasDisorders) {
            $root.find('.resources-container').show();
        } else if (!$root.find(deficiencySel).is(':checked')) {
            $root.find('.resources-container').hide();
            $root.find('.resources-container input[type=checkbox]').prop('checked', false);
        }
    });

    // Sincroniza estado inicial (substitui o bloco `$(document).ready` do `_initialization.js` e o `.trigger("change")` inicial).
    syncDeficienciesDom(root, null);
}

export { RESOURCE_NONE_KEY };
