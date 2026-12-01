import { definePages } from '../support/define-pages';

// "Ilhas": módulos com layout e assets próprios.
definePages('islands', [
  {
    id: 'resultsmanagement-index',
    title: 'Resultados',
    route: 'resultsmanagement/default/index',
  },
  { id: 'schoolreport-index', title: 'Relatórios escolares', route: 'schoolreport/reports/index' },
  { id: 'enrollmentonline-index', title: 'Matrícula online', route: 'enrollmentonline/default/index' },
]);
