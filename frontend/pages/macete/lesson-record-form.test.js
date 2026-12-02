import $ from 'jquery';
import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { loadPlugins } from '../../components/testing/plugins.js';
import { get, post } from '../../core/http.js';
import { url } from '../../core/url.js';
import { setBody } from '../../legacy-bridge/testing/dom.js';
import { LESSONSPLAN_GETPLAN } from '../../routes/macete.js';
import { confirmDialog } from '../../ui/dialog.js';
import { toast } from '../../ui/toast.js';
import { initLessonRecordForm } from './lesson-record-form.js';

vi.mock('../../core/http.js', () => ({ post: vi.fn(), get: vi.fn() }));
vi.mock('../../ui/dialog.js', () => ({ confirmDialog: vi.fn() }));
vi.mock('../../ui/toast.js', () => ({ toast: { error: vi.fn() } }));

const mockedGet = /** @type {import('vitest').Mock} */ (/** @type {unknown} */ (get));
const mockedPost = /** @type {import('vitest').Mock} */ (/** @type {unknown} */ (post));
const mockedConfirm = /** @type {import('vitest').Mock} */ (/** @type {unknown} */ (confirmDialog));
const mockedToastError = /** @type {import('vitest').Mock} */ (/** @type {unknown} */ (toast.error));

/** Deixa as promessas pendentes (a resposta do `get`/`post`) terminarem. */
const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

/**
 * @param {{ plan?: string, classroom?: string }} [selected]
 * @returns {string}
 */
function page({ plan = '', classroom = '' } = {}) {
    return `<form id="root" data-page="macete/lesson-record-form">
        <input class="js-macete-date" value="">
        <select class="js-macete-record-classroom">
            <option value="">Selecione a turma</option>
            <option value="9001"${classroom === '9001' ? ' selected' : ''}>1º Ano A</option>
        </select>
        <select class="js-macete-plan-select">
            <option value="">Selecione o plano MACETE</option>
            <option value="7"${plan === '7' ? ' selected' : ''}>Plano 7</option>
        </select>
        <div class="js-macete-abilities-selected">
            <div class="ability-panel-option"><input class="ability-panel-option-id" name="abilities[]" value="1"></div>
        </div>
        <div class="js-macete-plan-summary">
            <span data-summary-field="theme">antigo</span>
            <span data-summary-field="stage">antigo</span>
            <span data-summary-field="discipline">antigo</span>
            <span data-summary-field="classroom"></span>
            <span data-summary-field="abilities">antigo</span>
        </div>
        <a href="#" class="js-macete-delete-record" data-url="/delete/3" data-redirect="/day/3">Excluir</a>
    </form>`;
}

/**
 * @param {string} [markup]
 * @param {{ select2?: boolean }} [options] `select2: false` deixa os campos como o servidor os desenha
 * @returns {HTMLElement}
 */
function mount(markup = page(), { select2 = true } = {}) {
    setBody(document, markup);
    if (select2) {
        // na página, a ponte legada já iniciou o select2 dos campos antes do módulo
        $('.js-macete-record-classroom, .js-macete-plan-select').select2();
    }
    return /** @type {HTMLElement} */ (document.getElementById('root'));
}

/**
 * @param {string} field
 * @returns {string}
 */
function summary(field) {
    return $(`.js-macete-plan-summary [data-summary-field="${field}"]`).text();
}

const PLAN = {
    theme: 'Frações',
    stage: '1º Ano',
    discipline: 'Matemática',
    abilities: 'EF01MA01',
    abilityList: [{ id: 5, code: 'EF01MA01', description: 'Contar' }],
};

beforeAll(() => {
    loadPlugins();
});

beforeEach(() => {
    mockedGet.mockReset();
    mockedPost.mockReset();
    mockedConfirm.mockReset();
    mockedToastError.mockReset();
});

afterEach(() => {
    document.body.replaceChildren();
});

