// ESLint (flat config) do TAG, com duas políticas (plano, seção 7, F1 "Qualidade"):
//
//  1. frontend/ (código novo): regras estritas. Qualquer violação falha o CI.
//  2. JS legado (js/, themes/default/js/{common,util}.js, app/modules/*/resources): as violações que existem hoje
//     ficam CONGELADAS em eslint-suppressions.json (bulk suppressions do ESLint). Uma violação NOVA falha o CI.
//     O legado não é reformatado nem corrigido aqui.
//
// Como atualizar o legado:
//   npm run lint:prune                       remove supressões que não ocorrem mais (depois de limpar código)
//   npx eslint --suppress-all <caminhos>     congela as violações atuais (só quando a regra nova for aceita)
import js from '@eslint/js';
import prettier from 'eslint-config-prettier';
import jsdoc from 'eslint-plugin-jsdoc';
import noJquery from 'eslint-plugin-no-jquery';
import noUnsanitized from 'eslint-plugin-no-unsanitized';
import globals from 'globals';

const FRONTEND = ['frontend/**/*.js'];
const LEGACY = ['js/**/*.js', 'themes/default/js/common.js', 'themes/default/js/util.js', 'app/modules/*/resources/**/*.js'];
const NODE_FILES = ['vite.config.js', 'vite.bridge.config.js', 'vitest.config.js', 'eslint.config.js', 'scripts/**/*.mjs'];
const TEST_FILES = ['frontend/test/**/*.js', 'frontend/**/*.test.js'];

/**
 * Preset das APIs do jQuery depreciadas até a 3.7 (o destino do plano); inclui as do 1.12 que a página usa hoje.
 * O preset marca a maioria como aviso; aqui todas viram erro, para um aviso não passar batido no CI. Só a
 * severidade muda: as opções de cada regra (por exemplo `no-class` com `onlyDeprecated`) são mantidas.
 */
const noJqueryDeprecated = {
    ...noJquery.configs['flat/deprecated-3.7'],
    rules: Object.fromEntries(
        Object.entries(noJquery.configs['flat/deprecated-3.7'].rules ?? {}).map(([rule, setting]) => [
            rule,
            Array.isArray(setting) ? ['error', ...setting.slice(1)] : 'error',
        ]),
    ),
};

/** `?r=` escrito à mão: use as rotas geradas (TUrlBridge/AppRoutes no legado, o módulo de rotas no código novo). */
const routeLiteral = [
    {
        selector: 'Literal[value=/\\?r=/]',
        message: 'URL com "?r=" escrita à mão. Use as rotas geradas (window.AppRoutes ou o módulo de rotas).',
    },
    {
        selector: 'TemplateElement[value.raw=/\\?r=/]',
        message: 'URL com "?r=" escrita à mão. Use as rotas geradas (window.AppRoutes ou o módulo de rotas).',
    },
];

/**
 * `.html(x)`, `.append(x)`, `.prepend(x)`, `.after(x)` e `.before(x)` do jQuery interpretam o argumento como HTML. O
 * `eslint-plugin-no-unsanitized` NÃO enxerga essas chamadas (ele só cobre innerHTML, insertAdjacentHTML e afins), então
 * esta regra pede que o argumento seja um texto literal ou o template `html` (core/html.js, que escapa tudo).
 */
const jqueryHtmlSink = {
    selector:
        "CallExpression[callee.type='MemberExpression'][callee.property.name=/^(html|append|prepend|after|before)$/]" +
        "[arguments.length>0]:not([arguments.0.type='Literal'])" +
        ":not([arguments.0.type='TemplateLiteral'][arguments.0.expressions.length=0])" +
        ":not([arguments.0.type='TaggedTemplateExpression'][arguments.0.tag.name='html'])",
    message:
        'O jQuery trata o argumento como HTML. Passe um texto literal ou o template `html` (que escapa os valores), ' +
        'ou use .text()/.val(). Se o HTML vier de outro lugar e for seguro, justifique com eslint-disable-next-line.',
};

/**
 * Atribuir a `window.*` cria global implícito: só a ponte legada pode (frontend/legacy-bridge/**). `self` fica de fora
 * porque `const self = this; self.x = ...` é um idioma comum do jQuery e não cria global.
 */
const windowAssignment = {
    selector: "AssignmentExpression[left.type='MemberExpression'][left.object.name=/^(window|globalThis)$/]",
    message: 'Não atribua a window.* (global implícito). Exporte do módulo; só frontend/legacy-bridge/** pode expor globais.',
};

