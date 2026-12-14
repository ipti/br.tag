import type { Page } from '@playwright/test';
import { test, expect } from '../support/guard';

// R4-STUDENT-19: fluxos da lista de alunos (busca server-side, ordenação, cancelar e confirmar exclusão).
// Depende apenas de ids, classes e textos visíveis, funcionando igualmente com confirm() nativo ou <dialog class="t-dialog">.
test.describe.configure({ mode: 'serial' });

const RUN = Date.now().toString(36).toUpperCase();
const DISPOSABLE_NAME = `ALUNO E2E LISTA ${RUN}`;

async function openStudentList(page: Page): Promise<void> {
  const response = await page.goto('/?r=student/student/index');
  expect(response?.status(), 'status HTTP de student/student/index').toBeLessThan(400);
  await page.locator('#student-identification-table tbody tr').first().waitFor({ timeout: 15_000 });
}

async function dismissConfirm(page: Page, trigger: () => Promise<void>): Promise<void> {
  let native = false;
  page.once('dialog', (dialog) => {
    native = true;
    void dialog.dismiss();
  });
  await trigger();
  if (native) return;
  const cancel = page.locator('dialog.t-dialog[open] .t-dialog__cancel');
  await cancel.waitFor({ timeout: 5_000 });
  await cancel.click();
}

async function acceptConfirm(page: Page, trigger: () => Promise<void>): Promise<void> {
  let native = false;
  page.once('dialog', (dialog) => {
    native = true;
    void dialog.accept();
  });
  await trigger();
  if (native) return;
  const confirm = page.locator('dialog.t-dialog[open] .t-dialog__confirm');
  await confirm.waitFor({ timeout: 5_000 });
  await confirm.click();
}

test.describe('Student: lista de alunos', () => {
  test('busca server-side e ordenação por coluna @smoke', async ({ page }) => {
    await openStudentList(page);

    const ajaxRequests: string[] = [];
    page.on('request', (req) => {
      if (req.url().includes('getstudentajax') || req.url().includes('getStudentAjax')) {
        ajaxRequests.push(req.url());
      }
    });

    const isStudentAjax = (url: string) => /getstudentajax/i.test(url);

    const searchInput = page.locator('#student-identification-table_filter input[type="search"]');
    await Promise.all([
      page.waitForResponse((res) => isStudentAjax(res.url()) && res.ok()),
      searchInput.fill('a'),
    ]);
    expect(ajaxRequests.length, 'busca dispara chamada server-side a getStudentAjax').toBeGreaterThanOrEqual(1);

    const nameHeader = page.locator('#student-identification-table thead th').nth(1);
    await Promise.all([
      page.waitForResponse((res) => isStudentAjax(res.url()) && res.ok()),
      nameHeader.click(),
    ]);
    await expect(nameHeader).toHaveAttribute('aria-sort', /ascending|descending/);

    const firstSort = await nameHeader.getAttribute('aria-sort');
    const expectedSecondSort = firstSort === 'ascending' ? 'descending' : 'ascending';
    await Promise.all([
      page.waitForResponse((res) => isStudentAjax(res.url()) && res.ok()),
      nameHeader.click(),
    ]);
    await expect(nameHeader).toHaveAttribute('aria-sort', expectedSecondSort);
  });

  test('cancelar e confirmar exclusão de aluno descartável @smoke', async ({ page }) => {
    await page.goto('/?r=student/student/create&simple=1');
    await page.waitForLoadState('networkidle');

    const token = await page.locator('meta[name="csrf-token"]').getAttribute('content');
    const schoolInep = await page.locator('input[name="StudentIdentification[school_inep_id_fk]"]').first().inputValue();
    const sendYear = process.env.TAG_TEST_YEAR ?? '2026';

    const createResponse = await page.request.post('/?r=student/student/create', {
      form: {
        YII_CSRF_TOKEN: token ?? '',
        'StudentIdentification[school_inep_id_fk]': schoolInep,
        'StudentIdentification[send_year]': sendYear || '2026',
        'StudentIdentification[name]': DISPOSABLE_NAME,
        'StudentIdentification[birthday]': '10/03/2015',
        'StudentIdentification[sex]': '1',
        'StudentIdentification[color_race]': '1',
        'StudentIdentification[filiation]': '0',
        'StudentIdentification[nationality]': '1',
        'StudentIdentification[edcenso_nation_fk]': '76',
        'StudentIdentification[deficiency]': '0',
        'StudentIdentification[id_indigenous_people]': '',
        // `residence_zone` é obrigatório no model (coluna NOT NULL sem padrão): sem ele a criação é recusada, o servidor
        // reexibe o formulário com 200 e nenhum aluno é gravado (falha silenciosa para quem só confere o status)
        'StudentDocumentsAndAddress[school_inep_id_fk]': schoolInep,
        'StudentDocumentsAndAddress[residence_zone]': '1',
        'StudentDocumentsAndAddress[cpf]': '',
        'StudentRestrictions[celiac]': '0',
        'StudentDisorder[tdah]': '0',
      },
    });
    expect(createResponse.status()).toBeLessThan(400);
    // criado = redireciona para a lista com `sid`; recusado = reexibe o formulário de criação com 200
    expect(createResponse.url(), 'a criação deve terminar na lista de alunos').toMatch(/r=student(\/|%2F)student(\/|%2F)index/i);

    await openStudentList(page);
    const searchInput = page.locator('#student-identification-table_filter input[type="search"]');
    await searchInput.fill(DISPOSABLE_NAME);
    await page.waitForLoadState('networkidle');

    const row = page.locator('#student-identification-table tbody tr', { hasText: DISPOSABLE_NAME }).first();
    await expect(row).toBeVisible();

    // 1. Cancelar a exclusão mantém o aluno na tabela
    await dismissConfirm(page, () => row.locator('#student-delete').click());
    await expect(row).toBeVisible();

    // 2. Confirmar a exclusão envia POST com CSRF e remove o aluno
    await acceptConfirm(page, () => row.locator('#student-delete').click());
    await page.waitForLoadState('networkidle');

    await expect(page.locator('.alert-success')).toContainText('Aluno excluído com sucesso!');
  });
});
