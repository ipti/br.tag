// Regras de texto e de número do cadastro (as do Educacenso e dos formulários de escola, turma, aluno e professor),
// portadas de `stringRules`, `numberRules` e das funções `validate*` de `themes/default/js/util.js`.
//
// Porte fiel: as expressões regulares são as mesmas, com os mesmos defeitos (veja o Handoff do R3-FRONT-02), com UMA
// exceção deliberada: `stringRules.personName` (issue #1311) agora termina com `$`, aceita apóstrofo e hífen e tem no
// máximo 100 caracteres no nome inteiro (a coluna `student_identification.name` é `varchar(100)`). A única diferença de
// escrita nas demais é que `\/` e `\.` dentro de um conjunto de caracteres perderam a barra (`[...\-/., ]`): o escape
// não faz nada ali (o ESLint de `frontend/` o recusa) e as expressões casam exatamente o mesmo; os testes lado a lado
// com o `util.js` provam.
import { matchesRule } from './rule.js';

/**
 * Regras de texto. Espelham `stringRules` do `util.js`.
 */
export const stringRules = Object.freeze({
    schoolName: /^[A-Z0-9°ºª\- ]{4,100}$/,
    classroomName: /^[A-Z0-9°ºª\- ?]{4,80}$/,
    // Nome de pessoa: começa com letra (com ou sem acento, maiúscula ou minúscula) e segue com letras, espaço, hífen ou
    // apóstrofo (reto ou tipográfico), até 100 caracteres. O legado não tinha `$` e aceitava qualquer sufixo (#1311).
    personName: /^[a-zA-ZÀ-ÖØ-öø-ÿ][a-zA-ZÀ-ÖØ-öø-ÿ '’-]{0,99}$/,
    email: /^(([^<>()[\]\\.,;:\s@"]+(\.[^<>()[\]\\.,;:\s@"]+)*)|(".+"))@((\[[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}\])|(([a-zA-Z\-0-9]+\.)+[a-zA-Z]{2,}))$/,
    schoolAddress: /^[A-Z0-9°ºª\-/., ]*$/,
    rg: /^[A-Z0-9°ºª\- ]{1,20}$/,
    instructorAddress: /^[A-Z0-9°ºª\-/., ]{1,100}$/,
    instructorAddressNumber: /^[A-Z0-9°ºª\-/., ]{1,10}$/,
    instructorAddressComplement: /^[A-Z0-9°ºª\-/., ]{1,20}$/,
    instructorAddressNeighborhood: /^[A-Z0-9°ºª\-/., ]{1,50}$/,
    studentAddress: /^[A-Z0-9°ºª\-/., ]{1,100}$/,
    studentAddressNumber: /^[A-Z0-9°ºª\-/., ]{1,10}$/,
    studentAddressComplement: /^[A-Z0-9°ºª\-/., ]{1,20}$/,
    studentAddressNeighborhood: /^[A-Z0-9°ºª\-/., ]{1,50}$/,
});

/**
 * Regras de número (só dígitos). Espelham `numberRules` do `util.js`.
 */
export const numberRules = Object.freeze({
    cep: /^[0-9]{8}$/,
    cpf: /^[0-9]{11}$/,
    nis: /^[0-9]{11}$/,
    cns: /^[0-9]{15}$/,
    ddd: /^[0-9]{2}$/,
    phone: /^([0-9]{8,9})$/,
    count: /^[0-9]{0,4}$/,
    num: /^[0-9]*$/,
});

/**
 * Login: ao menos 4 caracteres.
 *
 * @param {string} login
 * @returns {boolean}
 */
export function validateLogin(login) {
    return login.length >= 4;
}

/**
 * Senha: ao menos 6 caracteres.
 *
 * @param {string} password
 * @returns {boolean}
 */
export function validatePassword(password) {
    return password.length >= 6;
}

/**
 * Contagem: vazia vale; zero não vale (qualquer texto que o JavaScript compare como igual a zero, como "00", " " ou
 * "0.0"); o resto precisa ter no máximo 4 dígitos.
 *
 * @param {string} count
 * @returns {boolean}
 */
export function validateCount(count) {
    if (count.length === 0) {
        return true;
    }
    // O legado usa `count == 0`, que converte o texto em número: `Number(count) === 0` é o mesmo teste.
    if (Number(count) === 0) {
        return false;
    }

    return matchesRule(count, numberRules.count);
}

/**
 * @param {string} rg
 * @returns {boolean}
 */
export function validateRG(rg) {
    return matchesRule(rg, stringRules.rg);
}

/**
 * @param {string} name
 * @returns {boolean}
 */
export function validateSchoolName(name) {
    return matchesRule(name, stringRules.schoolName);
}

/**
 * @param {string} name
 * @returns {boolean}
 */
export function validateClassroomName(name) {
    return matchesRule(name, stringRules.classroomName);
}

/**
 * Endereço da escola: no máximo `max` caracteres e só os permitidos. Vazio não vale (a regex aceita, mas o `rule` do
 * legado exige texto não vazio).
 *
 * @param {string} address
 * @param {number} max
 * @returns {boolean}
 */
export function validateAddress(address, max) {
    return address.length <= max && matchesRule(address, stringRules.schoolAddress);
}

/**
 * @param {string} address
 * @returns {boolean}
 */
export function validateInstructorAddress(address) {
    return matchesRule(address, stringRules.instructorAddress);
}

/**
 * @param {string} number
 * @returns {boolean}
 */
export function validateInstructorAddressNumber(number) {
    return matchesRule(number, stringRules.instructorAddressNumber);
}

/**
 * @param {string} complement
 * @returns {boolean}
 */
export function validateInstructorAddressComplement(complement) {
    return matchesRule(complement, stringRules.instructorAddressComplement);
}

/**
 * @param {string} neighborhood
 * @returns {boolean}
 */
export function validateInstructorAddressNeighborhood(neighborhood) {
    return matchesRule(neighborhood, stringRules.instructorAddressNeighborhood);
}

/**
 * @param {string} address
 * @returns {boolean}
 */
export function validateStudentAddress(address) {
    return matchesRule(address, stringRules.studentAddress);
}

/**
 * @param {string} number
 * @returns {boolean}
 */
export function validateStudentAddressNumber(number) {
    return matchesRule(number, stringRules.studentAddressNumber);
}

/**
 * @param {string} complement
 * @returns {boolean}
 */
export function validateStudentAddressComplement(complement) {
    return matchesRule(complement, stringRules.studentAddressComplement);
}

/**
 * @param {string} neighborhood
 * @returns {boolean}
 */
export function validateStudentAddressNeighborhood(neighborhood) {
    return matchesRule(neighborhood, stringRules.studentAddressNeighborhood);
}

/**
 * DDD: dois dígitos.
 *
 * @param {string} ddd
 * @returns {boolean}
 */
export function validateDDD(ddd) {
    return matchesRule(ddd, numberRules.ddd);
}

/**
 * Telefone: 8 ou 9 dígitos.
 *
 * @param {string} phone
 * @returns {boolean}
 */
export function validatePhone(phone) {
    return matchesRule(phone, numberRules.phone);
}

/**
 * @param {string} email
 * @returns {boolean}
 */
export function validateEmail(email) {
    return matchesRule(email, stringRules.email);
}
