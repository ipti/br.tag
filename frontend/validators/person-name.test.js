import { describe, expect, it } from 'vitest';
import {
    normalizePersonName,
    PERSON_NAME_MESSAGES,
    REPEATED_LETTERS_LIMIT,
    validatePersonName,
} from './person-name.js';

describe('validators/person-name.js: normalizePersonName', () => {
    it.each([
        ['  MARIA   DA\tSILVA  ', 'MARIA DA SILVA'],
        ['MARIA DA SILVA', 'MARIA DA SILVA'],
        ['   ', ''],
        ['', ''],
    ])('%j vira %j', (input, expected) => {
        expect(normalizePersonName(input)).toBe(expected);
    });
});

describe('validators/person-name.js: validatePersonName', () => {
    it.each([
        ['MARIA DA SILVA'],
        ['João da Silva'],
        ['maria souza'],
        ["Ana D'Ávila"],
        ['Jean-Paul Sartre'],
        ['Ana Maria de Jesus Çalves'],
        ['  JOAO PEREIRA  '],
        ['JOAO\tPEREIRA'],
    ])('%j é válido', (name) => {
        expect(validatePersonName(name)).toMatchObject({ valid: true, reason: null, message: null });
    });

    it.each([
        ['JOAO123 SILVA'],
        ['MARIA!!! SILVA'],
        ['ANA@#$ LIMA'],
        ['123JOAO SILVA'],
        ['@MARIA SILVA'],
        ['MARIA 2 SILVA'],
        ['MARIA -SILVA'],
        ["MARIA 'SILVA"],
        ['jo@o 1'],
        [''],
        ['   '],
        ['A'.repeat(51) + ' ' + 'B'.repeat(50)],
    ])('%j recusa por caractere inválido, com a mensagem que descreve a regra', (name) => {
        expect(validatePersonName(name)).toMatchObject({
            valid: false,
            reason: 'invalid',
            message: PERSON_NAME_MESSAGES.invalid,
        });
    });

    it('nome de 100 caracteres vale e de 101 não (a coluna é varchar(100))', () => {
        expect(validatePersonName('AB '.repeat(33) + 'C').valid).toBe(true);
        expect(validatePersonName('AB '.repeat(33) + 'CD').valid).toBe(false);
    });

    it('uma palavra só: nome sem sobrenome', () => {
        expect(validatePersonName('JOAO')).toMatchObject({
            valid: false,
            reason: 'noSurname',
            message: 'Nome sem sobrenome.',
        });
        expect(validatePersonName('  JOAO  ').reason).toBe('noSurname');
    });

    it(`${REPEATED_LETTERS_LIMIT} letras iguais seguidas recusam; ${REPEATED_LETTERS_LIMIT - 1} passam`, () => {
        expect(validatePersonName('JOAOOOO PEREIRA')).toMatchObject({ valid: false, reason: 'repeated' });
        expect(validatePersonName('JOAOOO PEREIRA').valid).toBe(true);
        expect(validatePersonName('JOAO PEREIRAAAA').reason).toBe('repeated');
    });

    it('a contagem de repetição recomeça depois do espaço', () => {
        expect(validatePersonName('AAA AAA AAA AAA').valid).toBe(true);
    });

    it('espaços nas pontas e espaço duplo (ou tabulação) entre as palavras são normalizados', () => {
        expect(validatePersonName('  MARIA   DA \t SILVA  ')).toMatchObject({
            valid: true,
            normalized: 'MARIA DA SILVA',
        });
        expect(validatePersonName('MARIA  SILVA').normalized).toBe('MARIA SILVA');
    });

    it('a ordem dos problemas é a do formulário: caractere, sobrenome, repetição', () => {
        expect(validatePersonName('J0AO').reason).toBe('invalid');
        expect(validatePersonName('JOAOOOO').reason).toBe('noSurname');
        expect(validatePersonName('JOAOOOO PEREIRA').reason).toBe('repeated');
    });

    it('a mensagem de repetição cita o limite', () => {
        expect(PERSON_NAME_MESSAGES.repeated).toBe(
            `O nome não deve possuir a mesma letra ${REPEATED_LETTERS_LIMIT} vezes seguidas.`,
        );
    });
});
