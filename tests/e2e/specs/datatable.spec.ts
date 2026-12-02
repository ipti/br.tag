import type { Page } from '@playwright/test';
import { test, expect } from '../support/guard';

// R4-FRONT-01: as listagens (`.js-tag-table`) são inicializadas pelo componente frontend/components/datatable.js, pelo
// contrato `data-tag-table` (no atributo da tabela ou no padrão da página que o layout emite por rota, calculado em
// PHP por TableDefaults). Antes vinha do js/datatables/init.js, que decidia pela URL. O resultado visível tem de ser o
// MESMO: este arquivo fixa o comportamento medido com o init.js, antes da mudança (colunas de ação, busca, ícones,
// modo servidor, celular).
//
// Fica em tests/e2e/specs (e não em tests/e2e/datatable, como o card escreveu): o Playwright só lê `specs/`.

interface TableState {
  id: string | null;
  /** O DataTables criou o `.dataTables_wrapper` (a tabela foi inicializada). */
  initialized: boolean;
  columns: number;
  /** Índices das colunas do cabeçalho sem ordenação (`sorting_disabled`). */
  sortingDisabled: number[];
  /** Índices das colunas escondidas no celular (classe `none` do Responsive). */
  hiddenOnMobile: number[];
  serverSide: boolean | null;
  ordering: boolean | null;
  orderCellsTop: boolean | null;
  placeholder: string | null;
  /** Caminhos (resolvidos) das imagens dentro da label da busca. */
  searchIcons: string[];
  loadingIndicators: number;
}

/** O estado de cada `table.js-tag-table` da página, lido do DataTables que está rodando nela. */
async function readTables(page: Page): Promise<TableState[]> {
  return page.evaluate(() => {
    const $ = (window as unknown as { jQuery: any }).jQuery;
    return $('table.js-tag-table')
      .map((_: number, element: HTMLTableElement) => {
        const table = $(element);
        const wrapper = table.closest('.dataTables_wrapper');
        const settings = wrapper.length ? table.DataTable().settings()[0] : null;
        const headers = table.find('thead tr:first th');
        const indexesWith = (cssClass: string): number[] =>
          headers.map((index: number, th: HTMLElement) => ($(th).hasClass(cssClass) ? index : null)).get();

        return {
          id: element.id || null,
          initialized: wrapper.length > 0,
          columns: headers.length,
          sortingDisabled: indexesWith('sorting_disabled'),
          hiddenOnMobile: indexesWith('none'),
          serverSide: settings ? settings.oFeatures.bServerSide : null,
          ordering: settings ? settings.oFeatures.bSort : null,
          orderCellsTop: settings ? Boolean(settings.oInit.orderCellsTop) : null,
          placeholder: wrapper.find('.dataTables_filter input').attr('placeholder') ?? null,
          searchIcons: wrapper
            .find('.dataTables_filter label img')
            .map((_i: number, image: HTMLImageElement) => new URL(image.src).pathname)
            .get(),
          loadingIndicators: wrapper.find('.dataTables_filter img.loading-datatable-search').length,
        };
      })
      .get();
  });
}

const SEARCH_ICON = '/themes/default/img/search-icon.svg';

/** Listagens com dados na base do seed: o que cada uma tem de ter, no desktop (1280 px). */
const INITIALIZED = [
  { id: 'school', route: 'school/school/index', columns: 3, actions: [2], placeholder: '  Pesquisar escola' },
  { id: 'classroom', route: 'classroom/default/index', columns: 7, actions: [4], placeholder: '  Pesquisar turma' },
  { id: 'instructor', route: 'instructor/default/index', columns: 5, actions: [3], placeholder: '  Pesquisar professor' },
  {
    id: 'curricularmatrix',
    route: 'curricularmatrix/curricularmatrix/index',
    columns: 5,
    actions: [4],
    placeholder: '  Pesquisar matriz',
  },
  { id: 'foodmenu', route: 'foods/foodmenu/index', columns: 5, actions: [4], placeholder: 'Buscar registros' },
];

