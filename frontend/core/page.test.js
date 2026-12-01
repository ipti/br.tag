import { afterEach, describe, expect, it, vi } from 'vitest';
import { initWithin, onPage, registerInitializer, resetInitializers } from './page.js';

describe('core/page.js', () => {
    afterEach(() => {
        resetInitializers();
        document.body.innerHTML = '';
    });

    it('executa onPage via $(fn), lê JSON de TFrontend::jsonScript filho e roda initWithin(root)', () => {
        const root = document.createElement('div');
        root.setAttribute('data-page', 'macete/lesson-plan-form');

        const script = document.createElement('script');
        script.type = 'application/json';
        script.id = 'macete-config';
        script.textContent = JSON.stringify({ lessonId: 42, readonly: false });
        root.appendChild(script);

        const input = document.createElement('input');
        input.className = 'js-select';
        root.appendChild(input);
        document.body.appendChild(root);

        const initSpy = vi.fn();
        registerInitializer('.js-select', initSpy);

        const pageSpy = vi.fn();
        onPage('macete/lesson-plan-form', pageSpy);

        expect(initSpy).toHaveBeenCalledTimes(1);
        expect(initSpy).toHaveBeenCalledWith(input);
        expect(pageSpy).toHaveBeenCalledTimes(1);
        expect(pageSpy).toHaveBeenCalledWith(root, { lessonId: 42, readonly: false });
    });

    it('lê configuração via data-config-id e não executa quando [data-page] não corresponde', () => {
        const cfg = document.createElement('script');
        cfg.type = 'application/json';
        cfg.id = 'custom-page-cfg';
        cfg.textContent = JSON.stringify({ school: '12345678' });
        document.body.appendChild(cfg);

        const root = document.createElement('div');
        root.setAttribute('data-page', 'grades/release');
        root.setAttribute('data-config-id', 'custom-page-cfg');
        document.body.appendChild(root);

        const matchingSpy = vi.fn();
        const otherSpy = vi.fn();

        onPage('grades/release', matchingSpy);
        onPage('student/form', otherSpy);

        expect(matchingSpy).toHaveBeenCalledWith(root, { school: '12345678' });
        expect(otherSpy).not.toHaveBeenCalled();
    });

    it('initWithin inicializa partials novos sem repetir elementos já inicializados e permite desregistrar', () => {
        const container = document.createElement('div');
        const first = document.createElement('select');
        first.className = 'js-widget';
        container.appendChild(first);
        document.body.appendChild(container);

        const spy = vi.fn();
        const unregister = registerInitializer('.js-widget', spy);

        initWithin(container);
        initWithin(container);
        expect(spy).toHaveBeenCalledTimes(1);

        const second = document.createElement('select');
        second.className = 'js-widget';
        container.appendChild(second);

        initWithin(container);
        expect(spy).toHaveBeenCalledTimes(2);
        expect(spy).toHaveBeenLastCalledWith(second);

        unregister();
        const third = document.createElement('select');
        third.className = 'js-widget';
        container.appendChild(third);

        initWithin(container);
        expect(spy).toHaveBeenCalledTimes(2);
    });
});
