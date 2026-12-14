// Validação e envio do formulário da turma. Vem do `js/classroom/form/validations.js`: nome, horários, dias da semana e o
// botão "Salvar" (`.save-classroom`), que junta as mensagens de campos obrigatórios no aviso `.classroom-alert`.
//
// Preservado de propósito (parece defeito, mas é o comportamento de hoje):
// - o nome vai para maiúsculas ao sair do campo;
// - o minuto do horário é arredondado para baixo de 5 em 5 (`Math.floor(minuto / 5) * 5`), e o resultado de 05 a 09 sai
//   sem zero à esquerda (issue #1533, aberta: não corrigido aqui);
// - horário inválido limpa só os campos ocultos de hora e minuto (`attr('value', ...)` não muda o texto visível);
// - ao salvar sem erro, os campos desabilitados são reabilitados ANTES de enviar.
import $ from 'jquery';
import { html, raw } from '../../../core/html.js';
import { clearFieldError, showFieldError } from '../../../ui/form-errors.js';
import { isValidTime, validateClassroomName } from '../../../validators/index.js';
import { isQualificationCourseAxisRequired, isTotalCourseHoursRequired } from './fields.js';

/**
 * Uma mensagem de campo obrigatório: `Campo <b>{label}</b>{rest}<br>`.
 *
 * @typedef {object} RequiredMessage
 * @property {string} label nome do campo (vai em negrito)
 * @property {string} rest o texto depois do nome
 */

/**
 * Confere o horário digitado e grava a hora e o minuto nos campos ocultos (ou limpa os três, se for inválido).
 *
 * @param {JQuery} $root
 * @param {'initial' | 'final'} which
 * @returns {void}
 */
function validateTimeField($root, which) {
    const $field = $root.find(`#Classroom_${which}_time`);
    const $hour = $root.find(`#Classroom_${which}_hour`);
    const $minute = $root.find(`#Classroom_${which}_minute`);

    $field.val(String($field.val()).toUpperCase());
    const value = String($field.val());

    const invalid =
        which === 'initial'
            ? !isValidTime(value)
            : !isValidTime(value) || String($field.val()) <= String($root.find('#Classroom_initial_time').val());

    if (invalid) {
        $field.attr('value', '');
        $hour.attr('value', '');
        $minute.attr('value', '');
        showFieldError(
            $field,
            which === 'initial'
                ? 'O horário deve ser válido e inferior ao horário final.'
                : 'O horário deve ser válido e superior ao horário inicial.',
        );
        return;
    }

    const time = value.split(':');
    const minute = Math.floor(Number(time[1]) / 5) * 5;
    $hour.attr('value', time[0] === '0' ? '00' : time[0]);
    $minute.attr('value', minute === 0 ? '00' : String(minute));
    clearFieldError($field);
}

/**
 * Mostra ou limpa o erro de "Dias da semana" conforme haja algum dia marcado.
 *
 * @param {JQuery} $root
 * @returns {void}
 */
function validateWeekDays($root) {
    const $days = $root.find('#Classroom_week_days');
    if ($days.find('input[type=checkbox]:checked').length === 0) {
        showFieldError($days, 'Escolha ao menos um dia.');
    } else {
        clearFieldError($days);
    }
}

/**
 * Junta as mensagens dos campos obrigatórios que estão vazios ou fora da regra. Só lê a tela.
 *
 * @param {JQuery} $root
 * @returns {RequiredMessage[]}
 */