test.describe('datatable: listagens no desktop', () => {
  for (const { id, route, columns, actions, placeholder } of INITIALIZED) {
    test(`${id}: coluna de ações sem ordenação, busca com placeholder e ícone @smoke`, async ({ page, issues }) => {
      await page.goto(`/?r=${route}`);
      await page.waitForLoadState('networkidle');

      const [table, ...others] = await readTables(page);

      expect(others).toEqual([]);
      expect(table).toMatchObject({
        initialized: true,
        columns,
        sortingDisabled: actions,
        hiddenOnMobile: [],
        serverSide: false,
        ordering: true,
        orderCellsTop: false,
        placeholder,
        searchIcons: [SEARCH_ICON],
        loadingIndicators: 0,
      });
      expect(issues).toEqual([]);
    });
  }

  test('inventory (CGridView com filtros): ordena pela primeira linha do cabeçalho @smoke', async ({ page, issues }) => {
    await page.goto('/?r=inventory/item/index');
    await page.waitForLoadState('networkidle');

    const [table] = await readTables(page);

    expect(table).toMatchObject({
      initialized: true,
      columns: 5,
      sortingDisabled: [4],
      serverSide: false,
      orderCellsTop: true,
      placeholder: '  Pesquisar registros',
      searchIcons: [SEARCH_ICON],
    });
    expect(issues).toEqual([]);
  });

  test('inventory: o DataTableGridView emite o contrato data-tag-table, igual ao padrão da página @smoke', async ({
    page,
  }) => {
    await page.goto('/?r=inventory/item/index');
    await page.waitForLoadState('networkidle');

    const contract = JSON.parse((await page.locator('#inventory-item-grid').getAttribute('data-tag-table')) ?? 'null');
    const pageDefaults = JSON.parse(
      (await page.locator('script#tag-table-defaults').textContent()) ?? 'null',
    );

    // O que o mapa por URL do init.js decidia para esta rota sai do PHP (TableDefaults), com as imagens do tema
    expect(contract).toEqual({
      searchPlaceholder: '  Pesquisar registros',
      filterRow: true,
      assets: { searchIcon: SEARCH_ICON, loadingIcon: '/themes/default/img/loadingTag.gif' },
    });
    expect(pageDefaults).toEqual(contract);
  });

  test('estoque: duas tabelas sem ordenação, cada uma com o seu placeholder @smoke', async ({ page, issues }) => {
    await page.goto('/?r=lunch/stock/index');
    await page.waitForLoadState('networkidle');

    const tables = await readTables(page);

    expect(tables).toHaveLength(2);
    expect(tables.map((table) => table.placeholder)).toEqual(['  Pesquisar Itens', '  Pesquisar Movimentações']);
    for (const table of tables) {
      expect(table).toMatchObject({ initialized: true, columns: 4, ordering: false, sortingDisabled: [0, 1, 2, 3] });
    }
    // Sem os 404 de /img/chevron-left.svg e /img/chevron-right.svg (o lunch.css apontava para a pasta errada)
    expect(issues).toEqual([]);
  });

  test('estoque: a seta de paginação carrega a imagem do tema, sem 404 @smoke', async ({ page }) => {
    const failed: string[] = [];
    page.on('response', (response) => {
      if (response.status() >= 400 && response.url().includes('chevron')) failed.push(response.url());
    });

    await page.goto('/?r=lunch/stock/index');
    await page.waitForLoadState('networkidle');

    const background = await page
      .locator('.dataTables_paginate .previous')
      .first()
      .evaluate((element) => getComputedStyle(element).backgroundImage);
    expect(background).toContain('/themes/default/img/chevron-left.svg');
    expect(failed).toEqual([]);
  });

  test('aluno: modo servidor, uma única chamada a getstudentajax por carga e a coluna 6 sem ordenação @smoke', async ({
    page,
    issues,
  }) => {
    const studentRequests: string[] = [];
    page.on('request', (request) => {
      if (request.url().includes('getstudentajax')) studentRequests.push(request.method());
    });

    await page.goto('/?r=student/student/index');
    await page.waitForLoadState('networkidle');

    const [table] = await readTables(page);

    expect(studentRequests).toEqual(['POST']);
    expect(table).toMatchObject({
      id: 'student-identification-table',
      initialized: true,
      columns: 7,
      sortingDisabled: [6],
      serverSide: true,
      placeholder: '  Pesquisar aluno',
      searchIcons: [SEARCH_ICON],
      loadingIndicators: 1,
    });
    // O servidor devolveu as linhas (a paginação e a busca são dele)
    await expect(page.locator('#student-identification-table tbody tr').first()).toBeVisible();
    expect(issues).toEqual([]);
  });

  test('aluno: a busca volta ao servidor com page, perPage e o texto digitado @smoke', async ({ page }) => {
    await page.goto('/?r=student/student/index');
    await page.waitForLoadState('networkidle');

    const search = page.waitForRequest((request) => request.url().includes('getstudentajax') && request.method() === 'POST');
    await page.locator('.dataTables_filter input[type="search"]').fill('zzz-sem-resultado');
    const body = new URLSearchParams((await search).postData() ?? '');

    expect(body.get('search[value]')).toBe('zzz-sem-resultado');
    expect(body.get('page')).toBe('1');
    expect(Number(body.get('perPage'))).toBeGreaterThanOrEqual(10);
  });

  test('o dicionário pt-BR é aplicado sem pedir o datatablesptbr.js uma segunda vez @smoke', async ({ page }) => {
    const dictionaryRequests: string[] = [];
    page.on('request', (request) => {
      if (request.url().includes('datatablesptbr.js')) dictionaryRequests.push(request.url());
    });

    await page.goto('/?r=school/school/index');
    await page.waitForLoadState('networkidle');

    // Só o <script> do layout; antes havia um segundo pedido (`$.getScript`, com `?_=`)
    expect(dictionaryRequests).toHaveLength(1);
    await expect(page.locator('.dataTables_info').first()).toContainText('Mostrando de 1 até');
  });

  test('o js/datatables/init.js legado não é mais carregado: o padrão da página vem do layout @smoke', async ({
    page,
  }) => {
    const legacyRequests: string[] = [];
    page.on('request', (request) => {
      if (request.url().includes('/js/datatables/')) legacyRequests.push(request.url());
    });

    await page.goto('/?r=student/student/index');
    await page.waitForLoadState('networkidle');

    expect(legacyRequests).toEqual([]);
    const defaults = JSON.parse((await page.locator('script#tag-table-defaults').textContent()) ?? 'null');
    // A tela de alunos sai do padrão da página: a URL do modo servidor é a do createUrl, não escrita no JS
    expect(defaults).toMatchObject({
      actionColumns: [4],
      nonOrderableColumns: [6],
      serverSide: true,
      ajax: { url: '/?r=student/student/getstudentajax', method: 'POST', pages: 5 },
    });
  });
});

