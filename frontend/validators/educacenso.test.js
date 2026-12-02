import { describe, expect, it } from 'vitest';
import {
    numberRules,
    stringRules,
    validateAddress,
    validateClassroomName,
    validateCount,
    validateDDD,
    validateEmail,
    validateInstructorAddress,
    validateInstructorAddressComplement,
    validateInstructorAddressNeighborhood,
    validateInstructorAddressNumber,
    validateLogin,
    validatePassword,
    validatePhone,
    validateRG,
    validateSchoolName,
    validateStudentAddress,
    validateStudentAddressComplement,
    validateStudentAddressNeighborhood,
    validateStudentAddressNumber,
} from './educacenso.js';
import { loadLegacyUtil } from './testing/legacy-util.js';
import { ADDRESS_ALPHABET, NAME_ALPHABET, createRandom } from './testing/random.js';

const legacy = loadLegacyUtil();

/**
 * @param {string} label
 * @param {unknown} legacyResult
 * @param {boolean} newResult
 */
function expectSame(label, legacyResult, newResult) {
    expect(typeof newResult, label).toBe('boolean');
    expect(newResult, label).toBe(Boolean(legacyResult));
}

/** Os validators de texto que só recebem a string: o nome do legado e o validator novo. */
const TEXT_VALIDATORS = /** @type {Array<[string, (value: string) => boolean]>} */ ([
    ['validateRG', validateRG],
    ['validateSchoolName', validateSchoolName],
    ['validateClassroomName', validateClassroomName],
    ['validateInstructorAddress', validateInstructorAddress],
    ['validateInstructorAddressNumber', validateInstructorAddressNumber],
    ['validateInstructorAddressComplement', validateInstructorAddressComplement],
    ['validateInstructorAddressNeighborhood', validateInstructorAddressNeighborhood],
    ['validateStudentAddress', validateStudentAddress],
    ['validateStudentAddressNumber', validateStudentAddressNumber],
    ['validateStudentAddressComplement', validateStudentAddressComplement],
    ['validateStudentAddressNeighborhood', validateStudentAddressNeighborhood],
    ['validateDDD', validateDDD],
    ['validatePhone', validatePhone],
    ['validateEmail', validateEmail],
    ['validateLogin', validateLogin],
    ['validatePassword', validatePassword],
    ['validateCount', validateCount],
]);

/**
 * A função do legado com esse nome, tipada.
 *
 * @param {string} name
 * @returns {(value: string) => unknown}
 */
function legacyFunction(name) {
    return /** @type {(value: string) => unknown} */ (
        /** @type {Record<string, unknown>} */ (/** @type {unknown} */ (legacy))[name]
    );
}

/**
 * Tira só os escapes `\/` e `\.` que estão DENTRO de um conjunto de caracteres `[...]`: ali eles não fazem nada, e o
 * porte novo os escreve sem a barra. Fora de um conjunto o `\.` é diferente de `.`, então não é tocado: se alguém
 * trocar um `\.` do e-mail por `.`, a comparação das regras reprova.
 *
 * @param {RegExp} pattern
 * @returns {string}
 */
function withoutUselessEscapes(pattern) {
    return pattern.source.replaceAll(/\[(?:\\.|[^\]\\])*\]/g, (characterClass) =>
        characterClass.replaceAll(/\\([/.])/g, '$1'),
    );
}

/**
 * @param {Readonly<Record<string, RegExp>>} newRules
 * @param {Record<string, RegExp>} legacyRules
 * @param {string[]} [intentionalDifferences] regras que mudaram de propósito (têm de ser diferentes das do legado)
 */
function expectSameRules(newRules, legacyRules, intentionalDifferences = []) {
    expect(Object.keys(newRules).sort()).toEqual(Object.keys(legacyRules).sort());
    for (const [name, pattern] of Object.entries(legacyRules)) {
        if (intentionalDifferences.includes(name)) {
            expect(withoutUselessEscapes(newRules[name]), name).not.toBe(withoutUselessEscapes(pattern));
            continue;
        }
        expect(withoutUselessEscapes(newRules[name]), name).toBe(withoutUselessEscapes(pattern));
    }
}

