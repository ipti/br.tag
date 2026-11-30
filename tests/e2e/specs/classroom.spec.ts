import { definePages } from '../support/define-pages';

definePages('classroom', [
  { id: 'classroom-list', title: 'Lista de turmas', route: 'classroom/default/index' },
  { id: 'classroom-form', title: 'Formulário de turma (nova)', route: 'classroom/default/create' },
]);
