import $ from 'jquery';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { post } from '../../core/http.js';
import { url } from '../../core/url.js';
import { setBody } from '../../legacy-bridge/testing/dom.js';
import { LESSONSRECORD_DAY, LESSONSRECORD_GETDAYS, LESSONSRECORD_GETMONTHS } from '../../routes/macete.js';
import { REPORTS_MACETEDIARYREPORT } from '../../routes/schoolreport.js';
import { dayCard, initLessonRecordDays } from './lesson-record-days.js';

vi.mock('../../core/http.js', () => ({ post: vi.fn(), get: vi.fn() }));

const PAGE = `
<div id="root" data-page="macete/lesson-record-days">
    <a id="macete-record-print" class="hide" target="_blank">Imprimir</a>
    <select id="macete-record-classroom"><option value="">Selecione a turma</option><option value="9001">1º Ano A</option></select>
    <select id="macete-record-month" disabled><option value="">Selecione a turma primeiro</option></select>
    <div id="macete-record-error" class="alert hide"></div>
    <div class="js-macete-record-subtitle hide"></div>
    <div id="macete-record-days"></div>
</div>`;

const mockedPost = /** @type {import('vitest').Mock} */ (/** @type {unknown} */ (post));

/** Deixa as promessas pendentes (a resposta do `post`) terminarem. */
const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

/**
 * @param {string} id
 * @param {string} value
 * @returns {void}
 */
function change(id, value) {
    $(id).val(value).trigger('change');
}

beforeEach(() => {
    mockedPost.mockReset();
    setBody(document, PAGE);
    initLessonRecordDays(/** @type {HTMLElement} */ (document.getElementById('root')));
});

afterEach(() => {
    document.body.replaceChildren();
});

describe('macete/lesson-record-days.js: dayCard', () => {
    it('mostra a data, o dia da semana, a situação e o link da lista do dia', () => {
        const card = dayCard({ date: '2026-03-04', weekDay: 'Quarta-feira', registered: false, records: [] }, 9001);

        setBody(document, card);
        expect($('.t-cards-title').text()).toBe('04/03/2026');
        expect($('.t-tag-warning').text()).toBe('Pendente');
        expect($('.t-tag-primary').text()).toBe('Quarta-feira');
        expect($('a.t-cards').attr('href')).toBe(url(LESSONSRECORD_DAY, { classroomId: 9001, date: '2026-03-04' }));
    });

    it('registrada mostra a quantidade quando há mais de um registro', () => {
        setBody(
            document,
            dayCard({ date: '2026-03-03', weekDay: 'Terça-feira', registered: true, records: [{}] }, 9001),
        );
        expect($('.t-tag-brand').text()).toBe('Registrada');

        setBody(
            document,
            dayCard({ date: '2026-03-03', weekDay: 'Terça-feira', registered: true, records: [{}, {}] }, 9001),
        );
        expect($('.t-tag-brand').text()).toBe('Registrada (2)');
    });

    it('escapa o que vem do servidor', () => {
        setBody(
            document,
            dayCard(
                { date: '2026-03-03', weekDay: '<img src=x onerror=alert(1)>', registered: false, records: [] },
                '1"><b>',
            ),
        );

        expect($('img, b')).toHaveLength(0);
        expect($('.t-tag-primary').text()).toBe('<img src=x onerror=alert(1)>');
    });
});

describe('macete/lesson-record-days.js: meses', () => {
    it('escolher a turma pede os meses à rota e habilita o mês', async () => {
        mockedPost.mockResolvedValue({ valid: true, months: [{ month: 3, year: 2026, label: 'Março/2026' }] });

        change('#macete-record-classroom', '9001');
        await flush();

        expect(mockedPost).toHaveBeenCalledWith(url(LESSONSRECORD_GETMONTHS), { classroom: '9001' });
        const options = $('#macete-record-month option')
            .map((_, el) => ({ value: el.getAttribute('value'), text: el.textContent }))
            .get();
        expect(options).toEqual([
            { value: '', text: 'Selecione o mês' },
            { value: '3-2026', text: 'Março/2026' },
        ]);
        expect($('#macete-record-month').prop('disabled')).toBe(false);
    });

    it('mostra o motivo que o servidor dá quando não há meses, e deixa o mês desabilitado', async () => {
        mockedPost.mockResolvedValue({ valid: false, error: 'A turma está sem Calendário Escolar vinculado.' });

        change('#macete-record-classroom', '9001');
        await flush();

        expect($('#macete-record-error').hasClass('hide')).toBe(false);
        expect($('#macete-record-error').text()).toBe('A turma está sem Calendário Escolar vinculado.');
        expect($('#macete-record-month').prop('disabled')).toBe(true);
    });

    it('sem motivo do servidor, usa a mensagem padrão', async () => {
        mockedPost.mockResolvedValue({ valid: false });

        change('#macete-record-classroom', '9001');
        await flush();

        expect($('#macete-record-error').text()).toBe('Não foi possível carregar os meses.');
    });

    it('voltar para "sem turma" limpa tudo e não faz pedido', async () => {
        mockedPost.mockResolvedValue({ valid: true, months: [{ month: 3, year: 2026, label: 'Março/2026' }] });
        change('#macete-record-classroom', '9001');
        await flush();
        mockedPost.mockClear();

        change('#macete-record-classroom', '');
        await flush();

        expect(mockedPost).not.toHaveBeenCalled();
        expect($('#macete-record-month').prop('disabled')).toBe(true);
        expect($('#macete-record-month option').text()).toBe('Selecione a turma primeiro');
        expect($('#macete-record-error').hasClass('hide')).toBe(true);
    });

    it('se o pedido falha (o core/http já avisou), a tela fica como a limpeza a deixou', async () => {
        mockedPost.mockRejectedValue(new Error('falhou'));

        change('#macete-record-classroom', '9001');
        await flush();

        expect($('#macete-record-month').prop('disabled')).toBe(true);
        expect($('#macete-record-error').hasClass('hide')).toBe(true);
    });
});

