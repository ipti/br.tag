import { onPage } from '../../core/page.js';
import { initFormAddress } from './shared/form-address.js';
import { initFormDeficiency } from './shared/form-deficiency.js';
import { initFormDocuments } from './shared/form-documents.js';
import { initEnrollmentList } from './shared/form-enrollment-list.js';
import { initFormIdentification } from './shared/form-identification.js';
import { initFormNationality } from './shared/form-nationality.js';
import { initFormSubmit } from './shared/form-submit.js';
import { initStudentFormTabs } from './shared/form-tabs.js';
import { initFormToggles } from './shared/form-toggles.js';
import { initFormVaccines } from './shared/form-vaccines.js';
import { initIntegratedCourseHours } from './shared/integrated-course-hours.js';

/**
 * Entry principal do formulário de aluno (`app/modules/student/views/student/_form.php`).
 * Consolida todas as fatias migradas nos cards R4-STUDENT-23 a R4-STUDENT-27.
 *
 * @param {HTMLElement} root elemento `[data-page="student/student-form"]`
 * @returns {void}
 */
export function initStudentForm(root) {
    initStudentFormTabs(root);
    initFormToggles(root);
    initFormIdentification(root);
    initFormNationality(root);
    initFormDeficiency(root);
    initFormDocuments(root);
    initFormAddress(root);
    initFormVaccines(root);
    initEnrollmentList(root);
    initIntegratedCourseHours(root);
    initFormSubmit(root);
}

onPage('student/student-form', initStudentForm);
