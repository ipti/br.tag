import $ from 'jquery';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { post } from '../../../core/http.js';
import { setBody } from '../../../legacy-bridge/testing/dom.js';
import { STUDENT_GETCITIES, STUDENT_GETNATIONS, url } from '../../../routes/student.js';
import { initFormNationality } from './form-nationality.js';

vi.mock('../../../core/http.js', () => ({ post: vi.fn() }));

const mockedPost = /** @type {import('vitest').Mock} */ (/** @type {unknown} */ (post));
const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

const NATIONALITY_DOM = `
<form id="student" data-page="student/student-form">
    <select id="StudentIdentification_nationality">
        <option value="" selected>Selecione</option>
        <option value="1">Brasileira</option>
        <option value="2">Naturalizado</option>
        <option value="3">Estrangeira</option>
    </select>
    <select id="StudentIdentification_edcenso_nation_fk" class="nationality-sensitive no-br" disabled>
        <option value="">Selecione uma nação</option>
        <option value="76">BRASIL</option>
        <option value="32">ARGENTINA</option>
    </select>
    <div class="js-change-required">
        <label>Estado</label>
        <select id="StudentIdentification_edcenso_uf_fk" class="nationality-sensitive br" disabled>
            <option value="">Selecione um estado</option>
            <option value="28">SERGIPE</option>
        </select>
    </div>
    <div class="js-change-required">
        <label>Cidade</label>
        <select id="StudentIdentification_edcenso_city_fk" class="nationality-sensitive br" disabled>
            <option value="">Selecione uma cidade</option>
        </select>
    </div>
</form>`;

describe('student/shared/form-nationality.js', () => {
    beforeEach(() => {
        mockedPost.mockReset();
        setBody(document, NATIONALITY_DOM);
        initFormNationality(/** @type {HTMLElement} */ (document.getElementById('student')));
    });

    afterEach(() => {
        document.body.replaceChildren();
    });

    it('aplica regras de brasileira (1), naturalizada (2) e estrangeira (3) e chama getnations/getcities', async () => {
        const nationality = /** @type {HTMLSelectElement} */ (
            document.getElementById('StudentIdentification_nationality')
        );
        const nation = /** @type {HTMLSelectElement} */ (
            document.getElementById('StudentIdentification_edcenso_nation_fk')
        );
        const uf = /** @type {HTMLSelectElement} */ (document.getElementById('StudentIdentification_edcenso_uf_fk'));
        const city = /** @type {HTMLSelectElement} */ (
            document.getElementById('StudentIdentification_edcenso_city_fk')
        );

        // Inicial vazio: tudo desabilitado e sem AJAX na carga.
        expect(nation.disabled).toBe(true);
        expect(uf.disabled).toBe(true);
        expect(mockedPost).not.toHaveBeenCalled();

        // Brasileira (1): habilita UF/cidade, chama getnations e fixa Brasil (76).
        mockedPost.mockResolvedValueOnce('<option value="76">BRASIL</option>');
        nationality.value = '1';
        $(nationality).trigger('change');
        await flush();

        expect(mockedPost).toHaveBeenCalledWith(url(STUDENT_GETNATIONS), {
            StudentIdentification: { nationality: '1' },
        });
        expect(nation.value).toBe('76');
        expect(uf.disabled).toBe(false);
        expect(city.disabled).toBe(false);
        expect(uf.closest('.js-change-required')?.querySelector('label')?.classList.contains('required')).toBe(true);

        // Trocar UF chama getcities?rt=0 enviando apenas StudentIdentification[edcenso_uf_fk].
        mockedPost.mockResolvedValueOnce('<option value="2800308">Aracaju</option>');
        uf.value = '28';
        $(uf).trigger('change');
        await flush();

        expect(mockedPost).toHaveBeenCalledWith(url(STUDENT_GETCITIES, { rt: 0 }), {
            StudentIdentification: { edcenso_uf_fk: '28' },
        });
        expect(Array.from(city.options).map((o) => [o.value, o.textContent])).toEqual([['2800308', 'Aracaju']]);

        // Naturalizada (2): desabilita UF/cidade e remove classe required.
        mockedPost.mockResolvedValueOnce('<option value="76">BRASIL</option>');
        nationality.value = '2';
        $(nationality).trigger('change');
        await flush();

        expect(uf.disabled).toBe(true);
        expect(city.disabled).toBe(true);
        expect(uf.closest('.js-change-required')?.querySelector('label')?.classList.contains('required')).toBe(false);

        // Estrangeira (3): habilita nação, mantém UF/cidade desabilitados.
        mockedPost.mockResolvedValueOnce('<option value="">Selecione</option><option value="32">ARGENTINA</option>');
        nationality.value = '3';
        $(nationality).trigger('change');
        await flush();

        expect(nation.disabled).toBe(false);
        expect(uf.disabled).toBe(true);
        expect(Array.from(nation.options).map((o) => o.value)).toEqual(['', '32']);
    });
});
