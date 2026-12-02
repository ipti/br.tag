import $ from 'jquery';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { HttpError, post } from '../../core/http.js';
import { setBody } from '../../legacy-bridge/testing/dom.js';
import { initGradesRelease } from './grades-release.js';
import { initReportCard } from './report-card.js';

vi.mock('../../core/http.js', async (importOriginal) => ({ ...(await importOriginal()), post: vi.fn() }));
vi.mock('../../core/url.js', () => ({
    url: (/** @type {string} */ route, /** @type {Record<string, unknown>} */ params = {}) =>
        `/route/${route}${Object.entries(params)
            .map(([key, value]) => `&${key}=${value}`)
            .join('')}`,
}));

const mockedPost = /** @type {import('vitest').Mock} */ (/** @type {unknown} */ (post));

/** Deixa as promessas pendentes terminarem. */
const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

const PAGE = `
<div class="main" id="root">
    <div id="grades-save-button" class="hide"><a id="save">Salvar</a></div>
    <div class="js-grades-alert alert"></div>
    <select id="classroom"><option value="">Selecione...</option><option value="9001">1º Ano A</option></select>
    <select id="discipline"><option value="">Selecione...</option></select>
    <img class="js-grades-loading" style="display:none">
    <div class="js-grades-container"></div>
</div>`;

const RELEASE_DATA = {
    valid: true,
    rule: 'N',
    hasRecovery: 1,
    concepts: { 1: 'A' },
    unities: [{ name: '1ª Unidade' }],
    students: [
        {
            enrollmentId: 9003,
            studentName: 'Hélio',
            grades: [{ value: '7.5', concept: null, faults: '2', givenClasses: '20' }],
            finalMedia: '7.5',
            recFinal: '9',
            finalConcept: null,
            situation: 'Aprovado',
        },
    ],
};

const REPORT_DATA = {
    valid: true,
    rule: 'N',
    unities: [],
    students: [
        {
            enrollmentId: 9003,
            studentName: 'Hélio',
            grades: [
                { value: '7.5', faults: '2', givenClasses: '20' },
                { value: '8', faults: '3', givenClasses: '20' },
                { value: '9', faults: '1', givenClasses: '20' },
            ],
            finalMedia: '8.1',
        },
    ],
};

/** @returns {HTMLElement} */
function root() {
    return /** @type {HTMLElement} */ (document.getElementById('root'));
}

/**
 * @param {string} selector
 * @param {string} value
 * @returns {void}
 */
function type(selector, value) {
    const field = /** @type {HTMLInputElement} */ (document.querySelector(selector));
    field.value = value;
    $(field).trigger('keyup');
}

/**
 * Prepara a tela já com a turma e a disciplina escolhidas e a tabela carregada.
 *
 * @param {(root: HTMLElement, config: Record<string, unknown>) => void} init
 * @param {unknown} data
 * @returns {Promise<void>}
 */
async function openTable(init, data) {
    init(root(), { disciplinesRoute: 'grades/entry/getDisciplines' });
    $('#discipline').html('<option value="">Selecione...</option><option value="3">Matemática</option>');
    $('#classroom').val('9001');
    $('#discipline').val('3');
    mockedPost.mockResolvedValueOnce(data);
    $('#discipline').trigger('change');
    await flush();
}

beforeEach(() => {
    mockedPost.mockReset();
    setBody(document, PAGE);
});

describe('configuração', () => {
    it('exige a rota das disciplinas', () => {
        expect(() => initGradesRelease(root(), {})).toThrow('disciplinesRoute');
    });
});

