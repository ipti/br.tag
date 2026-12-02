import { test, expect } from '../support/guard';

// R3-FRONT-05: `entries/app.js` entrega o menu lateral, os submenus, o botão de imprimir e o sino de notificações do
// `fullmenu` (antes vinham de js/layout/functions.js e js/notifications/notifications.js). O banco do seed não tem
// notificações, então as respostas do sino são simuladas com `page.route`; o resto roda contra a aplicação.

const isRoute = (route: string) => (url: URL) => url.searchParams.get('r') === route;

test.describe('layout: menu lateral (celular)', () => {
  test.use({ viewport: { width: 375, height: 812 } });

  test('o botão abre o drawer e a película o fecha @smoke', async ({ page, issues }) => {
    await page.goto('/?r=site/index');
    const drawer = page.locator('.js-drawer');
    const cover = page.locator('.menu-cover');

    await expect(drawer).toHaveClass(/t-drawer--mobile-hidden/);
    await expect(cover).not.toHaveClass(/sidebar-cover/);

    await page.locator('.js-toggle-drawer').click();
    await expect(drawer).not.toHaveClass(/t-drawer--mobile-hidden/);
    await expect(cover).toHaveClass(/sidebar-cover/);

    // A película cobre a tela; o drawer (200 px) fica por cima da esquerda: clica na direita.
    await cover.click({ position: { x: 340, y: 400 } });
    await expect(drawer).toHaveClass(/t-drawer--mobile-hidden/);
    await expect(cover).not.toHaveClass(/sidebar-cover/);

    expect(issues).toEqual([]);
  });
});

test.describe('layout: submenus', () => {
  // O usuário de teste do seed não enxerga nenhum grupo de menu (os gatilhos dependem do perfil). Como os eventos são
  // delegados em `document`, o teste cria o gatilho e o submenu na página e confere a alternância no navegador.
  for (const { name, trigger, target } of [
    { name: 'diário eletrônico', trigger: '#menu-electronic-diary-trigger', target: '#menu-electronic-diary' },
    { name: 'integrações', trigger: '.toggle-menu-js', target: '#menu-integrations' },
  ]) {
    test(`${name}: o gatilho alterna a classe active só no submenu dele @smoke`, async ({ page, issues }) => {
      await page.goto('/?r=site/index');
      await page.evaluate(
        ({ triggerSelector, targetId }) => {
          const link = document.createElement('a');
          if (triggerSelector.startsWith('#')) {
            link.id = triggerSelector.slice(1);
          } else {
            link.className = triggerSelector.slice(1);
          }
          link.href = '#';
          link.textContent = 'gatilho de teste';
          const submenu = document.createElement('ul');
          submenu.id = targetId;
          document.body.append(link, submenu);
        },
        { triggerSelector: trigger, targetId: target.slice(1) },
      );
      const group = page.locator(target);
      const active = /(^|\s)active(\s|$)/;

      await page.locator(trigger).dispatchEvent('click');
      await expect(group).toHaveClass(active);
      await page.locator(trigger).dispatchEvent('click');
      await expect(group).not.toHaveClass(active);

      expect(issues).toEqual([]);
    });
  }
});

test.describe('layout: imprimir', () => {
  test('o clique em #print chama window.print() uma vez @smoke', async ({ page, issues }) => {
    // Conta as chamadas antes de qualquer script da página rodar.
    await page.addInitScript(() => {
      (window as unknown as { __prints: number }).__prints = 0;
      window.print = () => {
        (window as unknown as { __prints: number }).__prints += 1;
      };
    });
    // Página em `fullmenu` (carrega entries/app.js) com `<a id="print">` e SEM onclick: só o módulo pode chamar print().
    // (`foods/reports/foodMenuReport` não serve: usa o layout `reportsclean` e a view já chama print() no onclick.)
    await page.goto('/?r=classdiary/classes/validateClassContents');

    // O botão nasce escondido (`hide`) e a página o mostra depois de carregar o conteúdo: dispara o clique direto.
    await page.locator('#print').dispatchEvent('click');

    expect(await page.evaluate(() => (window as unknown as { __prints: number }).__prints)).toBe(1);
    expect(issues).toEqual([]);
  });
});

