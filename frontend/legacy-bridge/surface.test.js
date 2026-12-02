import { parse } from 'acorn';
import { afterAll, beforeAll, describe, expect, it } from 'vitest';
import commonSource from './testing/legacy/common.legacy.txt?raw';
import utilSource from './testing/legacy/util.legacy.txt?raw';
import { LEGACY_GLOBALS, createTagApi, installLegacyBridge } from './install.js';
import $ from 'jquery';
import { createLegacyWindow, stubPlugins } from './testing/legacy-window.js';

/**
 * Os nomes que um script clássico define no escopo global: funções, `var`, `let` e `const` do nível raiz (as duas
 * últimas não viram propriedade de `window`, mas qualquer outro script as enxerga pelo nome). Lido do texto do arquivo
 * com o acorn, e não escrito à mão: se o `util.js` ganhar um nome, este teste passa a exigi-lo da ponte.
 *
 * @param {string} source
 * @returns {string[]}
 */
function topLevelNames(source) {
    /** @type {string[]} */
    const names = [];
    /** @param {any} pattern */
    const collect = (pattern) => {
        if (pattern.type === 'Identifier') {
            names.push(pattern.name);
        } else if (pattern.type === 'ObjectPattern') {
            pattern.properties.forEach((/** @type {any} */ p) => collect(p.value ?? p.argument));
        } else if (pattern.type === 'ArrayPattern') {
            pattern.elements.forEach((/** @type {any} */ p) => p && collect(p));
        }
    };
    for (const node of parse(source, { ecmaVersion: 'latest', sourceType: 'script' }).body) {
        if (node.type === 'FunctionDeclaration') {
            names.push(node.id.name);
        } else if (node.type === 'VariableDeclaration') {
            node.declarations.forEach((declaration) => collect(declaration.id));
        }
    }
    return names;
}

/**
 * Definidos pelo `util.js` e deixados de fora de propósito: `origin` e `pathname` (só as 4 funções com AJAX os usavam;
 * ver `install.js`) e `validateBirthdayPerson` (nenhum chamador no repositório; issue #1310).
 */
const DROPPED = ['origin', 'pathname', 'validateBirthdayPerson'];

/** @type {Awaited<ReturnType<typeof createLegacyWindow>>} */
let legacy;
/** @type {string[]} */
let before;

beforeAll(async () => {
    legacy = await createLegacyWindow();
    stubPlugins($);
    before = Object.keys(window);
    installLegacyBridge();
});

afterAll(() => {
    legacy.close();
});

describe('legacy-bridge: a superfície global é a de util.js e common.js', () => {
    const legacyNames = [...topLevelNames(utilSource), ...topLevelNames(commonSource)];

    it('o parser enxerga os nomes (guarda contra uma lista vazia que passaria em tudo)', () => {
        expect(legacyNames.length).toBeGreaterThanOrEqual(60);
        expect(legacyNames).toEqual(
            expect.arrayContaining(['rule', 'addError', 'validateCpf', 'buscar', 'template', 'isOpen']),
        );
    });

    it.each(legacyNames.filter((name) => !DROPPED.includes(name)))('%s existe na ponte com o mesmo typeof', (name) => {
        const expected = legacy.run(`typeof ${name}`);
        const actual = typeof (/** @type {Record<string, unknown>} */ (/** @type {unknown} */ (window))[name]);

        expect(expected).not.toBe('undefined');
        expect(actual).toBe(expected);
    });

    it('origin e pathname (as const soltas do util.js) não existem mais na ponte', () => {
        expect(DROPPED.every((name) => legacyNames.includes(name))).toBe(true);
        expect(Object.keys(LEGACY_GLOBALS)).not.toContain('pathname');
        expect(Object.keys(LEGACY_GLOBALS)).not.toContain('origin');
        expect('pathname' in window).toBe(false);
        // `window.origin` é do navegador (a origem da página) e a ponte não o troca.
        expect(window.origin).toBe(window.location.origin);
    });

    it('a ponte não cria nenhum global além dos nomes do legado, do window.TAG e do isOpen', () => {
        const created = Object.keys(window).filter((key) => !before.includes(key));

        expect(created.sort()).toEqual([...Object.keys(LEGACY_GLOBALS), 'TAG', 'isOpen'].sort());
    });

    it('todo nome definido por util.js e common.js (menos origin e pathname) está em LEGACY_GLOBALS ou é o isOpen', () => {
        const exposed = [...Object.keys(LEGACY_GLOBALS), 'isOpen'];

        expect(legacyNames.filter((name) => !DROPPED.includes(name) && !exposed.includes(name))).toEqual([]);
    });
});

describe('legacy-bridge: window.TAG', () => {
    it('expõe a API do card (http, html, url, ui, validators, components, onPage, initWithin, version)', () => {
        const tag = /** @type {Record<string, unknown>} */ (window.TAG);

        expect(Object.keys(tag).sort()).toEqual(
            ['components', 'html', 'http', 'initWithin', 'onPage', 'ui', 'url', 'validators', 'version'].sort(),
        );
        expect(typeof tag.url).toBe('function');
        expect(typeof tag.onPage).toBe('function');
        expect(typeof tag.initWithin).toBe('function');
        expect(typeof tag.version).toBe('string');
    });

    it('guarda o que a página já tinha em window.TAG, em vez de substituir', () => {
        const target = /** @type {Window} */ (/** @type {unknown} */ ({ TAG: { existente: 1 } }));

        // O alvo é um objeto simples: só a atribuição dos globais e do TAG é exercitada (o resto usa o document de teste).
        installLegacyBridge(target);

        expect(/** @type {Record<string, unknown>} */ (target.TAG).existente).toBe(1);
        expect(/** @type {Record<string, unknown>} */ (target.TAG).version).toBe(createTagApi().version);
    });

    it('window.TAG.ui reúne toast, diálogos e as mensagens de campo novas', () => {
        const ui = /** @type {Record<string, unknown>} */ (/** @type {Record<string, any>} */ (window.TAG).ui);

        for (const name of [
            'toast',
            'confirmDialog',
            'alertDialog',
            'showFieldError',
            'clearFieldError',
            'showFieldWarning',
            'clearFieldWarning',
        ]) {
            expect(ui[name], name).toBeDefined();
        }
    });
});
