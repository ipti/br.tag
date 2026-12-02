import { test as base, expect, type ConsoleMessage } from '@playwright/test';
import { blockExternal, isExternal } from './block-external';

export interface JsIssue {
  kind: 'pageerror' | 'console.error';
  message: string;
}

export const test = base.extend<{ issues: JsIssue[] }>({
  issues: [
    async ({ page, baseURL }, use, testInfo) => {
      const baseHost = new URL(baseURL ?? 'http://localhost').host;
      const issues: JsIssue[] = [];
      // Falhas de rede e respostas 5xx da própria aplicação. Não reprovam o teste (só os erros de JS reprovam), mas ficam
      // no log quando o teste falha: sem isso, uma falha intermitente (#1334) não deixa pista no log do CI.
      const network: string[] = [];

      await blockExternal(page, baseHost);

      page.on('pageerror', (error) => {
        issues.push({ kind: 'pageerror', message: error.message });
      });
      page.on('console', (msg: ConsoleMessage) => {
        if (msg.type() !== 'error') return;
        const url = msg.location().url;
        // "Failed to load resource" de um host externo bloqueado de propósito não é erro da aplicação
        if (url && isExternal(url, baseHost)) return;
        issues.push({ kind: 'console.error', message: `${msg.text()} (${url})` });
      });
      page.on('requestfailed', (request) => {
        if (isExternal(request.url(), baseHost)) return;
        network.push(`requestfailed ${request.method()} ${request.url()}: ${request.failure()?.errorText ?? '?'}`);
      });
      page.on('response', (response) => {
        if (response.status() < 500 || isExternal(response.url(), baseHost)) return;
        network.push(`HTTP ${response.status()} ${response.request().method()} ${response.url()}`);
      });

      await use(issues);

      // Só quando o resultado difere do esperado (inclui o `knownIssue` que deixou de falhar): é o caso que o log do CI
      // precisa explicar.
      if (testInfo.status !== testInfo.expectedStatus) {
        const lines = [...issues.map((issue) => `${issue.kind}: ${issue.message}`), ...network];
        const detail = lines.length > 0 ? lines.join('\n  ') : '(nenhum erro de JS nem falha de rede registrado)';
        console.log(`[guard] ${testInfo.title}\n  ${detail}`);
      }
    },
    { auto: true },
  ],
});

export { expect };
