import { definePages } from '../support/define-pages';

definePages('classdiary', [
  { id: 'classdiary-frequency', title: 'Frequência', route: 'classdiary/classes/frequency' },
  {
    id: 'classdiary-index',
    title: 'Diário de classe',
    route: 'classdiary/default/index',
    knownIssue: {
      reason:
        "pageerror \"Cannot read properties of undefined (reading 'reduce')\": a tela chama .reduce numa lista que ainda não existe e fica com o corpo em branco, com a base semeada sem dados do diário.",
      removedBy: 'R4-CLASSDIARY',
    },
  },
]);
