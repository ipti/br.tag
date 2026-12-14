import $ from 'jquery';
import { afterEach, describe, expect, it } from 'vitest';
import { setBody } from '../../../legacy-bridge/testing/dom.js';
import {
    initIntegratedCourseHours,
    isIntegratedCourseHoursRequiredFromValues,
    isValidIntegratedCourseHours,
} from './integrated-course-hours.js';

describe('student/shared/integrated-course-hours.js', () => {
    afterEach(() => {
        document.body.replaceChildren();
    });

    it('isValidIntegratedCourseHours valida fronteiras (0, 1, 9999, 10000, decimal, vazio)', () => {
        expect(isValidIntegratedCourseHours('')).toBe(false);
        expect(isValidIntegratedCourseHours(0)).toBe(false);
        expect(isValidIntegratedCourseHours('0')).toBe(false);
        expect(isValidIntegratedCourseHours(1)).toBe(true);
        expect(isValidIntegratedCourseHours('1')).toBe(true);
        expect(isValidIntegratedCourseHours(9999)).toBe(true);
        expect(isValidIntegratedCourseHours('9999')).toBe(true);
        expect(isValidIntegratedCourseHours(10000)).toBe(false);
        expect(isValidIntegratedCourseHours('12.5')).toBe(false);
        expect(isValidIntegratedCourseHours('abc')).toBe(false);
    });

    it('isIntegratedCourseHoursRequiredFromValues reconhece cursos técnicos/profissionais do Censo 2026', () => {
        expect(
            isIntegratedCourseHoursRequiredFromValues({
                classroomCourse: '1',
                classroomStage: '',
                classroomAssociatedStage: '',
                enrollmentStage: '',
                enrollmentAssociatedStage: '',
            }),
        ).toBe(true);

        expect(
            isIntegratedCourseHoursRequiredFromValues({
                classroomCourse: '0',
                classroomStage: '39',
                classroomAssociatedStage: '',
                enrollmentStage: '',
                enrollmentAssociatedStage: '',
            }),
        ).toBe(true);

        expect(
            isIntegratedCourseHoursRequiredFromValues({
                classroomCourse: '0',
                classroomStage: '14',
                classroomAssociatedStage: '14',
                enrollmentStage: '14',
                enrollmentAssociatedStage: '14',
            }),
        ).toBe(false);
    });

    it('botão Adicionar Matrícula abre o formulário, preenche a data de hoje e exibe carga horária em turma técnica', () => {
        setBody(
            document,
            `
            <form id="student">
                <a href="#" id="new-enrollment-button">Adicionar Matrícula</a>
                <div class="new-enrollment-form" style="display: none;">
                    <select id="StudentEnrollment_classroom_fk">
                        <option value="1" data-course="0" data-stage="14" data-associated-stage="14">Turma Comum</option>
                        <option value="2" data-course="1" data-stage="39" data-associated-stage="39">Turma Técnica</option>
                    </select>
                    <select id="StudentEnrollment_edcenso_stage_vs_modality_fk">
                        <option value="">Selecione</option>
                    </select>
                    <input id="StudentEnrollment_enrollment_date" type="text" value="" />
                    <div class="js-integrated-course-hours-container" style="display: none;">
                        <input id="StudentEnrollment_integrated_course_hours" type="text" value="" />
                    </div>
                </div>
            </form>`,
        );

        const form = /** @type {HTMLElement} */ (document.getElementById('student'));
        initIntegratedCourseHours(form, { nowProvider: () => new Date(2026, 2, 15) });

        expect($('.js-integrated-course-hours-container').css('display')).toBe('none');

        $('#new-enrollment-button').trigger('click');
        expect($('#new-enrollment-button').text()).toBe('Fechar formulário');
        expect($('#StudentEnrollment_enrollment_date').val()).toBe('15/03/2026');
        expect($('.js-integrated-course-hours-container').css('display')).toBe('none');

        const classroom = /** @type {HTMLSelectElement} */ (document.getElementById('StudentEnrollment_classroom_fk'));
        classroom.value = '2';
        $(classroom).trigger('change');
        expect($('.js-integrated-course-hours-container').css('display')).not.toBe('none');

        // Fechar limpa o valor e oculta o contêiner.
        $('#StudentEnrollment_integrated_course_hours').val('1200');
        $('#new-enrollment-button').trigger('click');
        expect($('#new-enrollment-button').text()).toBe('Adicionar Matrícula');
        expect($('#StudentEnrollment_integrated_course_hours').val()).toBe('');
        expect($('.js-integrated-course-hours-container').css('display')).toBe('none');
    });
});
