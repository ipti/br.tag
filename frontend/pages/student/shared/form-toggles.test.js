import $ from 'jquery';
import { afterEach, describe, expect, it } from 'vitest';
import { setBody } from '../../../legacy-bridge/testing/dom.js';
import { initFormToggles } from './form-toggles.js';

const TOGGLES_DOM = `
<form id="student">
    <div id="show-student-civil-name-box"><input id="show-student-civil-name" type="checkbox" /></div>
    <div class="student-civil-name" style="display:none;"></div>

    <select id="StudentIdentification_color_race">
        <option value="1" selected>Branca</option>
        <option value="5">Indígena</option>
    </select>
    <div class="js-is-indigenous" style="display:none;">
        <select id="StudentIdentification_id_indigenous_people">
            <option value="">Selecione</option>
            <option value="10">Xokó</option>
        </select>
    </div>

    <input id="StudentEnrollment_public_transport" type="checkbox" />
    <div id="transport_responsable"><label class="control-label">Poder público</label></div>
    <div id="transport_type"><label class="control-label">Tipo</label></div>

    <input id="others-check" class="js-others-check" type="checkbox" />
    <div class="others-text-box" style="display:none;"></div>
    <input id="others-restrictions-check" class="js-others-check" type="checkbox" />
    <div class="others-text-box" style="display:none;"></div>
</form>`;

describe('student/shared/form-toggles.js', () => {
    afterEach(() => {
        document.body.replaceChildren();
    });

    it('controla #others-check (duplicado), nome social/civil, cor/raça 5 sem disparo inicial e required do transporte', () => {
        setBody(document, TOGGLES_DOM);
        const form = /** @type {HTMLElement} */ (document.getElementById('student'));
        initFormToggles(form);

        // Nome social -> exibe civil e esconde checkbox.
        const social = /** @type {HTMLInputElement} */ (document.getElementById('show-student-civil-name'));
        social.checked = true;
        $(social).trigger('change');
        expect($('.student-civil-name').css('display')).not.toBe('none');
        expect($('#show-student-civil-name-box').css('display')).toBe('none');

        // Cor/raça 5 mostra .js-is-indigenous; outra cor limpa e esconde.
        const colorRace = /** @type {HTMLSelectElement} */ (
            document.getElementById('StudentIdentification_color_race')
        );
        const indigenous = /** @type {HTMLSelectElement} */ (
            document.getElementById('StudentIdentification_id_indigenous_people')
        );
        colorRace.value = '5';
        $(colorRace).trigger('change');
        expect($('.js-is-indigenous').css('display')).not.toBe('none');
        indigenous.value = '10';

        colorRace.value = '1';
        $(colorRace).trigger('change');
        expect($('.js-is-indigenous').css('display')).toBe('none');
        expect(indigenous.value).toBe('');

        // Transporte -> adiciona classe required aos .control-label.
        const transport = /** @type {HTMLInputElement} */ (
            document.getElementById('StudentEnrollment_public_transport')
        );
        transport.checked = true;
        $(transport).trigger('change');
        expect($('#transport_responsable .control-label').hasClass('required')).toBe(true);

        // Segundo .js-others-check (#others-restrictions-check) alterna ambos `.others-text-box`.
        const secondCheck = /** @type {HTMLInputElement} */ (document.getElementById('others-restrictions-check'));
        secondCheck.checked = true;
        $(secondCheck).trigger('change');
        expect($('.others-text-box').eq(0).css('display')).not.toBe('none');
        expect($('.others-text-box').eq(1).css('display')).not.toBe('none');
    });

    it('exibe .js-is-indigenous já na abertura quando color_race === 5 (edição)', () => {
        setBody(document, TOGGLES_DOM);
        const form = /** @type {HTMLElement} */ (document.getElementById('student'));
        const colorRace = /** @type {HTMLSelectElement} */ (
            document.getElementById('StudentIdentification_color_race')
        );
        colorRace.value = '5';
        initFormToggles(form);

        expect($('.js-is-indigenous').css('display')).not.toBe('none');
    });
});
