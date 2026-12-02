// ENTER em formulário. O `common.js` fazia `$("*").keypress(...)` e cancelava o ENTER em todo elemento que existia no
// carregamento da página (inclusive `<textarea>`, que ficava sem quebra de linha, e botões) e em nenhum criado depois.
//
// Regra decidida pelo produto (pergunta 6 do plano; confirmada em 2026-12-01, R3-FRONT-04), num ÚNICO listener no
// `document`: o ENTER é cancelado só em `<input>` de texto dentro de um `<form>` (para não enviar o formulário sem
// querer). Ficam livres `<textarea>`, `[contenteditable]`, botões, links, `<select>` e inputs fora de formulário.

/** Tipos de `<input>` em que o ENTER faz algo próprio (clicar, abrir o seletor de arquivo): ficam livres. */
const ENTER_FREE_INPUT_TYPES = new Set(['button', 'submit', 'reset', 'image', 'file']);

/**
 * O ENTER digitado neste elemento deve ser cancelado?
 *
 * @param {EventTarget | null} target
 * @returns {boolean}
 */
export function shouldBlockEnter(target) {
    return target instanceof HTMLInputElement && target.form !== null && !ENTER_FREE_INPUT_TYPES.has(target.type);
}

/**
 * Listener do `keypress`: cancela o ENTER onde `shouldBlockEnter` manda.
 *
 * @param {KeyboardEvent} event
 * @returns {void}
 */
export function enterKeyGuard(event) {
    if (event.key === 'Enter' && shouldBlockEnter(event.target)) {
        event.preventDefault();
    }
}

/**
 * Liga o listener único no `document`.
 *
 * @returns {void}
 */
export function installEnterGuard() {
    document.addEventListener('keypress', enterKeyGuard);
}
