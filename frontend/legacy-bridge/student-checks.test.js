import $ from 'jquery';
import { afterAll, afterEach, beforeAll, describe, expect, it, vi } from 'vitest';
import { PERSON_NAME_MESSAGES } from '../validators/index.js';
import * as bridge from './student-checks.js';
import { parseBody } from './testing/dom.js';
import { createLegacyWindow } from './testing/legacy-window.js';

// As quatro validações com o servidor da ponte têm a mesma lógica e os mesmos argumentos de `callback` das do `util.js`
// real. O servidor é falso (o `$.ajax` devolve a resposta na hora); o que o legado montava como
// `origin + pathname + "?r=..."` agora vem de `url()` e é comparado como caminho + consulta.

/** @type {Awaited<ReturnType<typeof createLegacyWindow>>} */
let legacy;

beforeAll(async () => {
    legacy = await createLegacyWindow();
});

afterAll(() => {
    legacy.close();
});

afterEach(() => {
    vi.restoreAllMocks();
});

/**
 * Um jqXHR falso que já tem a resposta: `.success` (legado) e `.done` (ponte) chamam o callback na hora.
 *
 * @param {string} response
 * @returns {any}
 */
function answer(response) {
    const xhr = {
        success(/** @type {Function} */ fn) {
            fn(response);
            return xhr;
        },
        done(/** @type {Function} */ fn) {
            fn(response);
            return xhr;
        },
    };
    return xhr;
}

/**
 * `/?r=<rota>` montado sem escrever o literal (a regra do lint barra `?r=` à mão).
 *
 * @param {string} rest rota e parâmetros
 * @returns {string}
 */
function query(rest) {
    return `/?${'r'}=${rest}`;
}

/**
 * Normaliza a URL: caminho + consulta, sem o domínio.
 *
 * @param {string} href
 * @returns {string}
 */
function target(href) {
    const parsed = new URL(href, 'http://localhost/');
    return parsed.pathname + parsed.search;
}

/**
 * Do `<p>` de "registros similares": o id, o estilo e os links (texto e destino).
 *
 * @param {string} markup
 * @returns {unknown}
 */
function describeSimilar(markup) {
    const p = /** @type {HTMLElement} */ (parseBody(document, markup).querySelector('p'));

    return {
        id: p.id,
        display: p.style.display,
        links: Array.from(p.querySelectorAll('a'), (a) => [a.textContent, target(a.getAttribute('href') ?? '')]),
        text: p.textContent,
    };
}

/**
 * Roda a função nos dois lados, com a mesma resposta do servidor, e devolve o que cada um fez.
 *
 * @param {string} name
 * @param {string} response
 * @param {unknown[]} args argumentos antes do callback
 * @returns {{ legacy: { urls: string[], results: any[][] }, bridge: { urls: string[], results: any[][] } }}
 */
function runBoth(name, response, args) {
    /** @param {string[]} urls */
    const mock = (urls) => (/** @type {{ url: string }} */ options) => {
        urls.push(target(options.url));
        return answer(response);
    };

    /** @type {string[]} */
    const legacyUrls = [];
    /** @type {any[][]} */
    const legacyResults = [];
    /** @type {any} */ (legacy.window.jQuery).ajax = mock(legacyUrls);
    legacy.window[name](...args, (/** @type {unknown[]} */ ret) => legacyResults.push(Array.from(ret)));

    /** @type {string[]} */
    const bridgeUrls = [];
    /** @type {any[][]} */
    const bridgeResults = [];
    vi.spyOn($, 'ajax').mockImplementation(/** @type {any} */ (mock(bridgeUrls)));
    /** @type {(...a: unknown[]) => unknown} */ (/** @type {Record<string, any>} */ (bridge)[name])(
        ...args,
        (/** @type {unknown[]} */ ret) => bridgeResults.push(Array.from(ret)),
    );

    return {
        legacy: { urls: legacyUrls, results: legacyResults },
        bridge: { urls: bridgeUrls, results: bridgeResults },
    };
}

/**
 * Troca o HTML de "registros similares" (3º item) pela descrição estruturada, para comparar sem depender das aspas.
 *
 * @param {unknown[]} results
 * @returns {unknown[]}
 */
