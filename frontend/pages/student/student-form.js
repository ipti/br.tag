import { onPage } from '../../core/page.js';
import { initFormIdentification } from './shared/form-identification.js';
import { initFormNationality } from './shared/form-nationality.js';

/**
 * Entry principal do formulário de aluno (`app/modules/student/views/student/_form.php`).
 * Parte 1 (R4-STUDENT-23): identificação, filiação e nacionalidade.
 * Os cards seguintes (R4-STUDENT-24 a 27) adicionam as demais fatias neste mesmo entry.
 *
 * @param {HTMLElement} root elemento `[data-page="student/student-form"]`
 * @returns {void}
 */
export function initStudentForm(root) {
    initFormIdentification(root);
    initFormNationality(root);
}

onPage('student/student-form', initStudentForm);
