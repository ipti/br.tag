import $ from 'jquery';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { post } from '../../core/http.js';
import { url } from '../../core/url.js';
import { setBody } from '../../legacy-bridge/testing/dom.js';
import { LESSONSPLAN_CREATE, LESSONSPLAN_GETTEMPLATES } from '../../routes/macete.js';
import {
    MAX_RESULTS,
    filterTemplateList,
    initLessonPlanIndex,
    normalize,
    resultsCountText,
} from './lesson-plan-index.js';

vi.mock('../../core/http.js', () => ({ post: vi.fn(), get: vi.fn() }));

const mockedPost = /** @type {import('vitest').Mock} */ (/** @type {unknown} */ (post));

/** Deixa as promessas pendentes (a resposta do `post`) terminarem. */
const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

/**
 * @param {Partial<import('./lesson-plan-index.js').MaceteTemplate> & { id: number, name: string }} template
 * @returns {import('./lesson-plan-index.js').MaceteTemplate}
 */
function template(template) {
    return {
        code: '',
        theme: '',
        stage: '',
        discipline: '',
        components: [],
        ...template,
        codeText: normalize(template.code),
        searchText: normalize([template.name, template.theme, template.code].join(' ')),
    };
}

describe('macete/lesson-plan-index.js: busca', () => {
    it('normalize tira acento, maiúscula e espaço das pontas', () => {
        expect(normalize('  Matemática  ')).toBe('matematica');
        expect(normalize('MAT-001')).toBe('mat-001');
        expect(normalize(null)).toBe('');
        expect(normalize(undefined)).toBe('');
        expect(normalize(12)).toBe('12');
    });

    const list = [
        template({ id: 1, name: 'Frações', code: 'MAT-001', components: [{ stage_id: 14, discipline_id: 3 }] }),
        template({
            id: 2,
            name: 'Ciclo da água',
            theme: 'Natureza',
            code: 'CIE-010',
            components: [
                { stage_id: 14, discipline_id: 5 },
                { stage_id: 15, discipline_id: 3 },
            ],
        }),
    ];

    it('sem critério, devolve todos', () => {
        expect(filterTemplateList(list, { code: '', text: '', stageId: NaN, disciplineId: NaN })).toHaveLength(2);
    });

    it('o texto exige todas as palavras, no nome, no tema ou no código', () => {
        const find = (/** @type {string} */ text) =>
            filterTemplateList(list, { code: '', text, stageId: NaN, disciplineId: NaN }).map((item) => item.id);

        expect(find('fracoes')).toEqual([1]);
        expect(find('agua natureza')).toEqual([2]);
        expect(find('agua fracoes')).toEqual([]);
        expect(find('cie-010')).toEqual([2]);
    });

    it('o código filtra à parte, por trecho', () => {
        expect(
            filterTemplateList(list, { code: 'mat', text: '', stageId: NaN, disciplineId: NaN }).map((item) => item.id),
        ).toEqual([1]);
    });

    it('etapa e componente precisam estar no mesmo par', () => {
        const find = (/** @type {number} */ stageId, /** @type {number} */ disciplineId) =>
            filterTemplateList(list, { code: '', text: '', stageId, disciplineId }).map((item) => item.id);

        expect(find(14, NaN)).toEqual([1, 2]);
        expect(find(NaN, 3)).toEqual([1, 2]);
        expect(find(15, 3)).toEqual([2]);
        expect(find(15, 5)).toEqual([]); // 5 existe no modelo 2, mas na etapa 14
    });

    it('resultsCountText: nenhum, singular, plural e acima do limite', () => {
        expect(resultsCountText(0)).toBe('Nenhum modelo encontrado. Confira o código ou tente outras palavras.');
        expect(resultsCountText(1)).toBe('1 modelo encontrado.');
        expect(resultsCountText(2)).toBe('2 modelos encontrados.');
        expect(resultsCountText(MAX_RESULTS)).toBe(`${MAX_RESULTS} modelos encontrados.`);
        expect(resultsCountText(MAX_RESULTS + 1)).toBe(
            `${MAX_RESULTS + 1} modelos encontrados. Mostrando os ${MAX_RESULTS} primeiros: refine a busca para achar o que procura.`,
        );
    });
});