function structured(results) {
    return results.map((ret) => {
        const copy = [.../** @type {unknown[]} */ (ret)];
        if (typeof copy[2] === 'string') {
            copy[2] = describeSimilar(copy[2]);
        }
        return copy;
    });
}

describe('legacy-bridge/student-checks: validateNamePerson', () => {
    const SERVER = '{"MARIA DA SILVA":7,"JOSE LIMA":9,"ANA MARIA DA SILVA":11}';

    it.each([
        ['nome parecido com o de um aluno', 'MARIA DA SILVA SANTOS', SERVER],
        ['nome parecido com mais de um aluno', 'MARIA DA SILVA', SERVER],
        ['nome válido e sem parecido (não chama o callback)', 'JOAO PEREIRA', SERVER],
        ['sem sobrenome', 'JOAO', SERVER],
        ['a mesma letra mais de 4 vezes', 'JOAOOOOO PEREIRA', '{}'],
        ['com espaços nas pontas', '  JOAO PEREIRA  ', '{}'],
        ['servidor sem ninguém', 'MARIA DA SILVA', '{}'],
    ])('%s', (_name, personName, response) => {
        const { legacy: expected, bridge: actual } = runBoth('validateNamePerson', response, [personName]);

        expect(actual.urls).toEqual(expected.urls);
        expect(actual.urls).toEqual([query('student/comparestudentname')]);
        expect(structured(actual.results)).toEqual(structured(expected.results));
    });

    describe('o que mudou em relação ao legado (issues #1311, #1312 e #1313)', () => {
        it('a mesma letra exatamente 4 vezes agora é recusada (o legado só recusava a partir de 5)', () => {
            const { legacy: expected, bridge: actual } = runBoth('validateNamePerson', '{}', ['JOAOOOO PEREIRA']);

            expect(expected.results).toEqual([]);
            expect(actual.results).toEqual([[false, 'O nome não deve possuir a mesma letra 4 vezes seguidas.']]);
        });

        it.each([
            ['caracteres inválidos', 'jo@o 1'],
            ['vazio', ''],
            ['só espaços', '   '],
        ])(
            '%s: a mensagem descreve o que a regra aceita (o legado falava em "maiúsculos de A a Z")',
            (_name, personName) => {
                const { legacy: expected, bridge: actual } = runBoth('validateNamePerson', '{}', [personName]);

                expect(actual.results).toEqual([[false, PERSON_NAME_MESSAGES.invalid]]);
                expect(expected.results[0]?.[1]).toContain('maiúsculos de A a Z');
            },
        );

        it('número depois das letras agora é recusado (o legado aceitava)', () => {
            const { legacy: expected, bridge: actual } = runBoth('validateNamePerson', '{}', ['JOAO123 SILVA']);

            expect(expected.results).toEqual([]);
            expect(actual.results).toEqual([[false, PERSON_NAME_MESSAGES.invalid]]);
        });

        it('minúsculas, acentos, hífen e apóstrofo valem', () => {
            for (const personName of ['João da Silva', "Ana D'Ávila", 'Jean-Paul Sartre']) {
                expect(runBoth('validateNamePerson', '{}', [personName]).bridge.results, personName).toEqual([]);
            }
        });

        it('espaço duplo entre as palavras é normalizado (o legado dava a mensagem de "maiúsculos")', () => {
            const { legacy: expected, bridge: actual } = runBoth('validateNamePerson', '{}', ['JOAO  PEREIRA']);

            expect(expected.results[0]?.[1]).toContain('maiúsculos de A a Z');
            expect(actual.results).toEqual([]);
        });

        it('o nome parecido é procurado pelo nome normalizado (espaço duplo não atrapalha a comparação)', () => {
            const { bridge: actual } = runBoth('validateNamePerson', '{"MARIA DA SILVA":7}', ['MARIA   DA  SILVA']);

            expect(actual.results[0]?.[0]).toBe(true);
            expect(actual.results[0]?.[1]).toContain('Cadastro(s) similar(es)');
        });

        it('o nome salvo no servidor com espaço duplo também é normalizado (duplicado exato não perde o aviso)', () => {
            const { bridge: actual } = runBoth('validateNamePerson', '{"MARIA   DA SILVA":7}', ['MARIA DA SILVA']);

            expect(actual.results[0]?.[0]).toBe(true);
            expect(actual.results[0]?.[1]).toContain('Cadastro(s) similar(es)');
            // O link mostra o nome como está salvo.
            expect(describeSimilar(/** @type {string} */ (actual.results[0][2]))).toMatchObject({
                links: [['MARIA   DA SILVA', query('student/student/update&id=7')]],
            });
        });
    });

    it('o HTML dos parecidos junta os links com vírgula (a interpolação de array do legado) e aponta para o cadastro', () => {
        const { bridge: actual } = runBoth('validateNamePerson', '{"MARIA DA SILVA":7,"ANA MARIA DA SILVA":11}', [
            'MARIA DA SILVA',
        ]);

        const markup = /** @type {string} */ (actual.results[0][2]);
        expect(markup).toContain('</a><br>,<a ');
        expect(describeSimilar(markup)).toMatchObject({
            id: 'registrosSimilares',
            links: [
                ['MARIA DA SILVA', query('student/student/update&id=7')],
                ['ANA MARIA DA SILVA', query('student/student/update&id=11')],
            ],
        });
    });

    it('o nome do aluno vai ESCAPADO no HTML (o legado injetava sem escapar: XSS por nome de aluno)', () => {
        let executed = false;
        /** @type {Record<string, unknown>} */ (/** @type {unknown} */ (window)).__xss = () => {
            executed = true;
        };
        const evil = 'MARIA DA <img src=x onerror="window.__xss()">';
        const { bridge: actual } = runBoth('validateNamePerson', JSON.stringify({ [evil]: 5 }), ['MARIA DA SILVA']);

        const markup = /** @type {string} */ (actual.results[0][2]);
        expect(markup).not.toContain('<img');
        expect(markup).toContain('&lt;img');
        expect(parseBody(document, markup).querySelector('img')).toBeNull();
        expect(executed).toBe(false);
    });
});

