import ids from '../seed/ids.json';
import { definePages } from '../support/define-pages';

definePages('school', [
  { id: 'school-form', title: 'Formulário de escola', route: 'school/school/update', query: { id: ids.schoolInep } },
]);
