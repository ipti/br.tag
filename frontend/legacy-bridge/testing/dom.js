// Montagem de HTML de teste sem `innerHTML` (a regra `no-unsanitized` vale também para os testes): o HTML passa pelo
// `DOMParser` e os nós são importados para o documento.

/**
 * Lê um trecho de HTML e devolve o `<body>` dele (os nós ainda não pertencem a nenhum documento da página).
 *
 * @param {Document} doc
 * @param {string} markup
 * @returns {HTMLElement}
 */
export function parseBody(doc, markup) {
    const View = /** @type {typeof globalThis} */ (/** @type {unknown} */ (doc.defaultView));

    // Com `<body>` explícito, o espaço do começo do trecho é mantido (sem ele o parser o descarta, e o DOM fica diferente
    // do `<body>${html}</body>` que a janela do legado monta).
    return new View.DOMParser().parseFromString(`<!doctype html><body>${markup}`, 'text/html').body;
}

/**
 * Troca o conteúdo do `<body>` do documento pelo HTML dado.
 *
 * @param {Document} doc
 * @param {string} markup
 * @returns {void}
 */
export function setBody(doc, markup) {
    doc.body.replaceChildren(...Array.from(parseBody(doc, markup).childNodes, (node) => doc.importNode(node, true)));
}

/**
 * Troca o conteúdo do `<head>` do documento pelo HTML dado (por exemplo uma `<meta>`).
 *
 * @param {Document} doc
 * @param {string} markup
 * @returns {void}
 */
export function setHead(doc, markup) {
    const parsed = new /** @type {typeof globalThis} */ (
        /** @type {unknown} */ (doc.defaultView)
    ).DOMParser().parseFromString(`<!doctype html><head>${markup}</head>`, 'text/html');
    doc.head.replaceChildren(...Array.from(parsed.head.childNodes, (node) => doc.importNode(node, true)));
}
