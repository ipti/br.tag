import $ from 'jquery';
import Quill from 'quill';
import 'quill/dist/quill.snow.css';
import { sanitize } from '../../../core/sanitize.js';

/** Tags e atributos que o editor aceita (o que o toolbar produz: negrito, itálico, listas e link). */
const ALLOWED_TAGS = ['p', 'br', 'strong', 'b', 'em', 'i', 'ul', 'ol', 'li', 'a', 'div'];
const ALLOWED_ATTR = ['href', 'target', 'rel', 'data-list'];

/** Textareas que viram editor de texto formatado. */
const TEXTAREA_SELECTOR = 'textarea.t-field-tarea__input';

/** Chave do `$.data` onde fica o editor Quill de cada textarea. */
const EDITOR_KEY = 'macete-rich-text';

/**
 * Sanitiza o HTML que entra no editor. É sempre sanitizado, em qualquer layout (o legado só sanitizava quando o
 * `purify.min.js` estava na página, e devolvia o conteúdo sem filtro quando não estava).
 *
 * @param {string | undefined} content
 * @returns {string}
 */
export function sanitizeForEditor(content) {
    return sanitize(content ?? '', { ALLOWED_TAGS, ALLOWED_ATTR });
}

/**
 * Troca um textarea por um editor Quill (a textarea fica escondida e recebe o HTML a cada mudança). Textarea
 * desabilitada (campo de uma etapa que não foi escolhida) e textarea que já tem editor são ignoradas.
 *
 * @param {JQuery} textarea
 * @returns {void}
 */
function initEditor(textarea) {
    if (textarea.data(EDITOR_KEY) || textarea.prop('disabled')) {
        return;
    }

    const wrapper = $('<div class="macete-rich-text" aria-label="Editor de texto pedagógico"></div>');
    const container = $('<div class="macete-rich-text__editor"></div>');
    container.appendTo(wrapper);
    wrapper.insertBefore(textarea);

    const editor = new Quill(/** @type {HTMLElement} */ (container[0]), {
        theme: 'snow',
        formats: ['bold', 'italic', 'list', 'link'],
        modules: {
            toolbar: [['bold', 'italic'], [{ list: 'ordered' }, { list: 'bullet' }], ['link'], ['clean']],
        },
    });
    const rows = Number.parseInt(textarea.attr('rows') ?? '', 10);
    const editorMinHeight = Number.isNaN(rows) ? 110 : Math.max(70, rows * 22);
    editor.root.style.minHeight = `${editorMinHeight}px`;

    const initialContent = sanitizeForEditor(String(textarea.val() ?? ''));
    if (initialContent) {
        editor.clipboard.dangerouslyPasteHTML(initialContent, 'silent');
    }

    textarea.addClass('macete-rich-text__source').attr('aria-hidden', 'true');
    textarea.data(EDITOR_KEY, editor);
    editor.on('text-change', () => {
        textarea.val(editor.root.innerHTML);
    });
}

/**
 * Inicia o editor em todas as textareas de texto formatado de `scope` que ainda não têm um.
 *
 * @param {ParentNode} scope
 * @returns {void}
 */
export function initRichText(scope) {
    $(scope)
        .find(TEXTAREA_SELECTOR)
        .each((_, element) => {
            initEditor($(element));
        });
}

/**
 * Antes de enviar o formulário, copia o HTML de cada editor para a sua textarea (o `text-change` já faz isso a cada
 * mudança; o envio garante o valor final mesmo se algum evento não chegou). Vale para os três formulários do módulo
 * (plano, modelo e registro): o legado cobria só dois, e o de modelos dependia do `text-change`.
 *
 * @param {HTMLElement} root elemento da página, que é o próprio `<form>` ou está dentro dele
 * @returns {void}
 */
export function syncRichTextOnSubmit(root) {
    const form = root instanceof HTMLFormElement ? root : root.closest('form');
    if (!form) {
        return;
    }

    $(form).on('submit', () => {
        $(form)
            .find('textarea.macete-rich-text__source')
            .each((_, element) => {
                const textarea = $(element);
                const editor = /** @type {Quill | undefined} */ (textarea.data(EDITOR_KEY));
                if (editor) {
                    textarea.val(editor.root.innerHTML);
                }
            });
    });
}
