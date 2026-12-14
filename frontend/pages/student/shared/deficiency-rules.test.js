import { describe, expect, it } from 'vitest';
import matrixOracle from '../../../../tests/e2e/specs/student-deficiency-matrix.json';
import {
    applyDeficiencyRule,
    applyResourceNoneRule,
    DEFICIENCY_KEYS,
    isResourcesRequired,
    RESOURCE_NONE_KEY,
    shouldShowResources,
} from './deficiency-rules.js';

describe('student/shared/deficiency-rules.js', () => {
    it('reproduz exatamente a matriz oráculo para cada tipo de deficiência marcado e desmarcado', () => {
        for (const [key, expected] of Object.entries(matrixOracle)) {
            const whenChecked = applyDeficiencyRule({ hasDeficiency: true, checked: { [key]: true } }, key);
            const disabledKeys = DEFICIENCY_KEYS.filter((k) => whenChecked.disabled[k]);
            expect(disabledKeys, `disabled ao marcar ${key}`).toEqual(expected.disabled);

            // Desmarcar libera todas as exclusões quando nenhum outro tipo está marcado.
            const whenUnchecked = applyDeficiencyRule({ hasDeficiency: true, checked: { [key]: false } }, key);
            expect(DEFICIENCY_KEYS.filter((k) => whenUnchecked.disabled[k])).toEqual([]);
        }
    });

    it('tipos sem exclusão (física, autismo, asperger, rett, desintegrativo) não desabilitam nenhum outro tipo', () => {
        const unconstrained = [
            'deficiency_type_phisical_disability',
            'deficiency_type_autism',
            'deficiency_type_aspenger_syndrome',
            'deficiency_type_rett_syndrome',
            'deficiency_type_childhood_disintegrative_disorder',
        ];

        for (const key of unconstrained) {
            const res = applyDeficiencyRule({ hasDeficiency: true, checked: { [key]: true } }, key);
            expect(
                DEFICIENCY_KEYS.filter((k) => res.disabled[k]),
                `sem exclusão para ${key}`,
            ).toEqual([]);
        }
    });

    it('mantém exclusão composta quando dois tipos compatíveis estão marcados (ex.: baixa visão + deficiência auditiva)', () => {
        const both = applyDeficiencyRule(
            {
                hasDeficiency: true,
                checked: {
                    deficiency_type_low_vision: true,
                    deficiency_type_disability_hearing: true,
                },
            },
            'deficiency_type_disability_hearing',
        );

        expect(both.disabled.deficiency_type_blindness).toBe(true);
        expect(both.disabled.deficiency_type_deafness).toBe(true);
        expect(both.disabled.deficiency_type_deafblindness).toBe(true);
        expect(both.disabled.deficiency_type_monocular_vision).toBe(false);

        // Desmarcar baixa visão mantém surdez e surdocegueira desabilitadas por causa de deficiência auditiva, mas libera cegueira.
        const onlyHearing = applyDeficiencyRule(
            {
                hasDeficiency: true,
                checked: {
                    deficiency_type_low_vision: false,
                    deficiency_type_disability_hearing: true,
                },
            },
            'deficiency_type_low_vision',
        );

        expect(onlyHearing.disabled.deficiency_type_blindness).toBe(false);
        expect(onlyHearing.disabled.deficiency_type_deafness).toBe(true);
        expect(onlyHearing.disabled.deficiency_type_deafblindness).toBe(true);
    });

    it('desmarca e desabilita todas as deficiências quando hasDeficiency=false', () => {
        const res = applyDeficiencyRule({
            hasDeficiency: false,
            checked: { deficiency_type_blindness: true, deficiency_type_autism: true },
        });

        for (const key of DEFICIENCY_KEYS) {
            expect(res.checked[key]).toBe(false);
            expect(res.disabled[key]).toBe(true);
        }
    });

    it('regra de resource_none, obrigatoriedade de recursos (gifted não exige) e visibilidade com transtornos', () => {
        const withLector = applyResourceNoneRule(
            { resource_aid_lector: true, [RESOURCE_NONE_KEY]: true },
            'resource_aid_lector',
        );
        expect(withLector[RESOURCE_NONE_KEY]).toBe(false);
        expect(withLector.resource_aid_lector).toBe(true);

        const withNone = applyResourceNoneRule(
            { resource_aid_lector: true, resource_braille_test: true, [RESOURCE_NONE_KEY]: true },
            RESOURCE_NONE_KEY,
        );
        expect(withNone[RESOURCE_NONE_KEY]).toBe(true);
        expect(withNone.resource_aid_lector).toBe(false);
        expect(withNone.resource_braille_test).toBe(false);

        expect(isResourcesRequired({ deficiency_type_gifted: true })).toBe(false);
        expect(isResourcesRequired({ deficiency_type_gifted: true, deficiency_type_autism: true })).toBe(true);
        expect(isResourcesRequired({})).toBe(false);

        expect(shouldShowResources(false, false)).toBe(false);
        expect(shouldShowResources(true, false)).toBe(true);
        expect(shouldShowResources(false, true)).toBe(true);
    });
});
