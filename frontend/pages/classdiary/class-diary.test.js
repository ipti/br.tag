import $ from 'jquery';
import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { loadPlugins } from '../../components/testing/plugins.js';
import { get, post } from '../../core/http.js';
import { url } from '../../core/url.js';
import { setBody } from '../../legacy-bridge/testing/dom.js';
import {
    DEFAULT_GETCLASSESCONTENTS,
    DEFAULT_RENDERACCORDION,
    DEFAULT_RENDERFREQUENCYELEMENTMOBILE,
    DEFAULT_SAVECLASSCONTENTS,
    DEFAULT_SAVEFRESQUENCY,
} from '../../routes/classdiary.js';
import { initClassDiary } from './class-diary.js';

vi.mock('../../core/http.js', () => ({ get: vi.fn(), post: vi.fn() }));

// Replica a estrutura real de `views/default/classDiary.php`, inclusive o `id="coursePlan"` repetido nos 3 selects.
const PAGE = `
<div id="root" data-page="classdiary/class-diary">
    <div class="alert alert-error js-validate hide"></div>
    <button type="button" class="js-change-date">Trocar data</button>
    <select class="js-add-course-classes-accordion">
        <option value="">Selecione</option>
        <option value="12">Plano Anual</option>
    </select>
    <div class="row js-hide-is-not-valid" style="display:none;">
        <select multiple="multiple" name="coursePlan[]" id="coursePlan"></select>
        <a class="js-save-course-plan">Salvar Aula Ministrada</a>
        <a class="js-new-class-content">Nova Aula</a>
        <div class="hide js-add-new-class-content-form">
            <select name="coursePlans" id="coursePlan" class="js-course-plan-id">
                <option value="">Selecione um plano</option>
                <option value="55">Plano Novo</option>
            </select>
            <textarea class="js-class-content-textarea"></textarea>
            <textarea class="js-class-content-methodology"></textarea>
            <select name="abilities" id="coursePlan" class="js-add-abilities">
                <option value="">Selecione</option>
                <option value="77">EF01LP01 &lt;script&gt;alert(1)&lt;/script&gt;</option>
            </select>
            <div class="courseplan-abilities-selected"></div>
        </div>
    </div>
    <div class="js-course-classes-accordion"></div>
    <div class="js-frequency-element"></div>
</div>`;

const SEARCH = '?classroomFk=9001&stageFk=14&disciplineFk=3&date=03/03/2026';

const mockedGet = /** @type {import('vitest').Mock} */ (/** @type {unknown} */ (get));
const mockedPost = /** @type {import('vitest').Mock} */ (/** @type {unknown} */ (post));
const accordionSpy = vi.fn();

const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

beforeAll(() => {
    loadPlugins();
    // jQuery UI accordion não é carregado pelo jsdom; simulamos apenas a assinatura usada pela página.
    $.fn.accordion = function (arg) {
        accordionSpy(arg);
        if (arg === 'destroy') {
            this.removeData('uiAccordion');
        } else {
            this.data('uiAccordion', true);
        }
        return this;
    };
});

beforeEach(() => {
    mockedGet.mockReset();
    mockedPost.mockReset();
    accordionSpy.mockReset();
    setBody(document, PAGE);
});

afterEach(() => {
    document.body.replaceChildren();
});

