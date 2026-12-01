import { describe, expect, it } from 'vitest';
import { validateCpf } from './cpf.js';
import { loadLegacyUtil } from './testing/legacy-util.js';
import { createRandom, fakeCpf, flipOneDigit } from './testing/random.js';

const legacy = loadLegacyUtil();

/**
 * Roda o `util.js` real e o validator novo com a mesma entrada e exige o mesmo `{valid, message}`.
 *
 * @param {string} cpf
 */
function expectSameAsLegacy(cpf) {
    expect(validateCpf(cpf), `CPF ${JSON.stringify(cpf)}`).toEqual(legacy.validateCpf(cpf));
}

describe('validators/cpf.js: caracterização contra o themes/default/js/util.js', () => {
    it('as mensagens são as do legado', () => {
        expect(validateCpf('52998224725')).toEqual({ valid: true, message: 'Válido' });
        expect(validateCpf('123')).toEqual({
            valid: false,
            message: 'Informe um CPF válido. Deve possuir apenas números.',
        });
    });

    it.each([
        ['CPF válido (dígitos certos)', '52998224725'],
        ['mesmo CPF com o último dígito trocado', '52998224726'],
        ['mesmo CPF com o primeiro dígito verificador trocado', '52998224735'],
        ['vazio', ''],
        ['10 dígitos', '5299822472'],
        ['12 dígitos', '529982247250'],
        ['com pontuação', '529.982.247-25'],
        ['com letras', '5299822472a'],
        ['com espaço no fim', '52998224725 '],
        ['com quebra de linha no fim', '52998224725\n'],
        ['00000000191 (dígitos fecham, mas o legado recusa à parte)', '00000000191'],
        ['00000000000', '00000000000'],
        ['outro CPF válido (111.444.777-35)', '11144477735'],
    ])('bate com o legado: %s', (_name, cpf) => {
        expectSameAsLegacy(cpf);
    });

    it.each([
        '00000000000',
        '11111111111',
        '22222222222',
        '33333333333',
        '44444444444',
        '55555555555',
        '66666666666',
        '77777777777',
        '88888888888',
        '99999999999',
    ])('recusa a sequência repetida %s, como o legado', (cpf) => {
        expect(validateCpf(cpf).valid).toBe(false);
        expectSameAsLegacy(cpf);
    });

    it('recusa o 00000000191 mesmo com os dígitos verificadores certos', () => {
        expect(validateCpf('00000000191').valid).toBe(false);
        expectSameAsLegacy('00000000191');
    });

    it('2.000 entradas semeadas (CPFs fictícios válidos, quase válidos e ruído) dão o mesmo resultado do legado', () => {
        const random = createRandom(20261201);
        let accepted = 0;

        for (let i = 0; i < 2000; i++) {
            const kind = i % 5;
            let cpf;
            if (kind === 0) {
                cpf = fakeCpf(random);
            } else if (kind === 1) {
                cpf = flipOneDigit(random, fakeCpf(random));
            } else if (kind === 2) {
                cpf = random.digits(random.int(0, 14));
            } else if (kind === 3) {
                const digit = String(random.int(0, 9));
                cpf = digit.repeat(random.int(9, 12));
            } else {
                cpf = random.text('0123456789.- abc\n', 0, 14);
            }
            expectSameAsLegacy(cpf);
            if (validateCpf(cpf).valid) {
                accepted++;
            }
        }

        // Garante que as entradas exercitam os dois lados (nem tudo válido, nem tudo inválido).
        expect(accepted).toBeGreaterThan(300);
        expect(accepted).toBeLessThan(1700);
    });
});
