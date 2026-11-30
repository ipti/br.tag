import { definePages } from '../support/define-pages';

// "Ilhas": módulos com layout e assets próprios.
definePages('islands', [
  {
    id: 'resultsmanagement-index',
    title: 'Resultados',
    route: 'resultsmanagement/default/index',
    knownIssue: {
      reason:
        'HTTP 500 com a resposta cortada logo antes do sideInfoWidget, com a base semeada; a causa não foi investigada.',
      removedBy: 'R7-RESULTSMANAGEMENT',
    },
  },
  { id: 'schoolreport-index', title: 'Relatórios escolares', route: 'schoolreport/reports/index' },
  { id: 'enrollmentonline-index', title: 'Matrícula online', route: 'enrollmentonline/default/index' },
]);
