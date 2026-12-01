import { afterEach, describe, expect, it, vi } from 'vitest';
import { alertDialog, confirmDialog } from './dialog.js';

describe('ui/dialog.js', () => {
    afterEach(() => {
        document.body.innerHTML = '';
        vi.restoreAllMocks();
    });

    it('confirmDialog usa fallback (open + t-dialog--fallback) sem showModal, foca Cancelar e resolve true/false', async () => {
        const trigger = document.createElement('button');
        document.body.appendChild(trigger);
        trigger.focus();

        const promise = confirmDialog({
            title: 'Excluir turma',
            message: '<b>Tem certeza?</b>',
            confirmText: 'Excluir',
            cancelText: 'Voltar',
            variant: 'danger',
        });

        const dialog = document.querySelector('dialog.t-dialog');
        expect(dialog).toBeInstanceOf(HTMLElement);
        expect(dialog?.classList.contains('t-dialog--fallback')).toBe(true);
        expect(dialog?.hasAttribute('open')).toBe(true);
        expect(dialog?.querySelector('b')).toBeNull();
        expect(dialog?.querySelector('.t-dialog__body')?.textContent).toBe('<b>Tem certeza?</b>');

        const cancelBtn = dialog?.querySelector('.t-dialog__cancel');
        const confirmBtn = dialog?.querySelector('.t-dialog__confirm');
        expect(cancelBtn?.classList.contains('t-button-secondary')).toBe(true);
        expect(confirmBtn?.classList.contains('t-button-primary')).toBe(true);
        expect(confirmBtn?.classList.contains('t-dialog__confirm--danger')).toBe(true);
        expect(document.activeElement).toBe(cancelBtn);

        /** @type {HTMLButtonElement} */ (confirmBtn).click();
        await expect(promise).resolves.toBe(true);
        expect(document.querySelector('dialog.t-dialog')).toBeNull();
        expect(document.activeElement).toBe(trigger);
    });

    it('confirmDialog cancela com ESC no modo fallback e resolve false', async () => {
        const promise = confirmDialog('Deseja sair?');

        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
        await expect(promise).resolves.toBe(false);
        expect(document.querySelector('dialog.t-dialog')).toBeNull();
    });

    it('usa showModal() nativo quando disponível e cancela no evento cancel', async () => {
        const showModalSpy = vi.fn(function () {
            // @ts-expect-error -- jsdom não implementa showModal nativamente.
            this.setAttribute('open', '');
        });
        const closeSpy = vi.fn(function () {
            // @ts-expect-error -- jsdom não implementa close nativamente.
            this.removeAttribute('open');
        });

        const origCreate = document.createElement.bind(document);
        vi.spyOn(document, 'createElement').mockImplementation((tagName, options) => {
            const el = origCreate(tagName, options);
            if (tagName === 'dialog') {
                // @ts-expect-error -- simula navegador com <dialog>.showModal().
                el.showModal = showModalSpy;
                // @ts-expect-error -- simula navegador com <dialog>.close().
                el.close = closeSpy;
            }
            return el;
        });

        const promise = confirmDialog('Confirmar ação?');
        const dialog = document.querySelector('dialog.t-dialog');

        expect(showModalSpy).toHaveBeenCalledTimes(1);
        expect(dialog?.classList.contains('t-dialog--fallback')).toBe(false);

        dialog?.dispatchEvent(new Event('cancel', { cancelable: true }));
        await expect(promise).resolves.toBe(false);
        expect(closeSpy).toHaveBeenCalledTimes(1);
    });

    it('alertDialog renderiza somente o botão de confirmação e resolve ao clicar', async () => {
        const promise = alertDialog({ title: 'Atenção', message: 'Operação concluída', confirmText: 'Entendi' });
        const dialog = document.querySelector('dialog.t-dialog');

        expect(dialog?.querySelector('.t-dialog__cancel')).toBeNull();
        const confirmBtn = dialog?.querySelector('.t-dialog__confirm');
        expect(confirmBtn?.textContent).toBe('Entendi');
        expect(document.activeElement).toBe(confirmBtn);

        /** @type {HTMLButtonElement} */ (confirmBtn).click();
        await expect(promise).resolves.toBeUndefined();
        expect(document.querySelector('dialog.t-dialog')).toBeNull();
    });
});
