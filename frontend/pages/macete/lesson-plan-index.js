import $ from 'jquery';
import { html, raw } from '../../core/html.js';
import { post } from '../../core/http.js';
import { onPage } from '../../core/page.js';
import { url } from '../../core/url.js';
import { LESSONSPLAN_CREATE, LESSONSPLAN_GETTEMPLATES } from '../../routes/macete.js';

/**
 * Acima disso a lista pede para refinar a busca: o acervo de um ano passa de mil modelos e montar todas as linhas
 * deixa o modal lento.
 */
export const MAX_RESULTS = 100;

/**
 * Um modelo de plano como `LessonsplanController::actionGetTemplates` devolve, mais os textos de busca que a tela
 * calcula ao carregar.
 *
 * @typedef {object} MaceteTemplate
 * @property {number} id
 * @property {string} name
 * @property {string | null} [code]
 * @property {string | null} [theme]
 * @property {Array<{ stage_id: number, discipline_id: number }>} components pares etapa e componente do modelo
 * @property {string | null} [stage]
 * @property {string | null} [discipline]
 * @property {string} [codeText] código normalizado (busca)
 * @property {string} [searchText] nome, tema e código normalizados (busca)
 */

/**
 * Normaliza um texto para a busca: sem acento, sem diferenciar maiúsculas e sem espaço nas pontas ("matematica" acha
 * "Matemática").
 *
 * @param {string | number | string[] | null | undefined} value
 * @returns {string}
 */
