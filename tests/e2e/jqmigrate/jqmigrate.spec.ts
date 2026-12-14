import { expect, test, type Page } from '@playwright/test';
import { mkdirSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import ids from '../seed/ids.json';
import { blockExternal } from '../support/block-external';

/**
 * Relatório do jQuery Migrate (card R2-FRONT-04).
 *
 * Percorre as páginas do smoke e, em cada uma, registra: a versão do jQuery e do Migrate, quantos arquivos do jQuery
 * foram baixados (tem de ser um) e os avisos `JQMIGRATE` com o arquivo que os provocou. O resultado vai para
 * jqmigrate/out/jqmigrate.json; `node tests/e2e/jqmigrate/report.mjs` o transforma em docs/arquitetura/jqmigrate-relatorio.md.
 *
 * A lista de páginas repete a dos specs de tests/e2e/specs (mesmos ids): ao acrescentar uma página lá, acrescente aqui.
 * O Migrate escreve cada aviso uma vez por página (`console.warn`) e o `console.trace` seguinte não chega ao Playwright
 * com a pilha; por isso um script de inicialização embrulha o `console.warn` e guarda `new Error().stack` de cada aviso.
 */

interface PageDef {
  id: string;
  route: string;
  query?: Record<string, string | number>;
  /** Sessão do TAG (padrão) ou sem login. */
  unauthenticated?: boolean;
  prepare?: (page: Page) => Promise<void>;
  /** Defeito conhecido da aplicação (mesmo motivo do smoke): a página não monta, então não se exige o jQuery. */
  knownIssue?: string;
  /** Ilha: o jQuery vem sem o Migrate (card R2-FRONT-04). */
  noMigrate?: boolean;
  /** Layout sem jQuery próprio (reportsclean): só confere que, se houver jQuery, é um só e é o 1.12.4. */
  optionalJquery?: boolean;
}

async function loginPortal(page: Page): Promise<void> {
  await page.goto('/?r=schoolreport/default/login', { waitUntil: 'domcontentloaded' });
  await page.locator('input[name="LoginForm[username]"]').fill(ids.guardianCpf);
  await page.locator('input[name="LoginForm[password]"]').fill(ids.guardianPassword);
  await Promise.all([
    page.waitForURL((url) => url.search.includes('schoolreport/default/select'), { waitUntil: 'domcontentloaded' }),
    page.locator('form#LoginForm').evaluate((form) => (form as HTMLFormElement).submit()),
  ]);
}

const PAGES: PageDef[] = [
  // layout fullmenu (menu completo)
  { id: 'home', route: 'site/index' },
  { id: 'calendar-index', route: 'calendar/default/index' },
  { id: 'classdiary-frequency', route: 'classdiary/classes/frequency' },
  {
    id: 'classdiary-index',
    route: 'classdiary/default/index',
    knownIssue: 'pageerror "reading \'reduce\'": a tela fica em branco com a base semeada (removido pelo R4-CLASSDIARY)',
  },
  { id: 'classroom-list', route: 'classroom/default/index' },
  { id: 'classroom-form', route: 'classroom/default/create' },
  { id: 'classroom-edit', route: 'classroom/default/update', query: { id: ids.classroomId } },
  { id: 'classroom-batch-enrollment', route: 'classroom/default/batchupdatenrollment', query: { id: ids.classroomId } },
  { id: 'classroom-batch-transport', route: 'classroom/default/batchupdatetransport', query: { id: ids.classroomId } },
  { id: 'classroom-batch-total', route: 'classroom/default/batchupdatetotal', query: { id: ids.classroomId } },
  { id: 'courseplan-list', route: 'courseplan/courseplan/index' },
  { id: 'foods-menu', route: 'foods/foodmenu/index' },
  { id: 'grades-entry', route: 'grades/entry/grades' },
  { id: 'instructor-list', route: 'instructor/default/index' },
  { id: 'instructor-form', route: 'instructor/default/create' },
  { id: 'inventory-item', route: 'inventory/item/index' },
  { id: 'macete-lessonsplan', route: 'macete/lessonsplan/index' },
  { id: 'notifications-index', route: 'notifications/notifications/index' },
  { id: 'school-form', route: 'school/school/update', query: { id: ids.schoolInep } },
  { id: 'student-list', route: 'student/student/index' },
  { id: 'student-form', route: 'student/student/create' },
  { id: 'systemadmin-index', route: 'systemadmin/default/index' },
  { id: 'timesheet-index', route: 'timesheet/timesheet/index' },
  { id: 'enrollmentonline-index', route: 'enrollmentonline/default/index' },
  // layout reports (impressão)
  { id: 'report-reports-layout', route: 'schoolreport/reports/TotalNumberOfStudentsEnrolled' },
  { id: 'schoolreport-index', route: 'schoolreport/reports/index' },
  // reportsclean não carrega jQuery próprio: só o que o relatório registrar
  { id: 'report-reportsclean-layout', route: 'foods/reports/ShoppingListReport', optionalJquery: true },
  // ilha resultsmanagement: jQuery sem Migrate
  {
    id: 'resultsmanagement-index',
    route: 'resultsmanagement/default/index',
    noMigrate: true,
    knownIssue: 'HTTP 500 cortado antes do sideInfoWidget (R1-QA-01, removido pelo R7-RESULTSMANAGEMENT)',
  },
  // sem login
  { id: 'login', route: 'site/login', unauthenticated: true },
  // portal dos pais (sessão própria, sem o storageState do TAG)
  // (os layouts do portal não carregam nenhum script desde o R1-FRONT-07: não há jQuery a conferir)
  { id: 'portal-login', route: 'schoolreport/default/login', unauthenticated: true, optionalJquery: true },
  { id: 'portal-select', route: 'schoolreport/default/select', unauthenticated: true, prepare: loginPortal, optionalJquery: true },
  {
    id: 'portal-grades',
    route: 'schoolreport/default/grades',
    query: { eid: ids.enrollmentId },
    unauthenticated: true,
    prepare: loginPortal,
    optionalJquery: true,
  },
  {
    id: 'portal-frequency',
    route: 'schoolreport/default/frequency',
    query: { eid: ids.enrollmentId },
    unauthenticated: true,
    prepare: loginPortal,
    optionalJquery: true,
  },
];

/** Embrulha console.warn antes de qualquer script da página: guarda a pilha de cada aviso JQMIGRATE. */
const CAPTURE_WARNINGS = `
  window.__jqmigrate = [];
  const originalWarn = console.warn.bind(console);
  console.warn = (...args) => {
    const text = args.map(String).join(' ');
    if (text.startsWith('JQMIGRATE')) {
      window.__jqmigrate.push({ message: text, stack: new Error().stack || '' });
    }
    originalWarn(...args);
  };
`;

/** Arquivos do jQuery (a biblioteca, não plugins) pedidos pela página. */
const CORE_JQUERY = /(?:^|\/)jquery(?:-\d[\d.]*)?(?:\.min)?\.js(?:\?.*)?$|ajax\/libs\/jquery\/[\d.]+\/jquery(?:\.min)?\.js/i;

/** Primeiro quadro da pilha que não é do jQuery nem do Migrate: é quem chamou a API depreciada. */
function originOf(stack: string): string {
  for (const line of stack.split('\n')) {
    const match = line.match(/(https?:\/\/[^\s)]+?):(\d+):\d+/);
    if (!match) continue;
    const [, url, row] = match;
    if (/jquery-migrate|\/jquery-[\d.]+(?:\.min)?\.js|\/jquery(?:\.min)?\.js/.test(url)) continue;
    return `${url.replace(/^https?:\/\/[^/]+/, '').replace(/\?.*$/, '').replace(/^\/assets\/[0-9a-f]+\//, '/assets/<hash>/')}:${row}`;
  }
  return '(origem não identificada)';
}

