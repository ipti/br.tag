// Entradas pseudoaleatórias DETERMINÍSTICAS para os testes de caracterização: o mesmo número de semente dá sempre a
// mesma sequência, então uma falha se reproduz e a execução não depende de relógio nem de `Math.random`.
//
// Documentos são fictícios. NIS e CNS são gerados como o `tests/providers/CustomProvider.php` faz (CNS: 15 dígitos
// quaisquer; NIS: "1" mais 10 dígitos). O provider não tem CPF: aqui os CPFs são sorteados e recebem os dígitos
// verificadores certos, calculados à parte (CPF de verdade nunca entra).

/** Alfabeto de nomes de pessoa: maiúsculas, minúsculas, acentos e espaço, como os formulários recebem. */
export const NAME_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyzÀÁÂÃÇÉÊÍÓÔÕÚàáâãçéêíóôõú ';

/** Alfabeto de nomes de escola, turma, endereço e RG: o que as regras do Educacenso aceitam, mais um pouco de ruído. */
export const ADDRESS_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789°ºª-/., ?abc@#';

/**
 * Gerador pseudoaleatório (mulberry32) com semente.
 *
 * @param {number} seed
 * @returns {{ next: () => number, int: (min: number, max: number) => number, pick: <T>(items: readonly T[]) => T, digits: (length: number) => string, text: (alphabet: string, minLength: number, maxLength: number) => string }}
 */
export function createRandom(seed) {
    let state = seed >>> 0;

    /** @returns {number} um número em [0, 1) */
    const next = () => {
        state = (state + 0x6d2b79f5) >>> 0;
        let t = state;
        t = Math.imul(t ^ (t >>> 15), t | 1);
        t ^= t + Math.imul(t ^ (t >>> 7), t | 61);

        return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
    };

    /**
     * @param {number} min
     * @param {number} max inclusive
     * @returns {number}
     */
    const int = (min, max) => min + Math.floor(next() * (max - min + 1));

    return {
        next,
        int,
        /**
         * @template T
         * @param {readonly T[]} items
         * @returns {T}
         */
        pick: (items) => items[int(0, items.length - 1)],
        /**
         * @param {number} length
         * @returns {string}
         */
        digits: (length) => Array.from({ length }, () => String(int(0, 9))).join(''),
        /**
         * @param {string} alphabet
         * @param {number} minLength
         * @param {number} maxLength
         * @returns {string}
         */
        text: (alphabet, minLength, maxLength) =>
            Array.from({ length: int(minLength, maxLength) }, () => alphabet[int(0, alphabet.length - 1)]).join(''),
    };
}

/**
 * Dígito verificador do CPF (a mesma conta do validador, escrita à parte para o teste não depender do código testado).
 *
 * @param {string} digits
 * @param {number} length
 * @returns {number}
 */
function cpfCheckDigit(digits, length) {
    let sum = 0;
    for (let i = 0; i < length; i++) {
        sum += Number(digits[i]) * (length + 1 - i);
    }
    const rest = sum % 11;

    return rest < 2 ? 0 : 11 - rest;
}

/**
 * CPF fictício com os dois dígitos verificadores certos (11 dígitos).
 *
 * @param {ReturnType<typeof createRandom>} random
 * @returns {string}
 */
export function fakeCpf(random) {
    const base = random.digits(9);
    const first = cpfCheckDigit(base, 9);
    const second = cpfCheckDigit(base + first, 10);

    return `${base}${first}${second}`;
}

/**
 * NIS fictício: "1" e mais 10 dígitos (como `CustomProvider::nisNumber`).
 *
 * @param {ReturnType<typeof createRandom>} random
 * @returns {string}
 */
export function fakeNis(random) {
    return `1${random.digits(10)}`;
}

/**
 * CNS fictício: 15 dígitos (como `CustomProvider::cnsNumber`).
 *
 * @param {ReturnType<typeof createRandom>} random
 * @returns {string}
 */
export function fakeCns(random) {
    return random.digits(15);
}

/**
 * Troca um dígito do texto por outro (para gerar o "quase válido").
 *
 * @param {ReturnType<typeof createRandom>} random
 * @param {string} digits
 * @returns {string}
 */
export function flipOneDigit(random, digits) {
    if (digits.length === 0) {
        return digits;
    }
    const index = random.int(0, digits.length - 1);
    const replacement = String((Number(digits[index]) + random.int(1, 9)) % 10);

    return digits.slice(0, index) + replacement + digits.slice(index + 1);
}
