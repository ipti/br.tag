import { describe, expect, it } from 'vitest';
import { checkCalls, findTFrontendCalls, findTestEntries } from '../../scripts/lib/entries-check.mjs';

describe('findTFrontendCalls', () => {
    it('acha as chamadas com texto literal, com aspas simples ou duplas, e a linha de cada uma', () => {
        const php = [
            '<?php',
            "TFrontend::registerEntry('pages/macete/lesson-plan-form.js');",
            '',
            'TFrontend::registerStyle("styles/main.scss");',
        ].join('\n');

        expect(findTFrontendCalls(php)).toEqual([
            { method: 'registerEntry', line: 2, entry: 'pages/macete/lesson-plan-form.js' },
            { method: 'registerStyle', line: 4, entry: 'styles/main.scss' },
        ]);
    });

    it('acha a chamada quebrada em várias linhas e com segundo argumento', () => {
        const php = "TFrontend::registerEntry(\n    'pages/a.js',\n    CClientScript::POS_END\n);";

        expect(findTFrontendCalls(php)).toEqual([{ method: 'registerEntry', line: 1, entry: 'pages/a.js' }]);
    });

    it('marca como não conferível (entry null) o argumento que não é um literal inteiro', () => {
        const php = [
            'TFrontend::registerEntry($entry);',
            "TFrontend::registerEntry('pages/' . $name . '.js');",
            'TFrontend::registerStyle("styles/$tema.scss");',
        ].join('\n');

        expect(findTFrontendCalls(php).map((call) => call.entry)).toEqual([null, null, null]);
    });

    it('ignora exemplos em docblock e código comentado', () => {
        const php = [
            '/**',
            " * Uso: TFrontend::registerEntry('pages/exemplo.js');",
            ' */',
            "// TFrontend::registerEntry('pages/comentado.js');",
            "# TFrontend::registerStyle('styles/comentado.scss');",
            "TFrontend::registerEntry('pages/real.js');",
        ].join('\n');

        expect(findTFrontendCalls(php).map((call) => call.entry)).toEqual(['pages/real.js']);
    });

    it('ignora a menção com parênteses vazios (texto de mensagem), que não é chamada', () => {
        const php = "throw new Exception('Use TFrontend::registerEntry() ou TFrontend::registerStyle( ).');";

        expect(findTFrontendCalls(php)).toEqual([]);
    });

    it('ignora o que não é chamada ao TFrontend', () => {
        const php = "// registerEntry('pages/a.js') comentado\nOutra::registerEntry('pages/b.js');";

        expect(findTFrontendCalls(php)).toEqual([]);
    });
});

describe('checkCalls', () => {
    const manifest = ['entries/app.js', 'pages/macete/x.js', 'styles/main.scss'];

    it('não aponta nada quando todas as entradas existem e são do tipo certo', () => {
        const calls = [
            { method: /** @type {const} */ ('registerEntry'), line: 1, entry: 'pages/macete/x.js' },
            { method: /** @type {const} */ ('registerStyle'), line: 2, entry: 'styles/main.scss' },
        ];

        expect(checkCalls(calls, manifest)).toEqual([]);
    });

    it('aponta a entrada que não existe no manifest', () => {
        const calls = [{ method: /** @type {const} */ ('registerEntry'), line: 7, entry: 'pages/nao-existe.js' }];

        expect(checkCalls(calls, manifest)).toEqual([
            { type: 'missing', method: 'registerEntry', entry: 'pages/nao-existe.js', line: 7 },
        ]);
    });

    it('aponta JavaScript em registerStyle e folha de estilo em registerEntry', () => {
        const calls = [
            { method: /** @type {const} */ ('registerStyle'), line: 1, entry: 'pages/macete/x.js' },
            { method: /** @type {const} */ ('registerEntry'), line: 2, entry: 'styles/main.scss' },
        ];

        expect(checkCalls(calls, manifest).map((problem) => problem.type)).toEqual(['wrong-kind', 'wrong-kind']);
    });

    it('pula as chamadas dinâmicas (entry null)', () => {
        const calls = [{ method: /** @type {const} */ ('registerEntry'), line: 1, entry: null }];

        expect(checkCalls(calls, manifest)).toEqual([]);
    });
});

describe('findTestEntries', () => {
    it('acha arquivos de teste que viraram entrada do manifest', () => {
        const keys = [
            'entries/app.js',
            'entries/app.test.js',
            'pages/x/form.spec.js',
            'pages/x/form.js',
            'styles/main.scss',
        ];

        expect(findTestEntries(keys)).toEqual(['entries/app.test.js', 'pages/x/form.spec.js']);
    });

    it('reconhece as variantes .mjs, .cjs e .ts', () => {
        expect(findTestEntries(['a.test.mjs', 'b.spec.cjs', 'c.test.ts'])).toEqual([
            'a.test.mjs',
            'b.spec.cjs',
            'c.test.ts',
        ]);
    });

    it('ignora dependências de node_modules e nomes que só parecem testes', () => {
        const keys = [
            '../node_modules/pkg/dist/index.test.js',
            'entries/latest.js',
            'pages/contest.js',
            'entries/test.js',
        ];

        expect(findTestEntries(keys)).toEqual([]);
    });

    it('manifest sem testes: lista vazia', () => {
        expect(findTestEntries(['entries/app.js', 'styles/main.scss'])).toEqual([]);
    });
});
