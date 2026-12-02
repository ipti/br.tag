import ids from '../seed/ids.json';
import { definePages } from '../support/define-pages';

// Um relatório de cada layout de impressão: `reports` (schoolreport) e `reportsclean` (foods).
definePages('reports', [
  {
    id: 'report-reports-layout',
    title: 'Relatório (layout reports): total de alunos matriculados',
    route: 'schoolreport/reports/TotalNumberOfStudentsEnrolled',
  },
  {
    id: 'report-reportsclean-layout',
    title: 'Relatório (layout reportsclean): lista de compras',
    route: 'foods/reports/ShoppingListReport',
  },
  // R1-QA-01: relatórios que respondiam 500. O id da ata é o da TURMA (e não o INEP da escola).
  {
    id: 'report-ata-school-performance',
    title: 'Ata de desempenho escolar (turma do seed)',
    route: 'schoolreport/forms/ataSchoolPerformance',
    query: { id: ids.classroomId },
    // A view imprime a data de hoje por extenso ("dois do mês de Dezembro do ano de 2026") num parágrafo justificado:
    // sem mascarar, o snapshot só vale no dia em que foi gravado (virou diferença de 4 mil pixels em 02/12/2026).
    mask: ['#rodape', 'p:has-text("do mês de")'],
  },
  {
    id: 'report-food-menu',
    title: 'Relatório do cardápio (cardápio do seed)',
    route: 'foods/reports/foodMenuReport',
    query: { id: ids.foodMenuId },
  },
  {
    id: 'report-inventory-quotation',
    title: 'Relatório de cotação (cotação do seed)',
    route: 'inventory/quotation/report',
    query: { id: ids.quotationId },
    mask: ['.inventory-quotation-report__footer'],
  },
]);
