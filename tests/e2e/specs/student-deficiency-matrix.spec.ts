import fs from 'node:fs';
import path from 'node:path';
import { test, expect } from '../support/guard';

const matrixPath = path.join(__dirname, 'student-deficiency-matrix.json');
const matrixOracle: Record<string, { disabled: string[] }> = JSON.parse(fs.readFileSync(matrixPath, 'utf-8'));

// R4-STUDENT-24: valida a matriz de exclusões mútuas de deficiências contra o oráculo congelado.
test.describe('Student: matriz de exclusões de deficiências', () => {
  test('cada tipo de deficiência desabilita exatamente os tipos incompatíveis do oráculo @smoke', async ({ page }) => {
    const resp = await page.goto('/?r=student/student/create');
    expect(resp?.status()).toBeLessThan(400);
    await page.waitForLoadState('networkidle');

    const mainDeficiency = page.locator('#StudentIdentification_deficiency');
    await mainDeficiency.check();

    const allKeys = Object.keys(matrixOracle);

    for (const [key, expected] of Object.entries(matrixOracle)) {
      const target = page.locator(`#StudentIdentification_${key}`);
      if ((await target.count()) === 0) {
        continue;
      }
      await target.check();

      for (const otherKey of allKeys) {
        if (otherKey === key) {
          continue;
        }
        const other = page.locator(`#StudentIdentification_${otherKey}`);
        if ((await other.count()) === 0) {
          continue;
        }
        if (expected.disabled.includes(otherKey)) {
          await expect(other, `${otherKey} deve ficar desabilitado quando ${key} está marcado`).toBeDisabled();
        } else {
          await expect(other, `${otherKey} deve permanecer habilitado quando ${key} está marcado`).toBeEnabled();
        }
      }

      await target.uncheck();
    }
  });
});
