// Campos do formulário da turma que reagem a outros campos: tipo de atendimento, mediação pedagógica, Censo 2026 (curso
// profissional), capacidade, turno, "Educação Conectada" e "Turma de alternância". Vem do `js/classroom/form/functions.js`,
// do `_initialization.js` e do segundo `<script>` inline do `_form.php`. Tudo delegado a partir do `root`.
import $ from 'jquery';
import { post } from '../../../core/http.js';
import { url } from '../../../core/url.js';
import { DEFAULT_UPDATETIME } from '../../../routes/classroom.js';

const STAGE_FIELD = '#Classroom_edcenso_stage_vs_modality_fk';
/** Tipos de curso que exigem carga horária total (1 = técnico, 2 = qualificação profissional). */
const PROFESSIONAL_COURSE_TYPES = ['1', '2'];

/**
 * @param {JQuery} $root
 * @returns {string} o tipo de curso escolhido (`''` se nenhum)
 */
function selectedCourseType($root) {
    return String($root.find('#Classroom_course').val() || '');
}

/**
 * O curso escolhido é de qualificação profissional (o eixo passa a ser obrigatório)?
 *
 * @param {JQuery} $root
 * @returns {boolean}
 */
export function isQualificationCourseAxisRequired($root) {
    return selectedCourseType($root) === '2';
}

/**
 * O curso escolhido exige a carga horária total?
 *
 * @param {JQuery} $root
 * @returns {boolean}
 */
export function isTotalCourseHoursRequired($root) {
    return PROFESSIONAL_COURSE_TYPES.includes(selectedCourseType($root));
}

/**
 * Mostra o eixo e a carga horária do curso profissional só quando o tipo de curso os exige (e limpa os que somem).
 *
 * @param {JQuery} $root
 * @returns {void}
 */
export function toggleCenso2026ProfessionalCourseFields($root) {
    const axisRequired = isQualificationCourseAxisRequired($root);
    const totalHoursRequired = isTotalCourseHoursRequired($root);

    $root.find('.js-qualification-course-axis').toggle(axisRequired);
    $root
        .find('.js-qualification-course-axis label')
        .toggleClass('t-field-text__label--required', axisRequired)
        .toggleClass('t-field-text__label', !axisRequired);
    if (!axisRequired) {
        $root.find('#Classroom_qualification_course_axis_code').val('');
        $root.find('#qualification_course_axis_display').val('');
    }

    $root.find('.js-total-course-hours').toggle(totalHoursRequired);
    $root
        .find('.js-total-course-hours label')
        .toggleClass('t-field-text__label--required', totalHoursRequired)
        .toggleClass('t-field-text__label', !totalHoursRequired);
    if (!totalHoursRequired) {
        $root.find('#Classroom_total_course_hours').val('');
    }
}

/**
 * Preenche os horários de entrada e saída com os do turno escolhido. O `core/http` já entende a resposta (texto JSON sem
 * cabeçalho de tipo). Um horário nulo deixa o campo como está. Só mexe nos campos de texto: os campos ocultos de hora e
 * minuto só mudam quando a pessoa sai do campo (como no legado).
 *
 * @param {JQuery} $root
 * @param {string} turn
 * @returns {Promise<void>}
 */
async function updateTime($root, turn) {
    /** @type {unknown} */
    let response;
    try {
        // O servidor lê só `Classroom[turn]` (o legado mandava o formulário inteiro).
        response = await post(url(DEFAULT_UPDATETIME), { Classroom: { turn } });
    } catch {
        return; // o core/http já avisou a pessoa
    }
    if (response === null || typeof response !== 'object') {
        return;
    }

    const { first, last } = /** @type {{ first?: unknown, last?: unknown }} */ (response);
    const $initial = $root.find('#Classroom_initial_time');
    const $final = $root.find('#Classroom_final_time');
    if (typeof first === 'string') {
        $initial.val(first.substring(0, 5));
    }
    if (typeof last === 'string') {
        $final.val(last.substring(0, 5));
    }
}

/**
 * Liga os campos reativos do formulário e aplica o estado inicial (campos que começam escondidos).
 *
 * @param {import('./state.js').FormContext} ctx
 * @returns {void}
 */