describe('macete/lesson-record-form.js: resumo', () => {
    it('a turma escolhida aparece no resumo (e some quando se desmarca)', () => {
        initLessonRecordForm(mount());
        // sem turma escolhida, o select2 devolve o texto da primeira opção (o legado sempre mostrou isto)
        expect(summary('classroom')).toBe('Selecione a turma');

        $('.js-macete-record-classroom').val('9001').trigger('change');
        expect(summary('classroom')).toBe('1º Ano A');

        $('.js-macete-record-classroom').val('').trigger('change');
        expect(summary('classroom')).toBe('Selecione a turma');
    });

    it('trocar o plano pede os dados do plano, preenche o resumo e troca as habilidades pelas do plano', async () => {
        mockedGet.mockResolvedValue(PLAN);
        initLessonRecordForm(mount());

        $('.js-macete-plan-select').val('7').trigger('change');
        await flush();

        expect(mockedGet).toHaveBeenCalledWith(url(LESSONSPLAN_GETPLAN, { id: '7' }));
        expect(summary('theme')).toBe('Frações');
        expect(summary('stage')).toBe('1º Ano');
        expect(summary('discipline')).toBe('Matemática');
        expect(summary('abilities')).toBe('EF01MA01');
        const ids = $('.ability-panel-option-id')
            .map((_, el) => String($(el).val()))
            .get();
        expect(ids).toEqual(['5']);
    });

    it('campos que o plano não tem ficam vazios', async () => {
        mockedGet.mockResolvedValue({ theme: 'Só o tema' });
        initLessonRecordForm(mount());

        $('.js-macete-plan-select').val('7').trigger('change');
        await flush();

        expect(summary('theme')).toBe('Só o tema');
        expect(summary('stage')).toBe('');
        expect(summary('abilities')).toBe('');
        expect($('.ability-panel-option')).toHaveLength(0);
    });

    it('tirar o plano limpa o resumo (menos a turma) e não faz pedido', async () => {
        mockedGet.mockResolvedValue(PLAN);
        initLessonRecordForm(mount(page({ classroom: '9001' })));
        $('.js-macete-plan-select').val('7').trigger('change');
        await flush();
        mockedGet.mockClear();

        $('.js-macete-plan-select').val('').trigger('change');
        await flush();

        expect(mockedGet).not.toHaveBeenCalled();
        expect(summary('theme')).toBe('');
        expect(summary('abilities')).toBe('');
        expect(summary('classroom')).toBe('1º Ano A');
    });

    it('abrir com um plano já escolhido (campos sem select2) mostra o resumo, mas NÃO troca as habilidades do registro', async () => {
        mockedGet.mockResolvedValue(PLAN);
        initLessonRecordForm(mount(page({ plan: '7' }), { select2: false }));
        await flush();

        expect(mockedGet).toHaveBeenCalledTimes(1);
        expect(summary('theme')).toBe('Frações');
        const ids = $('.ability-panel-option-id')
            .map((_, el) => String($(el).val()))
            .get();
        expect(ids).toEqual(['1']);
    });

    it('com o select2 aplicado (como na página), abrir com plano já escolhido não pede o plano: vale o resumo do servidor', async () => {
        mockedGet.mockResolvedValue(PLAN);
        initLessonRecordForm(mount(page({ plan: '7' })));
        await flush();

        expect(mockedGet).not.toHaveBeenCalled();
        expect(summary('theme')).toBe('antigo');
    });

    it('abrir sem plano não faz pedido', async () => {
        initLessonRecordForm(mount());
        await flush();
        expect(mockedGet).not.toHaveBeenCalled();
    });

    it('se o pedido do plano falha (o core/http já avisou), o resumo fica como estava', async () => {
        mockedGet.mockRejectedValue(new Error('falhou'));
        initLessonRecordForm(mount());

        $('.js-macete-plan-select').val('7').trigger('change');
        await flush();

        expect(summary('theme')).toBe('antigo');
    });
});

describe('macete/lesson-record-form.js: data', () => {
    it('a data ganha a máscara DD/MM/AAAA', () => {
        initLessonRecordForm(mount());

        const date = $('.js-macete-date');
        expect(date.attr('placeholder')).toBe('DD/MM/AAAA');
        date.val('03032026').trigger('keyup');
        expect(date.val()).toBe('03/03/2026');
    });
});

describe('macete/lesson-record-form.js: excluir o registro', () => {
    /**
     * Troca `window.location` por um dublê (o jsdom não navega) durante `run`.
     *
     * @param {(location: { assign: import('vitest').Mock, reload: import('vitest').Mock }) => Promise<void>} run
     * @returns {Promise<void>}
     */
    async function withLocation(run) {
        const location = { assign: vi.fn(), reload: vi.fn() };
        const original = window.location;
        Object.defineProperty(window, 'location', { configurable: true, value: location });
        try {
            await run(location);
        } finally {
            Object.defineProperty(window, 'location', { configurable: true, value: original });
        }
    }

    it('confirma, envia o POST e vai para o endereço de volta; o link não navega', async () => {
        mockedConfirm.mockResolvedValue(true);
        mockedPost.mockResolvedValue('');
        initLessonRecordForm(mount());

        await withLocation(async (location) => {
            const click = $.Event('click');
            $('.js-macete-delete-record').trigger(click);
            await flush();

            expect(click.isDefaultPrevented()).toBe(true);
            expect(mockedConfirm).toHaveBeenCalledWith(
                expect.objectContaining({ message: 'Excluir este registro de aula? Essa ação não pode ser desfeita.' }),
            );
            expect(mockedPost).toHaveBeenCalledWith('/delete/3', undefined, { silent: true });
            expect(location.assign).toHaveBeenCalledWith('/day/3');
        });
    });

    it('sem endereço de volta, recarrega a página', async () => {
        mockedConfirm.mockResolvedValue(true);
        mockedPost.mockResolvedValue('');
        initLessonRecordForm(mount());
        $('.js-macete-delete-record').removeAttr('data-redirect').removeData('redirect');

        await withLocation(async (location) => {
            $('.js-macete-delete-record').trigger('click');
            await flush();

            expect(location.reload).toHaveBeenCalled();
            expect(location.assign).not.toHaveBeenCalled();
        });
    });

    it('cancelar não envia nada', async () => {
        mockedConfirm.mockResolvedValue(false);
        initLessonRecordForm(mount());

        await withLocation(async (location) => {
            $('.js-macete-delete-record').trigger('click');
            await flush();

            expect(mockedPost).not.toHaveBeenCalled();
            expect(location.assign).not.toHaveBeenCalled();
        });
    });

    it('se o POST falha, avisa e não sai da tela', async () => {
        mockedConfirm.mockResolvedValue(true);
        mockedPost.mockRejectedValue(new Error('falhou'));
        initLessonRecordForm(mount());

        await withLocation(async (location) => {
            $('.js-macete-delete-record').trigger('click');
            await flush();

            expect(mockedToastError).toHaveBeenCalledWith('Não foi possível excluir o registro.');
            expect(location.assign).not.toHaveBeenCalled();
            expect(location.reload).not.toHaveBeenCalled();
        });
    });
});