describe('turma e disciplinas', () => {
    it('pede as disciplinas pela rota da configuração e põe as opções (decodificadas e sanitizadas)', async () => {
        initGradesRelease(root(), { disciplinesRoute: 'grades/entry/getDisciplines' });
        const options =
            '<option value="">Selecione...</option>&lt;option value=&quot;7&quot; onclick=&quot;window.x=1&quot;&gt;Arte &amp;amp; Cultura&lt;/option&gt;';
        mockedPost.mockResolvedValueOnce(options);
        $('#classroom').val('9001').trigger('change');
        expect($('#discipline').prop('disabled')).toBe(true);
        expect($('.js-grades-loading').css('display')).toBe('inline-block');
        await flush();

        expect(mockedPost).toHaveBeenCalledWith('/route/grades/entry/getDisciplines', { classroom: '9001' });
        expect(Array.from(document.querySelectorAll('#discipline option'), (o) => o.textContent)).toEqual([
            'Selecione...',
            'Arte & Cultura',
        ]);
        expect(document.querySelector('#discipline option[onclick]')).toBeNull();
        expect($('#discipline').prop('disabled')).toBe(false);
        expect($('.js-grades-loading').css('display')).toBe('none');
    });

    it('resposta vazia vira uma opção sem texto com valor -1 (e a mudança dispara o carregamento da tabela)', async () => {
        initGradesRelease(root(), { disciplinesRoute: 'grades/default/getDisciplines' });
        mockedPost.mockResolvedValueOnce(null).mockResolvedValueOnce({ valid: false, message: 'Sem alunos.' });
        $('#classroom').val('9001').trigger('change');
        await flush();
        expect($('#discipline option')).toHaveLength(1);
        expect($('#discipline').val()).toBe('-1');
        expect(mockedPost.mock.calls[1]).toEqual([
            '/route/grades/default/getGradesRelease',
            { classroom: '9001', discipline: '-1' },
        ]);
        await flush();
        expect($('.js-grades-alert').text()).toBe('Sem alunos.');
    });

    it('limpar a turma esconde a tabela, o botão e o aviso', () => {
        initGradesRelease(root(), { disciplinesRoute: 'grades/default/getDisciplines' });
        $('.js-grades-container, .js-grades-alert').show();
        $('#classroom').val('').trigger('change');
        expect($('.js-grades-container').css('display')).toBe('none');
        expect($('.js-grades-alert').css('display')).toBe('none');
        expect(mockedPost).not.toHaveBeenCalled();
    });

    it('falha ao listar as disciplinas: a tela fica como estava (o toast é do core/http)', async () => {
        initGradesRelease(root(), { disciplinesRoute: 'grades/default/getDisciplines' });
        mockedPost.mockRejectedValueOnce(
            new HttpError('x', { status: 500, statusText: '', body: null, url: '', requestId: null }),
        );
        $('#classroom').val('9001').trigger('change');
        await flush();
        expect($('#discipline').prop('disabled')).toBe(true);
    });
});

describe('carregar a tabela', () => {
    it('gradesRelease: pede os alunos, monta a tabela e libera a tela', async () => {
        await openTable(initGradesRelease, RELEASE_DATA);
        expect(mockedPost).toHaveBeenCalledWith('/route/grades/default/getGradesRelease', {
            classroom: '9001',
            discipline: '3',
        });
        expect($('.grades-table')).toHaveLength(1);
        expect($('#grades-save-button').hasClass('hide')).toBe(false);
        expect($('.js-grades-container').css('opacity')).toBe('1');
        expect($('.js-grades-container').css('pointer-events')).toBe('auto');
        expect($('.js-grades-loading').css('display')).toBe('none');
        expect($('.js-grades-alert').css('display')).toBe('none');
        expect($('input.grade').val()).toBe('7.5');
    });

    it('reportCard: usa a rota do boletim e a ficha individual pelo url()', async () => {
        await openTable(initReportCard, REPORT_DATA);
        expect(mockedPost).toHaveBeenCalledWith('/route/grades/default/getReportCardGrades', {
            classroom: '9001',
            discipline: '3',
        });
        expect($('a.t-link-button--info').attr('href')).toBe(
            '/route/schoolreport/forms/individualRecord&enrollment_id=9003',
        );
    });

    it('valid=false mostra a mensagem do servidor', async () => {
        await openTable(initGradesRelease, { valid: false, message: 'Não há estudantes matriculados na turma.' });
        expect($('.js-grades-alert').text()).toBe('Não há estudantes matriculados na turma.');
        expect($('.js-grades-alert').hasClass('alert-error')).toBe(true);
        expect($('.js-grades-alert').css('display')).not.toBe('none');
        expect($('.js-grades-loading').css('display')).toBe('none');
    });

    it('a frequência sobrevive à recarga da tabela (defeito mantido)', async () => {
        await openTable(initGradesRelease, RELEASE_DATA);
        expect($('td.final-media').last().text()).toBe('90%');
        const noClasses = {
            ...RELEASE_DATA,
            students: [{ ...RELEASE_DATA.students[0], grades: [{ value: '5', faults: '1', givenClasses: null }] }],
        };
        mockedPost.mockResolvedValueOnce(noClasses);
        $('#discipline').trigger('change');
        await flush();
        expect($('td.final-media').last().text()).toBe('90%');
    });
});

