/**
 * Teste de sanidade do relatório de CSS sem uso (R3-CSS-03). Rode a partir da raiz:
 *   npm run css:report:test
 *
 * Não faz parte do `npm test` (o Vitest só lê frontend/**): usa o extrator e a safelist reais sobre o código real do
 * repositório, então é lento (vários segundos) e serve para conferir o método antes de remover qualquer CSS.
 */
import assert from 'node:assert/strict';
import { test } from 'node:test';

import { buildReport, rejectedSelectors } from './run.mjs';

// Classes que o sistema usa de verdade: nenhuma pode aparecer entre as rejeitadas. Algumas (t-button-primary, t-badge-info,
// t-menu-group__link, active) passam pela safelist; as outras só passam porque o extrator as acha no código, então
// são elas que exercitam o extrator de verdade.
const KNOWN_USED = ['t-button-primary', 'tag-table-primary', 't-cards', 't-badge-info', 't-menu-group__link', 'active', 't-field-select', 'tag-table-secondary', 't-accordeon-quaternary'];
const INVENTED = 'zzz-classe-inventada-r3css03';

test('o extrator não rejeita as classes sabidamente usadas e rejeita a inventada', async () => {
  const css = [...KNOWN_USED, INVENTED].map((name) => `.${name} { color: red; }`).join('\n');

  const rejected = await rejectedSelectors(css);

  for (const name of KNOWN_USED) {
    assert.equal(rejected.has(`.${name}`), false, `.${name} é usada e não pode estar entre as rejeitadas`);
  }
  assert.equal(rejected.has(`.${INVENTED}`), true, 'uma classe que não existe em lugar nenhum tem de ser rejeitada');
});

test('o relatório do design system é igual em duas execuções e não rejeita as classes usadas', async () => {
  const first = await buildReport();
  const second = await buildReport();

  assert.deepEqual(second, first);
  assert.deepEqual(first.unmapped, [], 'todo seletor rejeitado tem de ter origem em um parcial');
  const classes = first.rejected.flatMap((row) => [...row.selector.matchAll(/\.([\w-]+)/g)].map((match) => match[1]));
  for (const name of KNOWN_USED) {
    assert.equal(classes.includes(name), false, `.${name} apareceu entre os seletores rejeitados do design system`);
  }
});
