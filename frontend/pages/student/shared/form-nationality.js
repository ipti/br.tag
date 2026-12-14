import $ from 'jquery';
import { STUDENT_GETCITIES, STUDENT_GETNATIONS, url } from '../../../routes/student.js';
import { fieldSelector, FORM_DOCUMENTS, FORM_IDENTIFICATION } from './form-ids.js';
import { createSelectOptionsLoader } from './select-options.js';

/**
 * Aplica a visibilidade, habilitação e rótulos ("Estado"/"Cidade") dos campos `.nationality-sensitive`
 * conforme o valor de `#StudentIdentification_nationality`.
 * Nota: mantém o comportamento atual em que `simple` não é aplicado (pergunta 12 do épico).
 *
 * @param {HTMLElement} root
 * @param {string} nationalityValue
 * @returns {void}
 */
export function applyNationalityFieldState(root, nationalityValue) {
    const $root = $(root);
    const $nation = $root.find(fieldSelector(FORM_IDENTIFICATION, 'edcenso_nation_fk'));
    const $uf = $root.find(fieldSelector(FORM_IDENTIFICATION, 'edcenso_uf_fk'));
    const $city = $root.find(fieldSelector(FORM_IDENTIFICATION, 'edcenso_city_fk'));
    const $sensitive = $root.find('.nationality-sensitive');
    const $br = $root.find('.nationality-sensitive.br');
    const $noBr = $root.find('.nationality-sensitive.no-br');

    /**
     * @param {JQuery} $el
     * @param {boolean} readonly
     */
    const setSelect2Readonly = ($el, readonly) => {
        const jq = /** @type {any} */ ($el);
        if (typeof jq.select2 === 'function') {
            jq.select2('readonly', readonly);
        }
    };

    $sensitive.attr('disabled', 'disabled');

    if (nationalityValue === '3') {
        $noBr.removeAttr('disabled');
        $nation.trigger('change');
        setSelect2Readonly($nation, false);

        $uf.val('').trigger('change.select2');
        $city.val('').trigger('change.select2');
        $uf.closest('.js-change-required').css('display', 'block').find('label').removeClass('required').text('Estado');
        $city
            .closest('.js-change-required')
            .css('display', 'block')
            .find('label')
            .removeClass('required')
            .text('Cidade');
    } else if (nationalityValue === '') {
        $nation.val('').trigger('change').attr('disabled', 'disabled');
        $sensitive.attr('disabled', 'disabled');
        $uf.val('')
            .trigger('change.select2')
            .closest('.js-change-required')
            .css('display', 'block')
            .find('label')
            .removeClass('required')
            .text('Estado');
        $city
            .val('')
            .trigger('change.select2')
            .closest('.js-change-required')
            .css('display', 'block')
            .find('label')
            .removeClass('required')
            .text('Cidade');
    } else {
        $nation.val('76').trigger('change').removeAttr('disabled');
        setSelect2Readonly($nation, true);
        $br.removeAttr('disabled');
        $root.find(fieldSelector(FORM_DOCUMENTS, 'civil_certification')).trigger('change');

        if (nationalityValue === '1') {
            $uf.removeAttr('disabled')
                .closest('.js-change-required')
                .show()
                .find('label')
                .addClass('required')
                .text('Estado');
            $city
                .removeAttr('disabled')
                .closest('.js-change-required')
                .show()
                .find('label')
                .addClass('required')
                .text('Cidade');
        } else {
            $uf.val('')
                .trigger('change.select2')
                .attr('disabled', 'disabled')
                .closest('.js-change-required')
                .css('display', 'block')
                .find('label')
                .removeClass('required')
                .text('Estado');
            $city
                .val('')
                .trigger('change.select2')
                .attr('disabled', 'disabled')
                .closest('.js-change-required')
                .css('display', 'block')
                .find('label')
                .removeClass('required')
                .text('Cidade');
        }
    }
}

/**
 * Inicializa a nacionalidade, país de origem (`getnations`) e UF/cidade de nascimento (`getcities?rt=0`).
 *
 * @param {HTMLElement} root elemento `[data-page="student/student-form"]`
 * @returns {void}
 */
export function initFormNationality(root) {
    const $root = $(root);
    const nationalitySel = fieldSelector(FORM_IDENTIFICATION, 'nationality');
    const nationSel = fieldSelector(FORM_IDENTIFICATION, 'edcenso_nation_fk');
    const ufSel = fieldSelector(FORM_IDENTIFICATION, 'edcenso_uf_fk');
    const citySel = fieldSelector(FORM_IDENTIFICATION, 'edcenso_city_fk');

    const nationSelect = root.querySelector(nationSel);
    const citySelect = root.querySelector(citySel);
    const loadNations = nationSelect instanceof HTMLSelectElement ? createSelectOptionsLoader(nationSelect) : null;
    const loadCities = citySelect instanceof HTMLSelectElement ? createSelectOptionsLoader(citySelect) : null;

    $root.on('change', `select${nationalitySel}`, async (event) => {
        const value = String($(event.currentTarget).val() ?? '');
        applyNationalityFieldState(root, value);

        if (loadNations && nationSelect instanceof HTMLSelectElement && value !== '') {
            await loadNations(url(STUDENT_GETNATIONS), { StudentIdentification: { nationality: value } }, () => {
                if (value === '1' || value === '2') {
                    $(nationSelect).val('76').trigger('change.select2');
                }
            });
        }
    });

    $root.on('change', `select${ufSel}`, async (event) => {
        const ufValue = String($(event.currentTarget).val() ?? '');
        if (!loadCities) {
            return;
        }

        await loadCities(url(STUDENT_GETCITIES, { rt: 0 }), {
            StudentIdentification: { edcenso_uf_fk: ufValue },
        });
    });

    // Sincroniza o estado inicial sem disparar requisição AJAX desnecessária na carga da página.
    const initialNationality = String($root.find(nationalitySel).val() ?? '');
    applyNationalityFieldState(root, initialNationality);
}
