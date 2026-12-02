import $ from 'jquery';
import { beforeEach, describe, expect, it } from 'vitest';
import { setBody } from '../../../legacy-bridge/testing/dom.js';
import { initTabs } from './tabs.js';

const PAGE = `
<form id="form">
    <button type="button" class="js-macete-prev hide">Voltar</button>
    <button type="button" class="js-macete-next">Próximo</button>
    <button type="submit" class="js-macete-save hide">Salvar</button>
    <ul>
        <li class="t-tabs__item active"><a class="js-macete-tab-link" href="#one">1</a></li>
        <li class="t-tabs__item"><a class="js-macete-tab-link" href="#two">2</a></li>
        <li class="t-tabs__item"><a class="js-macete-tab-link" href="#three">3</a></li>
    </ul>
    <div id="one" class="js-macete-tab-panel"></div>
    <div id="two" class="js-macete-tab-panel hide"></div>
    <div id="three" class="js-macete-tab-panel hide"></div>
</form>`;

/** @returns {{ visible: string[], buttons: { prev: boolean, next: boolean, save: boolean } }} o que a tela mostra */
function state() {
    return {
        visible: $('.js-macete-tab-panel:not(.hide)')
            .map((_, el) => el.id)
            .get(),
        buttons: {
            prev: !$('.js-macete-prev').hasClass('hide'),
            next: !$('.js-macete-next').hasClass('hide'),
            save: !$('.js-macete-save').hasClass('hide'),
        },
    };
}

beforeEach(() => {
    setBody(document, PAGE);
    initTabs(/** @type {HTMLElement} */ (document.getElementById('form')));
});

describe('macete/shared/tabs.js', () => {
    it('começa na primeira aba, sem Voltar e sem Salvar', () => {
        expect(state()).toEqual({ visible: ['one'], buttons: { prev: false, next: true, save: false } });
        expect($('.t-tabs__item.active a').attr('href')).toBe('#one');
    });

    it('Próximo avança até a última aba, onde some o Próximo e aparece o Salvar', () => {
        $('.js-macete-next').trigger('click');
        expect(state()).toEqual({ visible: ['two'], buttons: { prev: true, next: true, save: false } });

        $('.js-macete-next').trigger('click');
        expect(state()).toEqual({ visible: ['three'], buttons: { prev: true, next: false, save: true } });
    });

    it('Voltar retorna à aba anterior e não passa da primeira', () => {
        $('.js-macete-next').trigger('click');
        $('.js-macete-prev').trigger('click');
        expect(state().visible).toEqual(['one']);

        $('.js-macete-prev').removeClass('hide').trigger('click');
        expect(state().visible).toEqual(['one']);
    });

    it('clicar numa aba a ativa e segue as regras dos botões', () => {
        const event = $.Event('click');
        $('.js-macete-tab-link[href="#three"]').trigger(event);

        expect(event.isDefaultPrevented()).toBe(true);
        expect(state()).toEqual({ visible: ['three'], buttons: { prev: true, next: false, save: true } });
        expect($('.t-tabs__item.active a').attr('href')).toBe('#three');
    });

    it('Próximo na última aba não faz nada', () => {
        $('.js-macete-tab-link[href="#three"]').trigger('click');
        $('.js-macete-next').removeClass('hide').trigger('click');
        expect(state().visible).toEqual(['three']);
    });

    it('não mexe em abas de fora da página', () => {
        setBody(
            document,
            `${PAGE}<div id="other"><a class="js-macete-tab-link" href="#x">x</a><div id="x" class="js-macete-tab-panel hide"></div></div>`,
        );
        initTabs(/** @type {HTMLElement} */ (document.getElementById('form')));

        $('#other .js-macete-tab-link').trigger('click');
        expect($('#x').hasClass('hide')).toBe(true);
        expect(state().visible).toEqual(['one']);
    });
});
