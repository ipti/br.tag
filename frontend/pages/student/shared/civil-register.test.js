import { describe, expect, it } from 'vitest';
import { CIVIL_REGISTER_MESSAGES, validateCivilRegisterNumber } from './civil-register.js';

describe('student/shared/civil-register.js', () => {
    it('aceita campo vazio ou matrícula válida de 32 dígitos', () => {
        expect(validateCivilRegisterNumber('')).toEqual({ valid: true, message: null });
        expect(
            validateCivilRegisterNumber('123456.01.55.2020.1.00001.001.0000001-12', {
                currentYear: 2026,
                birthday: '15/03/2015',
            }),
        ).toEqual({ valid: true, message: null });
    });

    it('rejeita matrícula com menos de 32 dígitos', () => {
        expect(validateCivilRegisterNumber('123456.01.55.2020')).toEqual({
            valid: false,
            message: CIVIL_REGISTER_MESSAGES.length,
        });
    });

    it('rejeita ano posterior ao corrente e ano anterior ao nascimento', () => {
        expect(
            validateCivilRegisterNumber('123456.01.55.2030.1.00001.001.0000001-12', {
                currentYear: 2026,
                birthday: '15/03/2015',
            }),
        ).toEqual({ valid: false, message: CIVIL_REGISTER_MESSAGES.futureYear });

        expect(
            validateCivilRegisterNumber('123456.01.55.2010.1.00001.001.0000001-12', {
                currentYear: 2026,
                birthday: '15/03/2015',
            }),
        ).toEqual({ valid: false, message: CIVIL_REGISTER_MESSAGES.beforeBirthday });
    });
});