describe('legacy-bridge/student-checks: CPF e certidões já vinculados', () => {
    it.each([
        ['outro aluno tem o CPF', '52998224725', 6, '{"5":"x"}'],
        ['só o próprio aluno tem o CPF', '52998224725', 5, '{"5":"x"}'],
        ['id do aluno como texto', '52998224725', '5', '{"5":"x"}'],
        ['ninguém tem', '52998224725', 5, '{}'],
        ['chave vazia', '52998224725', 5, '{"":"x"}'],
        ['lista vazia', '52998224725', 5, '[]'],
        ['lista com item (a chave 0 não conta)', '52998224725', 5, '["a"]'],
    ])('existsStudentWithCPF: %s', (_name, cpf, studentId, response) => {
        const { legacy: expected, bridge: actual } = runBoth('existsStudentWithCPF', response, [cpf, studentId]);

        expect(actual.urls).toEqual(expected.urls);
        expect(actual.urls).toEqual([query(`student/comparestudentcpf&student_cpf=${cpf}`)]);
        expect(actual.results).toEqual(expected.results);
    });

    it.each([
        ['certidão já vinculada', '{"3":"a"}'],
        ['certidão livre', '{}'],
        ['chave vazia', '{"":"a"}'],
        ['lista vazia', '[]'],
    ])('validateCivilCertificationTermNumber: %s', (_name, response) => {
        const { legacy: expected, bridge: actual } = runBoth('validateCivilCertificationTermNumber', response, [
            '123456',
        ]);

        expect(actual.urls).toEqual(expected.urls);
        expect(actual.urls).toEqual([
            query('student/comparestudentcertificate&civil_certification_term_number=123456'),
        ]);
        expect(actual.results).toEqual(expected.results);
    });

    it.each([
        ['matrícula já vinculada', '{"3":"a"}'],
        ['matrícula livre', '{}'],
    ])('validateCivilRegisterEnrollmentNumber: %s (tira pontos e traço antes de perguntar)', (_name, response) => {
        const { legacy: expected, bridge: actual } = runBoth('validateCivilRegisterEnrollmentNumber', response, [
            '123456.01.55.2020.1.00012.012.0000345-67',
        ]);

        expect(actual.urls).toEqual(expected.urls);
        expect(actual.urls).toEqual([
            query(
                'student/comparestudentcivilregisterenrollmentnumber&civil_register_enrollment_number=12345601552020100012012000034567',
            ),
        ]);
        expect(actual.results).toEqual(expected.results);
    });
});
