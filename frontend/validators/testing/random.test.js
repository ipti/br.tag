import { describe, expect, it } from 'vitest';
import { createRandom, fakeCns, fakeCpf, fakeNis, flipOneDigit } from './random.js';
import { validateCpf } from '../cpf.js';

describe('testing/random.js: entradas semeadas e documentos fictícios', () => {
    it('a mesma semente dá sempre a mesma sequência', () => {
        const a = createRandom(20261201);
        const b = createRandom(20261201);

        const sequenceA = Array.from({ length: 50 }, () => a.next());
        const sequenceB = Array.from({ length: 50 }, () => b.next());

        expect(sequenceA).toEqual(sequenceB);
        expect(sequenceA.every((n) => n >= 0 && n < 1)).toBe(true);
    });

    it('sementes diferentes dão sequências diferentes', () => {
        expect(createRandom(1).next()).not.toBe(createRandom(2).next());
    });

    it('int respeita os limites e digits e text têm o tamanho pedido', () => {
        const random = createRandom(7);

        for (let i = 0; i < 500; i++) {
            const value = random.int(3, 5);
            expect(value).toBeGreaterThanOrEqual(3);
            expect(value).toBeLessThanOrEqual(5);
        }
        expect(random.digits(11)).toMatch(/^\d{11}$/);
        expect(random.text('ab', 4, 4)).toMatch(/^[ab]{4}$/);
        expect(['x', 'y']).toContain(random.pick(['x', 'y']));
    });

    it('fakeCpf gera 11 dígitos que passam nas contas do CPF (conferido pelo validador novo)', () => {
        const random = createRandom(42);
        let accepted = 0;
        for (let i = 0; i < 300; i++) {
            const cpf = fakeCpf(random);
            expect(cpf).toMatch(/^\d{11}$/);
            // As 10 sequências repetidas e o 00000000191 são recusados de propósito pelo validador; o resto fecha.
            if (validateCpf(cpf).valid) {
                accepted++;
            }
        }
        expect(accepted).toBeGreaterThan(290);
    });

    it('fakeNis, fakeCns e flipOneDigit seguem o CustomProvider.php', () => {
        const random = createRandom(9);

        expect(fakeNis(random)).toMatch(/^1\d{10}$/);
        expect(fakeCns(random)).toMatch(/^\d{15}$/);

        const original = '12345678901';
        const flipped = flipOneDigit(random, original);
        expect(flipped).toHaveLength(original.length);
        expect(flipped).not.toBe(original);
        expect(flipOneDigit(random, '')).toBe('');
    });
});