describe('macete/lesson-record-days.js: dias', () => {
    /** Leva a tela até o mês escolhido, com `days` como resposta do servidor. */
    async function pickMonth(/** @type {unknown} */ days) {
        mockedPost.mockResolvedValueOnce({ valid: true, months: [{ month: 3, year: 2026, label: 'Março/2026' }] });
        change('#macete-record-classroom', '9001');
        await flush();
        mockedPost.mockResolvedValueOnce(days);
        change('#macete-record-month', '3-2026');
        await flush();
    }

    it('escolher o mês pede os dias, mostra os cartões e o botão de imprimir', async () => {
        await pickMonth({
            valid: true,
            classroom_fk: 9001,
            days: [
                { date: '2026-03-03', weekDay: 'Terça-feira', registered: true, records: [{}, {}] },
                { date: '2026-03-04', weekDay: 'Quarta-feira', registered: false, records: [] },
            ],
        });

        expect(mockedPost).toHaveBeenLastCalledWith(url(LESSONSRECORD_GETDAYS), {
            classroom: '9001',
            month: '3',
            year: '2026',
        });
        expect($('#macete-record-days .t-cards')).toHaveLength(2);
        // o estilo vai pelo CSSOM (sem `style=` no HTML, por causa de um futuro CSP)
        expect($('#macete-record-days .t-cards-content > div:first-child').first().css('display')).toBe('flex');
        expect($('#macete-record-days [style]').length).toBeGreaterThan(0);
        expect($('#macete-record-days .t-cards').eq(0).text()).toContain('Registrada (2)');
        expect($('.js-macete-record-subtitle').hasClass('hide')).toBe(false);
        expect($('#macete-record-print').hasClass('hide')).toBe(false);
    });

    it('o relatório do mês recebe a palavra "null" como componente, como a tela sempre mandou', async () => {
        await pickMonth({ valid: true, classroom_fk: 9001, days: [] });

        expect($('#macete-record-print').attr('href')).toBe(
            url(REPORTS_MACETEDIARYREPORT, { classroomId: 9001, month: '3', year: '2026', disciplineId: 'null' }),
        );
        expect($('#macete-record-print').attr('href')).toContain('disciplineId=null');
    });

    it('sem dias letivos, mostra o motivo do servidor (ou a mensagem padrão) e não mostra os cartões', async () => {
        await pickMonth({
            valid: false,
            error: 'Nenhum dia letivo encontrado no Calendário Escolar da turma para esse mês.',
        });
        expect($('#macete-record-error').text()).toBe(
            'Nenhum dia letivo encontrado no Calendário Escolar da turma para esse mês.',
        );
        expect($('#macete-record-days').children()).toHaveLength(0);
        expect($('#macete-record-print').hasClass('hide')).toBe(true);

        await pickMonth({ valid: false });
        expect($('#macete-record-error').text()).toBe('Não há dias letivos nesse mês.');
    });

    it('escolher "sem mês" não faz pedido', async () => {
        mockedPost.mockResolvedValueOnce({ valid: true, months: [{ month: 3, year: 2026, label: 'Março/2026' }] });
        change('#macete-record-classroom', '9001');
        await flush();
        mockedPost.mockClear();

        change('#macete-record-month', '');
        await flush();

        expect(mockedPost).not.toHaveBeenCalled();
    });

    it('trocar a turma apaga os cartões e esconde o botão de imprimir', async () => {
        await pickMonth({
            valid: true,
            classroom_fk: 9001,
            days: [{ date: '2026-03-03', weekDay: 'Terça-feira', registered: false, records: [] }],
        });
        expect($('#macete-record-days .t-cards')).toHaveLength(1);

        change('#macete-record-classroom', '');
        await flush();

        expect($('#macete-record-days').children()).toHaveLength(0);
        expect($('#macete-record-print').hasClass('hide')).toBe(true);
        expect($('.js-macete-record-subtitle').hasClass('hide')).toBe(true);
    });
});
