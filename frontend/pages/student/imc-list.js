import $ from 'jquery';
import { initAllTagTables } from '../../components/datatable.js';
import { html, raw } from '../../core/html.js';
import { get } from '../../core/http.js';
import { onPage } from '../../core/page.js';
import { sanitize } from '../../core/sanitize.js';
import { FORMS_STUDENTIMCREPORT, url as schoolReportUrl } from '../../routes/schoolreport.js';
import { STUDENTIMC_RENDERSTUDENTTABLE, url as studentUrl } from '../../routes/student.js';
import { toast } from '../../ui/toast.js';

export const LOAD_TABLE_ERROR_MESSAGE = 'Erro ao carregar a tabela de alunos.';

/**
 * Monta e exibe o botão de relatório de acompanhamento de saúde para a turma selecionada.
 *
 * @param {HTMLElement} container elemento `.js-report-button`
 * @param {string} classroomId id da turma selecionada
 * @returns {void}
 */
export function renderReportButton(container, classroomId) {
    const link = document.createElement('a');
    link.className = 't-button-secondary';
    link.href = schoolReportUrl(FORMS_STUDENTIMCREPORT, { classroomId });

    const icon = document.createElement('span');
    icon.className = 't-icon-printer';

    link.appendChild(icon);
    link.appendChild(document.createTextNode(' Relatório de Acompanhamento de Saúde da Turma'));
    container.replaceChildren(link);
    $(container).removeClass('hide').show();
}

/**
 * Inicializa a lista de alunos do acompanhamento de saúde:
 * - ao trocar a turma (`.js-classroom`), exibe o botão de relatório da turma e carrega a tabela via `core/http`;
 * - sanitiza o HTML devolvido com `core/sanitize` e inicializa a DataTable com `components/datatable`;
 * - em falha de rede/servidor, exibe toast de erro (substituindo o antigo diálogo nativo).
 *
 * @param {HTMLElement} root elemento `[data-page="student/imc-list"]`
 * @returns {void}
 */
export function initStudentImcList(root) {
    const $root = $(root);
    let requestSeq = 0;

    $root.on('change', 'select.js-classroom', async (event) => {
        const classroomId = String($(event.currentTarget).val() ?? '');
        const reportContainer = root.querySelector('.js-report-button');
        const tableContainer = root.querySelector('.js-studentTable');

        if (reportContainer instanceof HTMLElement) {
            renderReportButton(reportContainer, classroomId);
        }

        if (!(tableContainer instanceof HTMLElement)) {
            return;
        }

        const currentSeq = ++requestSeq;

        try {
            const response = await get(studentUrl(STUDENTIMC_RENDERSTUDENTTABLE, { classroomId }), undefined, {
                silent: true,
            });
            if (currentSeq !== requestSeq) {
                return;
            }

            $(tableContainer).html(html`${raw(sanitize(String(response ?? '')))}`);
            initAllTagTables(tableContainer);
        } catch {
            if (currentSeq !== requestSeq) {
                return;
            }
            toast.error(LOAD_TABLE_ERROR_MESSAGE);
        }
    });
}

onPage('student/imc-list', initStudentImcList);
