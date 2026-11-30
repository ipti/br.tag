import type { Page } from '@playwright/test';

/**
 * Tudo que não é do host da aplicação (Google Tag Manager, Sentry/Raven, Hotjar, fontes, analytics...)
 * é bloqueado nos testes: o smoke fica determinístico e offline, e a página não espera por um
 * evento `load` que nunca chega quando não há internet.
 */
export function isExternal(url: string, baseHost: string): boolean {
  try {
    const u = new URL(url);
    if (u.protocol === 'data:' || u.protocol === 'blob:') return false;
    return u.host !== baseHost;
  } catch {
    return false;
  }
}

export async function blockExternal(page: Page, baseHost: string): Promise<void> {
  await page.route(
    (url) => isExternal(url.toString(), baseHost),
    (route) => route.abort('blockedbyclient'),
  );
}
