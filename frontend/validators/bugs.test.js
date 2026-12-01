// Defeitos do `themes/default/js/util.js` que o porte preserva de propósito (o card manda NÃO corrigir). Para cada
// um: o teste de caracterização afirma o comportamento ATUAL, com o validator novo e o legado lado a lado, e um
// `it.todo('Bug: ...')` guarda o comportamento esperado para quando houver decisão de produto. Cada defeito está
// descrito, com o esperado, na lista de issues sugeridas do Handoff do R3-FRONT-02.
import { afterEach, describe, expect, it, vi } from 'vitest';
import { isValidBirthday, isValidDate } from './date.js';
import { compareSimilarName } from './similar-name.js';
import { stringRules } from './educacenso.js';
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

describe('defeito 1: isValidDate aceita datas que não existem (31/02, 31/04, 29/02 de ano comum)', () => {
    it.each(['31/02/2020', '31/04/2020', '31/06/2020', '29/02/2019'])('%s passa, no novo e no legado', (date) => {
        expect(isValidDate(date)).toBe(true);
        expect(legacy.validateDate(date)).toBeTruthy();
    });

    it.todo(
        'Bug #1308: isValidDate deve recusar datas que não existem no calendário (31/02, 31/04, 29/02 em ano não bissexto)',
    );
});

describe('defeito 2: isValidDate aceita ano de 2 dígitos', () => {
    it.each(['15/03/90', '15/03/00', '01/01/99'])('%s passa, no novo e no legado', (date) => {
        expect(isValidDate(date)).toBe(true);
        expect(legacy.validateDate(date)).toBeTruthy();
    });

    it.todo(
        'Bug #1309: isValidDate deve exigir ano de 4 dígitos (ou o formulário deve completar o século de forma definida)',
    );
});

describe('defeito 3: isValidBirthday depende de como o navegador lê "dd/mm/aaaa"', () => {
    it('recusa qualquer dia maior que 12 (o navegador lê mês/dia e devolve data inválida), no novo e no legado', () => {
        for (const date of ['13/03/1990', '25/03/1990', '31/01/1990']) {
            expect(isValidBirthday(date), date).toBe(false);
            expect(legacy.validateBirthdayPerson(date), date).toBeFalsy();
        }
    });

    it('aceita dia até 12 (trocando dia e mês; só o ano é lido), no novo e no legado', () => {
        for (const date of ['05/03/1990', '12/12/1990', '01/01/1918']) {
            expect(isValidBirthday(date), date).toBe(true);
            expect(legacy.validateBirthdayPerson(date), date).toBeTruthy();
        }
    });

    it('limita o ano a 1918 a 1999, fixo no código, no novo e no legado', () => {
        for (const date of ['05/03/1917', '05/03/2000', '05/03/2020']) {
            expect(isValidBirthday(date), date).toBe(false);
            expect(legacy.validateBirthdayPerson(date), date).toBeFalsy();
        }
    });

    it.todo(
        'Bug #1310: isValidBirthday deve ler dd/mm/aaaa sem depender do navegador (aceitar 25/03/1990) e ter a faixa de anos decidida pelo produto',
    );
});

describe('defeito 4: stringRules.personName não tem `$` no fim', () => {
    it('aceita qualquer sufixo depois das letras, no novo e no legado', () => {
        for (const text of ['JOAO123', 'MARIA!!!', 'ANA@#$']) {
            expect(stringRules.personName.test(text), text).toBe(true);
            expect(legacy.stringRules.personName.test(text), text).toBe(true);
        }
    });

    it('a única recusa é não começar com letra ou espaço, no novo e no legado', () => {
        for (const text of ['123JOAO', '@MARIA', '']) {
            expect(stringRules.personName.test(text), text).toBe(false);
            expect(legacy.stringRules.personName.test(text), text).toBe(false);
        }
    });

    it.todo('Bug #1311: personName deve terminar com `$` (recusar números e símbolos depois das letras)');
});

