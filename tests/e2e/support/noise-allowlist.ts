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
    id: 'classdiary-reduce-undefined',
    match: /Cannot read properties of undefined \(reading 'reduce'\)/,
    reason:
      'A tela do diário de classe chama .reduce numa lista que ainda não existe quando o professor não tem turma carregada (base semeada sem dados do diário).',
    removedBy: 'R4-CLASSDIARY',
    pages: ['classdiary-index'],
  },
];

export function isKnownNoise(message: string, pageId: string): NoiseEntry | undefined {
  return NOISE_ALLOWLIST.find(
    (entry) => entry.match.test(message) && (!entry.pages || entry.pages.includes(pageId)),
  );
}
