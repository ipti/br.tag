// Comparação de nomes parecidos, portada de `compareSimilarName` de `themes/default/js/util.js`.

/**
 * Os dois nomes se parecem? Compara as palavras do `name1` posição a posição com as do `name2`: cada palavra do
 * `name1` (pela posição) que aparece em qualquer lugar do `name2` soma 2 pontos nas duas primeiras posições e 1 nas
 * demais; com 3 pontos ou mais, são parecidos.
 *
 * O legado deixava `name_test_1` e `name_test_2` como globais implícitas; aqui são locais. O resultado é o mesmo.
 *
 * @param {string} name1
 * @param {string} name2
 * @returns {boolean}
 */
export function compareSimilarName(name1, name2) {
    const words1 = name1.split(' ');
    const words2 = name2.split(' ');
    let score = 0;
    for (let i = 0; i < words2.length; i++) {
        if (words2.includes(words1[i])) {
            score += i <= 1 ? 2 : 1;
        }
    }

    return score >= 3;
}