export function initFields(ctx) {
    const { $root, config } = ctx;
    const multiStages = Array.isArray(config.multiStages) ? config.multiStages : [];
    const restrictedStages = Array.isArray(config.alternanciaRestrictedStages)
        ? config.alternanciaRestrictedStages
        : [];

    // Estado inicial (era o `ready` do `_initialization.js`)
    $root.find('#complementary_activity').toggle($root.find('#Classroom_complementary_activity').is(':checked'));
    const mediation = String($root.find('#Classroom_pedagogical_mediation_type').val());
    $root.find('#diff_location_container').toggle(mediation === '1' || mediation === '2');

    // Tipos de atendimento: o AEE exclui os outros e vice-versa; a atividade complementar mostra o seu tipo.
    $root.on('change', '.js-assistance-types-container input[type=checkbox]', (event) => {
        const checkbox = $(event.currentTarget);
        if (checkbox.attr('id') !== 'Classroom_aee') {
            $root.find('#Classroom_aee').prop('checked', false);
            if (checkbox.attr('id') === 'Classroom_complementary_activity' && checkbox.is(':checked')) {
                $root.find('#complementary_activity').show();
            } else {
                $root.find('#Classroom_complementary_activity_type_1').val([]).trigger('change.select2');
                $root.find('#complementary_activity').hide();
            }
        } else {
            $root
                .find('.js-assistance-types-container input[type=checkbox]')
                .not('#Classroom_aee')
                .prop('checked', false);
        }
    });

    // Mediação presencial (1) ou semipresencial (2): pede o local de funcionamento diferenciado.
    $root.on('change', '#Classroom_pedagogical_mediation_type', (event) => {
        const value = $(event.currentTarget).val();
        if (value === '1' || value === '2') {
            $root.find('#diff_location_container').show();
        } else {
            $root.find('#Classroom_diff_location').val('').trigger('change.select2');
            $root.find('#diff_location_container').hide();
        }
    });

    // Censo 2026: eixo e carga horária do curso profissional
    $root.on('change', `${STAGE_FIELD}, #Classroom_course`, () => {
        toggleCenso2026ProfessionalCourseFields($root);
    });
    $root.on('change', '#Classroom_edcenso_professional_education_course_fk', (event) => {
        const selected = $(event.currentTarget).find('option:selected');
        $root.find('#Classroom_qualification_course_axis_code').val(selected.data('axis-id') || '');
        $root.find('#qualification_course_axis_display').val(selected.data('axis-name') || '');
        $root.find('#Classroom_total_course_hours').val(selected.data('min-hours') || '');
    });

    // Etapa: "Educação Conectada" só nas etapas multisseriadas; "Turma de alternância" fora das etapas restritas.
    $root.on('change', STAGE_FIELD, (event) => {
        const selectedStage = String($(event.currentTarget).val());
        const selectedStageInt = parseInt(selectedStage, 10);

        if (multiStages.includes(selectedStage)) {
            $root.find('#prosic-container').show();
        } else {
            $root.find('#prosic-container').hide();
            $root.find('#Classroom_is_prosic').prop('checked', false);
        }

        if (selectedStageInt > 0 && !restrictedStages.includes(selectedStageInt)) {
            $root.find('#turma-alternancia-container').show();
        } else {
            $root.find('#turma-alternancia-container').hide();
            $root.find('#Classroom_is_alternance').val('');
        }
    });

    // Turno: preenche os horários (antes a opção `ajax` do DropDownList, que chamava o global `updateTime`).
    $root.on('change', '#Classroom_turn', (event) => {
        void updateTime($root, String($(event.currentTarget).val() ?? ''));
    });

    // Capacidade: só dígitos.
    $root.on('input', '.js-capacity', (event) => {
        const field = $(event.currentTarget);
        const value = String(field.val());
        if (/[^0-9]/.test(value)) {
            field.val(value.replace(/[^0-9]/g, ''));
        } else {
            field.next('.capacity-error').remove();
        }
    });

    toggleCenso2026ProfessionalCourseFields($root);
}
