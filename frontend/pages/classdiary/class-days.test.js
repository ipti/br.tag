import $ from 'jquery';
import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { loadPlugins } from '../../components/testing/plugins.js';
import { post } from '../../core/http.js';
import { url } from '../../core/url.js';
import { setBody } from '../../legacy-bridge/testing/dom.js';
import { DEFAULT_CLASSDIARY, DEFAULT_GETDATES, DEFAULT_GETMONTHS } from '../../routes/classdiary.js';
import { classDayCard, initClassdiaryClassDays } from './class-days.js';

vi.mock('../../core/http.js', () => ({ post: vi.fn(), get: vi.fn() }));

const PAGE = `
<div id="root" data-page="classdiary/class-days">
    <h1>1º Ano A</h1>
    <h2></h2>
    <span class="loading-frequency" style="display:none"></span>
    <select class="t-field-select__input js-months">
        <option value="">Selecione um mês</option>
    </select>
    <div class="js-subtitle hide">
        <h3>Selecione uma data para preencher o diário</h3>
    </div>
    <div class="row wrap js-days-cards"></div>
</div>`;

const mockedPost = /** @type {import('vitest').Mock} */ (/** @type {unknown} */ (post));

const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

beforeAll(() => {
    loadPlugins();
});

beforeEach(() => {
    mockedPost.mockReset();
    setBody(document, PAGE);
});

afterEach(() => {
    document.body.replaceChildren();
});

describe('classdiary/class-days.js: classDayCard', () => {
    it('monta cartão de dia com texto escapado e URL codificada', () => {
        const card = classDayCard(
            { day: 3, date: '03/03/2026', week_day: 'Terça-feira <img src=x onerror=alert(1)>' },
            {
                valid: true,
                classroom_fk: '9001',
                stage_fk: '14',
                discipline_fk: "''",
                discipline_name: null,
                classroom_name: '1º Ano & <B>',
            },
            'Março/2026',
        );

        setBody(document, card);
        expect($('img, b')).toHaveLength(0);
        expect($('.t-tag-primary').text()).toBe('Março/2026');
        expect($('.t-cards-title').text()).toBe('03/03/2026');
        expect($('.t-cards-text').text()).toBe('Terça-feira <img src=x onerror=alert(1)>');
        expect($('a.t-cards').attr('href')).toBe(
            url(DEFAULT_CLASSDIARY, {
                classroomFk: '9001',
                stageFk: '14',
                disciplineFk: "''",
                disciplineName: '',
                classroomName: '1º Ano & <B>',
                date: '03/03/2026',
            }),
        );
    });
});

