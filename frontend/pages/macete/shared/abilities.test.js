import $ from 'jquery';
import { afterEach, beforeAll, describe, expect, it, vi } from 'vitest';
import { loadPlugins } from '../../../components/testing/plugins.js';
import { setBody } from '../../../legacy-bridge/testing/dom.js';
import { url } from '../../../core/url.js';
import { ABILITY_SEARCH } from '../../../routes/macete.js';
import { addAbility, initAbilities } from './abilities.js';

const PAGE = `
<form id="root">
    <input type="hidden" class="js-macete-ability-search">
    <div class="js-macete-abilities-selected"></div>
</form>`;

/** @returns {HTMLElement} */
function mount() {
    setBody(document, PAGE);
    return /** @type {HTMLElement} */ (document.getElementById('root'));
}

/** @returns {Array<{ id: string, text: string }>} o que a lista da tela guarda */
function listed() {
    return $('.ability-panel-option')
        .map((_, el) => ({ id: String($(el).find('input').val()), text: $(el).find('span').text() }))
        .get();
}

beforeAll(() => {
    loadPlugins();
});

afterEach(() => {
    vi.restoreAllMocks();
    document.body.replaceChildren();
});

describe('macete/shared/abilities.js: addAbility', () => {
    it('acrescenta a habilidade como abilities[] com o ícone de remover', () => {
        const root = mount();
        addAbility(root, { id: 7, code: 'EF01LP01', description: 'Ler palavras' });

        expect(listed()).toEqual([{ id: '7', text: '(EF01LP01) Ler palavras' }]);
        expect($('.ability-panel-option input').attr('name')).toBe('abilities[]');
        expect($('.ability-panel-option .js-macete-remove-ability')).toHaveLength(1);
    });

    it('não acrescenta sem id nem a mesma habilidade duas vezes', () => {
        const root = mount();
        addAbility(root, null);
        addAbility(root, undefined);
        addAbility(root, { id: 0, code: 'X', description: 'sem id' });
        addAbility(root, { id: 7, code: 'A', description: 'a' });
        addAbility(root, { id: '7', code: 'A', description: 'a' });
        addAbility(root, { id: 8, code: 'B', description: 'b' });

        expect(listed().map((item) => item.id)).toEqual(['7', '8']);
    });

    it('escapa o que vem do servidor (nada vira HTML)', () => {
        const root = mount();
        addAbility(root, {
            id: '1"><img src=x onerror=alert(1)>',
            code: '<b>c</b>',
            description: '<script>alert(2)</script>',
        });

        expect($('.ability-panel-option img, .ability-panel-option script')).toHaveLength(0);
        expect($('.ability-panel-option span').text()).toBe('(<b>c</b>) <script>alert(2)</script>');
        expect($('.ability-panel-option input').val()).toBe('1"><img src=x onerror=alert(1)>');
    });

    it('sem o elemento da lista não faz nada', () => {
        setBody(document, '<div id="root"></div>');
        expect(() =>
            addAbility(/** @type {HTMLElement} */ (document.getElementById('root')), {
                id: 1,
                code: 'a',
                description: 'b',
            }),
        ).not.toThrow();
    });
});

describe('macete/shared/abilities.js: initAbilities', () => {
    it('configura a busca no servidor (3 letras, rota da busca, resposta que não é lista vira lista vazia)', () => {
        const root = mount();
        const select2 = vi.spyOn($.fn, 'select2');
        initAbilities(root);

        const options = /** @type {Select2Options} */ (select2.mock.calls[0][0]);
        expect(options.minimumInputLength).toBe(3);
        expect(options.ajax?.url).toBe(url(ABILITY_SEARCH));
        expect(options.ajax?.data?.('abc', 1)).toEqual({ q: 'abc' });
        expect(options.ajax?.results?.([{ id: 1 }], 1)).toEqual({ results: [{ id: 1 }] });
        expect(options.ajax?.results?.({ erro: true }, 1)).toEqual({ results: [] });
    });

    it('o resultado da lista e o item escolhido saem escapados (o escapeMarkup devolve o texto como veio)', () => {
        const root = mount();
        const select2 = vi.spyOn($.fn, 'select2');
        initAbilities(root);

        const options = /** @type {Select2Options} */ (select2.mock.calls[0][0]);
        const item = { id: 1, code: '<i>x</i>', description: 'a & b' };
        expect(options.formatResult?.(item)).toBe('<div><b>(&lt;i&gt;x&lt;/i&gt;)</b> a &amp; b</div>');
        expect(options.formatSelection?.(item)).toBe('(&lt;i&gt;x&lt;/i&gt;) a &amp; b');
        expect(options.escapeMarkup?.('<b>x</b>')).toBe('<b>x</b>');
    });

    it('escolher no campo acrescenta a habilidade e limpa o campo; o x remove', () => {
        const root = mount();
        initAbilities(root);
        const field = $('.js-macete-ability-search');

        field.select2('data', { id: 5, code: 'C5', description: 'Cinco' });
        field.trigger('change');
        expect(listed()).toEqual([{ id: '5', text: '(C5) Cinco' }]);
        expect(field.select2('val')).toBe('');

        $('.js-macete-remove-ability').trigger('click');
        expect(listed()).toEqual([]);
    });

    it('não faz nada se a página não tem o campo de busca', () => {
        setBody(document, '<form id="root"></form>');
        const select2 = vi.spyOn($.fn, 'select2');
        initAbilities(/** @type {HTMLElement} */ (document.getElementById('root')));
        expect(select2).not.toHaveBeenCalled();
    });
});
