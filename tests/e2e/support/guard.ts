import { test as base, expect, type ConsoleMessage } from '@playwright/test';
import { blockExternal, isExternal } from './block-external';

export interface JsIssue {
  kind: 'pageerror' | 'console.error';
  message: string;
}

export const test = base.extend<{ issues: JsIssue[] }>({
  issues: [
    async ({ page, baseURL }, use) => {
      const baseHost = new URL(baseURL ?? 'http://localhost').host;
      const issues: JsIssue[] = [];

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

      await use(issues);
    },
    { auto: true },
  ],
});

export { expect };