describe('digitação', () => {
    it('gradesRelease: faltas, nota e recuperação final', async () => {
        await openTable(initGradesRelease, RELEASE_DATA);
        type('input.faults', '3x');
        expect(/** @type {HTMLInputElement} */ (document.querySelector('input.faults')).value).toBe('');
        type('input.grade', '8.55');
        expect(/** @type {HTMLInputElement} */ (document.querySelector('input.grade')).value).toBe('');
        type('input.grade', '12');
        expect(/** @type {HTMLInputElement} */ (document.querySelector('input.grade')).value).toBe('12');
        type('input.rec-final', '7.5');
        expect(/** @type {HTMLInputElement} */ (document.querySelector('input.rec-final')).value).toBe('7.5');
        type('input.rec-final', '7.55');
        expect(/** @type {HTMLInputElement} */ (document.querySelector('input.rec-final')).value).toBe('');
    });

    it('reportCard: a nota passa de 10 e vira 10; a recuperação final não existe', async () => {
        await openTable(initReportCard, REPORT_DATA);
        type('input.grade', '10.5');
        expect(/** @type {HTMLInputElement} */ (document.querySelector('input.grade')).value).toBe('10');
        type('input.grade', '11');
        expect(/** @type {HTMLInputElement} */ (document.querySelector('input.grade')).value).toBe('');
    });
});

