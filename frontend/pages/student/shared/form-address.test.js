import $ from 'jquery';
import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { loadPlugins } from '../../../components/testing/plugins.js';
import { post } from '../../../core/http.js';
import { setBody } from '../../../legacy-bridge/testing/dom.js';
import { STUDENT_GETCITIES, url } from '../../../routes/student.js';
import { ADDRESS_MESSAGES, initFormAddress } from './form-address.js';

vi.mock('../../../core/http.js', () => ({ post: vi.fn() }));

const mockedPost = /** @type {import('vitest').Mock} */ (/** @type {unknown} */ (post));
const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

const ADDRESS_DOM = `
<form id="student">
    <div class="t-field-text"><input id="StudentDocumentsAndAddress_address" type="text" value="" /></div>
    <div class="t-field-text"><input id="StudentDocumentsAndAddress_number" type="text" value="" /></div>
    <div class="t-field-text"><input id="StudentDocumentsAndAddress_complement" type="text" value="" /></div>
    <div class="t-field-text"><input id="StudentDocumentsAndAddress_neighborhood" type="text" value="" /></div>
    <div class="t-field-text"><input id="StudentDocumentsAndAddress_cep" type="text" value="" /></div>
    <select id="StudentDocumentsAndAddress_edcenso_uf_fk">
        <option value="">Selecione</option>
        <option value="28">SE</option>
    </select>
    <select id="StudentDocumentsAndAddress_edcenso_city_fk">
        <option value="">Selecione</option>
    </select>
</form>`;

describe('student/shared/form-address.js', () => {
    beforeAll(() => {
        loadPlugins();
    });

    beforeEach(() => {
        mockedPost.mockReset();
        setBody(document, ADDRESS_DOM);
        initFormAddress(/** @type {HTMLElement} */ (document.getElementById('student')));
    });

    afterEach(() => {
        document.body.replaceChildren();
    });

    it('converte endereço para maiúsculas, valida endereço/CEP e carrega cidades por getcities?rt=2', async () => {
        const address = /** @type {HTMLInputElement} */ (document.getElementById('StudentDocumentsAndAddress_address'));
        address.value = 'rua @@@';
        $(address).trigger('focusout');
        expect(address.value).toBe('RUA @@@');
        expect(document.getElementById('StudentDocumentsAndAddress_address_error')?.textContent).toBe(
            ADDRESS_MESSAGES.text,
        );

        address.value = 'rua das flores';
        $(address).trigger('focusout');
        expect(document.getElementById('StudentDocumentsAndAddress_address_error')).toBeNull();

        const cep = /** @type {HTMLInputElement} */ (document.getElementById('StudentDocumentsAndAddress_cep'));
        expect($.data(cep, 'mask')).toBeDefined();
        cep.value = '4900';
        $(cep).trigger('focusout');
        expect(document.getElementById('StudentDocumentsAndAddress_cep_error')?.textContent).toBe(ADDRESS_MESSAGES.cep);

        mockedPost.mockResolvedValueOnce('<option value="2800308">Aracaju</option>');
        const uf = /** @type {HTMLSelectElement} */ (
            document.getElementById('StudentDocumentsAndAddress_edcenso_uf_fk')
        );
        uf.value = '28';
        $(uf).trigger('change');
        await flush();

        expect(mockedPost).toHaveBeenCalledWith(url(STUDENT_GETCITIES, { rt: 2 }), {
            StudentDocumentsAndAddress: { edcenso_uf_fk: '28' },
        });
        const city = /** @type {HTMLSelectElement} */ (
            document.getElementById('StudentDocumentsAndAddress_edcenso_city_fk')
        );
        expect(Array.from(city.options).map((o) => [o.value, o.textContent])).toEqual([['2800308', 'Aracaju']]);
    });
});
