import $ from 'jquery';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { setBody } from '../../../legacy-bridge/testing/dom.js';
import { initRichText, sanitizeForEditor, syncRichTextOnSubmit } from './rich-text.js';

beforeEach(() => {
    // O Quill mede o layout de uma faixa de texto, que o jsdom não implementa.
    Range.prototype.getBoundingClientRect = () => /** @type {DOMRect} */ (/** @type {unknown} */ ({}));
    Range.prototype.getClientRects = () => /** @type {DOMRectList} */ (/** @type {unknown} */ ([]));
});

afterEach(() => {
    document.body.replaceChildren();
});

describe('macete/shared/rich-text.js: sanitizeForEditor', () => {
    it('deixa passar o que o editor produz (negrito, itálico, listas e link)', () => {
        const markup =
            '<p>a <strong>b</strong> <em>c</em></p><ul><li>d</li></ul><ol><li data-list="bullet">e</li></ol><a href="https://x.test/p" target="_blank" rel="noopener">f</a>';
        expect(sanitizeForEditor(markup)).toBe(markup);
    });

    it('sanitiza sempre: tira script, manipulador de evento, javascript: e tags fora da lista', () => {
        const dirty =
            '<p onclick="alert(1)">oi<script>alert(2)</script><img src=x onerror="alert(3)"><a href="javascript:alert(4)">l</a><h1>t</h1><span>s</span></p>';
        const clean = sanitizeForEditor(dirty);

        expect(clean).not.toMatch(/script|onclick|onerror|javascript:|<img|<h1|<span/i);
        expect(clean).toContain('oi');
        expect(clean).toContain('<a>l</a>');
    });

    it('aceita vazio e indefinido', () => {
        expect(sanitizeForEditor('')).toBe('');
        expect(sanitizeForEditor(undefined)).toBe('');
    });
});

describe('macete/shared/rich-text.js: editor', () => {
    const FORM = `
<form id="form">
    <textarea class="t-field-tarea__input" rows="8" name="a">&lt;p&gt;Inicial &lt;strong&gt;negrito&lt;/strong&gt;&lt;script&gt;alert(1)&lt;/script&gt;&lt;/p&gt;</textarea>
    <textarea class="t-field-tarea__input" name="b" disabled></textarea>
    <textarea class="other" name="c"></textarea>
</form>`;

    it('troca só as textareas de texto formatado e habilitadas por um editor e esconde a textarea', () => {
        setBody(document, FORM);
        initRichText(document);

        expect($('.macete-rich-text')).toHaveLength(1);
        expect($('textarea[name="a"]').hasClass('macete-rich-text__source')).toBe(true);
        expect($('textarea[name="a"]').attr('aria-hidden')).toBe('true');
        expect($('textarea[name="b"]').hasClass('macete-rich-text__source')).toBe(false);
        expect($('textarea[name="c"]').hasClass('macete-rich-text__source')).toBe(false);
    });

    it('carrega o conteúdo inicial já sanitizado e não inicia o mesmo campo duas vezes', () => {
        setBody(document, FORM);
        initRichText(document);
        initRichText(document);

        expect($('.macete-rich-text')).toHaveLength(1);
        const editor = document.querySelector('.ql-editor');
        expect(editor?.innerHTML).toContain('<strong>negrito</strong>');
        expect(editor?.innerHTML).not.toContain('script');
        expect(editor?.textContent).toContain('Inicial');
    });

    it('a altura mínima vem do `rows` da textarea (110px sem `rows`)', () => {
        setBody(document, FORM);
        initRichText(document);

        expect(/** @type {HTMLElement} */ (document.querySelector('.ql-editor')).style.minHeight).toBe('176px');

        setBody(
            document,
            '<textarea class="t-field-tarea__input"></textarea><textarea class="t-field-tarea__input" rows="2"></textarea>',
        );
        initRichText(document);
        const heights = Array.from(
            document.querySelectorAll('.ql-editor'),
            (el) => /** @type {HTMLElement} */ (el).style.minHeight,
        );
        expect(heights).toEqual(['110px', '70px']);
    });

    it('o texto digitado vai para a textarea; o envio do formulário copia o HTML final', () => {
        setBody(document, FORM);
        const form = /** @type {HTMLElement} */ (document.getElementById('form'));
        syncRichTextOnSubmit(form);
        initRichText(form);

        const editor = /** @type {HTMLElement} */ (document.querySelector('.ql-editor'));
        editor.innerHTML = '<p>Novo texto</p>';
        // o Quill observa o DOM por MutationObserver (assíncrono): o envio precisa valer mesmo antes disso
        $('textarea[name="a"]').val('desatualizado');
        form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));

        expect($('textarea[name="a"]').val()).toBe('<p>Novo texto</p>');
    });

    it('syncRichTextOnSubmit aceita um elemento dentro do <form>', () => {
        setBody(
            document,
            `<form id="form"><div id="root"><textarea class="t-field-tarea__input"></textarea></div></form>`,
        );
        const root = /** @type {HTMLElement} */ (document.getElementById('root'));
        syncRichTextOnSubmit(root);
        initRichText(root);

        /** @type {HTMLElement} */ (document.querySelector('.ql-editor')).innerHTML = '<p>X</p>';
        document.getElementById('form')?.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
        expect($('textarea').val()).toBe('<p>X</p>');
    });

    it('syncRichTextOnSubmit sem <form> não faz nada', () => {
        setBody(document, '<div id="root"></div>');
        expect(() => syncRichTextOnSubmit(/** @type {HTMLElement} */ (document.getElementById('root')))).not.toThrow();
    });
});
