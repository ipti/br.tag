/**
 * Allowlist de ruído conhecido do smoke. É o ÚNICO lugar onde um console.error ou pageerror pode ser
 * ignorado. Cada entrada precisa de motivo e de um card que a remove.
 *
 * Regras:
 *  - não ponha aqui um erro novo só para o teste passar: abra um card ou uma issue;
 *  - quando o card citado for concluído, apague a entrada (o smoke volta a falhar se o erro voltar).
 */
export interface NoiseEntry {
  id: string;
  /** Casa com a mensagem do erro (console.error ou pageerror). */
  match: RegExp;
  reason: string;
  /** Card ou issue que remove o ruído. */
  removedBy: string;
  /** Se informado, a entrada só vale para estas páginas (ids de `PageDef`). Sem isso vale para todas. */
  pages?: string[];
}

export const NOISE_ALLOWLIST: NoiseEntry[] = [
  {
    id: 'raven-undefined',
    match: /Raven is not defined/,
    reason:
      'themes/default/js/common.js (≈L222) chama Raven.captureMessage sem checar a existência; com o CDN do Sentry bloqueado, um erro AJAX vira ReferenceError.',
    removedBy: 'R1-FRONT-05',
  },
  {
    id: 'portal-jquery-cdn',
    match: /\$ is not defined/,
    reason:
      'O layout do portal dos pais (schoolreport.php) carrega jQuery e Semantic UI de cdnjs.cloudflare.com; o teste bloqueia todo host externo, então o jQuery não existe e o script da página falha.',
    removedBy: 'sem card: sai quando o portal servir jQuery e Semantic UI localmente (hoje vêm de um CDN)',
    pages: ['portal-select', 'portal-grades', 'portal-frequency'],
  },
];

export function isKnownNoise(message: string, pageId: string): NoiseEntry | undefined {
  return NOISE_ALLOWLIST.find(
    (entry) => entry.match.test(message) && (!entry.pages || entry.pages.includes(pageId)),
  );
}
