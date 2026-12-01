'use strict';

/**
 * Configuração do PurgeCSS do design system (R3-CSS-03). É só um RELATÓRIO: nada aqui escreve ou altera CSS.
 *
 * Uso (a partir da raiz do repositório):
 *   npm run css:report
 *
 * O PurgeCSS lê texto, e as classes do TAG são montadas de muitas formas (concatenação em JS, interpolação em PHP, HTML
 * de plugin). Por isso o extrator é propositalmente amplo (prefere marcar como "usada" a marcar como "sem uso") e a
 * safelist cobre o que só existe em tempo de execução. O resultado é uma lista de candidatos, não uma ordem de remoção.
 * Método, safelist justificada e limites: docs/frontend/purgecss-design-system.md.
 */

// Onde uma classe pode ser citada. Tudo relativo à raiz do repositório.
const content = [
  'app/**/views/**/*.php',
  'themes/default/views/**/*.php', // inclui layouts/ e layouts/menus/ (arquivos de menu)
  'app/views/**/*.php',
  'app/components/widgets/**/*.php',
  'app/components/utils/*.php', // TMenu.php monta classes por interpolação
  'js/**/*.js',
  'app/modules/*/resources/**/*.js',
  'themes/default/js/common.js',
  'themes/default/js/util.js',
  'frontend/**/*.{js,ts,html}',
  // Fora: dependências, geradores e código que não gera HTML do sistema.
  '!**/node_modules/**',
  '!**/vendor/**',
  '!app/gii/**',
  '!app/extensions/**',
  '!**/lib/**',
  '!**/*.min.js',
];

// Classes que não aparecem como texto no código, mas existem em tempo de execução. Cada item tem o motivo.
const safelist = {
  standard: [
    // Plugins de terceiros: o JS do plugin cria o HTML e as classes, então elas nunca estão no nosso código.
    /^select2-/, // select2
    /^dataTables/, // DataTables (dataTables_wrapper, dataTables_filter...)
    /^dt-/, // DataTables 2
    /^dtr-/, // DataTables Responsive
    /^paginate_/, // paginação do DataTables 1.x (paginate_button, paginate_active), criada pelo plugin
    /^ui-/, // jQuery UI (dialog, datepicker, autocomplete)
    /^fc-/, // FullCalendar
    /^datepicker/, // datepicker do Bootstrap
    /^ql-/, // Quill (o editor gera o próprio HTML)
    // Convenção do design system: modificadores e elementos BEM, e as famílias montadas por concatenação
    // ('t-badge-' + tipo, 't-button-' + variante, 't-icon-' + nome).
    /^t-.*(--|__)/,
    /^t-(badge|button|icon)-/,
    // Classes de contexto do R3-CSS-01: <body class="tag-m-<módulo> tag-p-<módulo>-<controller>-<ação>"> só existe em
    // tempo de execução (BodyClass::forRoute).
    /^tag-(m|p)-/,
    // Estados que o JS do Bootstrap 2 e o dos componentes ligam e desligam.
    'modal',
    'fade',
    'in',
    'active',
    'open',
    'collapse',
    'show',
    'hidden',
    'disabled',
    'error',
  ],
};

const TOKEN = /[A-Za-z0-9_\-:./%]+/g;
const SEPARATOR = /(--|__|-|_|[:./%])/;
const MAX_WORDS = 12; // evita explosão de subsequências em caminhos e linhas minificadas

/**
 * Extrator amplo. Devolve o token inteiro e todas as subsequências contíguas dos pedaços separados por "-", "_", "__",
 * "--", ":", ".", "/" e "%", preservando os separadores originais. Assim, 't-badge-' (prefixo de concatenação) e
 * 't-badge-info' aparecem como candidatos de uso quando o código só traz 't-badge-info' ou só traz 't-badge-'.
 *
 * @param {string} text conteúdo de um arquivo
 * @returns {string[]} tokens candidatos a nome de classe, id ou tag
 */
function extractor(text) {
  const found = new Set();
  for (const token of text.match(TOKEN) ?? []) {
    found.add(token);
    const parts = token.split(SEPARATOR); // palavra, separador, palavra, separador...
    const words = Math.ceil(parts.length / 2);
    if (words < 2 || words > MAX_WORDS) {
      continue;
    }
    for (let from = 0; from < words; from += 1) {
      let piece = parts[from * 2];
      found.add(piece);
      for (let to = from + 1; to < words; to += 1) {
        piece += parts[to * 2 - 1] + parts[to * 2];
        found.add(piece);
      }
    }
  }
  return [...found];
}

module.exports = {
  content,
  safelist,
  extractor,
  // Só o que o PurgeCSS precisa para listar os seletores rejeitados. O CSS purgado não é gravado em lugar nenhum.
  options: {
    rejected: true,
    keyframes: false,
    fontFace: false,
    variables: false,
  },
};
