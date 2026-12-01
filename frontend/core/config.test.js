import { afterEach, describe, expect, it } from 'vitest';
import { getCsrfToken, getLayoutConfig, parseJsonText, readJsonScript } from './config.js';

describe('core/config.js', () => {
    afterEach(() => {
        document.head.innerHTML = '';
        document.body.innerHTML = '';
    });

    it('parseJsonText devolve null para string vazia, nula ou JSON inválido e objeto para JSON válido', () => {
        expect(parseJsonText(null)).toBeNull();
        expect(parseJsonText(undefined)).toBeNull();
        expect(parseJsonText('   ')).toBeNull();
        expect(parseJsonText('{invalido')).toBeNull();
        expect(parseJsonText('{"ok":true}')).toEqual({ ok: true });
    });

    it('readJsonScript lê apenas <script type="application/json"> e aceita root customizado', () => {
        const div = document.createElement('div');
        div.id = 'not-a-script';
        div.textContent = '{"a":1}';
        document.body.appendChild(div);
        expect(readJsonScript('not-a-script')).toBeNull();

        const plainScript = document.createElement('script');
        plainScript.id = 'wrong-type';
        plainScript.type = 'text/plain';
        plainScript.textContent = '{"a":1}';
        document.body.appendChild(plainScript);
        expect(readJsonScript('wrong-type')).toBeNull();

        const container = document.createElement('section');
        const jsonScript = document.createElement('script');
        jsonScript.id = 'scoped-config';
        jsonScript.type = 'application/json';
        jsonScript.textContent = JSON.stringify({ school: '28000001' });
        container.appendChild(jsonScript);

        expect(readJsonScript('scoped-config', container)).toEqual({ school: '28000001' });
        expect(readJsonScript('missing-id', container)).toBeNull();
    });

    it('getLayoutConfig devolve padrão seguro sem script e prioriza #tag-layout-config sobre #tag-config', () => {
        expect(getLayoutConfig()).toEqual({ baseUrl: '' });

        const legacy = document.createElement('script');
        legacy.type = 'application/json';
        legacy.id = 'tag-config';
        legacy.textContent = JSON.stringify({ baseUrl: '/fallback/', csrfToken: 'json-tok' });
        document.head.appendChild(legacy);

        expect(getLayoutConfig()).toEqual({ baseUrl: '/fallback', buildUrl: undefined, csrfToken: 'json-tok' });

        const layout = document.createElement('script');
        layout.type = 'application/json';
        layout.id = 'tag-layout-config';
        layout.textContent = JSON.stringify({ baseUrl: '/app/', buildUrl: '/app/build/' });
        document.head.appendChild(layout);

        expect(getLayoutConfig()).toEqual({ baseUrl: '/app', buildUrl: '/app/build/', csrfToken: undefined });
    });

    it('getCsrfToken prioriza <meta name="csrf-token"> e faz fallback para csrfToken no JSON do layout', () => {
        expect(getCsrfToken()).toBe('');

        const cfg = document.createElement('script');
        cfg.type = 'application/json';
        cfg.id = 'tag-layout-config';
        cfg.textContent = JSON.stringify({ baseUrl: '', csrfToken: 'from-json' });
        document.head.appendChild(cfg);
        expect(getCsrfToken()).toBe('from-json');

        const meta = document.createElement('meta');
        meta.name = 'csrf-token';
        meta.content = 'from-meta';
        document.head.appendChild(meta);
        expect(getCsrfToken()).toBe('from-meta');
    });
});
