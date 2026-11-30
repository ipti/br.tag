import ids from '../seed/ids.json';
import type { Page } from '@playwright/test';
import { definePages } from '../support/define-pages';

// Portal dos pais (schoolreport/default): login próprio por CPF do responsável (fictício, da seed) e senha com as
// iniciais do nome dele; sessão separada da do TAG (`_schoolreport`). Usa o layout do módulo, não o fullmenu.
//
// IMPORTANTE: o grupo roda SEM o storageState do TAG (`unauthenticated`). O login do portal chama
// `CWebUser::login`, que regenera o id da sessão do PHP e destrói a sessão antiga; se o teste herdasse o cookie
// do TAG, ele derrubaria a sessão compartilhada por todos os testes seguintes (timesheet sem `user->school`
// e os visuais todos diferentes, como aconteceu no primeiro run deste card).
async function loginPortal(page: Page): Promise<void> {
  await page.goto('/?r=schoolreport/default/login', { waitUntil: 'domcontentloaded' });
  await page.locator('input[name="LoginForm[username]"]').fill(ids.guardianCpf);
  await page.locator('input[name="LoginForm[password]"]').fill(ids.guardianPassword);
  await Promise.all([
    page.waitForURL((url) => url.search.includes('schoolreport/default/select'), { waitUntil: 'domcontentloaded' }),
    page.locator('form#LoginForm').evaluate((form) => (form as HTMLFormElement).submit()),
  ]);
}

definePages('schoolreport-portal', [
  { id: 'portal-login', title: 'Portal dos pais: login', route: 'schoolreport/default/login' },
  { id: 'portal-select', title: 'Portal dos pais: escolha do aluno', route: 'schoolreport/default/select', prepare: loginPortal },
  {
    id: 'portal-grades',
    title: 'Portal dos pais: notas',
    route: 'schoolreport/default/grades',
    query: { eid: ids.enrollmentId },
    prepare: loginPortal,
  },
  {
    id: 'portal-frequency',
    title: 'Portal dos pais: frequência',
    route: 'schoolreport/default/frequency',
    query: { eid: ids.enrollmentId },
    prepare: loginPortal,
  },
], { unauthenticated: true });
