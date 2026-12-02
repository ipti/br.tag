import $ from 'jquery';

/**
 * Botão de imprimir: `#print` chama `window.print()`. Porte de `js/layout/functions.js`.
 *
 * Ligação direta (e não delegada), de propósito, para **preservar o comportamento**: o legado ligava o clique só ao
 * `#print` que já existia quando o script carregava, e o seletor de id pega apenas o primeiro. Dezenas de views têm
 * `id="print"` **e** `onclick="imprimirPagina()"`, então essas páginas já podem disparar duas impressões; consertar isso
 * está fora do escopo do R3-FRONT-05. Chame depois de o DOM estar pronto.
 *
 * @returns {() => void} função que remove o evento (usada pelos testes)
 */
export function initPrint() {
    const onClick = () => {
        window.print();
    };
    $('#print').on('click', onClick);

    return () => {
        $('#print').off('click', onClick);
    };
}