export function collectRequiredMessages($root) {
    /** @type {RequiredMessage[]} */
    const messages = [];
    /**
     * @param {string} label
     * @param {string} [rest]
     * @returns {void}
     */
    const required = (label, rest = ' é obrigatório.') => {
        messages.push({ label, rest });
    };
    /**
     * @param {string} selector
     * @returns {unknown}
     */
    const valueOf = (selector) => $root.find(selector).val();

    if (valueOf('#Classroom_name') === '') {
        required('Nome');
    }
    if (valueOf('#Classroom_modality') === '') {
        required('Modalidade');
    }
    if (valueOf('#Classroom_edcenso_stage_vs_modality_fk') === '') {
        required('Etapa de Ensino');
    }
    if (valueOf('#SchoolIdentification_edcenso_uf_fk') === '') {
        required('Estado');
    }
    if (valueOf('#Classroom_initial_time') === '') {
        required('Horário Inicial');
    }
    if (valueOf('#Classroom_final_time') === '') {
        required('Horário Final');
    }
    if (!$root.find('#Classroom_week_days input[type=checkbox]:checked').length) {
        required('Dias da semana', ' é obrigatório. Selecione ao menos um dia.');
    }
    if (valueOf('#Classroom_pedagogical_mediation_type') === '') {
        required('Tipo de Mediação Didático-Pedagógica');
    }
    if (!$root.find('.js-assistance-types-container input[type=checkbox]:checked').length) {
        required('Tipos de Atendimento', ' é obrigatório. Selecione ao menos uma opção.');
    }
    if (
        $root.find('#Classroom_complementary_activity').is(':checked') &&
        valueOf('#Classroom_complementary_activity_type_1') === null
    ) {
        required('Atividades Complementares');
    }
    const mediation = valueOf('#Classroom_pedagogical_mediation_type');
    if ((mediation === '1' || mediation === '2') && valueOf('#Classroom_diff_location') === '') {
        required('Local de Funcionamento Diferenciado');
    }
    if (isQualificationCourseAxisRequired($root)) {
        const axisCode = Number(valueOf('#Classroom_qualification_course_axis_code'));
        if (!Number.isInteger(axisCode) || axisCode < 1 || axisCode > 99) {
            required('Eixo do curso de qualificação profissional', ' é obrigatório, com limite de 2 dígitos.');
        }
    }
    if (isTotalCourseHoursRequired($root)) {
        const totalHours = Number(valueOf('#Classroom_total_course_hours'));
        const courseType = String(valueOf('#Classroom_course') || '');
        const minHours =
            Number(
                $root
                    .find('#Classroom_edcenso_professional_education_course_fk')
                    .find('option:selected')
                    .data('min-hours'),
            ) || 0;
        const label = 'Carga horária total do curso';
        if (!Number.isInteger(totalHours) || totalHours < 1 || totalHours > 9999) {
            required(label, ' é obrigatório, com limite de 4 dígitos.');
        } else if (courseType === '1' && minHours > 0 && totalHours < minHours) {
            required(label, ` deve ser no mínimo ${minHours} horas para o curso selecionado.`);
        } else if (courseType === '1' && totalHours > 2000) {
            required(label, ' deve ter no máximo 2000 horas para curso técnico.');
        } else if (courseType === '2' && (totalHours < 160 || totalHours > 800)) {
            required(label, ' deve ter entre 160 e 800 horas para curso de qualificação profissional.');
        }
    }

    return messages;
}

/**
 * Clique em "Salvar": mostra as mensagens e volta ao topo, ou preenche os campos ocultos com os professores e os
 * componentes, reabilita os campos desabilitados e envia o formulário.
 *
 * @param {import('./state.js').FormContext} ctx
 * @param {HTMLElement} button
 * @returns {void}
 */
function save(ctx, button) {
    const { $root, state } = ctx;
    const $form = $(button).closest('form');
    const $alert = $form.find('.classroom-alert');
    const messages = collectRequiredMessages($root);

    if (messages.length > 0) {
        $('html, body').animate({ scrollTop: 0 }, 'fast');
        $alert
            .addClass('alert-error')
            .removeClass('alert-warning')
            .removeClass('alert-success')
            .html(html`${messages.map((message) => raw(html`Campo <b>${message.label}</b>${message.rest}<br />`))}`)
            .show();
        return;
    }

    $alert.hide();
    $root.find('#teachingData').val(JSON.stringify(state.teachingData));
    $root.find('#disciplines').val(JSON.stringify(state.disciplines));
    $root.find('#classroom input').removeAttr('disabled');
    $root.find('#classroom select').removeAttr('disabled').trigger('change.select2');
    $form.trigger('submit');
}

/**
 * Liga as validações dos campos e o botão de salvar.
 *
 * @param {import('./state.js').FormContext} ctx
 * @returns {void}
 */
export function initValidation(ctx) {
    const { $root } = ctx;

    $root.on('focusout', '#Classroom_name', () => {
        const $name = $root.find('#Classroom_name');
        $name.val(String($name.val()).toUpperCase());

        if (!validateClassroomName(String($name.val()))) {
            $name.attr('value', '');
            showFieldError(
                $name,
                'O campo aceita somente caracteres de A a Z, 0 a 9, ª, º, espaço e -. Tamanho mínimo: 4.',
            );
        } else {
            clearFieldError($name);
        }
    });

    // A máscara de horário é a do legado (`99:99`); não há preset de horário em `components/mask.js`.
    $root.find('#Classroom_initial_time').mask('99:99');
    $root.find('#Classroom_final_time').mask('99:99');
    $root.on('focusout', '#Classroom_initial_time', () => {
        validateTimeField($root, 'initial');
    });
    $root.on('focusout', '#Classroom_final_time', () => {
        validateTimeField($root, 'final');
    });

    $root.on('change', '#Classroom_week_days input[type=checkbox]', () => {
        validateWeekDays($root);
    });
    $root.on('focusout', '#Classroom_week_days', () => {
        validateWeekDays($root);
    });

    $root.on('click', '.save-classroom', (event) => {
        save(ctx, event.currentTarget);
    });
}
