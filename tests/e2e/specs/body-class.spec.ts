import { test, expect } from '../support/guard';

// R3-CSS-01: todo <body> carrega `tag-m-<módulo> tag-p-<módulo>-<controller>-<ação>`, e o CSS de cada módulo se escopa por
// essas classes. Uma página de cada layout (login, fullmenu, reports, reportsclean, enrollmentonline).
// O layout resultsmanagement recebe o mesmo trecho, mas a única tela dele é a `resultsmanagement-index`, que hoje responde
// 500 (knownIssue em islands.spec.ts): fica sem teste até o R1-QA-01 do módulo.
const pages: Array<{ layout: string; route: string; classes: string; unauthenticated?: boolean }> = [
  { layout: 'login', route: 'site/login', classes: 'tag-m-app tag-p-app-site-login', unauthenticated: true },
  { layout: 'fullmenu (raiz)', route: 'site/index', classes: 'tag-m-app tag-p-app-site-index' },
  { layout: 'fullmenu (módulo)', route: 'macete/lessonsplan/index', classes: 'tag-m-macete tag-p-macete-lessonsplan-index' },
  {
    layout: 'reports',
    route: 'schoolreport/reports/TotalNumberOfStudentsEnrolled',
    classes: 'tag-m-schoolreport tag-p-schoolreport-reports-totalnumberofstudentsenrolled',
  },
  { layout: 'reportsclean', route: 'foods/reports/ShoppingListReport', classes: 'tag-m-foods tag-p-foods-reports-shoppinglistreport' },
  {
    // layout do módulo schoolreport (portal dos pais): mantém as classes que ele já tinha (portal portal-login)
    layout: 'schoolreport (portal-login)',
    route: 'schoolreport/default/login',
    classes: 'portal portal-login tag-m-schoolreport tag-p-schoolreport-default-login',
    unauthenticated: true,
  },
  {
    layout: 'enrollmentonline',
    route: 'enrollmentonline/default/index',
    classes: 'tag-m-enrollmentonline tag-p-enrollmentonline-default-index',
  },
];

test.describe('body-class', () => {
  for (const { layout, route, classes, unauthenticated } of pages) {
    test.describe(`layout ${layout}`, () => {
      if (unauthenticated) {
        test.use({ storageState: { cookies: [], origins: [] } });
      }

      test(`${route}: <body class="${classes}"> @smoke`, async ({ page }) => {
        const response = await page.goto(`/?r=${route}`);
        expect(response?.status(), `status HTTP de ${route}`).toBeLessThan(400);
        // Cada classe esperada precisa estar no <body> (um script da página pode acrescentar outras)
        for (const cls of classes.split(' ')) {
          await expect(page.locator('body'), `classe ${cls}`).toHaveClass(new RegExp(`(^|\\s)${cls}(\\s|$)`));
        }
      });
    });
  }
});
