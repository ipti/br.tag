/**
 * Porte da função `rule(string, exp)` de `themes/default/js/util.js`: o texto casa com a expressão e não é vazio.
 *
 * O legado devolve o resultado cru do `&&` (`null`, `false` ou `true`, e a lista do `match` não chega a sair);
 * aqui o retorno é sempre booleano. Os testes de caracterização comparam por verdade, não por tipo.
 *
 * O contrato é texto: o `util.js` lança `TypeError` para qualquer outra coisa (`undefined.match`), e esse caso fica
 * fora do que os validators novos prometem.
 *
 * @param {string} text
 * @param {RegExp} pattern
 * @returns {boolean}
 */
export function matchesRule(text, pattern) {
    return text.match(pattern) !== null && text !== '';
}
