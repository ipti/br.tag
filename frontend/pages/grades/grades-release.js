import { onPage } from '../../core/page.js';
import { DEFAULT_GETGRADESRELEASE, DEFAULT_SAVEGRADESRELEASE } from '../../routes/grades.js';
import { buildReleaseTable } from './shared/grade-markup.js';
import { initGradesScreen, readScreenConfig } from './shared/grades-screen.js';
import { filterReleaseGrade } from './shared/legacy-helpers.js';

/**
 * Lançamento de notas por unidade (`grades/default/gradesRelease` e `grades/entry/gradesRelease`): as duas rotas usam
 * esta mesma página; só a rota que lista as disciplinas muda, e vem na configuração da view.
 *
 * @param {HTMLElement} root o contêiner da tela (`data-page="grades/grades-release"`)
 * @param {Record<string, unknown>} config
 * @returns {void}
 */
export function initGradesRelease(root, config) {
    // Mantido: a frequência é uma variável da página e sobrevive a cada recarga da tabela (ver `buildReleaseTable`).
    let frequency = 0;

    initGradesScreen(root, readScreenConfig(config), {
        loadRoute: DEFAULT_GETGRADESRELEASE,
        saveRoute: DEFAULT_SAVEGRADESRELEASE,
        buildTable(data) {
            const result = buildReleaseTable(data, frequency);
            frequency = result.frequency;
            return result.markup;
        },
        gradeSelector: 'input.grade, input.rec-final',
        filterGrade: filterReleaseGrade,
        student: (row, grades) => ({
            enrollmentId: row.find('.enrollment-id').val(),
            grades,
            recFinal: row.find('.rec-final').val(),
            finalConcept: row.find('.final-concept').val(),
        }),
    });
}

onPage('grades/grades-release', (root, config) => {
    initGradesRelease(root, config);
});
