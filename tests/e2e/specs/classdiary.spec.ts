import { definePages } from '../support/define-pages';

definePages('classdiary', [
  { id: 'classdiary-frequency', title: 'Frequência', route: 'classdiary/classes/frequency' },
  {
    id: 'classdiary-index',
    title: 'Diário de classe',
    route: 'classdiary/default/index',
    // O pageerror nasce no callback de getclassrooms (disparado no document.ready): sem esperar a resposta, em máquina
    // lenta o smoke conferia antes do erro, "passava" e reprovava como falha esperada que não falhou (#1334).
    awaitsResponse: 'classdiary/default/getclassrooms',
    knownIssue: {
      reason:
        "pageerror \"Cannot read properties of undefined (reading 'reduce')\": a tela chama .reduce numa lista que ainda não existe e fica com o corpo em branco, com a base semeada sem dados do diário.",
      removedBy: 'R4-CLASSDIARY',
    },
  },
]);
