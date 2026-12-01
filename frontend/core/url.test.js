import { afterEach, describe, expect, it } from 'vitest';
import fixtures from '../../tests/Integration/Frontend/url-fixtures.json';
import { phpUrlEncode, url } from './url.js';
import { SITE_LOGIN, url as appUrl } from '../routes/app.js';
import { STUDENT_UPDATE, url as studentUrl } from '../routes/student.js';

describe('core/url.js — paridade com Yii::app()->createUrl()', () => {
    afterEach(() => {
        document.head.innerHTML = '';
        document.body.innerHTML = '';
    });

    it('carrega pelo menos 15 fixtures geradas pelo PHP real', () => {
        expect(fixtures.cases.length).toBeGreaterThanOrEqual(15);
    });

    it.each(fixtures.cases)('bate com o CUrlManager real: $name', ({ baseUrl, route, params, expected }) => {
        const paramObj = Array.isArray(params)
            ? {}
            : /** @type {Record<string, import('./url.js').UrlParamValue>} */ (params);
        expect(url(route, paramObj, baseUrl)).toBe(expected);
    });

    it('lê baseUrl de #tag-layout-config emitido por TFrontend::layoutConfig()', () => {
        const script = document.createElement('script');
        script.type = 'application/json';
        script.id = 'tag-layout-config';
        script.textContent = JSON.stringify({ baseUrl: '/escola/', buildUrl: '/escola/build/' });
        document.head.appendChild(script);

        expect(url('site/login', { next: 'home' })).toBe(`/escola/?${'r'}=site/login&next=home`);
    });

    it('aceita fallback #tag-config e ignora chaves undefined', () => {
        const script = document.createElement('script');
        script.type = 'application/json';
        script.id = 'tag-config';
        script.textContent = JSON.stringify({ baseUrl: '/sub' });
        document.head.appendChild(script);

        expect(url('site/index', { keep: '1', skip: undefined })).toBe(`/sub/?${'r'}=site/index&keep=1`);
    });

    it('codifica caracteres especiais no padrão PHP urlencode', () => {
        expect(phpUrlEncode("a b!~*'()")).toBe('a+b%21%7E%2A%27%28%29');
    });

    it('funciona com as constantes e url() dos módulos gerados em frontend/routes/', () => {
        expect(appUrl(SITE_LOGIN)).toBe(`/?${'r'}=site/login`);
        expect(studentUrl(STUDENT_UPDATE, { id: 12 })).toBe(`/?${'r'}=student/student/update&id=12`);
    });

    it('todos os módulos gerados em frontend/routes/ exportam url e constantes de rota válidas', () => {
        const modules = import.meta.glob('../routes/*.js', { eager: true });
        const entries = Object.entries(modules);

        expect(entries.length).toBeGreaterThanOrEqual(30);

        for (const [, mod] of entries) {
            expect(mod.url).toBe(url);
            const routeConsts = Object.entries(mod).filter(([key]) => key !== 'url');
            expect(routeConsts.length).toBeGreaterThan(0);

            for (const [key, value] of routeConsts) {
                expect(key).toMatch(/^[A-Z0-9_]+$/);
                expect(typeof value).toBe('string');
                expect(String(value)).not.toMatch(/^\//);
            }
        }
    });
});