/** `$` e `jQuery` globais: importe `jquery` (o alias do Vite devolve a mesma instância que o legado usa). */
const jqueryGlobalProperties = ['$', 'jQuery'].flatMap((property) =>
    ['window', 'globalThis', 'self'].map((object) => ({
        object,
        property,
        message: 'Não use o jQuery como global. Faça `import $ from "jquery"`.',
    })),
);

export default [
    {
        ignores: [
            'build/**',
            'coverage/**',
            '**/node_modules/**',
            '**/*.min.js',
            // Cópias de bibliotecas de terceiros no legado. Restrito ao legado de propósito: um `**/lib/**` geral
            // também desligaria o lint em scripts/lib e em qualquer frontend/**/lib que alguém criar.
            'js/**/lib/**',
            'app/modules/*/resources/**/lib/**',
        ],
    },

    // ---------------------------------------------------------------------------------------------------------
    // 1) Código novo: frontend/
    // ---------------------------------------------------------------------------------------------------------
    {
        ...js.configs.recommended,
        files: FRONTEND,
    },
    {
        files: FRONTEND,
        languageOptions: {
            ecmaVersion: 'latest',
            sourceType: 'module',
            // Sem `$` nem `jQuery` aqui de propósito: o `no-undef` do recomendado barra o uso sem import.
            globals: { ...globals.browser },
        },
        plugins: { jsdoc },
        rules: {
            'no-alert': 'error',
            'no-restricted-syntax': ['error', ...routeLiteral, jqueryHtmlSink, windowAssignment],
            'no-restricted-properties': ['error', ...jqueryGlobalProperties],
            // JSDoc nas funções exportadas: o `checkJs` do TypeScript lê os tipos daqui.
            'jsdoc/require-jsdoc': [
                'error',
                {
                    publicOnly: true,
                    require: {
                        FunctionDeclaration: true,
                        ClassDeclaration: true,
                        MethodDefinition: true,
                        // `export const f = () => {}` também é função exportada.
                        ArrowFunctionExpression: true,
                        FunctionExpression: true,
                    },
                },
            ],
            'jsdoc/require-param': 'error',
            'jsdoc/require-param-type': 'error',
            'jsdoc/require-returns': 'error',
            'jsdoc/require-returns-type': 'error',
            'jsdoc/check-param-names': 'error',
        },
    },
    { ...noUnsanitized.configs.recommended, files: FRONTEND },
    { ...noJqueryDeprecated, files: FRONTEND },

    // A ponte legada existe justamente para expor globais.
    {
        files: ['frontend/legacy-bridge/**/*.js'],
        rules: { 'no-restricted-syntax': ['error', ...routeLiteral, jqueryHtmlSink] },
    },
    // O alias `jquery` lê window.jQuery: é a única leitura permitida.
    {
        files: ['frontend/vendor/jquery-global.js'],
        rules: { 'no-restricted-properties': 'off' },
    },
    // Testes: expõem o jQuery de teste como global (o que a página faz) e não precisam de JSDoc.
    {
        files: TEST_FILES,
        languageOptions: { globals: { $: 'readonly', jQuery: 'readonly' } },
        rules: {
            'no-restricted-syntax': ['error', ...routeLiteral, jqueryHtmlSink],
            'no-restricted-properties': 'off',
            'jsdoc/require-jsdoc': 'off',
            'jsdoc/require-param': 'off',
            'jsdoc/require-param-type': 'off',
            'jsdoc/require-returns': 'off',
            'jsdoc/require-returns-type': 'off',
        },
    },

    // ---------------------------------------------------------------------------------------------------------
    // 2) Configurações e scripts do Node (vite, vitest, eslint, entries:check)
    // ---------------------------------------------------------------------------------------------------------
    {
        ...js.configs.recommended,
        files: NODE_FILES,
        languageOptions: { ecmaVersion: 'latest', sourceType: 'module', globals: { ...globals.node } },
    },

    // ---------------------------------------------------------------------------------------------------------
    // 3) JS legado: violações congeladas em eslint-suppressions.json
    // ---------------------------------------------------------------------------------------------------------
    {
        files: LEGACY,
        languageOptions: {
            ecmaVersion: 'latest',
            sourceType: 'script',
            // O legado depende de globais do jQuery e de outros scripts; `no-undef` não entra aqui (seriam milhares).
            globals: { ...globals.browser, $: 'readonly', jQuery: 'readonly', Raven: 'readonly' },
        },
        rules: {
            'no-alert': 'error',
            'no-restricted-syntax': ['error', ...routeLiteral, jqueryHtmlSink],
        },
    },
    { ...noUnsanitized.configs.recommended, files: LEGACY },
    { ...noJqueryDeprecated, files: LEGACY },

    // Por último: desliga as regras de estilo que o Prettier cuida (o Prettier só roda em frontend/).
    prettier,
];
