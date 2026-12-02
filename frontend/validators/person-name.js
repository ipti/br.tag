// Validação do nome de pessoa (aluno, responsável), sem a parte que fala com o servidor (nomes parecidos). Substitui a
// checagem de `validateNamePerson` do `themes/default/js/util.js`, com as correções das issues #1311, #1312 e #1313
// (decididas pelo produto):
//  - o nome aceita letras com ou sem acento, maiúsculas ou minúsculas, espaço, hífen e apóstrofo (como a regra já fazia),
//    mas agora recusa número e símbolo no meio ou no fim (a expressão não tinha `$`);
//  - o limite de letra repetida é o da mensagem: recusa 4 iguais seguidas (o código recusava só a partir de 5);
//  - espaço duplo (e tabulação) entre as palavras é normalizado antes de validar, em vez de cair na mensagem de letras;
//  - a mensagem de caractere inválido descreve o que a regra aceita (antes falava em "maiúsculos de A a Z").
import { matchesRule } from './rule.js';
import { stringRules } from './educacenso.js';

/** Quantas letras iguais seguidas são recusadas (4 ou mais). */
export const REPEATED_LETTERS_LIMIT = 4;

/** Mensagens mostradas ao usuário. */
export const PERSON_NAME_MESSAGES = Object.freeze({
    invalid:
        'O campo aceita somente letras (com ou sem acento), espaço, hífen e apóstrofo, e cada palavra deve começar com uma letra.',
    noSurname: 'Nome sem sobrenome.',
    repeated: `O nome não deve possuir a mesma letra ${REPEATED_LETTERS_LIMIT} vezes seguidas.`,
});

/** Cada palavra tem de começar com letra (a regra do nome inteiro só olha a primeira). */
const WORD_START = /^[a-zA-ZÀ-ÖØ-öø-ÿ]/;

/**
 * @typedef {object} PersonNameCheck
 * @property {boolean} valid
 * @property {'invalid' | 'noSurname' | 'repeated' | null} reason o primeiro problema, na ordem: caractere, sobrenome, repetição
 * @property {string | null} message a mensagem do problema (`null` se válido)
 * @property {string} normalized o nome sem espaços nas pontas e com um espaço só entre as palavras
 */

/**
 * @param {string} normalized
 * @returns {boolean} há `REPEATED_LETTERS_LIMIT` ou mais caracteres iguais seguidos
 */
function hasRepeatedRun(normalized) {
    let previous = null;
    let run = 0;
    // Por posição (unidade UTF-16), como o legado: `for...of` leria pontos de código.
    for (let i = 0; i < normalized.length; i++) {
        const letter = normalized[i];
        if (letter === previous) {
            run++;
        } else {
            previous = letter;
            run = 1;
        }
        if (run >= REPEATED_LETTERS_LIMIT) {
            return true;
        }
    }

    return false;
}

/**
 * Confere o nome na ordem do formulário: caracteres, sobrenome, letra repetida. Devolve só o primeiro problema.
 *
 * @param {string} name
 * @returns {PersonNameCheck}
 */
export function validatePersonName(name) {
    const normalized = name.trim().replace(/\s+/g, ' ');
    const words = normalized === '' ? [] : normalized.split(' ');

    /**
     * @param {'invalid' | 'noSurname' | 'repeated'} reason
     * @returns {PersonNameCheck}
     */
    const fail = (reason) => ({ valid: false, reason, message: PERSON_NAME_MESSAGES[reason], normalized });

    if (!matchesRule(normalized, stringRules.personName) || !words.every((word) => WORD_START.test(word))) {
        return fail('invalid');
    }
    if (words.length < 2) {
        return fail('noSurname');
    }
    if (hasRepeatedRun(normalized)) {
        return fail('repeated');
    }

    return { valid: true, reason: null, message: null, normalized };
}
