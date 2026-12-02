import { describe, expect, it } from 'vitest';
import cep from './cep.js?raw';
import cns from './cns.js?raw';
import cpf from './cpf.js?raw';
import date from './date.js?raw';
import educacenso from './educacenso.js?raw';
import * as validators from './index.js';
import nis from './nis.js?raw';
import personName from './person-name.js?raw';
import rule from './rule.js?raw';
import similarName from './similar-name.js?raw';

/** O texto de cada módulo de produção (os testes e o `testing/` ficam de fora). */
const PRODUCTION_SOURCES = {
    cep,
    cns,
    cpf,
    date,
    educacenso,
    nis,
    'person-name': personName,
    rule,
    'similar-name': similarName,
};

describe('validators/index.js', () => {
    it.each(Object.entries(PRODUCTION_SOURCES))(
        '%s.js não usa jQuery, window, document, console nem Math.random (o contrato do card)',
        (_name, source) => {
            // Tira os comentários: o texto deles pode citar `window`, `$` e afins.
            const code = source.replaceAll(/\/\*[\s\S]*?\*\//g, '').replaceAll(/^\s*\/\/.*$/gm, '');

            expect(code).not.toMatch(/\bwindow\b|\bdocument\b|\bglobalThis\b|\bjQuery\b|\$\(|\bconsole\b|Math\.random/);
        },
    );

    it('exporta os nomes estáveis que o R3-FRONT-04 vai ligar aos globais do util.js', () => {
        expect(Object.keys(validators).sort()).toEqual(
            [
                'PERSON_NAME_MESSAGES',
                'REPEATED_LETTERS_LIMIT',
                'compareSimilarName',
                'dateRules',
                'isValidDate',
                'isValidTime',
                'isValidYear',
                'matchesRule',
                'normalizePersonName',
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
                'validatePersonName',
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
