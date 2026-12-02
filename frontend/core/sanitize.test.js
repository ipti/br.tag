import { describe, expect, it } from 'vitest';
import { sanitize } from './sanitize.js';

describe('core/sanitize.js', () => {
    it('sanitize remove scripts, handlers inline e javascript: com DOMPurify mantendo HTML seguro', () => {
        const dirty =
            '<p>Olá <b>mundo</b></p><script>evil()</script><a href="javascript:alert(1)" onclick="x()">link</a>';
        const clean = sanitize(dirty);

        expect(clean).toContain('<p>Olá <b>mundo</b></p>');
        expect(clean).not.toContain('<script');
        expect(clean).not.toContain('onclick');
        expect(clean).not.toContain('javascript:');
    });

    it('aceita a configuração do DOMPurify e sempre devolve texto', () => {
        expect(sanitize('<b>a</b><i>b</i>', { ALLOWED_TAGS: ['b'] })).toBe('<b>a</b>b');
        expect(typeof sanitize('<p>x</p>', { RETURN_DOM: true })).toBe('string');
    });
});
