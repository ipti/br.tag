import $ from 'jquery';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { setBody } from '../../legacy-bridge/testing/dom.js';
import { calculateImc, initStudentImcForm } from './imc-form.js';

const FORM_DOM = `
<form id="student-imc-form" data-page="student/imc-form">
    <div class="t-tabs js-tab-control">
        <ul>
            <li id="tab-student-imc" class="active"><a href="#student-imc">Dados Antropométricos</a></li>
            <li id="tab-student-diseases"><a href="#student-diseases">Doenças e Distúrbios</a></li>
        </ul>
    </div>
    <div class="tab-content">
        <div class="tab-pane active" id="student-imc">
            <input type="text" class="js-height" value="" />
            <input type="text" class="js-weight" value="" />
            <input type="text" class="js-imc" readonly value="" />
        </div>
        <div class="tab-pane" id="student-diseases">
            <input type="checkbox" class="js-food-allergies-toggle" />
            <div class="js-food-allergies-detail hide">
                <input type="checkbox" id="food_allergy_type_OUTRAS" />
                <div class="js-food-allergy-other hide">
                    <input type="text" name="food_allergy_other" />
                </div>
            </div>
        </div>
    </div>
    <a class="prev" style="display:none;">Anterior</a>
    <a class="next">Próximo</a>
    <button class="last" type="submit" style="display:none;">Criar</button>
</form>`;

describe('student/imc-form.js', () => {
    beforeEach(() => {
        setBody(document, FORM_DOM);
        initStudentImcForm(/** @type {HTMLElement} */ (document.getElementById('student-imc-form')));
    });

    afterEach(() => {
        document.body.replaceChildren();
    });

    it('calculateImc calcula corretamente e devolve vazio para altura 0, vazia ou inválida', () => {
        expect(calculateImc('150', '45')).toBe('20.00');
        expect(calculateImc('175', '70.5')).toBe('23.02');
        expect(calculateImc('0', '50')).toBe('');
        expect(calculateImc('', '50')).toBe('');
        expect(calculateImc('150', '')).toBe('');
    });

    it('filtra caracteres inválidos em altura e peso e atualiza o IMC automaticamente', () => {
        const height = /** @type {HTMLInputElement} */ (document.querySelector('.js-height'));
        const weight = /** @type {HTMLInputElement} */ (document.querySelector('.js-weight'));
        const imc = /** @type {HTMLInputElement} */ (document.querySelector('.js-imc'));

        height.value = '16a0.5';
        $(height).trigger('input');
        expect(height.value).toBe('1605');

        height.value = '160';
        $(height).trigger('input');
        weight.value = '64.0kg';
        $(weight).trigger('input');

        expect(weight.value).toBe('64.0');
        expect(imc.value).toBe('25.00');
    });

    it('exibe/oculta detalhes de alergias alimentares e campo Outras', () => {
        const toggle = /** @type {HTMLInputElement} */ (document.querySelector('.js-food-allergies-toggle'));
        const detail = /** @type {HTMLElement} */ (document.querySelector('.js-food-allergies-detail'));
        const otherCheckbox = /** @type {HTMLInputElement} */ (document.getElementById('food_allergy_type_OUTRAS'));
        const otherWrap = /** @type {HTMLElement} */ (document.querySelector('.js-food-allergy-other'));

        expect(detail.classList.contains('hide')).toBe(true);
        expect(otherWrap.classList.contains('hide')).toBe(true);

        toggle.checked = true;
        $(toggle).trigger('change');
        expect(detail.classList.contains('hide')).toBe(false);

        otherCheckbox.checked = true;
        $(otherCheckbox).trigger('change');
        expect(otherWrap.classList.contains('hide')).toBe(false);

        toggle.checked = false;
        $(toggle).trigger('change');
        expect(detail.classList.contains('hide')).toBe(true);
    });

    it('alterna entre as abas Dados Antropométricos e Doenças e Distúrbios', () => {
        const form = /** @type {HTMLElement} */ (document.getElementById('student-imc-form'));

        $(form).find('.next').trigger('click');
        expect(document.getElementById('tab-student-diseases')?.classList.contains('active')).toBe(true);
        expect(document.getElementById('student-diseases')?.classList.contains('active')).toBe(true);
        expect($(form).find('.last').css('display')).not.toBe('none');

        $(form).find('.prev').trigger('click');
        expect(document.getElementById('tab-student-imc')?.classList.contains('active')).toBe(true);
        expect(document.getElementById('student-imc')?.classList.contains('active')).toBe(true);
    });
});
