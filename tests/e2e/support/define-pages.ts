import { test, expect } from './guard';
import { isKnownNoise } from './noise-allowlist';

export interface PageDef {
  /** Identificador estável: vira o nome do snapshot. */
  id: string;
  /** Título legível, só para o relatório. */
  title: string;
  /** Rota no formato do Yii, sem o "?r=". Parâmetros extras vão em `query`. */
  route: string;
  query?: Record<string, string | number>;
  /** Seletores de data, hora e contadores que variam entre execuções (viram `mask` no screenshot). */
  mask?: string[];
  /** Seletor que indica que a página terminou de montar (opcional). */
  ready?: string;
  /**
   * Trecho da URL de uma requisição AJAX que a página dispara ao abrir. O smoke espera essa resposta antes de conferir os
   * erros de JS: quando o erro nasce no callback dela (como no `knownIssue` do diário de classe), conferir antes faz o
   * resultado depender da velocidade da máquina (#1334).
   */
  awaitsResponse?: string;
  /** Passo antes de abrir a página (por exemplo, entrar num portal com login próprio). */
  prepare?: (page: import('@playwright/test').Page) => Promise<void>;
  /**
   * Defeito conhecido da aplicação (não do teste). O smoke vira "falha esperada" (`test.fail`): continua
   * rodando, e quando a página for corrigida o teste passa a falhar para você remover esta marca.
   * O visual é pulado, para não gravar uma página quebrada como snapshot-base.
   */
  knownIssue?: { reason: string; removedBy: string };
  /**
   * `false` pula o teste visual de uma página cujo conteúdo não é determinístico (por exemplo, o log da aplicação do
   * dia). O smoke continua rodando. Diga o motivo em `visualSkipReason`.
   */
  visual?: false;
  visualSkipReason?: string;
}

/** Máscara padrão: gráficos e elementos que mudam com a data ou com contadores. */
export const DEFAULT_MASK = ['canvas', 'svg.highcharts-root', '.dataTables_info', 'time', '[data-e2e-mask]'];

export function urlOf(def: PageDef): string {
  const params = new URLSearchParams({ r: def.route });
  for (const [k, v] of Object.entries(def.query ?? {})) params.set(k, String(v));
  return `/?${params.toString().replace(/%2F/g, '/')}`;
}

/**
 * Para cada página registra dois testes: um do projeto `smoke` (sem pageerror nem console.error)
 * e um do projeto `visual` (screenshot comparado com o snapshot-base).
 */
export function definePages(group: string, pages: PageDef[], options: { unauthenticated?: boolean } = {}): void {
  test.describe(group, () => {
    if (options.unauthenticated) {
      test.use({ storageState: { cookies: [], origins: [] } });
    }

    for (const def of pages) {
      test(`${def.id}: ${def.title} @smoke`, async ({ page, issues }, testInfo) => {
        if (def.knownIssue) {
          test.fail(true, `Defeito conhecido (${def.knownIssue.removedBy}): ${def.knownIssue.reason}`);
        }
        if (def.prepare) await def.prepare(page);
        // Espera NÃO falhante: se a requisição deixar de existir, o timeout não pode virar a "falha esperada" de um
        // `knownIssue` (test.fail) e manter o CI verde. Sem a resposta o teste segue, não vê o erro de JS e passa, e o
        // `test.fail` acusa que o defeito sumiu.
        const awaited = def.awaitsResponse
          ? page
              .waitForResponse((r) => r.url().includes(def.awaitsResponse as string), { timeout: 15_000 })
              .catch(() => undefined)
          : undefined;
        const response = await page.goto(urlOf(def));
        expect(response?.status(), `status HTTP de ${urlOf(def)}`).toBeLessThan(400);
        if (def.ready) await page.locator(def.ready).first().waitFor();
        await awaited;
        await page.waitForLoadState('networkidle');

        const real = issues.filter((issue) => !isKnownNoise(issue.message, def.id));
        for (const issue of issues) {
          const known = isKnownNoise(issue.message, def.id);
          if (known) testInfo.annotations.push({ type: `ruído conhecido (${known.removedBy})`, description: issue.message });
        }
        expect(real, 'erros de JS registrados na página').toEqual([]);
      });

      test(`${def.id}: ${def.title} @visual`, async ({ page }) => {
        test.skip(!!def.knownIssue, `Defeito conhecido (${def.knownIssue?.removedBy}): sem snapshot-base de página quebrada`);
        test.skip(def.visual === false, def.visualSkipReason ?? 'Conteúdo não determinístico: sem snapshot visual');
        if (def.prepare) await def.prepare(page);
        await page.goto(urlOf(def));
        if (def.ready) await page.locator(def.ready).first().waitFor();
        await page.waitForLoadState('networkidle');
        const masks = [...DEFAULT_MASK, ...(def.mask ?? [])].map((selector) => page.locator(selector));
        await expect(page).toHaveScreenshot(`${def.id}.png`, { fullPage: true, mask: masks });
      });
    }
  });
}
