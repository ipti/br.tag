import $ from 'jquery';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { post } from '../../core/http.js';
import { url } from '../../core/url.js';
import { setBody } from '../../legacy-bridge/testing/dom.js';
import { DEFAULT_CLASSDAYS, DEFAULT_GETCLASSROOMS } from '../../routes/classdiary.js';
import { initClassdiaryIndex, majorClassroomCard, minorClassroomCard } from './index.js';

vi.mock('../../core/http.js', () => ({ post: vi.fn(), get: vi.fn() }));

const PAGE = `
<div id="root" data-page="classdiary/index">
    <h1>Diário de Classe</h1>
    <div class="row wrap js-add-classrooms-cards"></div>
</div>`;

const mockedPost = /** @type {import('vitest').Mock} */ (/** @type {unknown} */ (post));

const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

beforeEach(() => {
    mockedPost.mockReset();
    setBody(document, PAGE);
});

afterEach(() => {
    document.body.replaceChildren();
});

describe('classdiary/index.js: cards', () => {
    it('monta cartão da etapa maior com link codificado e texto escapado (XSS)', () => {
        const card = majorClassroomCard({
            id: 42,
            stage_fk: 19,
            edcenso_discipline_fk: 3,
            discipline_name: 'Arte & <script>alert(1)</script>',
            name: '6º Ano "A" & B',
            stage_name: 'Ensino <b>Fundamental</b>',
        });

        setBody(document, card);
        expect($('script, b')).toHaveLength(0);
        expect($('.t-tag-primary').text()).toBe('Arte & <script>alert(1)</script>');
        expect($('.t-cards-title').text()).toBe('6º Ano "A" & B');
        expect($('.t-cards-text').text()).toBe('Ensino <b>Fundamental</b>');
        expect($('a.t-cards').attr('href')).toBe(
            url(DEFAULT_CLASSDAYS, {
                classroomFk: 42,
                stageFk: 19,
                disciplineFk: 3,
                disciplineName: 'Arte & <script>alert(1)</script>',
                classroomName: '6º Ano "A" & B',
            }),
        );
    });

    it('monta cartão da etapa menor preservando disciplineFk literal com aspas simples', () => {
        const card = minorClassroomCard({
            id: 9001,
            stage_fk: 14,
            name: '1º Ano A',
            stage_name: '1º Ano do Ensino Fundamental',
        });

        setBody(document, card);
        expect($('.t-tag-primary')).toHaveLength(0);
        expect($('.t-cards-title').text()).toBe('1º Ano A');
        expect($('.t-cards-text').text()).toBe('1º Ano do Ensino Fundamental');
        expect($('a.t-cards').attr('href')).toBe(
            url(DEFAULT_CLASSDAYS, {
                classroomFk: 9001,
                stageFk: 14,
                disciplineFk: "''",
                disciplineName: '',
                classroomName: '1º Ano A',
            }),
        );
    });
});

describe('classdiary/index.js: initClassdiaryIndex', () => {
    it('carrega turmas na abertura e renderiza etapa maior e menor', async () => {
        mockedPost.mockResolvedValue({
            valid: true,
            classrooms: [
                {
                    id: 10,
                    stage_fk: 19,
                    edcenso_discipline_fk: 3,
                    discipline_name: 'Matemática',
                    name: '6º Ano A',
                    stage_name: '6º Ano',
                },
            ],
            minorSchoolingClassroom: [
                {
                    id: 9001,
                    stage_fk: 14,
                    name: '1º Ano A',
                    stage_name: '1º Ano',
                },
            ],
        });

        initClassdiaryIndex(/** @type {HTMLElement} */ (document.getElementById('root')));
        await flush();

        expect(mockedPost).toHaveBeenCalledWith(url(DEFAULT_GETCLASSROOMS), { discipline: '' });
        expect($('.js-add-classrooms-cards .t-cards')).toHaveLength(2);
        expect($('.js-add-classrooms-cards .t-cards').eq(0).text()).toContain('6º Ano A');
        expect($('.js-add-classrooms-cards .t-cards').eq(1).text()).toContain('1º Ano A');
    });

    it('lida com listas vazias sem erro', async () => {
        mockedPost.mockResolvedValue({
            valid: true,
            classrooms: [],
            minorSchoolingClassroom: [],
        });

        initClassdiaryIndex(/** @type {HTMLElement} */ (document.getElementById('root')));
        await flush();

        expect($('.js-add-classrooms-cards .t-cards')).toHaveLength(0);
    });

    it('mantém a tela intacta quando o pedido falha', async () => {
        mockedPost.mockRejectedValue(new Error('Falha de rede'));

        initClassdiaryIndex(/** @type {HTMLElement} */ (document.getElementById('root')));
        await flush();

        expect($('.js-add-classrooms-cards .t-cards')).toHaveLength(0);
    });

    it('preserva o listener de .js-select-disciplines e o append sem limpar', async () => {
        setBody(
            document,
            `<div id="root" data-page="classdiary/index">
                <select class="js-select-disciplines"><option value="">Todas</option><option value="3">Matemática</option></select>
                <div class="row wrap js-add-classrooms-cards"></div>
            </div>`,
        );

        mockedPost
            .mockResolvedValueOnce({
                valid: true,
                classrooms: [],
                minorSchoolingClassroom: [{ id: 9001, stage_fk: 14, name: '1º Ano A', stage_name: '1º Ano' }],
            })
            .mockResolvedValueOnce({
                valid: true,
                classrooms: [
                    {
                        id: 10,
                        stage_fk: 19,
                        edcenso_discipline_fk: 3,
                        discipline_name: 'Matemática',
                        name: '6º Ano A',
                        stage_name: '6º Ano',
                    },
                ],
                minorSchoolingClassroom: [],
            });

        initClassdiaryIndex(/** @type {HTMLElement} */ (document.getElementById('root')));
        await flush();
        expect($('.js-add-classrooms-cards .t-cards')).toHaveLength(1);

        $('.js-select-disciplines').val('3').trigger('change');
        await flush();

        expect(mockedPost).toHaveBeenLastCalledWith(url(DEFAULT_GETCLASSROOMS), { discipline: '3' });
        expect($('.js-add-classrooms-cards .t-cards')).toHaveLength(2);
    });
});
