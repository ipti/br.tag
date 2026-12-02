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

test.describe('layout: submenus (menus reais, perfil admin)', () => {
  // O usuário padrão da suíte (superuser) não enxerga nenhum grupo de menu; o perfil admin enxerga (storageState de
  // global-setup.ts). Os cliques são nos gatilhos reais que o TMenu e o _admin_menu.php renderizam.
  test.use({ storageState: '.auth/admin.json' });

  const active = /(^|\s)active(\s|$)/;

  for (const { name, group } of [
    { name: 'diário eletrônico', group: 'menu-electronic-diary' },
    { name: 'integrações', group: 'menu-integrations' },
  ]) {
    test(`${name}: o gatilho alterna a classe active do grupo e abre o submenu @smoke`, async ({ page, issues }) => {
      await page.goto('/?r=site/index');
      const item = page.locator(`#${group}`);
      const trigger = page.locator(`#${group}-trigger`);
      const submenu = page.locator(`#${group.replace('menu-', 'submenu-')}`);
      await expect(item).toBeVisible();
      await expect(submenu).not.toBeVisible();

      await trigger.click();
      await expect(item).toHaveClass(active);
      await expect(submenu).toBeVisible();
      // O collapse do Bootstrap 2 ignora o clique enquanto a transição não termina ("transitioning"): o fim do "show" é
      // a altura inline voltar a "auto". Sem esperar isso, o segundo clique cai na janela e o submenu não fecha.
      await expect.poll(() => submenu.evaluate((el) => (el as HTMLElement).style.height)).toBe('auto');

      await trigger.click();
      await expect(item).not.toHaveClass(active);
      await expect(submenu).not.toBeVisible();

      expect(issues).toEqual([]);
    });
  }

  // Comportamento HERDADO do legado, registrado na issue #1336: o TMenu põe `toggle-menu-js` em todo gatilho de grupo, e
  // o layout liga essa classe a `#menu-integrations`. Quando a #1336 for resolvida este teste passa a falhar: troque a
  // expectativa para "só o próprio grupo alterna".
  test('(herdado, #1336) clicar no gatilho do diário eletrônico também alterna o grupo Integrações @smoke', async ({ page }) => {
    await page.goto('/?r=site/index');
    const integrations = page.locator('#menu-integrations');
    await expect(integrations).not.toHaveClass(active);

    await page.locator('#menu-electronic-diary-trigger').click();

    await expect(page.locator('#menu-electronic-diary')).toHaveClass(active);
    await expect(integrations).toHaveClass(active);
  });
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