const PAGE = `
<div id="root" data-page="macete/lesson-plan-index">
    <div id="js-macete-use-template">
        <div class="js-macete-template-loading">Carregando modelos...</div>
        <div class="js-macete-template-empty hide">Nenhum plano modelo cadastrado ainda.</div>
        <div class="js-macete-template-search hide">
            <input id="js-macete-template-code">
            <input id="js-macete-template-text">
            <select id="js-macete-template-stage"><option value="">Todas</option><option value="14">1º ano</option></select>
            <select id="js-macete-template-discipline"><option value="">Todos</option><option value="3">Matemática</option></select>
            <p class="js-macete-template-count"></p>
        </div>
        <div class="js-macete-template-list hide"><table><tbody class="js-macete-template-results"></tbody></table></div>
        <button type="button" class="js-macete-use-template-confirm hide">Usar este modelo</button>
    </div>
</div>`;

const SERVER_TEMPLATES = [
    {
        id: 1,
        name: 'Frações',
        code: 'MAT-001',
        theme: 'Números',
        stage: '1º ano',
        discipline: 'Matemática',
        components: [{ stage_id: 14, discipline_id: 3 }],
    },
    {
        id: 2,
        name: 'Ciclo da água',
        code: 'CIE-010',
        theme: 'Natureza',
        stage: '2º ano',
        discipline: 'Ciências',
        components: [{ stage_id: 15, discipline_id: 5 }],
    },
];

/** Abre o modal (o Bootstrap avisa `show` no elemento) e espera a lista chegar. */
async function openModal() {
    $('#js-macete-use-template').trigger('show');
    await flush();
}

/** @returns {string[]} o texto da coluna "Tema da aula" de cada linha */
function rowNames() {
    return $('.js-macete-template-results tr')
        .map((_, el) => el.children[1].textContent)
        .get();
}

beforeEach(() => {
    vi.useRealTimers();
    mockedPost.mockReset();
    setBody(document, PAGE);
    initLessonPlanIndex(/** @type {HTMLElement} */ (document.getElementById('root')));
});

afterEach(() => {
    vi.useRealTimers();
    document.body.replaceChildren();
});

