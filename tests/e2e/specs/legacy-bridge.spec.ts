import { test, expect } from '../support/guard';

// R3-FRONT-04: a ponte legada (frontend/legacy-bridge) ocupa nos três layouts o lugar de common.js e util.js. O smoke de
// cada página (pageerror e console.error) já está em definePages; aqui se confere, no navegador de verdade, que os nomes
// globais, o window.TAG, o token CSRF e a regra do ENTER chegaram em cada layout.
const layouts: Array<{ layout: string; route: string }> = [
  { layout: 'fullmenu', route: 'site/index' },
  { layout: 'reports', route: 'schoolreport/reports/TotalNumberOfStudentsEnrolled' },
  { layout: 'enrollmentonline', route: 'enrollmentonline/default/index' },
];

/** O `typeof` de cada nome como um <script> de página o enxerga (escopo global, `const` e `let` inclusos). */
const EXPECTED_TYPES: Record<string, string> = {
  rule: 'function',
  validateCpf: 'function',
  validateDate: 'function',
  validateCEP: 'function',
  validateNamePerson: 'function',
  existsStudentWithCPF: 'function',
  addError: 'function',
  removeError: 'function',
  addWarning: 'function',
  errorMessage: 'function',
  initDateFieldMaskAndValidation: 'function',
  decodeHtml: 'function',
  pad: 'function',
  isset: 'function',
  buscar: 'function',
  template: 'function',
  dateRules: 'object',
  stringRules: 'object',
  numberRules: 'object',
  isOpen: 'boolean',
  TAG: 'object',
  // As `const` soltas do util.js que a ponte NÃO mantém (só as funções com AJAX as usavam).
  pathname: 'undefined',
};

for (const { layout, route } of layouts) {
  test.describe(`layout ${layout}`, () => {
    test(`${route}: ponte legada no lugar de common.js e util.js @smoke`, async ({ page }) => {
      const loaded: string[] = [];
      page.on('request', (request) => {
        if (request.resourceType() === 'script') loaded.push(new URL(request.url()).pathname);
      });

      const response = await page.goto(`/?r=${route}`);
      expect(response?.status(), `status HTTP de ${route}`).toBeLessThan(400);
      await page.waitForLoadState('networkidle');

      expect(loaded.some((path) => /\/build\/bridge\/assets\/bridge-.*\.js$/.test(path)), 'a ponte foi carregada').toBe(true);
      expect(loaded.filter((path) => /\/js\/(common|util)\.js$/.test(path)), 'common.js e util.js saíram do layout').toEqual([]);

      const types = await page.evaluate((names) => {
        // Indireto: executa no escopo global, onde as `const` dos scripts clássicos também aparecem.
        const globalEval = eval;
        return Object.fromEntries(names.map((name) => [name, globalEval(`typeof ${name}`) as string]));
      }, Object.keys(EXPECTED_TYPES));
      expect(types).toEqual(EXPECTED_TYPES);

      const tag = await page.evaluate(() => {
        const bridge = (window as unknown as { TAG: Record<string, unknown> }).TAG;
        return { keys: Object.keys(bridge).sort(), url: (bridge.url as (route: string) => string)('student/student/index') };
      });
      expect(tag.keys).toEqual(['components', 'html', 'http', 'initWithin', 'onPage', 'ui', 'url', 'validators', 'version']);
      expect(tag.url).toContain('student/student/index');
    });

    test(`${route}: toda escrita do jQuery leva o X-CSRF-Token do layout @smoke`, async ({ page }) => {
      await page.goto(`/?r=${route}`);
      const meta = await page.locator('meta[name="csrf-token"]').getAttribute('content');
      expect(meta, 'o layout emite a <meta name="csrf-token">').toBeTruthy();

      // O servidor não é chamado: a rota é respondida aqui, só para ler os headers que o jQuery mandou.
      await page.route('**/__ponte_csrf__**', (r) => r.fulfill({ status: 200, contentType: 'application/json', body: '{}' }));
      const written = page.waitForRequest((request) => request.url().includes('__ponte_csrf__') && request.method() === 'POST');
      const read = page.waitForRequest((request) => request.url().includes('__ponte_csrf__') && request.method() === 'GET');
      await page.evaluate(() => {
        const jq = (window as unknown as { jQuery: JQueryLike }).jQuery;
        jq.post('/__ponte_csrf__', { a: 1 });
        jq.getJSON('/__ponte_csrf__');
      });

      expect((await written).headers()['x-csrf-token']).toBe(meta);
      expect((await read).headers()['x-csrf-token']).toBeUndefined();
    });

    test(`${route}: ENTER só é cancelado em <input> de formulário @smoke`, async ({ page }) => {
      await page.goto(`/?r=${route}`);
      await page.evaluate(() => {
        const form = document.createElement('form');
        form.id = 'ponte-enter';
        form.innerHTML = '<input id="ponte-texto" type="text"><textarea id="ponte-area"></textarea>';
        form.addEventListener('submit', (event) => {
          event.preventDefault();
          (window as unknown as { __envios: number }).__envios = ((window as unknown as { __envios?: number }).__envios ?? 0) + 1;
        });
        document.body.appendChild(form);
      });

      await page.locator('#ponte-texto').focus();
      await page.keyboard.press('Enter');
      await page.locator('#ponte-area').focus();
      await page.keyboard.type('a');
      await page.keyboard.press('Enter');
      await page.keyboard.type('b');

      expect(await page.locator('#ponte-area').inputValue(), 'textarea aceita a quebra de linha').toBe('a\nb');
      expect(await page.evaluate(() => (window as unknown as { __envios?: number }).__envios ?? 0), 'ENTER no input não envia').toBe(0);
    });
  });
}

/** O trecho do jQuery que o teste usa (o tipo completo não existe aqui). */
interface JQueryLike {
  post(url: string, data: unknown): unknown;
  getJSON(url: string): unknown;
}
