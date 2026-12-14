import { describe, expect, it } from 'vitest';
import { TRANSPORT_MESSAGES, validateTransportState } from './transport-rules.js';

describe('student/shared/transport-rules.js', () => {
    it('não retorna erros quando transporte público está desmarcado', () => {
        expect(
            validateTransportState({
                publicTransport: false,
                responsibleGovernment: '',
                hasAnyVehicle: false,
                allRoadVehiclesChecked: true,
                allWaterwayVehiclesChecked: true,
            }),
        ).toEqual([]);
    });

    it('exige poder público responsável e ao menos um tipo de veículo quando marcado', () => {
        const errors = validateTransportState({
            publicTransport: true,
            responsibleGovernment: '',
            hasAnyVehicle: false,
            allRoadVehiclesChecked: false,
            allWaterwayVehiclesChecked: false,
        });

        expect(errors).toEqual([TRANSPORT_MESSAGES.missingResponsible, TRANSPORT_MESSAGES.missingVehicle]);
    });

    it('rejeita marcar todos os veículos rodoviários ou todos os aquaviários simultaneamente', () => {
        const errors = validateTransportState({
            publicTransport: true,
            responsibleGovernment: '2',
            hasAnyVehicle: true,
            allRoadVehiclesChecked: true,
            allWaterwayVehiclesChecked: true,
        });

        expect(errors).toEqual([TRANSPORT_MESSAGES.allRoadVehicles, TRANSPORT_MESSAGES.allWaterwayVehicles]);
    });

    it('aceita combinação válida de transporte público', () => {
        expect(
            validateTransportState({
                publicTransport: true,
                responsibleGovernment: '1',
                hasAnyVehicle: true,
                allRoadVehiclesChecked: false,
                allWaterwayVehiclesChecked: false,
            }),
        ).toEqual([]);
    });
});