describe('macete/lesson-plan-index.js: modal "Usar modelo"', () => {
    it('ao abrir, pede os modelos à rota, mostra a busca e a lista e conta os resultados', async () => {
        mockedPost.mockResolvedValue(SERVER_TEMPLATES);
        await openModal();

        expect(mockedPost).toHaveBeenCalledWith(url(LESSONSPLAN_GETTEMPLATES), undefined, { silent: true });
        expect($('.js-macete-template-loading').hasClass('hide')).toBe(true);
        expect($('.js-macete-template-search').hasClass('hide')).toBe(false);
        expect($('.js-macete-template-list').hasClass('hide')).toBe(false);
        expect(rowNames()).toEqual(['Frações', 'Ciclo da água']);
        expect($('.js-macete-template-results tr').first().css('cursor')).toBe('pointer');
        expect($('.js-macete-template-count').text()).toBe('2 modelos encontrados.');
    });

    it('só pede uma vez, mesmo com `show` e `shown` e vários cliques', async () => {
        mockedPost.mockResolvedValue(SERVER_TEMPLATES);
        await openModal();
        $('#js-macete-use-template').trigger('shown');
        await openModal();

        expect(mockedPost).toHaveBeenCalledTimes(1);
    });

    it('sem modelos, mostra o aviso de vazio', async () => {
        mockedPost.mockResolvedValue([]);
        await openModal();

        expect($('.js-macete-template-loading').hasClass('hide')).toBe(true);
        expect($('.js-macete-template-empty').hasClass('hide')).toBe(false);
        expect($('.js-macete-template-search').hasClass('hide')).toBe(true);
    });

    it('se o pedido falha, avisa no próprio modal e deixa tentar de novo ao reabrir', async () => {
        mockedPost.mockRejectedValueOnce(new Error('falhou'));
        await openModal();
        expect($('.js-macete-template-loading').text()).toBe(
            'Não foi possível carregar os modelos. Feche e abra de novo para tentar outra vez.',
        );

        mockedPost.mockResolvedValueOnce(SERVER_TEMPLATES);
        await openModal();
        expect(mockedPost).toHaveBeenCalledTimes(2);
        expect(rowNames()).toHaveLength(2);
    });

    it('o texto das linhas vem escapado', async () => {
        mockedPost.mockResolvedValue([
            {
                ...SERVER_TEMPLATES[0],
                name: '<img src=x onerror=alert(1)>',
                code: '"><b>',
                stage: '<i>',
                discipline: '&',
            },
        ]);
        await openModal();

        expect(
            $('.js-macete-template-results img, .js-macete-template-results b, .js-macete-template-results i'),
        ).toHaveLength(0);
        expect(rowNames()).toEqual(['<img src=x onerror=alert(1)>']);
    });

    it('filtra pelo texto (com espera de 200 ms), pelo código, e pela etapa e componente', async () => {
        mockedPost.mockResolvedValue(SERVER_TEMPLATES);
        await openModal();

        vi.useFakeTimers();
        $('#js-macete-template-text').val('AGUA').trigger('input');
        expect(rowNames()).toHaveLength(2); // ainda não filtrou: a busca espera a pessoa parar de digitar
        vi.advanceTimersByTime(200);
        expect(rowNames()).toEqual(['Ciclo da água']);
        vi.useRealTimers();

        $('#js-macete-template-text').val('');
        $('#js-macete-template-code').val('mat').trigger('input');
        await new Promise((resolve) => setTimeout(resolve, 250));
        expect(rowNames()).toEqual(['Frações']);

        $('#js-macete-template-code').val('');
        $('#js-macete-template-stage').val('14').trigger('change');
        expect(rowNames()).toEqual(['Frações']);
        $('#js-macete-template-discipline').val('3').trigger('change');
        expect(rowNames()).toEqual(['Frações']);
        expect($('.js-macete-template-count').text()).toBe('1 modelo encontrado.');
    });

    it('limita a lista e diz quantos há', async () => {
        mockedPost.mockResolvedValue(
            Array.from({ length: MAX_RESULTS + 5 }, (_, index) => ({
                ...SERVER_TEMPLATES[0],
                id: index + 1,
                name: `Modelo ${index + 1}`,
            })),
        );
        await openModal();

        expect(rowNames()).toHaveLength(MAX_RESULTS);
        expect($('.js-macete-template-count').text()).toContain(
            `${MAX_RESULTS + 5} modelos encontrados. Mostrando os ${MAX_RESULTS} primeiros`,
        );
    });

    it('clicar numa linha a seleciona e mostra o botão; clicar em outra troca a seleção', async () => {
        mockedPost.mockResolvedValue(SERVER_TEMPLATES);
        await openModal();
        expect($('.js-macete-use-template-confirm').hasClass('hide')).toBe(true);

        $('.js-macete-template-results tr').eq(0).trigger('click');
        expect($('.js-macete-template-results tr.selected')).toHaveLength(1);
        expect($('.js-macete-template-results tr.selected').attr('data-id')).toBe('1');
        expect($('.js-macete-use-template-confirm').hasClass('hide')).toBe(false);

        $('.js-macete-template-results tr').eq(1).trigger('click');
        expect($('.js-macete-template-results tr.selected').attr('data-id')).toBe('2');
    });

    it('a seleção só continua se o modelo escolhido ainda está na lista filtrada', async () => {
        mockedPost.mockResolvedValue(SERVER_TEMPLATES);
        await openModal();
        $('.js-macete-template-results tr').eq(0).trigger('click');

        $('#js-macete-template-stage').val('14').trigger('change');
        expect($('.js-macete-template-results tr.selected')).toHaveLength(1);

        $('#js-macete-template-discipline').val('3').trigger('change');
        $('#js-macete-template-stage').val('').trigger('change');
        $('#js-macete-template-code').val('cie').trigger('input');
        await new Promise((resolve) => setTimeout(resolve, 250));
        expect(rowNames()).toEqual([]);
        expect($('.js-macete-use-template-confirm').hasClass('hide')).toBe(true);
    });

    it('duplo clique e o botão "Usar este modelo" levam à tela de novo plano com o modelo', async () => {
        mockedPost.mockResolvedValue(SERVER_TEMPLATES);
        await openModal();

        const assign = vi.fn();
        const original = window.location;
        Object.defineProperty(window, 'location', { configurable: true, value: { assign } });
        try {
            $('.js-macete-template-results tr').eq(1).trigger('dblclick');
            expect(assign).toHaveBeenLastCalledWith(url(LESSONSPLAN_CREATE, { templateId: 2 }));

            $('.js-macete-template-results tr').eq(0).trigger('click');
            $('.js-macete-use-template-confirm').trigger('click');
            expect(assign).toHaveBeenLastCalledWith(url(LESSONSPLAN_CREATE, { templateId: 1 }));
        } finally {
            Object.defineProperty(window, 'location', { configurable: true, value: original });
        }
    });

    it('"Usar este modelo" sem seleção não faz nada', async () => {
        mockedPost.mockResolvedValue(SERVER_TEMPLATES);
        await openModal();

        const assign = vi.fn();
        const original = window.location;
        Object.defineProperty(window, 'location', { configurable: true, value: { assign } });
        try {
            $('.js-macete-use-template-confirm').trigger('click');
            expect(assign).not.toHaveBeenCalled();
        } finally {
            Object.defineProperty(window, 'location', { configurable: true, value: original });
        }
    });
});
