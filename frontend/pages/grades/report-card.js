import { onPage } from '../../core/page.js';
import { url } from '../../core/url.js';
import { DEFAULT_GETREPORTCARDGRADES, DEFAULT_SAVEGRADESREPORTCARD } from '../../routes/grades.js';
import { FORMS_INDIVIDUALRECORD } from '../../routes/schoolreport.js';
import { buildReportCardTable } from './shared/grade-markup.js';
import { initGradesScreen, readScreenConfig } from './shared/grades-screen.js';
import { filterReportCardGrade } from './shared/legacy-helpers.js';

/**
 * Boletim por trimestre (`grades/default/reportCard` e `grades/entry/reportCard`): as duas rotas usam esta mesma página.
 *
 * @param {HTMLElement} root o contêiner da tela (`data-page="grades/report-card"`)
 * @param {Record<string, unknown>} config
 * @returns {void}
 */
export function initReportCard(root, config) {
    initGradesScreen(root, readScreenConfig(config), {
        loadRoute: DEFAULT_GETREPORTCARDGRADES,
        saveRoute: DEFAULT_SAVEGRADESREPORTCARD,
        buildTable: (data) =>
            buildReportCardTable(data, (enrollmentId) => url(FORMS_INDIVIDUALRECORD, { enrollment_id: enrollmentId })),
        gradeSelector: 'input.grade',
        filterGrade: filterReportCardGrade,
        student: (row, grades) => ({
            enrollmentId: row.find('.enrollment-id').val(),
            grades,
            finalConcept: row.find('.final-concept').val(),
        }),
    });
}

onPage('grades/report-card', (root, config) => {
    initReportCard(root, config);
});