test.describe('datatable: listagem vazia', () => {
  // O DataTables não lê a linha `.empty` do CGridView: a tabela vazia fica sem ele. (O init.js pulava a página INTEIRA
  // se qualquer tabela tivesse a linha; o componente pula só a tabela vazia.) Estas listagens têm uma tabela só. Quando
  // o seed ganhar dados nelas, mova-as para INITIALIZED.
  for (const [id, route] of [
    ['courseplan', 'courseplan/courseplan/index'],
    ['inventory-movement', 'inventory/movement/index'],
    ['professional', 'professional/default/index'],
  ]) {
    test(`${id}: com a linha vazia, o DataTables não é iniciado @smoke`, async ({ page, issues }) => {
      await page.goto(`/?r=${route}`);
      await page.waitForLoadState('networkidle');

      await expect(page.locator('.dataTables_wrapper')).toHaveCount(0);
      expect(issues).toEqual([]);
    });
  }
});

test.describe('datatable: listagens no celular (375 px)', () => {
  test.use({ viewport: { width: 375, height: 812 } });

  for (const { id, route, columns } of [
    { id: 'school', route: 'school/school/index', columns: 3 },
    { id: 'classroom', route: 'classroom/default/index', columns: 7 },
    { id: 'student', route: 'student/student/index', columns: 7 },
    { id: 'inventory', route: 'inventory/item/index', columns: 5 },
  ]) {
    test(`${id}: só a primeira coluna fica à vista e nada é sem-ordenação por ação @smoke`, async ({ page, issues }) => {
      await page.goto(`/?r=${route}`);
      await page.waitForLoadState('networkidle');

      const [table] = await readTables(page);

      expect(table).toMatchObject({
        initialized: true,
        columns,
        hiddenOnMobile: Array.from({ length: columns - 1 }, (_, index) => index + 1),
        sortingDisabled: [],
      });
      expect(issues).toEqual([]);
    });
  }
});

test.describe('datatable: window.initDatatable e o afterAjaxUpdate do DataTableGridView', () => {
  test('window.initDatatable existe para os módulos legados', async ({ page }) => {
    await page.goto('/?r=school/school/index');

    expect(await page.evaluate(() => typeof (window as unknown as { initDatatable: unknown }).initDatatable)).toBe(
      'function',
    );
  });

  test('o filtro do CGridView atualiza por AJAX e a tabela volta inicializada, com um só ícone de busca @smoke', async ({
    page,
    issues,
  }) => {
    await page.goto('/?r=inventory/item/index');
    await page.waitForLoadState('networkidle');
    const itemName = (await page.locator('#inventory-item-grid tbody tr td').nth(1).innerText()).trim();
    expect(itemName).not.toBe('');

    const refreshed = page.waitForResponse(
      (response) => response.url().includes('ajax=inventory-item-grid') && response.status() === 200,
    );
    const filter = page.locator('#inventory-item-grid thead input[name$="[name]"]');
    await filter.fill(itemName);
    await filter.press('Enter');
    await refreshed;
    await page.waitForLoadState('networkidle');

    const tables = await readTables(page);
    expect(tables).toHaveLength(1);
    expect(tables[0]).toMatchObject({
      initialized: true,
      columns: 5,
      sortingDisabled: [4],
      orderCellsTop: true,
      placeholder: '  Pesquisar registros',
    });
    expect(tables[0].searchIcons).toEqual([SEARCH_ICON]);
    // O CGridView trocou o HTML: o contrato veio de novo na resposta e foi ele que configurou a tabela
    await expect(page.locator('#inventory-item-grid')).toHaveAttribute('data-tag-table', /filterRow/);
    expect(issues).toEqual([]);
  });

  test('chamar initDatatable() de novo não duplica o ícone de busca das tabelas já inicializadas @smoke', async ({
    page,
  }) => {
    // O estoque tem duas tabelas: no legado, cada chamada repetia o ícone nas duas (2 viravam 4)
    await page.goto('/?r=lunch/stock/index');
    await page.waitForLoadState('networkidle');
    const icons = () => page.evaluate(() => document.querySelectorAll('.dataTables_filter label img').length);

    expect(await icons()).toBe(2);
    await page.evaluate(() => (window as unknown as { initDatatable: () => void }).initDatatable());

    expect(await icons()).toBe(2);
  });
});
