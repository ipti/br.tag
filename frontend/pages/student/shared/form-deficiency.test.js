import $ from 'jquery';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { setBody } from '../../../legacy-bridge/testing/dom.js';
import { DEFICIENCY_KEYS, RESOURCES_LABEL_OPTIONAL, RESOURCES_LABEL_REQUIRED } from './deficiency-rules.js';
import { initFormDeficiency } from './form-deficiency.js';

const DEFICIENCY_DOM = `
<form id="student" data-page="student/student-form">
    <input id="StudentIdentification_deficiency" type="checkbox" />
    <input class="js-disorders-impact-learning" type="checkbox" />
    <input class="js-disorder-impact-learning" type="checkbox" id="disorder_1" />
    <div class="js-change-required js-visibility-deficiencies">
        <label>Deficiências</label>
        <div id="StudentIdentification_deficiencies" class="deficiencies-container">
            ${DEFICIENCY_KEYS.map((k) => `<input id="StudentIdentification_${k}" type="checkbox" />`).join('\n')}
        </div>
    </div>
    <div class="js-visibility-dresource resources-container">
        <label class="control-label">${RESOURCES_LABEL_OPTIONAL}</label>
        <input id="StudentIdentification_resource_aid_lector" type="checkbox" />
        <input id="StudentIdentification_resource_braille_test" type="checkbox" />
        <input id="StudentIdentification_resource_none" type="checkbox" />
    </div>
</form>`;

describe('student/shared/form-deficiency.js', () => {
    beforeEach(() => {
        setBody(document, DEFICIENCY_DOM);
    });

    afterEach(() => {
        document.body.replaceChildren();
    });

    it('aplica exclusões iniciais em modo edição e atualiza obrigatoriedade de recursos ao marcar/desmarcar', () => {
        const defBox = /** @type {HTMLInputElement} */ (document.getElementById('StudentIdentification_deficiency'));
        const blind = /** @type {HTMLInputElement} */ (
            document.getElementById('StudentIdentification_deficiency_type_blindness')
        );
        const lowVision = /** @type {HTMLInputElement} */ (
            document.getElementById('StudentIdentification_deficiency_type_low_vision')
        );
        const gifted = /** @type {HTMLInputElement} */ (
            document.getElementById('StudentIdentification_deficiency_type_gifted')
        );
        const intellectual = /** @type {HTMLInputElement} */ (
            document.getElementById('StudentIdentification_deficiency_type_intelectual_disability')
        );

        // Simula aluno em edição já com deficiência + cegueira marcada.
        defBox.checked = true;
        blind.checked = true;

        initFormDeficiency(/** @type {HTMLElement} */ (document.getElementById('student')));

        expect(lowVision.disabled).toBe(true);
        expect(document.querySelector('.resources-container .control-label')?.textContent).toBe(
            RESOURCES_LABEL_REQUIRED,
        );

        // Desmarca cegueira e marca apenas superdotação -> recursos deixa de ser obrigatório, intelectual desabilita.
        blind.checked = false;
        $(blind).trigger('change');
        expect(lowVision.disabled).toBe(false);

        gifted.checked = true;
        $(gifted).trigger('change');
        expect(intellectual.disabled).toBe(true);
        expect(document.querySelector('.resources-container .control-label')?.textContent).toBe(
            RESOURCES_LABEL_OPTIONAL,
        );
    });

    it('regras de resource_none e transtornos que impactam aprendizagem', () => {
        initFormDeficiency(/** @type {HTMLElement} */ (document.getElementById('student')));

        // Inicial sem deficiência nem transtorno -> recursos ocultos.
        expect($('.resources-container').css('display')).toBe('none');

        const disorder = /** @type {HTMLInputElement} */ (document.getElementById('disorder_1'));
        disorder.checked = true;
        $(disorder).trigger('change');
        expect($('.js-disorders-impact-learning').is(':checked')).toBe(true);
        expect($('.resources-container').css('display')).not.toBe('none');

        const lector = /** @type {HTMLInputElement} */ (
            document.getElementById('StudentIdentification_resource_aid_lector')
        );
        const none = /** @type {HTMLInputElement} */ (document.getElementById('StudentIdentification_resource_none'));

        lector.checked = true;
        $(lector).trigger('change');
        expect(none.checked).toBe(false);

        none.checked = true;
        $(none).trigger('change');
        expect(lector.checked).toBe(false);
        expect(none.checked).toBe(true);

        // Desmarcar transtorno sem deficiência oculta e limpa recursos.
        disorder.checked = false;
        $(disorder).trigger('change');
        expect($('.resources-container').css('display')).toBe('none');
        expect(none.checked).toBe(false);
    });
});
