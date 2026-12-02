// Mensagens e marcações de campo do `themes/default/js/util.js` (`addError`, `errorMessage`, `addRequired`...).
//
// Porte fiel do MESMO markup do legado (`<span id="<campo>_error" class="error"><br/>texto</span>`, borda vermelha
// inline, `data-original-title` do tooltip). Não usam `ui/form-errors.js` de propósito: aquele escreve outro DOM
// (`t-field__error`, `role="alert"`, sem `<br/>`) e insere a mensagem como TEXTO, enquanto os chamadores do legado
// passam HTML (por exemplo os "cadastros similares" do formulário de aluno, com links) e as telas estilizam
// `span.error`. As páginas migradas usam `TAG.ui.showFieldError`; este arquivo é só para quem ainda chama pelo nome antigo.
import $ from 'jquery';
import { html, raw } from '../core/html.js';
import { MASK_PRESETS } from '../components/mask.js';
import { isValidDate, isValidYear, stringToDate } from '../validators/index.js';

/**
 * Envolve num jQuery o que os chamadores do legado passam (seletor, elemento ou jQuery), como o `$()` faz.
 *
 * @param {string | Element | JQuery} target
 * @returns {JQuery}
 */
function wrap(target) {
    return $(/** @type {any} */ (target));
}

/**
 * Remove a mensagem de erro de um campo. `id` é um SELETOR (`#campo`): o span é `#campo_error`.
 *
 * @param {string} id
 * @returns {void}
 */
export function removeErrorMessage(id) {
    $(id + '_error').remove();
}

/**
 * Remove a mensagem de aviso de um campo (`#campo_warn`).
 *
 * @param {string} id
 * @returns {void}
 */
export function removeWarningMessage(id) {
    $(id + '_warn').remove();
}

/**
 * Escreve a mensagem de erro depois do campo, no pai dele. A mensagem é HTML (como no legado).
 *
 * @param {string} id seletor do campo
 * @param {string} message
 * @returns {void}
 */
export function errorMessage(id, message) {
    removeErrorMessage(id);
    const fieldId = $(id).attr('id');
    // O prettier reformata o conteúdo de html`...` como HTML e mudaria o markup; por isso o `prettier-ignore`.
    // prettier-ignore
    $('#' + fieldId)
        .parent()
        .append(html`<span id="${fieldId}_error" class="error"><br />${raw(String(message))}</span>`);
}

/**
 * Escreve a mensagem de aviso depois do campo. A mensagem é HTML e perde a primeira vírgula (como no legado).
 *
 * @param {string} id seletor do campo
 * @param {string} message
 * @returns {void}
 */
export function warningMessage(id, message) {
    removeWarningMessage(id);
    const fieldId = $(id).attr('id');
    // prettier-ignore
    $('#' + fieldId)
        .parent()
        .append(html`<span id="${fieldId}_warn" class="warning"><br />${raw(message.replace(',', ''))}</span>`);
    $('#registrosSimilares').css('margin', '5px 0px 0px 1px');
}

/**
 * Borda e texto vermelhos em todos os irmãos do campo (inclusive ele), com o tooltip aberto por 7 segundos.
 *
 * @param {string} id
 * @returns {void}
 */
export function errorNotification(id) {
    $(id).parent().children().css('border-color', '#D21C1C');
    $(id).parent().children().css('color', '#D21C1C');
    $(id).parent().children().trigger('mouseover');
    setTimeout(() => {
        $(id).parent().children().trigger('mouseout');
    }, 7000);
}

/**
 * Desfaz as cores de `errorNotification`.
 *
 * @param {string} id
 * @returns {void}
 */
export function removeErrorNotification(id) {
    $(id).parent().children().css('border-color', '');
    $(id).parent().children().css('color', '');
}

/**
 * Borda e texto laranja nos irmãos do campo, com o tooltip aberto por 7 segundos.
 *
 * @param {string} id
 * @returns {void}
 */
export function warningNotification(id) {
    $(id).parent().children().css('border-color', '#E98305');
    $(id).parent().children().css('color', '#E98305');
    $(id).parent().children().trigger('mouseover');
    setTimeout(() => {
        $(id).parent().children().trigger('mouseout');
    }, 7000);
}

