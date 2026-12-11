import { definePages } from '../support/define-pages';

definePages('classdiary', [
  { id: 'classdiary-frequency', title: 'Frequência', route: 'classdiary/classes/frequency' },
  { id: 'classdiary-index', title: 'Diário de classe', route: 'classdiary/default/index' },
  {
    id: 'classdiary-class-days',
    title: 'Dias de aula do diário',
    route: 'classdiary/default/classDays',
    query: {
      classroomFk: '9001',
      stageFk: '14',
      disciplineFk: "''",
      disciplineName: '',
      classroomName: '1º Ano A',
    },
    ready: 'select.js-months',
    awaitsResponse: 'getMonths',
  },
]);