interface PageResult {
  id: string;
  route: string;
  status: number | null;
  jquery: string | null;
  migrate: string | null;
  jquerySameAsDollar: boolean | null;
  coreScripts: string[];
  warnings: { message: string; origin: string }[];
  knownIssue: string | null;
}

const results: PageResult[] = [];

test.afterAll(() => {
  const out = resolve(__dirname, 'out');
  mkdirSync(out, { recursive: true });
  writeFileSync(resolve(out, 'jqmigrate.json'), JSON.stringify({ pages: results }, null, 2) + '\n');
});

for (const def of PAGES) {
  test.describe(def.id, () => {
    if (def.unauthenticated) test.use({ storageState: { cookies: [], origins: [] } });

    test(`jQuery e avisos do Migrate: ${def.id}`, async ({ page, baseURL }) => {
      await blockExternal(page, new URL(baseURL ?? 'http://localhost').host);
      await page.addInitScript(CAPTURE_WARNINGS);

      const coreScripts = new Set<string>();
      page.on('request', (request) => {
        if (request.resourceType() === 'script' && CORE_JQUERY.test(request.url())) {
          coreScripts.add(request.url().replace(/^https?:\/\/[^/]+/, '').replace(/\?.*$/, ''));
        }
      });

      if (def.prepare) await def.prepare(page);
      const params = new URLSearchParams({ r: def.route });
      for (const [key, value] of Object.entries(def.query ?? {})) params.set(key, String(value));
      const response = await page.goto(`/?${params.toString().replace(/%2F/g, '/')}`, { waitUntil: 'load' });
      await page.waitForLoadState('networkidle', { timeout: 15_000 }).catch(() => undefined);

      const state = await page.evaluate(() => {
        const w = window as unknown as {
          jQuery?: { fn: { jquery: string }; migrateVersion?: string };
          $?: unknown;
          __jqmigrate?: { message: string; stack: string }[];
        };
        return {
          jquery: w.jQuery?.fn.jquery ?? null,
          migrate: w.jQuery?.migrateVersion ?? null,
          same: w.jQuery ? w.$ === w.jQuery : null,
          warnings: w.__jqmigrate ?? [],
        };
      });

      const seen = new Set<string>();
      const warnings = state.warnings
        .filter((entry) => !entry.message.includes('is installed with logging active') && !seen.has(entry.message) && seen.add(entry.message))
        .map((entry) => ({ message: entry.message.replace(/^JQMIGRATE:\s*/, ''), origin: originOf(entry.stack) }));

      results.push({
        id: def.id,
        route: def.route,
        status: response?.status() ?? null,
        jquery: state.jquery,
        migrate: state.migrate,
        jquerySameAsDollar: state.same,
        coreScripts: [...coreScripts],
        warnings,
        knownIssue: def.knownIssue ?? null,
      });

      if (def.knownIssue) {
        test.info().annotations.push({ type: 'defeito conhecido', description: def.knownIssue });
        return;
      }

      // Critérios do card: um único jQuery, na versão 1.12.4, e é o `$`. O Migrate só fora das ilhas.
      expect(coreScripts.size, `arquivos do jQuery baixados: ${[...coreScripts].join(', ')}`).toBeLessThanOrEqual(1);
      if (def.optionalJquery && state.jquery === null) return;
      expect(state.jquery, 'jQuery.fn.jquery').toBe('1.12.4');
      expect(state.same, 'window.jQuery === $').toBe(true);
      if (def.noMigrate) {
        expect(state.migrate, 'a ilha não usa o Migrate').toBeNull();
      } else {
        expect(state.migrate, 'jQuery Migrate').toBe('1.4.1');
      }
    });
  });
}
