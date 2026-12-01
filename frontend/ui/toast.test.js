import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { clearToasts, showToast, toast } from './toast.js';

describe('ui/toast.js', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        clearToasts();
        document.body.innerHTML = '';
    });

    afterEach(() => {
        clearToasts();
        vi.useRealTimers();
    });

    it('cria região aria-live, insere texto via textContent (sem XSS) e aplica classes/roles por variante', () => {
        const handle = toast.error('<img src=x onerror=alert(1)>');

        const container = document.querySelector('.t-toast-container');
        expect(container?.getAttribute('aria-live')).toBe('polite');
        expect(handle.element.classList.contains('t-toast--error')).toBe(true);
        expect(handle.element.getAttribute('role')).toBe('alert');
        expect(handle.element.querySelector('img')).toBeNull();
        expect(handle.element.querySelector('.t-toast__message')?.textContent).toBe('<img src=x onerror=alert(1)>');

        const ok = toast.success('Salvo');
        expect(ok.element.classList.contains('t-toast--success')).toBe(true);
        expect(ok.element.getAttribute('role')).toBe('status');

        const warn = toast.warning('Atenção');
        expect(warn.element.classList.contains('t-toast--warning')).toBe(true);

        const info = toast.info('Informação');
        expect(info.element.classList.contains('t-toast--info')).toBe(true);
    });

    it('fecha automaticamente após duration e ao clicar no botão de fechar', () => {
        toast.info('Temporário', { duration: 2000 });
        expect(document.querySelectorAll('.t-toast')).toHaveLength(1);

        vi.advanceTimersByTime(1999);
        expect(document.querySelectorAll('.t-toast')).toHaveLength(1);

        vi.advanceTimersByTime(1);
        expect(document.querySelectorAll('.t-toast')).toHaveLength(0);

        const manual = showToast('Fixo', { duration: 0 });
        vi.advanceTimersByTime(60000);
        expect(document.querySelectorAll('.t-toast')).toHaveLength(1);

        const closeBtn = manual.element.querySelector('.t-toast__close');
        expect(closeBtn).toBeInstanceOf(HTMLButtonElement);
        /** @type {HTMLButtonElement} */ (closeBtn).click();
        expect(document.querySelectorAll('.t-toast')).toHaveLength(0);
    });

    it('mantém no máximo 5 toasts visíveis removendo o mais antigo', () => {
        for (let i = 1; i <= 7; i += 1) {
            toast.info(`Toast ${i}`, { duration: 0 });
        }

        const visible = Array.from(document.querySelectorAll('.t-toast__message')).map((el) => el.textContent);
        expect(visible).toEqual(['Toast 3', 'Toast 4', 'Toast 5', 'Toast 6', 'Toast 7']);
    });
});
