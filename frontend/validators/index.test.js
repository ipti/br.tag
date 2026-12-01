import { describe, expect, it } from 'vitest';
import * as validators from './index.js';

describe('validators/index.js', () => {
    it('exporta os nomes estáveis que o R3-FRONT-04 vai ligar aos globais do util.js', () => {
        expect(Object.keys(validators).sort()).toEqual(
            [
                'compareSimilarName',
                'dateRules',
                'isValidBirthday',
                'isValidDate',
                'isValidTime',
                'isValidYear',
                'matchesRule',
                'numberRules',
                'stringRules',
                'stringToDate',
                'validateAddress',
                'validateCep',
                'validateClassroomName',
                'validateCns',
                'validateCount',
                'validateCpf',
                'validateDDD',
                'validateEmail',
                'validateInstructorAddress',
                'validateInstructorAddressComplement',
                'validateInstructorAddressNeighborhood',
                'validateInstructorAddressNumber',
                'validateLogin',
                'validateNis',
                'validatePassword',
                'validatePhone',
                'validateRG',
                'validateSchoolName',
                'validateStudentAddress',
                'validateStudentAddressComplement',
                'validateStudentAddressNeighborhood',
                'validateStudentAddressNumber',
            ].sort(),
        );
    });

    it('matchesRule exige texto não vazio que case com a expressão', () => {
        expect(validators.matchesRule('abc', /^abc$/)).toBe(true);
        expect(validators.matchesRule('', /^.*$/)).toBe(false);
        expect(validators.matchesRule('abd', /^abc$/)).toBe(false);
    });

    it('não usa jQuery, window nem globais: carrega com o jQuery removido do escopo', () => {
        const scope = /** @type {Record<string, unknown>} */ (/** @type {unknown} */ (globalThis));
        const saved = { $: scope.$, jQuery: scope.jQuery };
        delete scope.$;
        delete scope.jQuery;
        try {
            expect(validators.validateCpf('52998224725').valid).toBe(true);
            expect(validators.validateCep('49015000')).toBe(true);
            expect(validators.isValidDate('15/03/1990')).toBe(true);
            expect(validators.compareSimilarName('A B C', 'A B C')).toBe(true);
        } finally {
            Object.assign(scope, saved);
        }
    });
});
