// Testa o alias `jquery` (frontend/vendor/jquery-global.js). É também o exemplo do padrão de teste do front:
// o setup coloca o jQuery 1.12.4 em window.jQuery, como a página faz, e o módulo é importado depois.
import { afterEach, describe, expect, it, vi } from 'vitest';

/** O jQuery que o setup colocou na "página" (jsdom). */
const pageJquery = () => /** @type {{ jQuery?: JQueryStatic }} */ (globalThis).jQuery;

describe('alias jquery (frontend/vendor/jquery-global.js)', () => {
    afterEach(() => {
        vi.resetModules();
    });

    it('entrega a mesma instância que a página expõe em window.jQuery', async () => {
        const { default: shared, $ } = await import('../vendor/jquery-global.js');

        expect(shared).toBe(pageJquery());
        expect($).toBe(shared);
    });

    it('é o jQuery 1.12.4 do plano e funciona no jsdom', async () => {
        const { default: $ } = await import('../vendor/jquery-global.js');

        expect($.fn.jquery).toBe('1.12.4');
        expect($('<div>').text('Aula de Ciências <b>').html()).toBe('Aula de Ciências &lt;b&gt;');
    });

    it('falha com uma mensagem clara quando o jQuery não está na página', async () => {
        const page = /** @type {{ jQuery?: JQueryStatic }} */ (globalThis);
        const saved = page.jQuery;
        delete page.jQuery;
        vi.resetModules();

        try {
            await expect(import('../vendor/jquery-global.js')).rejects.toThrow(/jQuery não está na página/);
        } finally {
            page.jQuery = saved;
        }
    });
});
