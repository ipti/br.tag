import $ from 'jquery';
import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { loadPlugins } from '../../components/testing/plugins.js';
import { post } from '../../core/http.js';
import { url } from '../../core/url.js';
import { setBody } from '../../legacy-bridge/testing/dom.js';
import { LESSONSPLAN_GETDISCIPLINES, TEMPLATES_GETDISCIPLINES } from '../../routes/macete.js';
import { initLessonPlanForm } from './lesson-plan-form.js';

vi.mock('../../core/http.js', () => ({ post: vi.fn(), get: vi.fn() }));

const STAGES =
    '<option value="">Selecione o Ano/Série</option><option value="14">1º Ano</option><option value="15">2º Ano</option>';

/**
 * Uma linha de Ano/Série e Componente.
 *
 * @param {number} index
 * @returns {string}
 */
function row(index) {
    return `<div class="js-macete-stage-component-row">
        <select class="js-macete-stage-component-stage" name="stage_components[${index}][stage_id]">${STAGES}</select>
        <select class="js-macete-stage-component-discipline" name="stage_components[${index}][discipline_id]"><option value="">Selecione o Ano/Série primeiro</option></select>
        <button type="button" class="js-macete-remove-stage-component">Remover</button>
    </div>`;
}

/**
 * @param {{ rows?: number }} [options]
 * @returns {string}
 */
function page({ rows = 1 } = {}) {
    const rowsMarkup = Array.from({ length: rows }, (_, index) => row(index)).join('');
    return `<form id="root" data-page="macete/lesson-plan-form">
        <input class="js-macete-unit" value="">
        <div class="js-macete-stage-components">${rowsMarkup}</div>
        <button type="button" class="js-macete-add-stage-component">Adicionar</button>
        <script type="text/template" id="macete-stage-component-template">
            <div class="js-macete-stage-component-row">
                <select class="js-macete-stage-component-stage" name="stage_components[__index__][stage_id]">${STAGES}</select>
                <select class="js-macete-stage-component-discipline" name="stage_components[__index__][discipline_id]"><option value="">Selecione o Ano/Série primeiro</option></select>
                <button type="button" class="js-macete-remove-stage-component">Remover</button>
            </div>
        </script>
        <div class="js-macete-stage-empty">Escolha uma etapa</div>
        <div class="js-macete-stage-field hide" data-stage-id="14"><textarea disabled name="s14"></textarea></div>
        <div class="js-macete-stage-field hide" data-stage-id="15"><textarea disabled name="s15"></textarea></div>
        <div class="js-macete-abilities-selected"></div>
        <span class="js-macete-summary-discipline"></span>
        <span class="js-macete-summary-stage"></span>
        <span class="js-macete-summary-unit"></span>
        <span class="js-macete-summary-abilities"></span>
    </form>`;
}

/**
 * @param {string} [markup]
 * @returns {HTMLElement}
 */
function mount(markup = page()) {
    setBody(document, markup);
    return /** @type {HTMLElement} */ (document.getElementById('root'));
}

/**
 * @param {number} index linha
 * @param {string} stageId
 * @returns {void}
 */
function chooseStage(index, stageId) {
    $('select.js-macete-stage-component-stage').eq(index).val(stageId).trigger('change');
}

/** Deixa as promessas pendentes (a resposta do `post`) terminarem. */
const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

const mockedPost = /** @type {import('vitest').Mock} */ (/** @type {unknown} */ (post));

beforeAll(() => {
    loadPlugins();
});

beforeEach(() => {
    mockedPost.mockReset();
});

afterEach(() => {
    document.body.replaceChildren();
});

describe('macete/lesson-plan-form.js: linhas de Ano/Série e Componente', () => {
    it('um formulário sem linhas ganha uma, a partir do template (__index__ vira o número)', () => {
        initLessonPlanForm(mount(page({ rows: 0 })), {});

        expect($('.js-macete-stage-component-row')).toHaveLength(1);
        expect($('select.js-macete-stage-component-stage').attr('name')).toBe('stage_components[0][stage_id]');
    });

    it('um formulário com linhas não ganha outra; Adicionar numera a seguinte; Remover tira a linha', () => {
        initLessonPlanForm(mount(page({ rows: 2 })), {});
        expect($('.js-macete-stage-component-row')).toHaveLength(2);

        $('.js-macete-add-stage-component').trigger('click');
        expect($('.js-macete-stage-component-row')).toHaveLength(3);
        expect($('select.js-macete-stage-component-stage').eq(2).attr('name')).toBe('stage_components[2][stage_id]');

        $('.js-macete-remove-stage-component').eq(0).trigger('click');
        expect($('.js-macete-stage-component-row')).toHaveLength(2);
    });

    it('sem o template, Adicionar não faz nada', () => {
        const root = mount(page({ rows: 1 }));
        root.querySelector('#macete-stage-component-template')?.remove();
        initLessonPlanForm(root, {});

        $('.js-macete-add-stage-component').trigger('click');
        expect($('.js-macete-stage-component-row')).toHaveLength(1);
    });
});

