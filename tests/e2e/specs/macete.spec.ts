import { definePages } from '../support/define-pages';

// Smoke (pageerror e console.error) e visual das telas do MACETE. Os fluxos (abas, busca de habilidade, editor, modal de
// modelos, registro e exclusão) estão em macete-flows.spec.ts. A data do registro novo é a de hoje: vai na máscara.
definePages('macete', [
  { id: 'macete-lessonsplan', title: 'MACETE: planos de aula', route: 'macete/lessonsplan/index' },
  { id: 'macete-lessonsplan-create', title: 'MACETE: novo plano', route: 'macete/lessonsplan/create', ready: '#macete-lesson-plan-form' },
  { id: 'macete-lessonsrecord', title: 'MACETE: registrar aula', route: 'macete/lessonsrecord/index' },
  {
    id: 'macete-lessonsrecord-create',
    title: 'MACETE: novo registro de aula',
    route: 'macete/lessonsrecord/create',
    ready: '#macete-lesson-record-form',
    mask: ['.js-macete-date'],
  },
]);
