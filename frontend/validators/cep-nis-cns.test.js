import { describe, expect, it } from 'vitest';
import { validateCep } from './cep.js';
import { validateCns } from './cns.js';
import { validateNis } from './nis.js';
import { loadLegacyUtil } from './testing/legacy-util.js';
import { createRandom, fakeCns, fakeNis, flipOneDigit } from './testing/random.js';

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

describe('validators/cep.js: caracterização contra o themes/default/js/util.js', () => {
    it.each([
        ['CEP válido', '49000000'],
        ['outro CEP válido', '49015000'],
        ['00000000 (todos iguais)', '00000000'],
        ['11111111 (todos iguais)', '11111111'],
        ['99999999', '99999999'],
        ['7 dígitos', '4900000'],
        ['9 dígitos', '490000000'],
        ['com hífen', '49015-000'],
        ['com letra', '4901500a'],
        ['vazio', ''],
        ['um dígito só', '4'],
        ['8 dígitos iguais exceto o último', '11111112'],
        ['com quebra de linha no fim', '49015000\n'],
    ])('bate com o legado: %s', (_name, cep) => {
        expectSame(cep, legacy.validateCEP(cep), validateCep(cep));
    });

    it('2.000 CEPs semeados dão o mesmo resultado do legado', () => {
        const random = createRandom(20261201);
        let accepted = 0;
        for (let i = 0; i < 2000; i++) {
            const kind = i % 4;
            let cep;
            if (kind === 0) {
                cep = random.digits(8);
            } else if (kind === 1) {
                cep = String(random.int(0, 9)).repeat(random.int(6, 10));
            } else if (kind === 2) {
                cep = random.digits(random.int(0, 11));
            } else {
                cep = random.text('0123456789- a', 0, 10);
            }
            expectSame(cep, legacy.validateCEP(cep), validateCep(cep));
            if (validateCep(cep)) {
                accepted++;
            }
        }

        // Garante que as entradas exercitam os dois lados (nem tudo válido, nem tudo inválido).
        expect(accepted).toBeGreaterThan(300);
        expect(accepted).toBeLessThan(1700);
    });
});

describe('validators/nis.js: caracterização contra o themes/default/js/util.js', () => {
    it.each([
        ['NIS de 11 dígitos', '12345678901'],
        ['10 dígitos', '1234567890'],
        ['12 dígitos', '123456789012'],
        ['14 dígitos', '12345678901234'],
        ['15 dígitos', '123456789012345'],
        ['16 dígitos', '1234567890123456'],
        ['11 dígitos iguais (só o tamanho conta)', '00000000000'],
        ['com letra', '1234567890a'],
        ['vazio', ''],
        ['com pontuação', '123.45678.90-1'],
    ])('bate com o legado: %s', (_name, nis) => {
        expectSame(nis, legacy.validateNis(nis), validateNis(nis));
    });

    it('2.000 NIS semeados (fictícios, quase válidos e ruído) dão o mesmo resultado do legado', () => {
        const random = createRandom(20261202);
        let accepted = 0;
        for (let i = 0; i < 2000; i++) {
            const kind = i % 4;
            let nis;
            if (kind === 0) {
                nis = fakeNis(random);
            } else if (kind === 1) {
                nis = flipOneDigit(random, fakeNis(random)) + random.digits(random.int(0, 1));
            } else if (kind === 2) {
                nis = random.digits(random.int(0, 16));
            } else {
                nis = random.text('0123456789.-a', 0, 13);
            }
            expectSame(nis, legacy.validateNis(nis), validateNis(nis));
            if (validateNis(nis)) {
                accepted++;
            }
        }

        expect(accepted).toBeGreaterThan(300);
        expect(accepted).toBeLessThan(1700);
    });
});

describe('validators/cns.js: caracterização contra o themes/default/js/util.js', () => {
    it.each([
        ['CNS de 15 dígitos', '123456789012345'],
        ['10 dígitos', '1234567890'],
        ['11 dígitos', '12345678901'],
        ['14 dígitos', '12345678901234'],
        ['16 dígitos', '1234567890123456'],
        ['15 dígitos iguais (só o tamanho conta)', '000000000000000'],
        ['com letra', '12345678901234a'],
        ['vazio', ''],
    ])('bate com o legado: %s', (_name, cns) => {
        expectSame(cns, legacy.validateCns(cns), validateCns(cns));
    });

    it('2.000 CNS semeados dão o mesmo resultado do legado', () => {
        const random = createRandom(20261203);
        let accepted = 0;
        for (let i = 0; i < 2000; i++) {
            const kind = i % 4;
            let cns;
            if (kind === 0) {
                cns = fakeCns(random);
            } else if (kind === 1) {
                cns = fakeCns(random).slice(0, random.int(10, 14));
            } else if (kind === 2) {
                cns = random.digits(random.int(0, 17));
            } else {
                cns = random.text('0123456789 a', 0, 16);
            }
            expectSame(cns, legacy.validateCns(cns), validateCns(cns));
            if (validateCns(cns)) {
                accepted++;
            }
        }

        expect(accepted).toBeGreaterThan(300);
        expect(accepted).toBeLessThan(1700);
    });
});
