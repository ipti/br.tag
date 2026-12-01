import { test, expect } from '../support/guard';

// R1-QA-01: id que não existe é 404 (nunca 500) nos relatórios que antes quebravam com erro fatal, e a rota
// morta administrator/index (view inexistente) também é 404. Logado como o usuário da suíte (storageState).
const MISSING_ID = 999999999;

const routes: Array<{ id: string; title: string; route: string }> = [
  {
    id: 'ata-missing-classroom',
    title: 'Ata de desempenho com turma inexistente',
    route: `schoolreport/forms/ataSchoolPerformance&id=${MISSING_ID}`,
  },
  {
    id: 'food-menu-missing',
    title: 'Relatório de cardápio inexistente',
    route: `foods/reports/foodMenuReport&id=${MISSING_ID}`,
  },
  {
    id: 'quotation-missing',
    title: 'Relatório de cotação inexistente',
    route: `inventory/quotation/report&id=${MISSING_ID}`,
  },
  { id: 'administrator-index-removed', title: 'Rota morta administrator/index', route: 'administrator/index' },
];

test.describe('not-found', () => {
  for (const { id, title, route } of routes) {
    test(`${id}: ${title} responde 404 @smoke`, async ({ request }) => {
      const response = await request.get(`/?r=${route}`, { maxRedirects: 0 });
      expect(response.status(), `status HTTP de ${route}`).toBe(404);
    });
  }
});
