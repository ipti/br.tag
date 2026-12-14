import { definePages, DEFAULT_MASK, urlOf, type PageDef } from '../support/define-pages';
import { test, expect } from '../support/guard';
import { isKnownNoise } from '../support/noise-allowlist';

// Login sem sessão: o storageState é limpo só neste grupo.
definePages('login', [{ id: 'login', title: 'Tela de login', route: 'site/login', ready: '#LoginForm_username' }], {
  unauthenticated: true,
});

// Home. Os dois testes (`home: Página inicial @smoke` e `@visual`) têm o mesmo nome e o mesmo snapshot (`home.png`) que o
// `definePages` gerava, mas o visual esconde o bloco "Atividades Recentes": ele lista o log da aplicação (nome aleatório e
// hora) e o "Carregar mais", que os fluxos de escrita de outros specs (por exemplo criar, editar e excluir turma) alimentam.
// Máscara não resolve, porque o bloco muda de altura e empurra "Cadastros Pendentes". O resto da página segue igual.
const HOME: PageDef = { id: 'home', title: 'Página inicial', route: 'site/index' };

test.describe('home', () => {
  test(`${HOME.id}: ${HOME.title} @smoke`, async ({ page, issues }, testInfo) => {
    const response = await page.goto(urlOf(HOME));
    expect(response?.status(), `status HTTP de ${urlOf(HOME)}`).toBeLessThan(400);
    await page.waitForLoadState('networkidle');

    const real = issues.filter((issue) => !isKnownNoise(issue.message, HOME.id));
    for (const issue of issues) {
      const known = isKnownNoise(issue.message, HOME.id);
      if (known) testInfo.annotations.push({ type: `ruído conhecido (${known.removedBy})`, description: issue.message });
    }
    expect(real, 'erros de JS registrados na página').toEqual([]);
  });

  test(`${HOME.id}: ${HOME.title} @visual`, async ({ page }) => {
    await page.goto(urlOf(HOME));
    await page.waitForLoadState('networkidle');
    await page.addStyleTag({ content: '.log-widget { display: none !important; }' });
    const masks = DEFAULT_MASK.map((selector) => page.locator(selector));
    await expect(page).toHaveScreenshot(`${HOME.id}.png`, { fullPage: true, mask: masks });
  });
});
