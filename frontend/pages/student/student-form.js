import { onPage } from '../../core/page.js';
import { initFormAddress } from './shared/form-address.js';
import { initFormDeficiency } from './shared/form-deficiency.js';
import { initFormDocuments } from './shared/form-documents.js';
import { initFormIdentification } from './shared/form-identification.js';
import { initFormNationality } from './shared/form-nationality.js';
import { initFormSubmit } from './shared/form-submit.js';
import { initFormVaccines } from './shared/form-vaccines.js';
import { initIntegratedCourseHours } from './shared/integrated-course-hours.js';

/**
 * Entry principal do formulário de aluno (`app/modules/student/views/student/_form.php`).
 * Parte 1 (R4-STUDENT-23): identificação, filiação e nacionalidade.
 * Parte 2 (R4-STUDENT-24): deficiências, recursos de avaliação e transtornos.
 * Parte 3 (R4-STUDENT-25): documentos, endereço e vacinas.
 * Parte 4 (R4-STUDENT-26): validação do envio (.save-student) e carga horária integralizada.
 * O card final (R4-STUDENT-27) conclui a migração das abas e inicializadores restantes.
 *
 * @param {HTMLElement} root elemento `[data-page="student/student-form"]`
 * @returns {void}
 */
export function initStudentForm(root) {
    initFormIdentification(root);
    initFormNationality(root);
    initFormDeficiency(root);
    initFormDocuments(root);
    initFormAddress(root);
    initFormVaccines(root);
    initIntegratedCourseHours(root);
    initFormSubmit(root);
}

onPage('student/student-form', initStudentForm);
