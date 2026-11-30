import { definePages } from '../support/define-pages';

definePages('student', [
  { id: 'student-list', title: 'Lista de alunos', route: 'student/student/index' },
  { id: 'student-form', title: 'Formulário de aluno (novo)', route: 'student/student/create' },
]);