test.describe('layout: sino de notificações', () => {
  test('o contador mostra o número e "99+" acima de 99 @smoke', async ({ page, issues }) => {
    await page.route(isRoute('notifications/inbox/unreadCount'), (route) =>
      route.fulfill({ contentType: 'application/json', body: JSON.stringify({ unread: 120 }) }),
    );

    await page.goto('/?r=site/index');

    await expect(page.locator('#notification-badge')).toHaveText('99+');
    expect(issues).toEqual([]);
  });

  test('sem notificações o contador fica escondido @smoke', async ({ page, issues }) => {
    await page.route(isRoute('notifications/inbox/unreadCount'), (route) =>
      route.fulfill({ contentType: 'application/json', body: JSON.stringify({ unread: 0 }) }),
    );

    await page.goto('/?r=site/index');
    await expect(page.locator('#notification-bell-trigger')).toBeVisible();

    await expect(page.locator('#notification-badge')).toBeHidden();
    expect(issues).toEqual([]);
  });

  test('abre a lista, marca como lida com o token CSRF e atualiza o contador @smoke', async ({ page, issues }) => {
    let unreadCalls = 0;
    await page.route(isRoute('notifications/inbox/unreadCount'), (route) => {
      unreadCalls += 1;
      return route.fulfill({
        contentType: 'application/json',
        body: JSON.stringify({ unread: unreadCalls === 1 ? 1 : 0 }),
      });
    });
    await page.route(isRoute('notifications/inbox/recent'), (route) =>
      route.fulfill({
        contentType: 'application/json',
        body: JSON.stringify({
          unread: 1,
          items: [
            { id: 7, type: 'warning', title: 'Prazo do <b>diário</b>', body: 'Feche até sexta', is_read: 0, created_at: '' },
            { id: 8, type: 'success', title: 'Boletim', body: 'Publicado', is_read: 1, created_at: '' },
          ],
        }),
      }),
    );
    await page.route(isRoute('notifications/inbox/markRead'), (route) =>
      route.fulfill({ contentType: 'application/json', body: JSON.stringify({ ok: true }) }),
    );

    await page.goto('/?r=site/index');
    await expect(page.locator('#notification-badge')).toHaveText('1');

    await page.locator('#notification-bell-trigger').click();
    const items = page.locator('#notification-dropdown .notif-dropdown-item');
    await expect(items).toHaveCount(2);
    // O título é escapado: nenhuma tag <b> sai dele.
    await expect(items.first().locator('.notif-dropdown-item__title')).toHaveText('Prazo do <b>diário</b>');
    await expect(items.first().locator('b')).toHaveCount(0);
    await expect(items.first()).toHaveClass(/notif-dropdown-item--unread/);
    await expect(items.nth(1)).not.toHaveClass(/notif-dropdown-item--unread/);

    const csrf = await page.locator('meta[name="csrf-token"]').getAttribute('content');
    const markRead = page.waitForRequest(
      (request) => request.method() === 'POST' && new URL(request.url()).searchParams.get('r') === 'notifications/inbox/markRead',
    );
    await items.first().locator('.js-notif-mark-read').click();
    const request = await markRead;

    expect(new URL(request.url()).searchParams.get('id')).toBe('7');
    expect(await request.headerValue('x-requested-with')).toBe('XMLHttpRequest');
    // Com token na página (meta csrf-token), o cabeçalho tem de ser igual a ele; sem token, não pode existir.
    expect(await request.headerValue('x-csrf-token')).toBe(csrf || null);
    await expect(items.first()).not.toHaveClass(/notif-dropdown-item--unread/);
    await expect(items.first().locator('.js-notif-mark-read')).toHaveCount(0);
    await expect(page.locator('#notification-badge')).toBeHidden();

    // Clicar fora fecha o dropdown.
    await page.locator('body').dispatchEvent('click');
    await expect(page.locator('#notification-dropdown')).toBeHidden();
    expect(issues).toEqual([]);
  });

  test('sessão expirada (401 com redirect) leva ao endereço do redirect @smoke', async ({ page }) => {
    let calls = 0;
    await page.route(isRoute('notifications/inbox/unreadCount'), (route) => {
      calls += 1;
      if (calls === 1) {
        return route.fulfill({
          status: 401,
          contentType: 'application/json',
          body: JSON.stringify({ redirect: '/?r=site/index&from=expired' }),
        });
      }
      return route.fulfill({ contentType: 'application/json', body: JSON.stringify({ unread: 0 }) });
    });

    await page.goto('/?r=site/index');

    await page.waitForURL(/from=expired/);
    expect(page.url()).toContain('from=expired');
  });
});