describe('salvar', () => {
    it('gradesRelease: corpo sem as chaves undefined, e depois recarrega com a mensagem de sucesso', async () => {
        await openTable(initGradesRelease, RELEASE_DATA);
        mockedPost.mockClear();
        mockedPost.mockResolvedValueOnce({ valid: true }).mockResolvedValueOnce(RELEASE_DATA);
        $('#save').trigger('click');
        expect($('.js-grades-container').css('opacity')).toBe('0.4');
        await flush();
        await flush();

        const [saveUrl, body, options] = mockedPost.mock.calls[0];
        expect(saveUrl).toBe('/route/grades/default/saveGradesRelease');
        expect(options).toEqual({ silent: true });
        expect(body).toEqual({
            classroom: '9001',
            discipline: '3',
            students: [
                { enrollmentId: '9003', grades: [{ value: '7.5', faults: '2', givenClasses: '20' }], recFinal: '9' },
            ],
            rule: 'N',
        });
        expect(Object.keys(body.students[0])).toEqual(['enrollmentId', 'grades', 'recFinal']);
        // a recarga: mesma rota de carregar, depois do salvamento
        expect(mockedPost.mock.calls[1][0]).toBe('/route/grades/default/getGradesRelease');
        expect($('.js-grades-alert').text()).toBe('Notas registradas com sucesso!');
        expect($('.js-grades-alert').hasClass('alert-success')).toBe(true);
    });

    it('reportCard: leva só enrollmentId, grades e finalConcept (ausente na regra de notas)', async () => {
        await openTable(initReportCard, REPORT_DATA);
        mockedPost.mockClear();
        mockedPost.mockResolvedValueOnce({ valid: true }).mockResolvedValueOnce(REPORT_DATA);
        $('#save').trigger('click');
        await flush();
        const [saveUrl, body] = mockedPost.mock.calls[0];
        expect(saveUrl).toBe('/route/grades/default/saveGradesReportCard');
        expect(body.students[0]).toEqual({
            enrollmentId: '9003',
            grades: [
                { value: '7.5', faults: '2', givenClasses: '20' },
                { value: '8.0', faults: '3', givenClasses: '20' },
                { value: '9.0', faults: '1', givenClasses: '20' },
            ],
        });
    });

    it('conceitos: o select do conceito final entra como mais uma "nota" (defeito mantido)', async () => {
        const data = {
            ...RELEASE_DATA,
            rule: 'C',
            students: [
                {
                    ...RELEASE_DATA.students[0],
                    grades: [{ concept: '1', faults: '2', givenClasses: '20' }],
                    finalConcept: '1',
                },
            ],
        };
        await openTable(initGradesRelease, data);
        mockedPost.mockClear();
        mockedPost.mockResolvedValueOnce({ valid: true }).mockResolvedValueOnce(data);
        $('#save').trigger('click');
        await flush();
        const body = mockedPost.mock.calls[0][1];
        expect(body.rule).toBe('C');
        expect(body.students[0].grades).toEqual([{ value: '1', faults: '2', givenClasses: '20' }, { value: '1' }]);
        expect(body.students[0].finalConcept).toBe('1');
    });

    /**
     * @param {number} status
     * @param {unknown} body
     * @returns {HttpError}
     */
    const failure = (status, body) => new HttpError('x', { status, statusText: '', body, url: '', requestId: null });

    it('403: mostra a mensagem do servidor, esconde o carregando e libera a tabela', async () => {
        await openTable(initGradesRelease, RELEASE_DATA);
        mockedPost.mockRejectedValueOnce(failure(403, { message: 'Lançamento bloqueado.' }));
        $('#save').trigger('click');
        await flush();
        expect($('.js-grades-alert').text()).toBe('Lançamento bloqueado.');
        expect($('.js-grades-alert').hasClass('alert-error')).toBe(true);
        expect($('.js-grades-alert').css('display')).not.toBe('none');
        expect($('.js-grades-container').css('opacity')).toBe('1');
        expect($('.js-grades-container').css('pointer-events')).toBe('auto');
        expect($('.js-grades-loading').css('display')).toBe('none');
    });

    it('403 sem mensagem usa o texto padrão; outro erro usa o texto genérico', async () => {
        await openTable(initGradesRelease, RELEASE_DATA);
        mockedPost.mockRejectedValueOnce(failure(403, 'Forbidden'));
        $('#save').trigger('click');
        await flush();
        expect($('.js-grades-alert').text()).toBe('Você não tem permissão para salvar as notas.');
        mockedPost.mockRejectedValueOnce(failure(500, null));
        $('#save').trigger('click');
        await flush();
        expect($('.js-grades-alert').text()).toBe('Não foi possível salvar as notas. Verifique os dados informados.');
    });

    it('401 não mostra nada e deixa a tela como está (o core/http já redirecionou)', async () => {
        await openTable(initGradesRelease, RELEASE_DATA);
        mockedPost.mockRejectedValueOnce(failure(401, null));
        $('#save').trigger('click');
        await flush();
        expect($('.js-grades-alert').css('display')).toBe('none');
        expect($('.js-grades-container').css('opacity')).toBe('0.4');
        expect($('.js-grades-loading').css('display')).toBe('none');
    });

    it('o reportCard trata o erro como o gradesRelease', async () => {
        await openTable(initReportCard, REPORT_DATA);
        mockedPost.mockRejectedValueOnce(failure(403, { message: 'Lançamento bloqueado.' }));
        $('#save').trigger('click');
        await flush();
        expect($('.js-grades-alert').text()).toBe('Lançamento bloqueado.');
    });
});