describe('validators/educacenso.js: caracterização contra o themes/default/js/util.js', () => {
    it('stringRules e numberRules têm as mesmas regras do legado (só os escapes inúteis mudam de escrita)', () => {
        // personName mudou de propósito (issue #1311): ver o describe de personName abaixo.
        expectSameRules(stringRules, legacy.stringRules, ['personName']);
        expectSameRules(numberRules, legacy.numberRules);
    });

    describe('stringRules.personName (issue #1311: tem $, aceita apóstrofo e hífen)', () => {
        it.each(['JOAO', 'João da Silva', 'maria', "D'Ávila", 'Jean-Paul', 'Ana Maria', 'ÀÉÎÕÜ çñ', 'A'])(
            'aceita %j',
            (text) => {
                expect(stringRules.personName.test(text)).toBe(true);
            },
        );

        it.each(['JOAO123', 'MARIA!!!', 'ANA@#$', '123JOAO', '@MARIA', '-JOAO', "'JOAO", '', ' JOAO', 'A'.repeat(101)])(
            'recusa %j',
            (text) => {
                expect(stringRules.personName.test(text)).toBe(false);
            },
        );

        it('o legado (congelado) aceitava qualquer sufixo depois das letras', () => {
            expect(legacy.stringRules.personName.test('JOAO123')).toBe(true);
            expect(legacy.stringRules.personName.test('MARIA!!!')).toBe(true);
        });
    });

    describe('tabelas à mão', () => {
        it.each([
            ['validateSchoolName', 'ESCOLA MUNICIPAL JOAO PAULO'],
            ['validateSchoolName', 'ESC'],
            ['validateSchoolName', 'ESCOLA com minúsculas'],
            ['validateSchoolName', 'ESCOLA 1º ANO - TURNO'],
            ['validateClassroomName', 'TURMA 1º ANO A?'],
            ['validateClassroomName', 'AB'],
            ['validateRG', 'MG-12.345.678'],
            ['validateRG', '12345678'],
            ['validateRG', 'A'.repeat(21)],
            ['validateInstructorAddress', 'RUA DAS FLORES, 123'],
            ['validateInstructorAddressNumber', '12345678901'],
            ['validateInstructorAddressComplement', 'APTO 12 BLOCO B'],
            ['validateInstructorAddressNeighborhood', 'CENTRO'],
            ['validateStudentAddress', 'AV. BRASIL/NORTE'],
            ['validateStudentAddressNumber', 'S/N'],
            ['validateStudentAddressComplement', 'casa'],
            ['validateStudentAddressNeighborhood', 'BAIRRO NOVO'],
            ['validateDDD', '79'],
            ['validateDDD', '7'],
            ['validateDDD', '079'],
            ['validatePhone', '999999999'],
            ['validatePhone', '99999999'],
            ['validatePhone', '9999999'],
            ['validatePhone', '9999999999'],
            ['validateEmail', 'maria@exemplo.com.br'],
            ['validateEmail', 'maria@exemplo'],
            ['validateEmail', '@exemplo.com'],
            ['validateEmail', 'maria silva@exemplo.com'],
            ['validateEmail', '"maria silva"@exemplo.com'],
            ['validateEmail', 'maria@[192.168.0.1]'],
            ['validateLogin', 'abc'],
            ['validateLogin', 'abcd'],
            ['validatePassword', 'abcde'],
            ['validatePassword', 'abcdef'],
            ['validateCount', ''],
            ['validateCount', '0'],
            ['validateCount', '00'],
            ['validateCount', ' '],
            ['validateCount', '0x0'],
            ['validateCount', '0.0'],
            ['validateCount', '1'],
            ['validateCount', '9999'],
            ['validateCount', '10000'],
            ['validateCount', '12a'],
        ])('%s(%j) bate com o legado', (name, input) => {
            const validator = TEXT_VALIDATORS.find(([candidate]) => candidate === name)?.[1];
            if (validator === undefined) {
                throw new Error(`Validator ${name} não está na tabela.`);
            }
            expectSame(`${name}(${JSON.stringify(input)})`, legacyFunction(name)(input), validator(input));
        });

        it.each([
            ['endereço dentro do limite', 'RUA A, 10', 100],
            ['endereço no limite exato', 'A'.repeat(10), 10],
            ['endereço acima do limite', 'A'.repeat(11), 10],
            ['endereço vazio (a regra aceita, o rule do legado não)', '', 100],
            ['endereço com minúsculas', 'rua a', 100],
            ['endereço com caracteres permitidos', 'AV. 7/9, N° 1', 100],
        ])('validateAddress: %s', (_name, address, max) => {
            expectSame(address, legacy.validateAddress(address, max), validateAddress(address, max));
        });
    });

    describe('entradas semeadas (2.000 por validator)', () => {
        it.each(TEXT_VALIDATORS)('%s dá o mesmo resultado do legado', (name, validator) => {
            const random = createRandom(20261204);
            const legacyFn = legacyFunction(name);

            for (let i = 0; i < 2000; i++) {
                const kind = i % 5;
                let input;
                if (kind === 0) {
                    input = random.text(ADDRESS_ALPHABET, 0, 105);
                } else if (kind === 1) {
                    input = random.text(NAME_ALPHABET, 0, 60);
                } else if (kind === 2) {
                    input = random.digits(random.int(0, 12));
                } else if (kind === 3) {
                    input = `${random.text('abcXYZ.-_', 1, 8)}@${random.text('abc.-', 0, 8)}.${random.text('abcde', 0, 4)}`;
                } else {
                    input = random.text('0123456789 x.', 0, 6);
                }
                expectSame(`${name}(${JSON.stringify(input)})`, legacyFn(input), validator(input));
            }
        });

        it('validateAddress dá o mesmo resultado do legado', () => {
            const random = createRandom(20261205);
            for (let i = 0; i < 2000; i++) {
                const address = random.text(ADDRESS_ALPHABET, 0, 40);
                const max = random.pick([5, 10, 20, 100]);
                expectSame(address, legacy.validateAddress(address, max), validateAddress(address, max));
            }
        });
    });
});