export function normalize(value) {
    return String(value ?? '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .trim();
}

/**
 * Filtra os modelos. Etapa e componente precisam estar no mesmo par: um modelo de Matemática no 1º ano e Ciências no 2º
 * não aparece em "2º ano + Matemática". Todas as palavras da busca precisam estar no nome, no tema ou no código.
 *
 * @param {MaceteTemplate[]} templates
 * @param {{ code: string, text: string, stageId: number, disciplineId: number }} criteria `code` e `text` já normalizados
 * @returns {MaceteTemplate[]}
 */
export function filterTemplateList(templates, criteria) {
    const words = criteria.text.split(/\s+/).filter(Boolean);

    return templates.filter((template) => {
        if (criteria.code && !(template.codeText ?? '').includes(criteria.code)) {
            return false;
        }
        if (
            (criteria.stageId || criteria.disciplineId) &&
            !template.components.some(
                (component) =>
                    (!criteria.stageId || component.stage_id === criteria.stageId) &&
                    (!criteria.disciplineId || component.discipline_id === criteria.disciplineId),
            )
        ) {
            return false;
        }
        return words.every((word) => (template.searchText ?? '').includes(word));
    });
}

/**
 * Texto de quantos modelos a busca achou.
 *
 * @param {number} total
 * @returns {string}
 */
export function resultsCountText(total) {
    if (total === 0) {
        return 'Nenhum modelo encontrado. Confira o código ou tente outras palavras.';
    }
    if (total > MAX_RESULTS) {
        return `${total} modelos encontrados. Mostrando os ${MAX_RESULTS} primeiros: refine a busca para achar o que procura.`;
    }
    return total + (total === 1 ? ' modelo encontrado.' : ' modelos encontrados.');
}

/**
 * Linha da tabela de modelos.
 *
 * @param {MaceteTemplate} template
 * @returns {string}
 */
function templateRow(template) {
    // prettier-ignore
    return html`<tr data-id="${template.id}"><td>${template.code || ''}</td><td>${template.name}</td><td>${template.stage || ''}</td><td>${template.discipline || ''}</td></tr>`;
}

/**
 * Leva à tela de novo plano já com o modelo escolhido.
 *
 * @param {number} templateId
 * @returns {void}
 */
function goToTemplate(templateId) {
    window.location.assign(url(LESSONSPLAN_CREATE, { templateId }));
}

/**
 * Lista de planos: o modal "Usar modelo" carrega os modelos do servidor ao abrir, filtra por código, texto, etapa e
 * componente, e leva à tela de novo plano já com o modelo escolhido.
 *
 * @param {HTMLElement} root elemento da página
 * @returns {void}
 */
export function initLessonPlanIndex(root) {
    const $root = $(root);
    let templatesLoaded = false;
    /** @type {MaceteTemplate[]} */
    let templates = [];
    /** @type {number | null} */
    let selectedId = null;
    /** @type {ReturnType<typeof setTimeout> | undefined} */
    let filterTimer;

    /**
     * @param {number | null} templateId
     * @returns {void}
     */
    function selectTemplate(templateId) {
        selectedId = templateId;
        $root.find('.js-macete-template-results tr').removeClass('selected');
        if (templateId !== null) {
            $root
                .find('.js-macete-template-results tr')
                .filter((_, row) => Number(/** @type {HTMLElement} */ (row).dataset.id) === templateId)
                .addClass('selected');
        }
        $root.find('.js-macete-use-template-confirm').toggleClass('hide', templateId === null);
    }

    /** @returns {void} */
    function filterTemplates() {
        const matches = filterTemplateList(templates, {
            code: normalize($root.find('#js-macete-template-code').val()),
            text: normalize($root.find('#js-macete-template-text').val()),
            stageId: Number.parseInt(String($root.find('#js-macete-template-stage').val()), 10),
            disciplineId: Number.parseInt(String($root.find('#js-macete-template-discipline').val()), 10),
        });

        const shown = matches.slice(0, MAX_RESULTS);
        $root.find('.js-macete-template-results').html(html`${shown.map((template) => raw(templateRow(template)))}`);
        // pelo CSSOM, como o legado: um `style=` no HTML seria barrado por um CSP sem `unsafe-inline` (R8-FRONT-03)
        $root.find('.js-macete-template-results tr').css('cursor', 'pointer');
        $root.find('.js-macete-template-count').text(resultsCountText(matches.length));

        // Mantém a seleção só se o modelo escolhido continua na lista
        selectTemplate(shown.some((template) => template.id === selectedId) ? selectedId : null);
    }

    /** @returns {Promise<void>} */
    async function loadTemplates() {
        if (templatesLoaded) {
            return;
        }
        templatesLoaded = true;

        /** @type {unknown} */
        let data;
        try {
            data = await post(url(LESSONSPLAN_GETTEMPLATES), undefined, { silent: true });
        } catch {
            // Libera uma nova tentativa ao reabrir o modal
            templatesLoaded = false;
            $root
                .find('.js-macete-template-loading')
                .text('Não foi possível carregar os modelos. Feche e abra de novo para tentar outra vez.');
            return;
        }

        $root.find('.js-macete-template-loading').addClass('hide');

        if (!Array.isArray(data) || data.length === 0) {
            $root.find('.js-macete-template-empty').removeClass('hide');
            return;
        }

        templates = /** @type {MaceteTemplate[]} */ (data).map((template) => ({
            ...template,
            codeText: normalize(template.code),
            searchText: normalize([template.name, template.theme, template.code].join(' ')),
        }));

        $root.find('.js-macete-template-search, .js-macete-template-list').removeClass('hide');
        filterTemplates();
        $root.find('#js-macete-template-text').trigger('focus');
    }

    // O Bootstrap 2 avisa `show` e `shown` (o 3, `show.bs.modal`): o nome com espaço serve aos dois.
    $root.find('#js-macete-use-template').on('show.bs.modal shown.bs.modal', () => {
        void loadTemplates();
    });

    $root.on('input', '#js-macete-template-code, #js-macete-template-text', () => {
        clearTimeout(filterTimer);
        filterTimer = setTimeout(filterTemplates, 200);
    });

    $root.on('change', '#js-macete-template-stage, #js-macete-template-discipline', filterTemplates);

    $root.on('click', '.js-macete-template-results tr', (event) => {
        selectTemplate(Number($(event.currentTarget).data('id')));
    });

    $root.on('dblclick', '.js-macete-template-results tr', (event) => {
        goToTemplate(Number($(event.currentTarget).data('id')));
    });

    $root.on('click', '.js-macete-use-template-confirm', () => {
        if (selectedId !== null) {
            goToTemplate(selectedId);
        }
    });
}

onPage('macete/lesson-plan-index', (root) => {
    initLessonPlanIndex(root);
});