describe('classdiary/class-diary.js: carregamento inicial', () => {
    it('carrega frequência sanitizada e conteúdos sem sobrescrever os outros selects de id="coursePlan"', async () => {
        mockedGet
            .mockResolvedValueOnce(
                '<table class="js-table-frequency"><script>alert(1)</script><tr><td>Aluno 1</td><td><input class="js-frequency-checkbox" type="checkbox" data-classroom_id="9001" data-schedule="1" data-studentId="50" data-stage_fk="14" /></td></tr></table>',
            )
            .mockResolvedValueOnce({
                valid: true,
                courseClasses: [
                    { id: 101, cpname: 'Plano Alfa', order: 1, content: 'Leitura', edid: 3, edname: 'Português' },
                    { id: 102, cpname: 'Plano Beta', order: 2, content: 'Escrita', edid: 3, edname: 'Português' },
                ],
                classContents: ['101'],
            });

        initClassDiary(/** @type {HTMLElement} */ (document.getElementById('root')), SEARCH);
        await flush();

        expect(mockedGet).toHaveBeenNthCalledWith(
            1,
            url(DEFAULT_RENDERFREQUENCYELEMENTMOBILE, {
                classroomFk: '9001',
                stageFk: '14',
                disciplineFk: '3',
                date: '03/03/2026',
            }),
        );
        expect(mockedGet).toHaveBeenNthCalledWith(
            2,
            url(DEFAULT_GETCLASSESCONTENTS, {
                classroomFk: '9001',
                stageFk: '14',
                date: '03/03/2026',
                disciplineFk: '3',
            }),
        );

        expect($('.js-frequency-element script')).toHaveLength(0);
        expect($('.js-frequency-element .js-frequency-checkbox')).toHaveLength(1);
        expect($('select[name="coursePlan[]"] option')).toHaveLength(2);
        expect($('select.js-course-plan-id option')).toHaveLength(2);
        expect($('select.js-add-abilities option')).toHaveLength(2);
        expect($('.js-hide-is-not-valid').css('display')).not.toBe('none');
    });
});

describe('classdiary/class-diary.js: frequência e acordeão', () => {
    it('dispara POST de falta com payload exato e restaura a tabela mesmo em erro', async () => {
        mockedGet
            .mockResolvedValueOnce(
                '<table class="js-table-frequency"><tr><td><input class="js-frequency-checkbox" type="checkbox" data-classroom_id="9001" data-schedule="2" data-studentId="50" data-stage_fk="14" /></td></tr></table>',
            )
            .mockResolvedValueOnce({ valid: false });
        mockedPost.mockResolvedValueOnce({});

        initClassDiary(/** @type {HTMLElement} */ (document.getElementById('root')), SEARCH);
        await flush();

        const checkbox = $('.js-frequency-checkbox');
        checkbox.prop('checked', true).trigger('change');
        await flush();

        expect(mockedPost).toHaveBeenCalledWith(url(DEFAULT_SAVEFRESQUENCY), {
            classroom_id: '9001',
            date: '03/03/2026',
            schedule: '2',
            studentId: '50',
            fault: 1,
            stageFk: '14',
        });
        expect($('.js-table-frequency').css('opacity')).toBe('1');
        expect($('.js-change-date').prop('disabled')).toBe(false);

        mockedPost.mockRejectedValueOnce(new Error('Falha'));
        checkbox.prop('checked', false).trigger('change');
        await flush();
        expect($('.js-table-frequency').css('opacity')).toBe('1');
        expect($('.js-change-date').prop('disabled')).toBe(false);
    });

    it('carrega acordeão sanitizado e reinicializa o plugin quando já estava ativo', async () => {
        mockedGet.mockResolvedValue('');
        mockedPost.mockResolvedValue('<h3>Plano Anual</h3><div><script>x</script>Conteúdo</div>');

        initClassDiary(/** @type {HTMLElement} */ (document.getElementById('root')), SEARCH);
        await flush();

        $('.js-add-course-classes-accordion').val('12').trigger('change');
        await flush();

        expect(mockedPost).toHaveBeenCalledWith(url(DEFAULT_RENDERACCORDION), {
            plan_name: 'Plano Anual',
            id: '12',
        });
        expect($('.js-course-classes-accordion script')).toHaveLength(0);
        expect(accordionSpy).toHaveBeenCalledWith({ active: false, collapsible: true, icons: false });

        // Segunda chamada destrói antes de recriar
        $('.js-add-course-classes-accordion').val('12').trigger('change');
        await flush();
        expect(accordionSpy).toHaveBeenCalledWith('destroy');
    });
});

