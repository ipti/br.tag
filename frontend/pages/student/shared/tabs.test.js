import $ from 'jquery';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { setBody } from '../../../legacy-bridge/testing/dom.js';
import { initFormTabs } from './tabs.js';

const TABS_DOM = `
<form id="tabs-form">
    <div class="t-tabs js-tab-control">
        <ul>
            <li id="tab-step-one" class="active"><a href="#step-one">Passo 1</a></li>
            <li id="tab-step-two"><a href="#step-two">Passo 2</a></li>
            <li id="tab-step-three"><a href="#step-three">Passo 3</a></li>
        </ul>
    </div>
    <div class="tab-content">
        <div class="tab-pane active" id="step-one">Conteúdo 1</div>
        <div class="tab-pane" id="step-two">Conteúdo 2</div>
        <div class="tab-pane" id="step-three">Conteúdo 3</div>
    </div>
    <div class="buttons">
        <a class="prev" style="display:none;">Anterior</a>
        <a class="next">Próximo</a>
        <button class="last" type="submit" style="display:none;">Salvar</button>
    </div>
</form>`;

describe('student/shared/tabs.js', () => {
    beforeEach(() => {
        setBody(document, TABS_DOM);
    });

    afterEach(() => {
        document.body.replaceChildren();
    });

    it('navega por .next, .prev e clique direto na aba atualizando painéis e visibilidade dos botões (create)', () => {
        const scrollSpy = vi.fn();
        const root = /** @type {HTMLElement} */ (document.getElementById('tabs-form'));
        const controller = initFormTabs(root, {
            tabs: ['tab-step-one', 'tab-step-two', 'tab-step-three'],
            isUpdate: false,
            onScrollTop: scrollSpy,
        });

        expect(controller.getCurrentIndex()).toBe(0);

        $(root).find('.next').trigger('click');
        expect(controller.getCurrentIndex()).toBe(1);
        expect(document.getElementById('tab-step-two')?.classList.contains('active')).toBe(true);
        expect(document.getElementById('step-two')?.classList.contains('active')).toBe(true);
        expect(document.getElementById('step-one')?.classList.contains('active')).toBe(false);
        expect($(root).find('.prev').css('display')).not.toBe('none');
        expect($(root).find('.next').css('display')).not.toBe('none');
        expect($(root).find('.last').css('display')).toBe('none');

        $(root).find('.next').trigger('click');
        expect(controller.getCurrentIndex()).toBe(2);
        expect($(root).find('.next').css('display')).toBe('none');
        expect($(root).find('.last').css('display')).not.toBe('none');

        $(root).find('.prev').trigger('click');
        expect(controller.getCurrentIndex()).toBe(1);
        expect($(root).find('.last').css('display')).toBe('none');

        $(root).find('#tab-step-one a').trigger('click');
        expect(controller.getCurrentIndex()).toBe(0);
        expect($(root).find('.prev').css('display')).toBe('none');
        expect($(root).find('.next').css('display')).not.toBe('none');
        expect(scrollSpy).toHaveBeenCalledTimes(4);
    });

    it('mantém .last visível em todas as abas quando isUpdate=true e ignora índices fora do intervalo', () => {
        const root = /** @type {HTMLElement} */ (document.getElementById('tabs-form'));
        const controller = initFormTabs(root, {
            tabs: ['tab-step-one', 'tab-step-two'],
            isUpdate: true,
            onScrollTop: vi.fn(),
        });

        controller.changeTab(0);
        expect($(root).find('.last').css('display')).not.toBe('none');

        controller.changeTab(-1);
        controller.changeTab(99);
        expect(controller.getCurrentIndex()).toBe(0);
    });
});
