import $ from 'jquery';
import { afterEach, describe, expect, it } from 'vitest';
import { setBody } from '../../../legacy-bridge/testing/dom.js';
import { computeCovidVaccineState, initFormVaccines } from './form-vaccines.js';

describe('student/shared/form-vaccines.js', () => {
    afterEach(() => {
        document.body.replaceChildren();
    });

    it('computeCovidVaccineState aplica exclusões entre dose única, 1ª dose e 2ª dose', () => {
        expect(computeCovidVaccineState({ c19du: false, c19pd: false, c19sd: false })).toEqual({
            checked: { c19du: false, c19pd: false, c19sd: false },
            disabled: { c19du: false, c19pd: false, c19sd: true },
        });

        expect(computeCovidVaccineState({ c19du: true, c19pd: true, c19sd: true })).toEqual({
            checked: { c19du: true, c19pd: false, c19sd: false },
            disabled: { c19du: false, c19pd: true, c19sd: true },
        });

        expect(computeCovidVaccineState({ c19du: false, c19pd: true, c19sd: true })).toEqual({
            checked: { c19du: false, c19pd: true, c19sd: true },
            disabled: { c19du: true, c19pd: false, c19sd: false },
        });
    });

    it('sincroniza checkboxes de vacinas no DOM na carga e nos cliques', () => {
        setBody(
            document,
            `
            <form id="student">
                <div class="vaccines-container">
                    <input type="checkbox" class="vaccine-checkbox" code="c19du" />
                    <input type="checkbox" class="vaccine-checkbox" code="c19pd" />
                    <input type="checkbox" class="vaccine-checkbox" code="c19sd" />
                </div>
            </form>`,
        );

        const form = /** @type {HTMLElement} */ (document.getElementById('student'));
        initFormVaccines(form);

        const du = /** @type {HTMLInputElement} */ (form.querySelector('[code="c19du"]'));
        const pd = /** @type {HTMLInputElement} */ (form.querySelector('[code="c19pd"]'));
        const sd = /** @type {HTMLInputElement} */ (form.querySelector('[code="c19sd"]'));

        expect(sd.disabled).toBe(true);

        pd.checked = true;
        $(pd).trigger('change');
        expect(du.disabled).toBe(true);
        expect(sd.disabled).toBe(false);

        pd.checked = false;
        $(pd).trigger('change');
        expect(du.disabled).toBe(false);
        expect(sd.disabled).toBe(true);
    });
});