describe('classdiary/class-diary.js: salvar conteúdo, nova aula e habilidades', () => {
    it('salva sem nova aula (hasNewClassContent=false) com o corpo de POST esperado', async () => {
        mockedGet
            .mockResolvedValueOnce('')
            .mockResolvedValueOnce({
                valid: true,
                courseClasses: [
                    { id: 101, cpname: 'Plano Alfa', order: 1, content: 'Leitura', edid: 3, edname: 'Português' },
                ],
                classContents: ['101'],
            })
            .mockResolvedValueOnce({ valid: true, courseClasses: [], classContents: [] });
        mockedPost.mockResolvedValueOnce({});

        initClassDiary(/** @type {HTMLElement} */ (document.getElementById('root')), SEARCH);
        await flush();

        $('.js-save-course-plan').trigger('click');
        await flush();

        expect(mockedPost).toHaveBeenCalledWith(url(DEFAULT_SAVECLASSCONTENTS), {
            stageFk: '14',
            date: '03/03/2026',
            disciplineFk: '3',
            classroomFk: '9001',
            classContent: ['101'],
            hasNewClassContent: false,
            content: null,
            methodology: null,
            coursePlanId: null,
            abilities: [],
        });
    });

    it('valida campos obrigatórios da nova aula, escapa habilidades, permite remover e envia hasNewClassContent=true', async () => {
        mockedGet.mockResolvedValue({ valid: true, courseClasses: [], classContents: [] });
        mockedPost.mockResolvedValueOnce({});

        initClassDiary(/** @type {HTMLElement} */ (document.getElementById('root')), SEARCH);
        await flush();

        // Abre painel Nova Aula
        $('.js-new-class-content').trigger('click');
        expect($('.js-new-class-content').text()).toBe('Cancelar');
        expect($('.js-add-new-class-content-form').hasClass('hide')).toBe(false);

        // Tenta salvar vazio -> mostra 4 mensagens e não faz POST
        $('.js-save-course-plan').trigger('click');
        await flush();
        expect(mockedPost).not.toHaveBeenCalled();
        expect($('.js-validate').hasClass('hide')).toBe(false);
        expect($('.js-validate').text()).toContain('O campo de conteúdo é obrigatório');
        expect($('.js-validate').text()).toContain('O campo de metodologia é obrigatório');
        expect($('.js-validate').text()).toContain('O campo de plano de aula é obrigatório');
        expect($('.js-validate').text()).toContain('Selecione pelo menos uma habilidade');

        // Adiciona habilidade (com XSS escapado) e evita duplicata
        $('select.js-add-abilities').val('77').trigger('change');
        $('select.js-add-abilities').val('77').trigger('change');
        expect($('.courseplan-abilities-selected script')).toHaveLength(0);
        expect($('.courseplan-abilities-selected .ability-panel-option')).toHaveLength(1);
        expect($('.ability-panel-option-id').val()).toBe('77');

        // Remove habilidade e readiciona
        $('.js-remove-abilitie').trigger('click');
        expect($('.courseplan-abilities-selected .ability-panel-option')).toHaveLength(0);
        expect($('.ability-panel-option-id')).toHaveLength(0);

        $('select.js-add-abilities').val('77').trigger('change');
        $('select.js-course-plan-id').val('55');
        $('.js-class-content-textarea').val('Conteúdo novo');
        $('.js-class-content-methodology').val('Metodologia nova');

        $('.js-save-course-plan').trigger('click');
        await flush();

        expect(mockedPost).toHaveBeenCalledWith(url(DEFAULT_SAVECLASSCONTENTS), {
            stageFk: '14',
            date: '03/03/2026',
            disciplineFk: '3',
            classroomFk: '9001',
            classContent: null,
            hasNewClassContent: true,
            content: 'Conteúdo novo',
            methodology: 'Metodologia nova',
            coursePlanId: '55',
            abilities: ['77'],
        });
        expect($('.js-new-class-content').text()).toBe('Nova Aula');
        expect($('.js-add-new-class-content-form').hasClass('hide')).toBe(true);
    });

    it('recarrega frequência e conteúdos ao clicar em .js-change-date', async () => {
        mockedGet.mockResolvedValue('');
        initClassDiary(/** @type {HTMLElement} */ (document.getElementById('root')), SEARCH);
        await flush();

        const beforeCalls = mockedGet.mock.calls.length;
        $('.js-change-date').trigger('click');
        await flush();

        expect(mockedGet.mock.calls.length).toBe(beforeCalls + 2);
    });
});
