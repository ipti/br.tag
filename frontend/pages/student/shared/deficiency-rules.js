/**
 * Regras puras do Educacenso para deficiências, recursos de avaliação e transtornos (sem DOM).
 * Porta fiel da matriz de exclusão mútua de `app/modules/student/resources/js/form/validations.js`
 * e `_initialization.js`.
 */

export const DEFICIENCY_KEYS = Object.freeze([
    'deficiency_type_blindness',
    'deficiency_type_low_vision',
    'deficiency_type_monocular_vision',
    'deficiency_type_deafness',
    'deficiency_type_disability_hearing',
    'deficiency_type_deafblindness',
    'deficiency_type_phisical_disability',
    'deficiency_type_intelectual_disability',
    'deficiency_type_autism',
    'deficiency_type_aspenger_syndrome',
    'deficiency_type_rett_syndrome',
    'deficiency_type_childhood_disintegrative_disorder',
    'deficiency_type_gifted',
]);

/**
 * Mapa simétrico de exclusões mútuas: quando a chave está marcada, todos os itens da lista
 * devem ser desmarcados e desabilitados.
 *
 * @type {Readonly<Record<string, readonly string[]>>}
 */
export const DEFICIENCY_EXCLUSIONS = Object.freeze({
    deficiency_type_blindness: Object.freeze([
        'deficiency_type_low_vision',
        'deficiency_type_monocular_vision',
        'deficiency_type_deafness',
        'deficiency_type_deafblindness',
    ]),
    deficiency_type_low_vision: Object.freeze(['deficiency_type_blindness', 'deficiency_type_deafblindness']),
    deficiency_type_monocular_vision: Object.freeze(['deficiency_type_blindness', 'deficiency_type_deafblindness']),
    deficiency_type_deafness: Object.freeze([
        'deficiency_type_blindness',
        'deficiency_type_disability_hearing',
        'deficiency_type_deafblindness',
    ]),
    deficiency_type_disability_hearing: Object.freeze(['deficiency_type_deafness', 'deficiency_type_deafblindness']),
    deficiency_type_deafblindness: Object.freeze([
        'deficiency_type_blindness',
        'deficiency_type_low_vision',
        'deficiency_type_monocular_vision',
        'deficiency_type_deafness',
        'deficiency_type_disability_hearing',
    ]),
    deficiency_type_intelectual_disability: Object.freeze(['deficiency_type_gifted']),
    deficiency_type_gifted: Object.freeze(['deficiency_type_intelectual_disability']),
});

export const RESOURCE_NONE_KEY = 'resource_none';

export const RESOURCES_LABEL_REQUIRED = 'Recursos requeridos em avaliações do INEP (Prova Brasil, SAEB, outros) *';
export const RESOURCES_LABEL_OPTIONAL = 'Recursos requeridos em avaliações do INEP (Prova Brasil, SAEB, outros)';

/**
 * @typedef {object} DeficiencyStateInput
 * @property {boolean} hasDeficiency estado de `#StudentIdentification_deficiency`
 * @property {Record<string, boolean>} checked mapa `chave -> boolean` das caixas de deficiência
 */

/**
 * @typedef {object} DeficiencyStateResult
 * @property {Record<string, boolean>} checked novo estado `checked` de cada deficiência
 * @property {Record<string, boolean>} disabled novo estado `disabled` de cada deficiência
 */

/**
 * Calcula o estado (`checked` e `disabled`) de todas as deficiências após um clique opcional
 * em `changedKey` ou na carga inicial (`changedKey` omitido).
 *
 * @param {DeficiencyStateInput} state
 * @param {string | null} [changedKey]
 * @returns {DeficiencyStateResult}
 */
export function applyDeficiencyRule(state, changedKey = null) {
    /** @type {Record<string, boolean>} */
    const nextChecked = {};
    /** @type {Record<string, boolean>} */
    const nextDisabled = {};

    if (!state.hasDeficiency) {
        for (const key of DEFICIENCY_KEYS) {
            nextChecked[key] = false;
            nextDisabled[key] = true;
        }
        return { checked: nextChecked, disabled: nextDisabled };
    }

    for (const key of DEFICIENCY_KEYS) {
        nextChecked[key] = Boolean(state.checked[key]);
    }

    if (changedKey && nextChecked[changedKey]) {
        const excluded = DEFICIENCY_EXCLUSIONS[changedKey] ?? [];
        for (const conflictKey of excluded) {
            nextChecked[conflictKey] = false;
        }
    }

    for (const key of DEFICIENCY_KEYS) {
        const excludedBy = DEFICIENCY_EXCLUSIONS[key] ?? [];
        nextDisabled[key] = excludedBy.some((otherKey) => nextChecked[otherKey]);
    }

    return { checked: nextChecked, disabled: nextDisabled };
}

/**
 * Aplica a regra de exclusividade de `resource_none` ("Nenhum") sobre o mapa de recursos.
 *
 * @param {Record<string, boolean>} checkedResources
 * @param {string} changedKey
 * @returns {Record<string, boolean>}
 */
export function applyResourceNoneRule(checkedResources, changedKey) {
    /** @type {Record<string, boolean>} */
    const next = { ...checkedResources };

    if (changedKey !== RESOURCE_NONE_KEY) {
        next[RESOURCE_NONE_KEY] = false;
    } else {
        for (const key of Object.keys(next)) {
            if (key !== RESOURCE_NONE_KEY) {
                next[key] = false;
            }
        }
    }

    return next;
}

/**
 * Recursos de avaliação são obrigatórios quando qualquer deficiência que NÃO seja
 * apenas altas habilidades/superdotação (`deficiency_type_gifted`) está marcada.
 *
 * @param {Record<string, boolean>} checkedDeficiencies
 * @returns {boolean}
 */
export function isResourcesRequired(checkedDeficiencies) {
    return DEFICIENCY_KEYS.some((key) => key !== 'deficiency_type_gifted' && Boolean(checkedDeficiencies[key]));
}

/**
 * O bloco `.resources-container` fica visível quando o aluno possui deficiência ou transtorno que impacta aprendizagem.
 *
 * @param {boolean} hasDeficiency
 * @param {boolean} hasDisorders
 * @returns {boolean}
 */
export function shouldShowResources(hasDeficiency, hasDisorders) {
    return Boolean(hasDeficiency || hasDisorders);
}
