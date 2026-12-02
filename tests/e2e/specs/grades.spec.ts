import { definePages } from '../support/define-pages';

// Smoke (pageerror e console.error) e visual das telas de notas. Os fluxos de gradesRelease e reportCard (disciplinas,
// tabela, filtros de digitação, salvar e o erro 403) estão em grades-flows.spec.ts.
definePages('grades', [
  { id: 'grades-entry', title: 'Lançamento de notas', route: 'grades/entry/grades' },
  { id: 'grades-release-default', title: 'Lançamento de notas por trimestre (rota default)', route: 'grades/default/gradesRelease', ready: '#classroom' },
  { id: 'grades-release-entry', title: 'Lançamento de notas por trimestre (rota entry)', route: 'grades/entry/gradesRelease', ready: '#classroom' },
  { id: 'grades-report-card-default', title: 'Boletim (rota default)', route: 'grades/default/reportCard', ready: '#classroom' },
  { id: 'grades-report-card-entry', title: 'Boletim (rota entry)', route: 'grades/entry/reportCard', ready: '#classroom' },
]);
