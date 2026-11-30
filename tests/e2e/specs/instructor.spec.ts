import { definePages } from '../support/define-pages';

definePages('instructor', [
  { id: 'instructor-list', title: 'Lista de professores', route: 'instructor/default/index' },
  { id: 'instructor-form', title: 'Formulário de professor (novo)', route: 'instructor/default/create' },
]);
