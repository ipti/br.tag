// Validators puros do cadastro (R3-FRONT-02). Nomes estáveis: o R3-FRONT-04 os liga aos nomes globais antigos do
// `themes/default/js/util.js` (por exemplo `validateDate` → `isValidDate`).
export { matchesRule } from './rule.js';
export { dateRules, isValidDate, isValidTime, isValidYear, stringToDate } from './date.js';
export {
    normalizePersonName,
    PERSON_NAME_MESSAGES,
    REPEATED_LETTERS_LIMIT,
    validatePersonName,
} from './person-name.js';
export { validateCpf } from './cpf.js';
export { validateCep } from './cep.js';
export { validateNis } from './nis.js';
export { validateCns } from './cns.js';
export { compareSimilarName } from './similar-name.js';
export {
    stringRules,
    numberRules,
    validateLogin,
    validatePassword,
    validateCount,
    validateRG,
    validateSchoolName,
    validateClassroomName,
    validateAddress,
    validateInstructorAddress,
    validateInstructorAddressNumber,
    validateInstructorAddressComplement,
    validateInstructorAddressNeighborhood,
    validateStudentAddress,
    validateStudentAddressNumber,
    validateStudentAddressComplement,
    validateStudentAddressNeighborhood,
    validateDDD,
    validatePhone,
    validateEmail,
} from './educacenso.js';
