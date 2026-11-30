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
]);
