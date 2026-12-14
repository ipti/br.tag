import $ from 'jquery';

/**
 * Regras de validação do transporte escolar público (compartilhadas entre o formulário de matrícula
 * e o formulário do aluno — R4-STUDENT-26).
 */
export const ROAD_VEHICLE_IDS = Object.freeze([
    'StudentEnrollment_vehicle_type_van',
    'StudentEnrollment_vehicle_type_microbus',
    'StudentEnrollment_vehicle_type_bus',
    'StudentEnrollment_vehicle_type_bike',
    'StudentEnrollment_vehicle_type_animal_vehicle',
    'StudentEnrollment_vehicle_type_other_vehicle',
]);

export const WATERWAY_VEHICLE_IDS = Object.freeze([
    'StudentEnrollment_vehicle_type_waterway_boat_5',
    'StudentEnrollment_vehicle_type_waterway_boat_5_15',
    'StudentEnrollment_vehicle_type_waterway_boat_15_35',
    'StudentEnrollment_vehicle_type_waterway_boat_35',
]);

export const TRANSPORT_MESSAGES = Object.freeze({
    missingResponsible:
        'Quando o campo <b>Transporte escolar público</b> é marcado, o campo <b>Poder público responsável pelo transporte escolar</b> é obrigatório.',
    missingVehicle:
        'Quando o campo <b>Transporte escolar público</b> é marcado, o campo <b>Tipo de Transporte</b> é obrigatório. Selecione ao menos uma opção',
    allRoadVehicles:
        'Não pode marcar todos os seguintes campos: <b>Van / Kombis</b>, <b>Microônibus</b>, <b>Ônibus</b>, <b>Bicicleta</b>, <b>Tração animal</b> e <b>Rodoviário - Outro</b>. Desmarque algumas dessas opções.',
    allWaterwayVehicles:
        'Não pode marcar todos os seguintes campos: <b>Embarcação - Capacidade de até 5 alunos</b>, <b>Embarcação - Entre 5 a 15 alunos</b>, <b>Embarcação - Entre 15 a 35 alunos</b> e <b>Embarcação - Acima de 35 alunos</b>. Desmarque algumas dessas opções.',
});

/**
 * @typedef {object} TransportState
 * @property {boolean} publicTransport
 * @property {string} responsibleGovernment
 * @property {boolean} hasAnyVehicle
 * @property {boolean} allRoadVehiclesChecked
 * @property {boolean} allWaterwayVehiclesChecked
 */

/**
 * Avalia as regras puras de transporte escolar público e devolve as mensagens HTML de erro aplicáveis.
 *
 * @param {TransportState} state
 * @returns {string[]}
 */
export function validateTransportState(state) {
    if (!state.publicTransport) {
        return [];
    }

    /** @type {string[]} */
    const errors = [];

    if (state.responsibleGovernment === '') {
        errors.push(TRANSPORT_MESSAGES.missingResponsible);
    }
    if (!state.hasAnyVehicle) {
        errors.push(TRANSPORT_MESSAGES.missingVehicle);
    }
    if (state.allRoadVehiclesChecked) {
        errors.push(TRANSPORT_MESSAGES.allRoadVehicles);
    }
    if (state.allWaterwayVehiclesChecked) {
        errors.push(TRANSPORT_MESSAGES.allWaterwayVehicles);
    }

    return errors;
}

/**
 * Lê o estado atual dos campos de transporte escolar dentro de `root`.
 *
 * @param {HTMLElement} root
 * @returns {TransportState}
 */
export function readTransportState(root) {
    const $root = $(root);
    /**
     * @param {string} id
     * @returns {boolean}
     */
    const isChecked = (id) => $root.find(`#${id}`).is(':checked');

    return {
        publicTransport: $root.find('#StudentEnrollment_public_transport').is(':checked'),
        responsibleGovernment: String($root.find('#StudentEnrollment_transport_responsable_government').val() ?? ''),
        hasAnyVehicle: $root.find('#transport_type input[type=checkbox]:checked').length > 0,
        allRoadVehiclesChecked: ROAD_VEHICLE_IDS.every(isChecked),
        allWaterwayVehiclesChecked: WATERWAY_VEHICLE_IDS.every(isChecked),
    };
}

/**
 * Sincroniza a visibilidade de `#transport_responsable` e `#transport_type` com `#StudentEnrollment_public_transport`.
 * Quando desmarcado, limpa o poder público responsável e desmarca os veículos.
 *
 * @param {HTMLElement} root
 * @returns {void}
 */
export function syncPublicTransportVisibility(root) {
    const $root = $(root);
    const checked = $root.find('#StudentEnrollment_public_transport').is(':checked');

    if (checked) {
        $root.find('#transport_responsable, #transport_type').show();
    } else {
        $root.find('#StudentEnrollment_transport_responsable_government').val('').trigger('change.select2');
        $root.find('#transport_type input[type=checkbox]:checked').prop('checked', false);
        $root.find('#transport_responsable, #transport_type').hide();
    }
}