describe('defeito 5: validateNamePerson conta "4 vezes" mas recusa a partir de 5 (`until4 > 4`)', () => {
    it('aceita a mesma letra 4 vezes seguidas e recusa 5, com a mensagem de "4 vezes" (legado, com AJAX trocado)', () => {
        expect(runLegacyNameValidation('MARIAAAA SILVA')).toBeUndefined();

        const refused = runLegacyNameValidation('MARIAAAAA SILVA');
        expect(refused?.[0]).toBe(false);
        expect(refused?.[1]).toBe('O nome não deve possuir a mesma letra 4 vezes seguidas.');
    });

    it('a contagem recomeça depois de um espaço: a mesma letra em palavras diferentes não soma', () => {
        expect(runLegacyNameValidation('AAAA AAAA AAAA')).toBeUndefined();
    });

    it.todo(
        'Bug #1312: a regra deve recusar 4 letras iguais seguidas, como a mensagem diz (hoje `until4 > 4` recusa só a partir de 5)',
    );
});

describe('defeito 6: a mensagem de nome fala em "maiúsculos de A a Z", mas a regra aceita minúsculas e acentos', () => {
    it('aceita minúsculas e acentos (legado, com AJAX trocado)', () => {
        expect(runLegacyNameValidation('João da Silva')).toBeUndefined();
    });

    const UPPERCASE_MESSAGE =
        'O campo aceita somente caracteres maiúsculos de A a Z, sem cedilhas e/ou acentos. Tamanho mínimo: 1.';

    it('a mensagem aparece quando alguma palavra do nome não começa com letra (não só a primeira)', () => {
        for (const name of ['123 456', 'MARIA 2 SILVA']) {
            const refused = runLegacyNameValidation(name);
            expect(refused?.[0], name).toBe(false);
            expect(refused?.[1], name).toBe(UPPERCASE_MESSAGE);
        }
    });

    it('espaço duplo entre as palavras (erro comum de digitação) recebe a mesma mensagem de "maiúsculos", e não a do espaço', () => {
        // `trim().split(' ')` gera uma palavra vazia entre os dois espaços, e a regra recusa palavra vazia. A checagem
        // de letra repetida (defeito 5) nem chega a rodar.
        for (const name of ['MARIA  SILVA', 'MARIA     SILVA']) {
            const refused = runLegacyNameValidation(name);
            expect(refused?.[0], name).toBe(false);
            expect(refused?.[1], name).toBe(UPPERCASE_MESSAGE);
        }
    });

    it.todo(
        'Bug #1313: a mensagem (ou a regra) deve ser alinhada: hoje a mensagem exige maiúsculas sem acento e a regra aceita minúsculas e acentuadas',
    );
    it.todo(
        'Bug #1313: espaço duplo entre as palavras deve ter mensagem própria (hoje recebe a de "maiúsculos de A a Z")',
    );
});

describe('defeito 7: compareSimilarName vaza as globais name_test_1 e name_test_2 no legado', () => {
    it('o legado deixa as globais depois de chamar; o validator novo não', () => {
        const scope = /** @type {Record<string, unknown>} */ (/** @type {unknown} */ (globalThis));
        delete scope.name_test_1;
        delete scope.name_test_2;

        compareSimilarName('MARIA DA SILVA', 'MARIA DA SILVA');
        expect('name_test_1' in scope).toBe(false);

        legacy.compareSimilarName('MARIA DA SILVA', 'MARIA DA SILVA');
        expect(scope.name_test_1).toEqual(['MARIA', 'DA', 'SILVA']);
        expect(scope.name_test_2).toEqual(['MARIA', 'DA', 'SILVA']);
    });

    it.todo(
        'Bug #1314: o legado deve declarar name_test_1 e name_test_2 como locais (o R3-FRONT-04 troca o util.js pela ponte, que usa o validator novo)',
    );
});
