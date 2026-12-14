export const CIVIL_REGISTER_MESSAGES = Object.freeze({
    length: 'O campo, quando preenchido, deve ter 32 caracteres.',
    futureYear: 'O ano de registro da certidão nova (dígitos de 11 a 14) não pode ser posterior ao ano corrente.',
    beforeBirthday:
        'O ano de registro da certidão nova (dígitos de 11 a 14) não pode ser anterior ao ano de nascimento.',
});

/**
 * @typedef {object} CivilRegisterValidationResult
 * @property {boolean} valid
 * @property {string | null} message
 */

/**
 * Regra pura de validação da matrícula de registro civil (certidão nova, 32 dígitos).
 * Nota: `checkCivilRegisterEnrollmentNumberValidity` permanece temporariamente em
 * `app/modules/student/resources/js/form/validations.js` até o R4-STUDENT-26 (usada por `.save-student`).
 *
 * @param {string} rawValue
 * @param {{ currentYear?: number, birthday?: string }} [options]
 * @returns {CivilRegisterValidationResult}
 */
export function validateCivilRegisterNumber(rawValue, options = {}) {
    const digits = String(rawValue ?? '').replace(/\D/g, '');
    if (digits === '') {
        return { valid: true, message: null };
    }

    if (digits.length < 32) {
        return { valid: false, message: CIVIL_REGISTER_MESSAGES.length };
    }

    const currentYear = options.currentYear ?? new Date().getFullYear();
    const registerYear = Number(digits.substring(10, 14));
    if (registerYear > currentYear) {
        return { valid: false, message: CIVIL_REGISTER_MESSAGES.futureYear };
    }

    const birthdayDigits = String(options.birthday ?? '').replace(/\//g, '');
    if (birthdayDigits !== '' && birthdayDigits.length === 8) {
        const birthdayYear = Number(birthdayDigits.substring(4, 8));
        if (registerYear < birthdayYear) {
            return { valid: false, message: CIVIL_REGISTER_MESSAGES.beforeBirthday };
        }
    }

    return { valid: true, message: null };
}
