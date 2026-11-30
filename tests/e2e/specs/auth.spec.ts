import { definePages } from '../support/define-pages';

// Login sem sessão: o storageState é limpo só neste grupo.
definePages('login', [{ id: 'login', title: 'Tela de login', route: 'site/login', ready: '#LoginForm_username' }], {
  unauthenticated: true,
});

definePages('home', [{ id: 'home', title: 'Página inicial', route: 'site/index' }]);
