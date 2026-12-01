import { describe, expect, it } from 'vitest';
import { compareSimilarName } from './similar-name.js';
import { loadLegacyUtil } from './testing/legacy-util.js';
import { createRandom } from './testing/random.js';

const legacy = loadLegacyUtil();

/** Palavras de um vocabulário pequeno, para os nomes sortados se repetirem de verdade. */
const WORDS = ['MARIA', 'JOSE', 'DA', 'DE', 'SILVA', 'SANTOS', 'ANA', 'PAULA', 'LIMA', 'SOUZA', 'JOAO', 'COSTA'];

describe('validators/similar-name.js: caracterização contra o themes/default/js/util.js', () => {
    it.each([
        ['nomes iguais', 'MARIA DA SILVA', 'MARIA DA SILVA'],
        ['só o primeiro nome igual', 'MARIA DA SILVA', 'MARIA SANTOS LIMA'],
        ['duas primeiras palavras iguais (2 + 2)', 'MARIA JOSE SILVA', 'MARIA JOSE SANTOS'],
        [
            'mesma palavra em outra posição (conta pela posição do primeiro nome)',
            'MARIA JOSE SILVA',
            'SILVA MARIA JOSE',
        ],
        ['terceira palavra soma 1', 'MARIA JOSE SILVA', 'X Y SILVA'],
        ['nada em comum', 'MARIA DA SILVA', 'PEDRO SOUZA COSTA'],
        ['primeiro nome mais curto', 'MARIA', 'MARIA DA SILVA'],
        ['segundo nome mais curto', 'MARIA DA SILVA', 'MARIA'],
        ['vazios', '', ''],
        ['espaços duplicados', 'MARIA  DA SILVA', 'MARIA DA SILVA'],
    ])('bate com o legado: %s', (_name, name1, name2) => {
        expect(compareSimilarName(name1, name2)).toBe(legacy.compareSimilarName(name1, name2));
    });

    it('2.000 pares semeados dão o mesmo resultado do legado', () => {
        const random = createRandom(20261206);
        const sentence = () => Array.from({ length: random.int(0, 6) }, () => random.pick(WORDS)).join(' ');

        for (let i = 0; i < 2000; i++) {
            const name1 = sentence();
            const name2 = i % 3 === 0 ? name1 : sentence();
            expect(compareSimilarName(name1, name2), `${name1} | ${name2}`).toBe(
                legacy.compareSimilarName(name1, name2),
            );
        }
    });

    it('não cria as globais name_test_1 e name_test_2 que o legado deixa escapar', () => {
        const scope = /** @type {Record<string, unknown>} */ (/** @type {unknown} */ (globalThis));
        delete scope.name_test_1;
        delete scope.name_test_2;

        compareSimilarName('MARIA DA SILVA', 'MARIA DA SILVA');

        expect('name_test_1' in scope).toBe(false);
        expect('name_test_2' in scope).toBe(false);
    });
});
