import $ from 'jquery';
import { post } from '../../../core/http.js';
import { url } from '../../../core/url.js';
import { CLASSES_SAVEJUSTIFICATION } from '../../../routes/classdiary.js';

/**
 * Payload enviado para `ClassesController::actionSaveJustification`.
 *
 * @typedef {object} JustificationPayload
 * @property {string} classroomId
 * @property {string} studentId
 * @property {string} day
 * @property {string} month
 * @property {string} year
 * @property {string} schedule
 * @property {string} justification
 */

/**
 * Opções que parametrizam as diferenças entre a tela do gestor e a do professor.
 *
 * @typedef {object} JustificationModalOptions
 * @property {(icon: JQuery, checkbox: JQuery) => string} readInitialText lê o texto atual da justificativa ao abrir o modal
 * @property {(payload: JustificationPayload, $root: JQuery) => void} onSaved atualiza o ícone e o tooltip após salvar
 */

/**
 * Controla o modal Bootstrap 2 `#save-justification-modal` (abertura, foco, envio por POST,
 * atalho Enter e estado de carregamento). Reutilizado por gestor e professor.
 *
 * @param {JQuery} $root elemento raiz da página
 * @param {JustificationModalOptions} options
 * @returns {void}
 */
export function initJustificationModal($root, options) {
    const modal = $root.find('#save-justification-modal');

    $root.on('click', '.frequency-justification-icon', (event) => {
        const icon = $(event.currentTarget);
        const checkbox = icon.parent().find('.frequency-checkbox');
        $root.find('#justification-classroomid').val(checkbox.attr('classroomid') ?? '');
        $root.find('#justification-studentid').val(checkbox.attr('studentid') ?? '');
        $root.find('#justification-day').val(checkbox.attr('day') ?? '');
        $root.find('#justification-month').val(checkbox.attr('month') ?? '');
        $root.find('#justification-year').val(checkbox.attr('year') ?? '');
        $root.find('#justification-schedule').val(checkbox.attr('schedule') ?? '');
        $root.find('.justification-text').val(options.readInitialText(icon, checkbox));
        modal.modal('show');
    });

    modal.on('shown', () => {
        $root.find('.justification-text').trigger('focus');
    });

    $root.on('click', '.btn-save-justification', async () => {
        /** @type {JustificationPayload} */
        const payload = {
            classroomId: String($root.find('#justification-classroomid').val() ?? ''),
            studentId: String($root.find('#justification-studentid').val() ?? ''),
            day: String($root.find('#justification-day').val() ?? ''),
            month: String($root.find('#justification-month').val() ?? ''),
            year: String($root.find('#justification-year').val() ?? ''),
            schedule: String($root.find('#justification-schedule').val() ?? ''),
            justification: String($root.find('.justification-text').val() ?? ''),
        };

        const modalBody = modal.find('.modal-body');
        const buttons = modal.find('button');
        const spinner = modal.find('.centered-loading-gif');

        modalBody.css('opacity', 0.3).css('pointer-events', 'none');
        buttons.prop('disabled', true);
        spinner.show();

        try {
            await post(url(CLASSES_SAVEJUSTIFICATION), payload);
            options.onSaved(payload, $root);
            modal.modal('hide');
        } catch {
            // o core/http já exibe o toast de erro
        } finally {
            modalBody.css('opacity', 1).css('pointer-events', 'auto');
            buttons.prop('disabled', false);
            spinner.hide();
        }
    });

    $root.on('keyup', '.justification-text', (event) => {
        if (event.key === 'Enter' || event.keyCode === 13) {
            $root.find('.btn-save-justification').trigger('click');
        }
    });
}