/**
 * Desfaz as cores de `warningNotification`.
 *
 * @param {string} id
 * @returns {void}
 */
export function removeWarningNotification(id) {
    $(id).parent().children().css('border-color', '');
    $(id).parent().children().css('color', '');
}

/**
 * Marca o campo com erro: a mensagem (se houver) e as cores.
 *
 * @param {string} id
 * @param {string | null} [message]
 * @returns {void}
 */
export function addError(id, message) {
    if (message != null) {
        errorMessage(id, message);
    }
    errorNotification(id);
}

/**
 * Tira o erro do campo e, se informados, esconde o ícone e limpa o título do tooltip.
 *
 * @param {string} id
 * @param {string | null} [idBox] seletor do elemento com `data-original-title`
 * @param {string | null} [idIcon] seletor do ícone de aviso
 * @returns {void}
 */
export function removeError(id, idBox, idIcon) {
    if (idBox != null) {
        $(idBox).attr('data-original-title', '');
    }
    if (idIcon != null) {
        $(idIcon).css('display', 'none');
    }
    removeErrorMessage(id);
    removeErrorNotification(id);
}

/**
 * Marca o campo com aviso: mostra o ícone, põe a mensagem no tooltip e pinta de laranja.
 *
 * @param {string} id
 * @param {string} message
 * @param {string} idBox seletor do elemento que recebe `data-original-title`
 * @param {string} idIcon seletor do ícone de aviso
 * @returns {void}
 */
export function addWarning(id, message, idBox, idIcon) {
    $(idIcon).css('display', 'inline-block');
    $(idBox).attr('data-original-title', message);
    warningNotification(id);
}

/**
 * Tira o aviso do campo.
 *
 * @param {string} id
 * @param {string} idBox
 * @param {string} idIcon
 * @returns {void}
 */
export function removeWarning(id, idBox, idIcon) {
    $(idIcon).css('display', 'none');
    $(idBox).attr('data-original-title', '');
    removeWarningNotification(id);
}

/**
 * Tira a marca de obrigatório (classe `required` e o `*` no fim do texto).
 *
 * @param {string | JQuery} id
 * @returns {void}
 */
export function removeRequired(id) {
    const field = wrap(id);
    const text = field.text();
    field.removeClass('required');
    field.text(text.replace('*', ''));
}

/**
 * Marca o campo como obrigatório: classe `required` e um `*` no fim do texto.
 *
 * @param {string | JQuery} id
 * @returns {void}
 */
export function addRequired(id) {
    removeRequired(id);
    const field = wrap(id);
    field.addClass('required');
    field.text(field.text() + '*');
}

/**
 * `addRequired` na label de um select2 (dois níveis acima do campo).
 *
 * @param {string} id
 * @returns {void}
 */
export function addRequiredSelect2(id) {
    addRequired($(id).parent().parent().children('label'));
}

/**
 * `removeRequired` na label de um select2.
 *
 * @param {string} id
 * @returns {void}
 */
export function removeRequiredSelect2(id) {
    removeRequired($(id).parent().parent().children('label'));
}

/**
 * Faz o clique abrir o atributo `url` do elemento numa nova aba.
 *
 * @param {string} id
 * @returns {void}
 */
export function registerAndOpenTab(id) {
    $(id).on('click', function (event) {
        event.preventDefault();
        window.open($(this).attr('url'));
    });
}

/**
 * Máscara de data (`dd/mm/aaaa`) e validação ao sair do campo: data inválida ou ano fora de 1900 até hoje vira erro.
 *
 * @param {string | Element | JQuery} element
 * @returns {void}
 */
export function initDateFieldMaskAndValidation(element) {
    const field = wrap(element);
    field.mask(MASK_PRESETS.date.mask, MASK_PRESETS.date.options);
    field.on('focusout', function () {
        const id = '#' + $(this).attr('id');
        const value = /** @type {string} */ (field.val());
        const dateValue = /** @type {import('../validators/date.js').DateParts} */ (stringToDate(value));

        if ((!isValidDate(value) || !isValidYear(dateValue.year)) && $(id).val() !== '') {
            addError(id, 'Informe uma data válida no formato Dia/Mês/Ano.');
        } else {
            removeError(id);
        }
    });
}
