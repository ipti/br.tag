// Defeitos do `themes/default/js/util.js` que o porte preservava e que agora o validator novo CORRIGE (issues #1308 a
// #1314, decididas pelo produto). O `util.js` real foi removido no R3-FRONT-04; a cópia congelada
// (`legacy-bridge/testing/legacy/util.legacy.txt`) é o oráculo: cada bloco afirma o que o legado fazia (o defeito) e o
// que o validator novo faz hoje.
import { afterEach, describe, expect, it, vi } from 'vitest';
import { isValidDate } from './date.js';
import { stringRules } from './educacenso.js';
import * as validators from './index.js';
import { PERSON_NAME_MESSAGES, validatePersonName } from './person-name.js';
import { compareSimilarName } from './similar-name.js';
import { loadLegacyUtil } from './testing/legacy-util.js';

const legacy = loadLegacyUtil();

/**
 * Roda `validateNamePerson` do legado com o AJAX trocado por uma resposta sem nomes parecidos e devolve o que o
 * callback recebeu (`undefined` se ele não foi chamado, o que significa "nome aceito").
 *
 * @param {string} name
 * @returns {unknown[] | undefined}
 */
function runLegacyNameValidation(name) {
    const ajax = vi.spyOn($, 'ajax');
    ajax.mockReturnValue(
        /** @type {any} */ ({ success: (/** @type {(response: string) => void} */ callback) => callback('{}') }),
    );
    /** @type {unknown[] | undefined} */
    let result;
    legacy.validateNamePerson(name, (/** @type {unknown[]} */ ret) => {
        result = ret;
    });

    return result;
}

afterEach(() => {
    vi.restoreAllMocks();
});

describe('#1308: datas que não existem (31/02, 31/04, 29/02 de ano comum)', () => {
    it.each(['31/02/2020', '31/04/2020', '31/06/2020', '29/02/2019'])(
        '%s: o legado aceitava, o novo recusa',
        (date) => {
            expect(legacy.validateDate(date)).toBeTruthy();
            expect(isValidDate(date)).toBe(false);
        },
    );

    it('29/02 de ano bissexto continua valendo', () => {
        expect(isValidDate('29/02/2020')).toBe(true);
        expect(isValidDate('29/02/2000')).toBe(true);
        expect(isValidDate('29/02/1900')).toBe(false);
    });
});

describe('#1309: ano de 2 dígitos', () => {
    it.each(['15/03/90', '15/03/00', '01/01/99'])('%s: o legado aceitava, o novo recusa', (date) => {
        expect(legacy.validateDate(date)).toBeTruthy();
        expect(isValidDate(date)).toBe(false);
    });
});

describe('#1310: validateBirthdayPerson (sem chamador) deixou de existir', () => {
    it('o legado lia dd/mm/aaaa como mês/dia (recusava dia maior que 12) e fixava os anos em 1918 a 1999', () => {
        expect(legacy.validateBirthdayPerson('25/03/1990')).toBeFalsy();
        expect(legacy.validateBirthdayPerson('05/03/2000')).toBeFalsy();
    });

    it('o validator novo não exporta isValidBirthday', () => {
        expect('isValidBirthday' in validators).toBe(false);
    });
});

describe('#1311: stringRules.personName agora tem `$` no fim', () => {
    it('o legado aceitava qualquer sufixo depois das letras; o novo recusa número e símbolo', () => {
        for (const text of ['JOAO123', 'MARIA!!!', 'ANA@#$']) {
            expect(legacy.stringRules.personName.test(text), text).toBe(true);
            expect(stringRules.personName.test(text), text).toBe(false);
        }
    });

    it('e aceita hífen e apóstrofo, que são de nomes de verdade', () => {
        for (const text of ["D'Ávila", 'Jean-Paul', 'Ana Maria']) {
            expect(stringRules.personName.test(text), text).toBe(true);
        }
    });
});

describe('#1312: letra repetida (a mensagem dizia 4, o código recusava a partir de 5)', () => {
    it('o legado aceitava 4 letras iguais seguidas e recusava 5, com a mensagem de "4 vezes"', () => {
        expect(runLegacyNameValidation('MARIAAAA SILVA')).toBeUndefined();

        const refused = runLegacyNameValidation('MARIAAAAA SILVA');
        expect(refused?.[0]).toBe(false);
        expect(refused?.[1]).toBe('O nome não deve possuir a mesma letra 4 vezes seguidas.');
    });

    it('o novo recusa a partir de 4, com a mesma mensagem, e aceita 3', () => {
        expect(validatePersonName('MARIAAAA SILVA')).toMatchObject({
            valid: false,
            reason: 'repeated',
            message: 'O nome não deve possuir a mesma letra 4 vezes seguidas.',
        });
        expect(validatePersonName('MARIAAA SILVA').valid).toBe(true);
    });

    it('a contagem recomeça depois de um espaço: a mesma letra em palavras diferentes não soma', () => {
        expect(validatePersonName('AAA AAA AAA').valid).toBe(true);
    });
});

describe('#1313: mensagem de nome e espaço duplo', () => {
    const UPPERCASE_MESSAGE =
        'O campo aceita somente caracteres maiúsculos de A a Z, sem cedilhas e/ou acentos. Tamanho mínimo: 1.';

    it('o legado aceitava minúsculas e acentos, mas a mensagem dizia "só maiúsculas sem acento"', () => {
        expect(runLegacyNameValidation('João da Silva')).toBeUndefined();
        expect(runLegacyNameValidation('123 456')?.[1]).toBe(UPPERCASE_MESSAGE);
    });

    it('o novo aceita minúsculas e acentos e a mensagem descreve o que a regra aceita', () => {
        expect(validatePersonName('João da Silva').valid).toBe(true);
        expect(PERSON_NAME_MESSAGES.invalid).toBe(
            'O campo aceita somente letras (com ou sem acento), espaço, hífen e apóstrofo, e cada palavra deve começar com uma letra.',
        );
        expect(validatePersonName('MARIA 2 SILVA')).toMatchObject({ valid: false, reason: 'invalid' });
    });

    it('o legado respondia ao espaço duplo com a mensagem de "maiúsculos"; o novo normaliza os espaços', () => {
        for (const name of ['MARIA  SILVA', 'MARIA     SILVA']) {
            expect(runLegacyNameValidation(name)?.[1], name).toBe(UPPERCASE_MESSAGE);
            expect(validatePersonName(name), name).toMatchObject({ valid: true, normalized: 'MARIA SILVA' });
        }
    });
});

describe('#1314: compareSimilarName vazava as globais name_test_1 e name_test_2 no legado', () => {
    it('o legado deixava as globais depois de chamar; o validator novo não (o util.js saiu no R3-FRONT-04)', () => {
        const scope = /** @type {Record<string, unknown>} */ (/** @type {unknown} */ (globalThis));
        delete scope.name_test_1;
        delete scope.name_test_2;

        compareSimilarName('MARIA DA SILVA', 'MARIA DA SILVA');
        expect('name_test_1' in scope).toBe(false);

        legacy.compareSimilarName('MARIA DA SILVA', 'MARIA DA SILVA');
        expect(scope.name_test_1).toEqual(['MARIA', 'DA', 'SILVA']);
        expect(scope.name_test_2).toEqual(['MARIA', 'DA', 'SILVA']);
    });
});