describe('macete/lesson-plan-form.js: componentes da etapa', () => {
    it('trocar a etapa pede os componentes à rota da view e monta a lista', async () => {
        mockedPost.mockResolvedValue([
            { id: 3, name: 'Matemática' },
            { id: 5, name: 'Ciências' },
        ]);
        initLessonPlanForm(mount(), { disciplinesRoute: TEMPLATES_GETDISCIPLINES });

        chooseStage(0, '14');
        await flush();

        expect(mockedPost).toHaveBeenCalledWith(url(TEMPLATES_GETDISCIPLINES), { stage: ['14'] });
        const options = $('select.js-macete-stage-component-discipline option')
            .map((_, el) => ({ value: el.getAttribute('value'), text: el.textContent }))
            .get();
        expect(options).toEqual([
            { value: '', text: 'Selecione o componente' },
            { value: '3', text: 'Matemática' },
            { value: '5', text: 'Ciências' },
        ]);
    });

    it('sem configuração, usa a rota dos planos', async () => {
        mockedPost.mockResolvedValue([]);
        initLessonPlanForm(mount(), {});

        chooseStage(0, '14');
        await flush();

        expect(mockedPost).toHaveBeenCalledWith(url(LESSONSPLAN_GETDISCIPLINES), { stage: ['14'] });
    });

    it('o nome do componente vem escapado (nada vira HTML)', async () => {
        mockedPost.mockResolvedValue([{ id: '1"><b>', name: '<img src=x onerror=alert(1)>' }]);
        initLessonPlanForm(mount(), {});

        chooseStage(0, '14');
        await flush();

        expect(
            $('select.js-macete-stage-component-discipline img, select.js-macete-stage-component-discipline b'),
        ).toHaveLength(0);
        expect($('select.js-macete-stage-component-discipline option').eq(1).text()).toBe(
            '<img src=x onerror=alert(1)>',
        );
    });

    it('voltar para "sem etapa" limpa a lista e não faz pedido', async () => {
        mockedPost.mockResolvedValue([{ id: 3, name: 'Matemática' }]);
        initLessonPlanForm(mount(), {});
        chooseStage(0, '14');
        await flush();
        mockedPost.mockClear();

        chooseStage(0, '');
        await flush();

        expect(mockedPost).not.toHaveBeenCalled();
        expect($('select.js-macete-stage-component-discipline option')).toHaveLength(1);
        expect($('select.js-macete-stage-component-discipline option').text()).toBe('Selecione a etapa primeiro');
    });

    it('a resposta de um pedido antigo é descartada quando a etapa mudou de novo', async () => {
        /** @type {(value: unknown) => void} */
        let answerFirst = () => {};
        mockedPost.mockImplementationOnce(() => new Promise((resolve) => (answerFirst = resolve)));
        mockedPost.mockResolvedValueOnce([{ id: 9, name: 'Do segundo pedido' }]);
        initLessonPlanForm(mount(), {});

        chooseStage(0, '14');
        chooseStage(0, '15');
        await flush();
        answerFirst([{ id: 1, name: 'Do primeiro pedido' }]);
        await flush();

        const texts = $('select.js-macete-stage-component-discipline option')
            .map((_, el) => el.textContent)
            .get();
        expect(texts).toEqual(['Selecione o componente', 'Do segundo pedido']);
    });

    it('se o pedido falha, a lista continua como estava (o core/http já avisou a pessoa)', async () => {
        mockedPost.mockRejectedValue(new Error('falhou'));
        initLessonPlanForm(mount(), {});

        chooseStage(0, '14');
        await flush();

        expect($('select.js-macete-stage-component-discipline option').text()).toBe('Selecione a etapa primeiro');
    });
});

describe('macete/lesson-plan-form.js: campos por etapa e resumo', () => {
    it('os campos das etapas escolhidas aparecem e são habilitados; os outros ficam escondidos e desabilitados', async () => {
        mockedPost.mockResolvedValue([]);
        initLessonPlanForm(mount(), {});
        expect($('.js-macete-stage-field.hide')).toHaveLength(2);
        expect($('.js-macete-stage-empty').hasClass('hide')).toBe(false);

        chooseStage(0, '15');
        await flush();

        expect($('.js-macete-stage-field[data-stage-id="15"]').hasClass('hide')).toBe(false);
        expect($('textarea[name="s15"]').prop('disabled')).toBe(false);
        expect($('.js-macete-stage-field[data-stage-id="14"]').hasClass('hide')).toBe(true);
        expect($('textarea[name="s14"]').prop('disabled')).toBe(true);
        expect($('.js-macete-stage-empty').hasClass('hide')).toBe(true);
    });

    it('o resumo mostra etapas e componentes, a unidade e as habilidades', async () => {
        mockedPost.mockResolvedValue([{ id: 3, name: 'Matemática' }]);
        initLessonPlanForm(mount(), {});

        chooseStage(0, '14');
        await flush();
        $('select.js-macete-stage-component-discipline').val('3').trigger('change');
        $('.js-macete-unit').val('  II Unidade  ').trigger('input');

        expect($('.js-macete-summary-stage').text()).toBe('1 etapa');
        expect($('.js-macete-summary-discipline').text()).toBe('1º Ano — Matemática');
        expect($('.js-macete-summary-unit').text()).toBe('II Unidade');
        expect($('.js-macete-summary-abilities').text()).toBe('0 habilidades');
    });

    it('uma linha ainda sem etapa conta como uma etapa (o resumo só ignora o texto "Selecione a etapa"; mantido do legado)', () => {
        initLessonPlanForm(mount(), {});

        expect($('.js-macete-summary-stage').text()).toBe('1 etapa');
        expect($('.js-macete-summary-discipline').text()).toBe(
            'Selecione o Ano/Série — Selecione o Ano/Série primeiro',
        );
    });

    it('a unidade em branco vira um traço', () => {
        initLessonPlanForm(mount(), {});
        expect($('.js-macete-summary-unit').text()).toBe('—');
    });

    it('o resumo acompanha a lista de habilidades (singular e plural)', async () => {
        initLessonPlanForm(mount(), {});
        const list = $('.js-macete-abilities-selected');

        list.append('<div class="ability-panel-option"></div>');
        await flush();
        expect($('.js-macete-summary-abilities').text()).toBe('1 habilidade');

        list.append('<div class="ability-panel-option"></div>');
        await flush();
        expect($('.js-macete-summary-abilities').text()).toBe('2 habilidades');
    });
});
