import $ from 'jquery';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { post } from '../../../core/http.js';
import { url } from '../../../core/url.js';
import { setBody } from '../../../legacy-bridge/testing/dom.js';
import { CLASSES_GETMONTHSANDDISCIPLINES } from '../../../routes/classdiary.js';
import { initClassroomFilters } from './classroom-filters.js';

vi.mock('../../../core/http.js', () => ({ post: vi.fn(), get: vi.fn() }));

const PAGE = `
<div id="root">
    <select id="classroom">
        <option value="">Selecione a turma</option>
        <option value="9001">1º Ano A</option>
        <option value="9002">6º Ano A</option>
    </select>
    <div class="month-container" style="display:none">
        <select id="month"></select>
    </div>
    <div class="disciplines-container" style="display:none">
        <select id="disciplines"></select>
    </div>
    <span class="loading-frequency" style="display:none"></span>
    <div class="alert-incomplete-data" style="display:none"></div>
    <div id="frequency-container"></div>
</div>`;

const mockedPost = /** @type {import('vitest').Mock} */ (/** @type {unknown} */ (post));
const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

beforeEach(() => {
    mockedPost.mockReset();
    setBody(document, PAGE);
    initClassroomFilters($('#root'));
});

afterEach(() => {
    document.body.replaceChildren();
});

describe('classdiary/shared/classroom-filters.js', () => {
    it('carrega meses na etapa menor e oculta disciplinas', async () => {
        mockedPost.mockResolvedValueOnce({
            valid: true,
            isMinor: true,
            months: [{ id: '2026-3', name: 'Março/2026' }],
            disciplines: [],
        });

        $('#classroom').val('9001').trigger('change');
        await flush();

        expect(mockedPost).toHaveBeenCalledWith(url(CLASSES_GETMONTHSANDDISCIPLINES), { classroom: '9001' });
        expect(
            $('#month option')
                .map((_, el) => el.textContent)
                .get(),
        ).toEqual(['Selecione o Mês/Ano', 'Março/2026']);
        expect($('.month-container').css('display')).not.toBe('none');
        expect($('.disciplines-container').css('display')).toBe('none');
    });

    it('carrega meses e disciplinas na etapa maior', async () => {
        mockedPost.mockResolvedValueOnce({
            valid: true,
            isMinor: false,
            months: [{ id: '2026-3', name: 'Março/2026' }],
            disciplines: [{ id: 3, name: 'Matemática' }],
        });

        $('#classroom').val('9002').trigger('change');
        await flush();

        expect(
            $('#disciplines option')
                .map((_, el) => el.textContent)
                .get(),
        ).toEqual(['Selecione a Disciplina', 'Matemática']);
        expect($('.disciplines-container').css('display')).not.toBe('none');
    });

    it('mostra erro escapado quando valid:false e oculta filtros ao limpar turma', async () => {
        mockedPost.mockResolvedValueOnce({
            valid: false,
            error: 'Sem calendário <b>ativo</b>',
        });

        $('#classroom').val('9001').trigger('change');
        await flush();

        expect($('.alert-incomplete-data b')).toHaveLength(0);
        expect($('.alert-incomplete-data').text()).toBe('Sem calendário <b>ativo</b>');
        expect($('.month-container').css('display')).toBe('none');

        $('#classroom').val('').trigger('change');
        expect($('.disciplines-container').css('display')).toBe('none');
        expect($('.month-container').css('display')).toBe('none');
    });
});