describe('classdiary/class-days.js: initClassdiaryClassDays', () => {
    it('carrega meses na abertura, inicializa select2 e lista cartões de dia ao escolher um mês', async () => {
        mockedPost
            .mockResolvedValueOnce({
                valid: true,
                months: [
                    { id: '2026-2', name: 'Fevereiro/2026' },
                    { id: '2026-3', name: 'Março/2026' },
                ],
            })
            .mockResolvedValueOnce({
                valid: true,
                scheduleDays: [
                    { day: 3, date: '03/03/2026', week_day: 'Terça-feira' },
                    { day: 4, date: '04/03/2026', week_day: 'Quarta-feira' },
                ],
                classroom_fk: '9001',
                stage_fk: '14',
                discipline_fk: "''",
                discipline_name: null,
                classroom_name: '1º Ano A',
            });

        initClassdiaryClassDays(
            /** @type {HTMLElement} */ (document.getElementById('root')),
            "?classroomFk=9001&disciplineFk=''",
        );
        await flush();

        expect(mockedPost).toHaveBeenNthCalledWith(1, url(DEFAULT_GETMONTHS), { classroom: '9001' });
        expect($('select.js-months').prop('disabled')).toBe(false);
        expect(
            $('select.js-months option')
                .map((_, el) => ({ value: el.getAttribute('value'), text: el.textContent }))
                .get(),
        ).toEqual([
            { value: '', text: 'Selecione o Mês/Ano' },
            { value: '2026-2', text: 'Fevereiro/2026' },
            { value: '2026-3', text: 'Março/2026' },
        ]);

        $('select.js-months').val('2026-3').trigger('change');
        await flush();

        expect(mockedPost).toHaveBeenNthCalledWith(2, url(DEFAULT_GETDATES), {
            year: '2026',
            month: '3',
            classroom: '9001',
            discipline: "''",
        });
        expect($('.js-days-cards .t-cards')).toHaveLength(2);
        expect($('.js-days-cards .t-cards').eq(0).text()).toContain('03/03/2026');
        expect($('.js-subtitle').css('display')).not.toBe('none');
    });

    it('mantém opções originais quando getMonths devolve valid:false', async () => {
        mockedPost.mockResolvedValueOnce({
            valid: false,
            error: 'A Turma está sem Calendário Escolar vinculado.',
        });

        initClassdiaryClassDays(
            /** @type {HTMLElement} */ (document.getElementById('root')),
            '?classroomFk=9001&disciplineFk=',
        );
        await flush();

        expect($('select.js-months').prop('disabled')).toBe(false);
        expect($('select.js-months option')).toHaveLength(1);
        expect($('select.js-months option').text()).toBe('Selecione um mês');
    });

    it('esconde subtítulo e limpa cartões quando mês não tem aulas', async () => {
        mockedPost
            .mockResolvedValueOnce({
                valid: true,
                months: [{ id: '2026-8', name: 'Agosto/2026' }],
            })
            .mockResolvedValueOnce({
                valid: false,
                error: 'Mês/Ano  sem aula no Quadro de Horário.',
            });

        initClassdiaryClassDays(
            /** @type {HTMLElement} */ (document.getElementById('root')),
            '?classroomFk=9001&disciplineFk=',
        );
        await flush();

        $('select.js-months').val('2026-8').trigger('change');
        await flush();

        expect($('.js-days-cards .t-cards')).toHaveLength(0);
        expect($('.js-subtitle').css('display')).toBe('none');
    });

    it('descarta resposta antiga quando o usuário troca o mês antes do primeiro pedido voltar', async () => {
        /** @type {(value: unknown) => void} */
        let resolveFirst = () => {};
        const firstPromise = new Promise((resolve) => {
            resolveFirst = resolve;
        });

        mockedPost
            .mockResolvedValueOnce({
                valid: true,
                months: [
                    { id: '2026-2', name: 'Fevereiro/2026' },
                    { id: '2026-3', name: 'Março/2026' },
                ],
            })
            .mockReturnValueOnce(firstPromise)
            .mockResolvedValueOnce({
                valid: true,
                scheduleDays: [{ day: 3, date: '03/03/2026', week_day: 'Terça-feira' }],
                classroom_fk: '9001',
                stage_fk: '14',
                discipline_fk: '',
                discipline_name: null,
                classroom_name: '1º Ano A',
            });

        initClassdiaryClassDays(
            /** @type {HTMLElement} */ (document.getElementById('root')),
            '?classroomFk=9001&disciplineFk=',
        );
        await flush();

        $('select.js-months').val('2026-2').trigger('change');
        $('select.js-months').val('2026-3').trigger('change');
        await flush();

        resolveFirst({
            valid: true,
            scheduleDays: [{ day: 10, date: '10/02/2026', week_day: 'Terça-feira' }],
            classroom_fk: '9001',
            stage_fk: '14',
            discipline_fk: '',
            discipline_name: null,
            classroom_name: '1º Ano A',
        });
        await flush();

        expect($('.js-days-cards .t-cards')).toHaveLength(1);
        expect($('.js-days-cards .t-cards').text()).toContain('03/03/2026');
    });

    it('reabilita o select quando getMonths falha na rede e ignora falha de getDates sem quebrar', async () => {
        mockedPost.mockRejectedValueOnce(new Error('Erro de rede'));

        initClassdiaryClassDays(
            /** @type {HTMLElement} */ (document.getElementById('root')),
            '?classroomFk=9001&disciplineFk=',
        );
        await flush();
        expect($('select.js-months').prop('disabled')).toBe(false);

        mockedPost.mockRejectedValueOnce(new Error('Erro de rede em getDates'));
        $('select.js-months').trigger('change');
        await flush();
        expect($('.js-days-cards .t-cards')).toHaveLength(0);
    });
});
