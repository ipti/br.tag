import { describe, expect, it } from 'vitest';
import { escapeHtml, html, isRawHtml, raw, sanitize } from './html.js';

describe('core/html.js', () => {
    it('escapa caracteres perigosos em todas as interpolações por padrão', () => {
        const payload = '<img src=x onerror="alert(1)"> & \'teste\'';
        const rendered = html`<p class="msg">${payload}</p>`;

        expect(rendered).toBe(
            '<p class="msg">&lt;img src=x onerror=&quot;alert(1)&quot;&gt; &amp; &#39;teste&#39;</p>',
        );
    });

    it('trata null, undefined e false como string vazia, preservando 0', () => {
        const rendered = html`<span>${null}${undefined}${false}${0}</span>`;
        expect(rendered).toBe('<span>0</span>');
    });

    it('achata arrays recursivamente escapando cada item', () => {
        const items = ['<b>A</b>', ['C & D', null], raw('<em>ok</em>')];
        // prettier-ignore
        const rendered = html`<ul>${items}</ul>`;

        expect(rendered).toBe('<ul>&lt;b&gt;A&lt;/b&gt;C &amp; D<em>ok</em></ul>');
    });

    it('preserva HTML confiável marcado com raw() e identifica via isRawHtml()', () => {
        const trusted = raw('<strong>Seguro</strong>');
        expect(isRawHtml(trusted)).toBe(true);
        expect(isRawHtml('<strong>Texto</strong>')).toBe(false);
        expect(String(trusted)).toBe('<strong>Seguro</strong>');
        expect(html`<div>${trusted}</div>`).toBe('<div><strong>Seguro</strong></div>');
    });

    it('escapeHtml escapa diretamente uma string', () => {
        expect(escapeHtml('<script>"\'&</script>')).toBe('&lt;script&gt;&quot;&#39;&amp;&lt;/script&gt;');
    });

    it('sanitize remove scripts, handlers inline e javascript: com DOMPurify mantendo HTML seguro', () => {
        const dirty =
            '<p>Olá <b>mundo</b></p><script>evil()</script><a href="javascript:alert(1)" onclick="x()">link</a>';
        const clean = sanitize(dirty);

        expect(clean).toContain('<p>Olá <b>mundo</b></p>');
        expect(clean).not.toContain('<script');
        expect(clean).not.toContain('onclick');
        expect(clean).not.toContain('javascript:');
    });
});
