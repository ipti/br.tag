import $ from 'jquery';
import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { loadPlugins } from '../../components/testing/plugins.js';
import { post } from '../../core/http.js';
import { url } from '../../core/url.js';
import { setBody } from '../../legacy-bridge/testing/dom.js';
import {
    DEFAULT_GETGRADESRULESCLASSROOM,
    DEFAULT_UPDATEDISCIPLINESANDCALENDARS,
    DEFAULT_UPDATETIME,
} from '../../routes/classroom.js';
import { initClassroomForm } from './form.js';

vi.mock('../../core/http.js', () => ({ post: vi.fn(), get: vi.fn() }));

const mockedPost = /** @type {import('vitest').Mock} */ (/** @type {unknown} */ (post));

/** Deixa as promessas pendentes (a resposta do `post`) terminarem. */
const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

/**
 * O que o jQuery UI recebe: as opções do diálogo e os comandos (`open`, `close`) chamados nele.
 *
 * @type {{ options: any, commands: string[] }}
 */
const dialog = { options: null, commands: [] };

/**
 * A página do formulário, com o que o `_form.php` desenha (só os campos que o JS usa). O diálogo fica DENTRO do root, como
 * no HTML do servidor; no navegador o jQuery UI o move para o `<body>` (aqui o `dialog()` é um dublê).
 *
 * @returns {string}
 */
function page() {
    return `<div id="root" data-page="classroom/form">
    <form id="classroom-form">
        <div class="alert classroom-alert no-show"></div>
        <button class="save-classroom" type="button">Salvar</button>
        <div class="tab-pane" id="classroom">
            <input type="hidden" id="teachingData"><input type="hidden" id="disciplines">
            <div class="t-field-text"><input id="Classroom_name" value=""></div>
            <div class="t-field-select"><select id="Classroom_pedagogical_mediation_type">
                <option value="">Selecione o tipo</option><option value="1">Presencial</option><option value="3">EAD</option>
            </select></div>
            <div class="t-field-select" id="diff_location_container"><select id="Classroom_diff_location">
                <option value="">Selecione</option><option value="0">Nao</option>
            </select></div>
            <div class="t-field-select"><select id="Classroom_edcenso_professional_education_course_fk">
                <option value="">Selecione o curso</option>
                <option value="9" data-axis-id="5" data-axis-name="Eixo Saude" data-min-hours="1200">Tecnico</option>
            </select></div>
            <div class="t-field-select"><select id="Classroom_course">
                <option value="">Selecione</option><option value="1">Curso tecnico</option><option value="2">Qualificacao</option>
            </select></div>
            <div class="t-field-text js-qualification-course-axis"><label class="t-field-text__label">Eixo</label>
                <input id="qualification_course_axis_display"><input type="hidden" id="Classroom_qualification_course_axis_code"></div>
            <div class="t-field-text js-total-course-hours"><label class="t-field-text__label">Carga</label>
                <input id="Classroom_total_course_hours"></div>
            <div class="t-field-select"><select id="Classroom_modality">
                <option value="">Selecione</option><option value="1">Regular</option>
            </select></div>
            <div class="t-field-select" id="stage_vs_modality"><select id="Classroom_edcenso_stage_vs_modality_fk">
                <option value="">Selecione</option><option value="14">1o ano</option><option value="1">Creche</option><option value="67">Multi</option>
            </select><img class="loading-disciplines" style="display:none" alt="loading"></div>
            <div id="prosic-container" style="display:none"><input type="checkbox" id="Classroom_is_prosic" checked></div>
            <div id="turma-alternancia-container" style="display:none"><select id="Classroom_is_alternance">
                <option value="">Selecione</option><option value="1">Sim</option>
            </select></div>
            <div class="t-field-text"><input class="js-capacity" id="Classroom_capacity" value=""><span class="capacity-error">erro</span></div>
            <div class="t-field-select"><select id="Classroom_turn">
                <option value="">Selecione o turno</option><option value="M">Manha</option><option value="T">Tarde</option>
            </select></div>
            <div class="control-group"><div id="Classroom_week_days">
                <input type="checkbox" id="Classroom_week_days_monday" value="1">
                <input type="checkbox" id="Classroom_week_days_tuesday" value="1">
            </div></div>
            <div class="t-field-text">
                <input type="hidden" id="Classroom_initial_hour"><input type="hidden" id="Classroom_initial_minute">
                <input id="Classroom_initial_time" value="">
            </div>
            <div class="t-field-text">
                <input type="hidden" id="Classroom_final_hour"><input type="hidden" id="Classroom_final_minute">
                <input id="Classroom_final_time" value="">
            </div>
            <div class="js-assistance-types-container" id="assistance_type">
                <input type="checkbox" id="Classroom_schooling" value="1">
                <input type="checkbox" id="Classroom_complementary_activity" value="1">
                <input type="checkbox" id="Classroom_aee" value="1">
            </div>
            <div class="control-group" id="complementary_activity">
                <select multiple id="Classroom_complementary_activity_type_1"><option value="1">Atividade</option></select>
            </div>
        </div>
        <div class="tab-pane" id="pedagogica-settings">
            <select id="Calendars" selectedOption=""><option value="">Selecione um Calendario</option></select>
            <select id="gradeRules"><option value="">Selecione a Regra</option></select>
            <select id="gradeRules"><option value="">Outra estrutura</option></select>
        </div>
        <div class="tab-pane" id="instructors">
            <a href="#" id="newDiscipline">Adicionar</a>
            <div><div class="disciplines-with-container"><ul id="DisciplinesWithInstructors">
                <li class="regent-teacher" instructor="5"><span>Ana</span><span>(Regente)</span><span> - Docente</span><a href="#" class="deleteTeachingData delete" regent="1"> </a><ul>
                    <li discipline="1"><a href="#" class="deleteTeachingData delete"></a><span>Mat</span></li>
                    <li discipline="2"><a href="#" class="deleteTeachingData delete"></a><span>Port</span></li>
                </ul></li>
                <li class="regent-teacher" instructor="6"><span>Bia</span><span>(Regente)</span><span> - Docente</span><a href="#" class="deleteTeachingData delete" regent="1"> </a><ul>
                    <li discipline="4"><a href="#" class="deleteTeachingData delete"></a><span>Ciencias</span></li>
                </ul></li>
            </ul></div>
            <div class="disciplines-without-container"><ul id="DisciplinesWithoutInstructors">
                <li discipline="3"><span>Hist</span><a href="#" class="deleteTeachingData delete"></a></li>
            </ul></div></div>
        </div>
    </form>
    <div id="teachingdata-dialog-form">
        <div class="alert alert-error no-curricular-matrix-error">Preencha a matriz</div>
        <div class="control-group"><select id="Instructors">
            <option value="">Sem Instrutor</option><option value="7">Carla</option><option value="5">Ana</option>
        </select><div id="s2id_Instructors"><span>Carla</span></div></div>
        <select id="Disciplines" multiple><option value="10">Fisica</option><option value="11">Quimica</option><option value="2">Port</option><option value="3">Hist</option></select>
        <div id="s2id_Disciplines"><ul>
            <li class="select2-search-choice">Fisica</li><li class="select2-search-choice">Quimica</li>
        </ul></div>
        <div class="control-group"><select id="Role">
            <option value="">Selecione um Cargo</option><option value="1">Docente</option><option value="2">Auxiliar</option>
        </select></div>
        <select id="ContractType"><option value="">Contrato</option><option value="1">Efetivo</option></select>
        <div class="control-group regent-teacher-container" style="display:none">
            <input type="checkbox" id="RegentTeacher" value="1">
        </div>
    </div>
</div>`;
}

/**
 * @returns {import('./shared/state.js').ClassroomFormConfig}
 */
function makeConfig() {
    return {
        teachingData: [
            { Instructor: 5, Role: 1, ContractType: 1, RegentTeacher: 1, Disciplines: [1, 2] },
            { Instructor: 6, Role: 1, ContractType: 1, RegentTeacher: 1, Disciplines: [4] },
        ],
        disciplines: { 1: 1, 2: 1, 3: 2, 4: 1 },
        multiStages: ['67'],
        alternanciaRestrictedStages: [1, 2, 3],
        btnCreate: 'Criar',
        btnCancel: 'Cancelar',
    };
}

/**
 * Monta a página e liga o formulário.
 *
 * @param {{ config?: import('./shared/state.js').ClassroomFormConfig, preselect?: string }} [options]
 * @returns {{ root: HTMLElement, config: import('./shared/state.js').ClassroomFormConfig }}
 */
function mount({ config = makeConfig(), preselect = '' } = {}) {
    setBody(document, page());
    if (preselect !== '') {
        $('#Classroom_edcenso_stage_vs_modality_fk').val(preselect);
    }
    const root = /** @type {HTMLElement} */ (document.getElementById('root'));
    initClassroomForm(root, config);

    return { root, config };
}

/**
 * Faz o `post` responder conforme a rota.
 *
 * @param {Record<string, unknown>} responses rota para resposta
 * @returns {void}
 */
function respond(responses) {
    mockedPost.mockImplementation(async (target) => {
        for (const [route, value] of Object.entries(responses)) {
            if (target === url(route)) {
                if (value instanceof Error) {
                    throw value;
                }
                return value;
            }
        }
        return null;
    });
}

const STAGE_RESPONSE = {
    disciplines: [
        { id: '10', name: 'Fisica' },
        { id: '11', name: 'Quimica & Cia' },
    ],
    calendars: [
        { id: '3', title: 'Calendario 2026' },
        { id: '4', title: 'Outro' },
    ],
};

beforeAll(() => {
    loadPlugins();
});

beforeEach(() => {
    mockedPost.mockReset();
    mockedPost.mockResolvedValue(null);
    dialog.options = null;
    dialog.commands = [];
    /** @type {any} */ ($.fn).dialog = function dialogStub(/** @type {unknown} */ arg) {
        if (typeof arg === 'string') {
            dialog.commands.push(arg);
        } else {
            dialog.options = arg;
        }
        return this;
    };
    window.history.replaceState(null, '', '/');
});

afterEach(() => {
    document.body.replaceChildren();
    vi.restoreAllMocks();
});

describe('classroom/form.js: estado inicial', () => {
    it('esconde a atividade complementar e o local diferenciado, e o eixo e a carga horária do curso profissional', () => {
        mount();

        expect($('#complementary_activity').css('display')).toBe('none');
        expect($('#diff_location_container').css('display')).toBe('none');
        expect($('.js-qualification-course-axis').css('display')).toBe('none');
        expect($('.js-total-course-hours').css('display')).toBe('none');
    });

    it('mostra a atividade complementar quando o tipo de atendimento já vem marcado', () => {
        setBody(document, page());
        $('#Classroom_complementary_activity').prop('checked', true);
        initClassroomForm(/** @type {HTMLElement} */ (document.getElementById('root')), makeConfig());

        expect($('#complementary_activity').css('display')).not.toBe('none');
    });

    it('cria o diálogo do jQuery UI com os botões do config', () => {
        mount();

        expect(dialog.options.autoOpen).toBe(false);
        expect(dialog.options.modal).toBe(true);
        expect(dialog.options.buttons.map((/** @type {{ text: string }} */ button) => button.text)).toEqual([
            'Criar',
            'Cancelar',
        ]);
    });
});

describe('classroom/form.js: campos que reagem a outros campos', () => {
    it('mediação presencial pede o local diferenciado; outra mediação o esconde e limpa', () => {
        mount();

        $('#Classroom_pedagogical_mediation_type').val('1').trigger('change');
        expect($('#diff_location_container').css('display')).not.toBe('none');

        $('#Classroom_diff_location').val('0');
        $('#Classroom_pedagogical_mediation_type').val('3').trigger('change');
        expect($('#diff_location_container').css('display')).toBe('none');
        expect($('#Classroom_diff_location').val()).toBe('');
    });

    it('o AEE desmarca os outros tipos de atendimento e vice-versa; a atividade complementar mostra o seu tipo', () => {
        mount();

        $('#Classroom_complementary_activity').prop('checked', true).trigger('change');
        expect($('#complementary_activity').css('display')).not.toBe('none');

        $('#Classroom_aee').prop('checked', true).trigger('change');
        expect($('#Classroom_complementary_activity').prop('checked')).toBe(false);
        expect($('#Classroom_schooling').prop('checked')).toBe(false);

        $('#Classroom_schooling').prop('checked', true).trigger('change');
        expect($('#Classroom_aee').prop('checked')).toBe(false);
        expect($('#complementary_activity').css('display')).toBe('none');
    });

    it('o tipo de curso mostra o eixo (qualificação) e a carga horária (técnico e qualificação) e marca o rótulo', () => {
        mount();

        $('#Classroom_course').val('1').trigger('change');
        expect($('.js-qualification-course-axis').css('display')).toBe('none');
        expect($('.js-total-course-hours').css('display')).not.toBe('none');
        expect($('.js-total-course-hours label').hasClass('t-field-text__label--required')).toBe(true);

        $('#Classroom_course').val('2').trigger('change');
        expect($('.js-qualification-course-axis').css('display')).not.toBe('none');
        expect($('.js-qualification-course-axis label').hasClass('t-field-text__label--required')).toBe(true);

        $('#Classroom_total_course_hours').val('300');
        $('#Classroom_course').val('').trigger('change');
        expect($('#Classroom_total_course_hours').val()).toBe('');
    });

    it('escolher o curso profissional preenche o eixo e a carga horária mínima', () => {
        mount();

        $('#Classroom_edcenso_professional_education_course_fk').val('9').trigger('change');

        expect($('#Classroom_qualification_course_axis_code').val()).toBe('5');
        expect($('#qualification_course_axis_display').val()).toBe('Eixo Saude');
        expect($('#Classroom_total_course_hours').val()).toBe('1200');
    });

    it('a etapa multisseriada mostra "Educação Conectada"; fora dela esconde e desmarca', () => {
        mount();

        $('#Classroom_edcenso_stage_vs_modality_fk').val('67').trigger('change');
        expect($('#prosic-container').css('display')).not.toBe('none');
        expect($('#Classroom_is_prosic').prop('checked')).toBe(true);

        $('#Classroom_edcenso_stage_vs_modality_fk').val('14').trigger('change');
        expect($('#prosic-container').css('display')).toBe('none');
        expect($('#Classroom_is_prosic').prop('checked')).toBe(false);
    });

    it('a alternância aparece fora das etapas restritas; nelas esconde e limpa', () => {
        mount();

        $('#Classroom_edcenso_stage_vs_modality_fk').val('14').trigger('change');
        expect($('#turma-alternancia-container').css('display')).not.toBe('none');

        $('#Classroom_is_alternance').val('1');
        $('#Classroom_edcenso_stage_vs_modality_fk').val('1').trigger('change');
        expect($('#turma-alternancia-container').css('display')).toBe('none');
        expect($('#Classroom_is_alternance').val()).toBe('');
    });

    it('a capacidade aceita só dígitos; com dígitos, tira a mensagem de erro', () => {
        mount();

        $('#Classroom_capacity').val('3a0').trigger('input');
        expect($('#Classroom_capacity').val()).toBe('30');
        expect($('.capacity-error')).toHaveLength(1);

        $('#Classroom_capacity').trigger('input');
        expect($('.capacity-error')).toHaveLength(0);
    });
});

describe('classroom/form.js: turno', () => {
    it('a troca de turno pede os horários e preenche entrada e saída (5 primeiros caracteres)', async () => {
        respond({ [DEFAULT_UPDATETIME]: { first: '07:30:00', last: '11:45:00' } });
        mount();
        mockedPost.mockClear();

        $('#Classroom_turn').val('M').trigger('change');
        await flush();

        expect(mockedPost).toHaveBeenCalledWith(url(DEFAULT_UPDATETIME), { Classroom: { turn: 'M' } });
        expect($('#Classroom_initial_time').val()).toBe('07:30');
        expect($('#Classroom_final_time').val()).toBe('11:45');
    });

    it('horário nulo deixa o campo como está, e a falha do pedido não muda nada', async () => {
        respond({ [DEFAULT_UPDATETIME]: { first: null, last: '18:00:00' } });
        mount();
        $('#Classroom_initial_time').val('08:00');
        $('#Classroom_final_time').val('12:00');

        $('#Classroom_turn').val('T').trigger('change');
        await flush();
        expect($('#Classroom_initial_time').val()).toBe('08:00');
        expect($('#Classroom_final_time').val()).toBe('18:00');

        respond({ [DEFAULT_UPDATETIME]: new Error('falhou') });
        $('#Classroom_turn').val('M').trigger('change');
        await flush();
        expect($('#Classroom_final_time').val()).toBe('18:00');
    });
});

describe('classroom/form.js: troca de etapa', () => {
    it('a etapa já escolhida na edição busca os componentes e os calendários ao abrir', async () => {
        respond({ [DEFAULT_UPDATEDISCIPLINESANDCALENDARS]: STAGE_RESPONSE });
        mount({ preselect: '14' });
        await flush();

        expect(mockedPost).toHaveBeenCalledWith(url(DEFAULT_UPDATEDISCIPLINESANDCALENDARS), { id: '14' });
        expect(
            $('#Disciplines option')
                .map((_, option) => option.textContent)
                .get(),
        ).toEqual(['Fisica', 'Quimica & Cia']);
    });

    it('sem etapa escolhida não pede nada de etapa (só a estrutura de avaliação)', () => {
        mount();

        const routes = mockedPost.mock.calls.map((call) => call[0]);
        expect(routes).toEqual([url(DEFAULT_GETGRADESRULESCLASSROOM)]);
    });

    it('preenche os componentes (texto, sem HTML) e os calendários, e esconde o aviso de matriz', async () => {
        respond({
            [DEFAULT_UPDATEDISCIPLINESANDCALENDARS]: {
                disciplines: [{ id: '10', name: '<img src=x onerror=alert(1)>' }],
                calendars: STAGE_RESPONSE.calendars,
            },
        });
        mount();

        $('#Classroom_edcenso_stage_vs_modality_fk').val('14').trigger('change');
        await flush();

        expect($('#Disciplines img')).toHaveLength(0);
        expect($('#Disciplines option').text()).toBe('<img src=x onerror=alert(1)>');
        expect($('#Disciplines option').val()).toBe('10');
        expect($('.no-curricular-matrix-error').css('display')).toBe('none');
        expect(
            $('#Calendars option')
                .map((_, option) => option.textContent)
                .get(),
        ).toEqual(['Selecione um Calendário', 'Calendario 2026', 'Outro']);
        // selectedOption vazio: o primeiro (o texto "Selecione...") fica marcado
        expect($('#Calendars').val()).toBe('');
    });

    it('com `selectedOption`, marca o calendário da turma', async () => {
        respond({ [DEFAULT_UPDATEDISCIPLINESANDCALENDARS]: STAGE_RESPONSE });
        mount();
        $('#Calendars').attr('selectedOption', '4');

        $('#Classroom_edcenso_stage_vs_modality_fk').val('14').trigger('change');
        await flush();

        expect($('#Calendars').val()).toBe('4');
    });

    it('desabilita a etapa e mostra o carregamento enquanto espera, e volta ao normal depois', async () => {
        /** @type {(value: unknown) => void} */
        let resolve = () => {};
        mockedPost.mockImplementation((target) =>
            target === url(DEFAULT_UPDATEDISCIPLINESANDCALENDARS)
                ? new Promise((done) => {
                      resolve = done;
                  })
                : Promise.resolve(null),
        );
        mount();

        $('#Classroom_edcenso_stage_vs_modality_fk').val('14').trigger('change');
        expect($('#Classroom_edcenso_stage_vs_modality_fk').prop('disabled')).toBe(true);
        expect($('.loading-disciplines').css('display')).toBe('inline-block');

        resolve(STAGE_RESPONSE);
        await flush();
        expect($('#Classroom_edcenso_stage_vs_modality_fk').prop('disabled')).toBe(false);
        expect($('.loading-disciplines').css('display')).toBe('none');
    });

    it('um campo `.disabled-field` continua desabilitado depois da resposta', async () => {
        respond({ [DEFAULT_UPDATEDISCIPLINESANDCALENDARS]: STAGE_RESPONSE });
        mount();
        $('#Classroom_edcenso_stage_vs_modality_fk').addClass('disabled-field').val('14').trigger('change');
        await flush();

        expect($('#Classroom_edcenso_stage_vs_modality_fk').prop('disabled')).toBe(true);
    });

    it('na troca remove só os itens criados nesta sessão (.li-discipline) que a etapa nova não tem', async () => {
        respond({ [DEFAULT_UPDATEDISCIPLINESANDCALENDARS]: STAGE_RESPONSE });
        mount();
        $('#DisciplinesWithoutInstructors').append(
            '<li class="li-discipline" discipline="10"></li><li class="li-discipline" discipline="99"></li>',
        );

        $('#Classroom_edcenso_stage_vs_modality_fk').val('14').trigger('change');
        await flush();

        expect($('li.li-discipline[discipline="10"]')).toHaveLength(1);
        expect($('li.li-discipline[discipline="99"]')).toHaveLength(0);
        // o item que veio do servidor (sem a classe) fica
        expect($('li[discipline="3"]')).toHaveLength(1);
    });

    it('sem matriz curricular, mostra o aviso e esvazia componentes, itens criados e a lista sem instrutores', async () => {
        respond({ [DEFAULT_UPDATEDISCIPLINESANDCALENDARS]: { disciplines: [], calendars: [] } });
        mount();
        $('#Calendars').append('<option value="9">x</option>');

        $('#Classroom_edcenso_stage_vs_modality_fk').val('14').trigger('change');
        await flush();

        expect($('.no-curricular-matrix-error').css('display')).not.toBe('none');
        expect($('#Disciplines option')).toHaveLength(0);
        expect($('#DisciplinesWithoutInstructors li')).toHaveLength(0);
        expect($('#Calendars option')).toHaveLength(0);
    });

    it('se o pedido falha, a tela fica como estava e a etapa volta a ser editável', async () => {
        respond({ [DEFAULT_UPDATEDISCIPLINESANDCALENDARS]: new Error('falhou') });
        mount();

        $('#Classroom_edcenso_stage_vs_modality_fk').val('14').trigger('change');
        await flush();

        expect($('#Disciplines option')).toHaveLength(4);
        expect($('#Classroom_edcenso_stage_vs_modality_fk').prop('disabled')).toBe(false);
    });
});

describe('classroom/form.js: estrutura de avaliação', () => {
    it('manda o id da turma da URL e preenche as regras: marcadas, o texto "Selecione" e as disponíveis', async () => {
        window.history.replaceState(null, '', '/?id=42');
        respond({
            [DEFAULT_GETGRADESRULESCLASSROOM]: {
                selected: [{ id: '1', name: 'Regra &amp; Nota' }],
                available: [{ id: '2', name: 'Outra' }],
            },
        });
        mount();
        await flush();

        expect(mockedPost).toHaveBeenCalledWith(url(DEFAULT_GETGRADESRULESCLASSROOM), { classroom_id: '42' });
        const first = document.querySelectorAll('#gradeRules')[0];
        expect(Array.from(first.querySelectorAll('option'), (option) => option.textContent)).toEqual([
            'Regra & Nota',
            'Selecione a Regra de Avaliação',
            'Outra',
        ]);
        expect(first.querySelector('option')?.selected).toBe(true);
        // só o primeiro `#gradeRules` (o das estruturas por etapa não é tocado)
        expect(document.querySelectorAll('#gradeRules')[1].querySelectorAll('option')).toHaveLength(1);
    });

    it('na criação (sem id na URL) manda classroom_id vazio', async () => {
        respond({ [DEFAULT_GETGRADESRULESCLASSROOM]: { selected: [], available: [] } });
        mount();
        await flush();

        expect(mockedPost).toHaveBeenCalledWith(url(DEFAULT_GETGRADESRULESCLASSROOM), { classroom_id: null });
    });

    it('um nome com HTML não executa nada (DOMPurify)', async () => {
        respond({
            [DEFAULT_GETGRADESRULESCLASSROOM]: {
                selected: [],
                available: [{ id: '2', name: 'ok<img src=x onerror=alert(1)>' }],
            },
        });
        mount();
        await flush();

        expect($('#gradeRules').first().find('[onerror]')).toHaveLength(0);
    });
});

describe('classroom/form.js: professores e componentes', () => {
    /**
     * Preenche o diálogo como a pessoa preencheria e clica em "Criar".
     *
     * @param {{ instructor?: string, disciplines?: string[], role?: string, regent?: boolean, name?: string }} fields
     * @returns {void}
     */
    function fillAndCreate({
        instructor = '7',
        disciplines = ['10', '11'],
        role = '1',
        regent = false,
        name = 'Carla',
    }) {
        $('#Instructors').val(instructor);
        $('#s2id_Instructors span').text(name);
        $('#Disciplines').val(disciplines);
        // os nomes do select2 acompanham os componentes escolhidos
        $('#s2id_Disciplines li').slice(disciplines.length).remove();
        $('#Role').val(role);
        $('#RegentTeacher').prop('checked', regent);
        dialog.options.buttons[0].click();
    }

    it('o botão abre o diálogo e zera os campos dele', () => {
        mount();
        $('#Role').val('1');

        $('#newDiscipline').trigger('click');

        expect(dialog.commands).toEqual(['open']);
        expect($('#Role').val()).toBe('');
    });

    it('adiciona um professor novo com os componentes escolhidos: lista, estado e fechamento do diálogo', () => {
        const { config } = mount();

        fillAndCreate({ regent: false });

        const item = $('#DisciplinesWithInstructors > li[instructor="7"]');
        expect(item).toHaveLength(1);
        expect(item.find('> span').first().text()).toBe('Carla');
        expect(
            item
                .find('li.li-discipline')
                .map((_, el) => $(el).attr('discipline'))
                .get(),
        ).toEqual(['10', '11']);
        expect(config.teachingData?.at(-1)).toEqual({
            Instructor: '7',
            Classroom: null,
            Role: '1',
            ContractType: '',
            RegentTeacher: 0,
            Disciplines: ['10', '11'],
        });
        expect(config.disciplines).toMatchObject({ 10: 1, 11: 1 });
        expect(dialog.commands).toEqual(['close']);
    });

    it('um professor regente ganha o rótulo "(Regente)" e o botão de excluir com regent="1"', () => {
        mount({ config: { ...makeConfig(), teachingData: [], disciplines: {} } });
        $('#DisciplinesWithInstructors').empty();

        fillAndCreate({ regent: true });

        const item = $('#DisciplinesWithInstructors > li[instructor="7"]');
        expect(item.find('> span').eq(1).text()).toBe(' (Regente)');
        expect(item.find('> a.deleteTeachingData').attr('regent')).toBe('1');
    });

    it('o nome do professor e dos componentes entra como texto (sem executar HTML)', () => {
        mount();
        $('#s2id_Disciplines li').first().text('<b>x</b>');

        fillAndCreate({ name: '<img src=x onerror=alert(1)>' });

        const item = $('#DisciplinesWithInstructors > li[instructor="7"]');
        expect(item.find('img')).toHaveLength(0);
        expect(item.find('b')).toHaveLength(0);
        expect(item.find('> span').first().text()).toBe('<img src=x onerror=alert(1)>');
        expect(item.find('li').first().text()).toBe('<b>x</b>');
    });

    it('acrescenta componentes a um professor que já está na lista, sem duplicar e sem mudar o cargo', () => {
        const { config } = mount();

        fillAndCreate({ instructor: '5', disciplines: ['2', '10'], name: 'Ana' });

        const item = $('#DisciplinesWithInstructors > li[instructor="5"]');
        expect(item).toHaveLength(1);
        // o 2 já estava com ele (não duplica); o 10 é novo
        expect(item.find('li[discipline="2"]')).toHaveLength(1);
        expect(item.find('li[discipline="10"]')).toHaveLength(1);
        expect(config.teachingData?.[0].Disciplines).toEqual([1, 2, '10']);
        expect(config.disciplines).toMatchObject({ 2: 1, 10: 1 });
    });

    it('sem professor, os componentes vão para a lista "sem instrutores" (sem duplicar) com valor 2', () => {
        const { config } = mount();

        fillAndCreate({ instructor: '', role: '', disciplines: ['3', '10'] });

        expect($('#DisciplinesWithoutInstructors li[discipline="3"]')).toHaveLength(1);
        expect($('#DisciplinesWithoutInstructors li[discipline="10"]')).toHaveLength(1);
        expect(config.disciplines).toMatchObject({ 3: 2, 10: 2 });
        expect(config.teachingData).toHaveLength(2);
    });

    it('professor sem cargo (ou cargo sem professor) não cria e mostra "Selecione um cargo"', () => {
        const { config } = mount();

        fillAndCreate({ role: '' });

        expect(document.getElementById('Role_error')?.textContent).toBe('Selecione um cargo');
        expect(config.teachingData).toHaveLength(2);
        expect(dialog.commands).toEqual([]);

        // ao cancelar, a mensagem sai
        dialog.options.buttons[1].click();
        expect(document.getElementById('Role_error')).toBeNull();
        expect(dialog.commands).toEqual(['close']);
    });

    it('a pessoa vê o campo "Regente" só para o cargo Docente e com menos de dois regentes', () => {
        mount();
        // a tela tem dois regentes (.regent-teacher): o campo não aparece
        $('#Role').val('1').trigger('change');
        expect($('.regent-teacher-container').css('display')).toBe('none');

        // excluir o professor regente (regent="1") baixa o contador: o campo passa a aparecer
        $('li[instructor="6"] > a.deleteTeachingData').trigger('click');
        $('#Role').val('1').trigger('change');
        expect($('.regent-teacher-container').css('display')).not.toBe('none');

        $('#Role').val('2').trigger('change');
        expect($('.regent-teacher-container').css('display')).toBe('none');
    });

    it('o segundo regente esconde o campo "Regente" e desmarca a caixa', () => {
        mount();
        $('li[instructor="6"] > a.deleteTeachingData').trigger('click');
        $('#Role').val('1').trigger('change');
        expect($('.regent-teacher-container').css('display')).not.toBe('none');

        fillAndCreate({ regent: true });

        expect($('.regent-teacher-container').css('display')).toBe('none');
        expect($('#RegentTeacher').prop('checked')).toBe(false);
    });

    it('excluir um componente de um professor: some da lista, o mapa vai a 0 e o professor fica', () => {
        const { config } = mount();

        $('li[instructor="5"] li[discipline="1"] a.deleteTeachingData').trigger('click');

        expect($('li[instructor="5"] li[discipline="1"]')).toHaveLength(0);
        expect(config.teachingData?.[0].Disciplines).toEqual([2]);
        expect(config.disciplines?.['1']).toBe(0);
        expect($('li[instructor="5"]')).toHaveLength(1);
    });

    it('excluir o último componente do professor tira o professor também e decrementa o contador de regentes (#1561)', () => {
        const { config } = mount();

        $('li[instructor="6"] li[discipline="4"] a.deleteTeachingData').trigger('click');

        expect($('li[instructor="6"]')).toHaveLength(0);
        expect(config.teachingData?.map((entry) => entry.Instructor)).toEqual([5]);
        // o contador caiu para 1: o campo "Regente" volta a aparecer para cargo Docente
        $('#Role').val('1').trigger('change');
        expect($('.regent-teacher-container').css('display')).not.toBe('none');
    });

    it('excluir o professor tira o item e zera todos os componentes dele do estado (#1545)', () => {
        const { config } = mount();

        $('li[instructor="5"] > a.deleteTeachingData').trigger('click');

        expect($('li[instructor="5"]')).toHaveLength(0);
        expect(config.teachingData?.map((entry) => entry.Instructor)).toEqual([6]);
        expect(config.disciplines?.['1']).toBe(0);
        expect(config.disciplines?.['2']).toBe(0);
    });

    it('excluir um componente sem professor o tira da lista e do mapa', () => {
        const { config } = mount();

        $('#DisciplinesWithoutInstructors li[discipline="3"] a.deleteTeachingData').trigger('click');

        expect($('#DisciplinesWithoutInstructors li')).toHaveLength(0);
        expect(config.disciplines?.['3']).toBe(0);
    });

    it('o ENTER no diálogo é cancelado', () => {
        mount();
        const event = $.Event('keypress', { keyCode: 13 });

        $('#Role').trigger(event);

        expect(event.isDefaultPrevented()).toBe(true);
    });
});

describe('classroom/form.js: validação dos campos', () => {
    it('o nome vai para maiúsculas; inválido mostra o erro e válido o tira', () => {
        mount();

        $('#Classroom_name').val('turma a1').trigger('focusout');
        expect($('#Classroom_name').val()).toBe('TURMA A1');
        expect(document.getElementById('Classroom_name_error')).toBeNull();

        $('#Classroom_name').val('ab!').trigger('focusout');
        expect(document.getElementById('Classroom_name_error')?.textContent).toContain('Tamanho mínimo: 4.');
        // o texto digitado continua na tela (o legado limpava só o atributo)
        expect($('#Classroom_name').val()).toBe('AB!');
    });

    it('horário inicial válido grava hora e minuto arredondado a 5 com zero à esquerda (#1533)', () => {
        mount();

        $('#Classroom_initial_time').val('07:48').trigger('focusout');
        expect($('#Classroom_initial_hour').attr('value')).toBe('07');
        expect($('#Classroom_initial_minute').attr('value')).toBe('45');

        $('#Classroom_initial_time').val('07:07').trigger('focusout');
        expect($('#Classroom_initial_minute').attr('value')).toBe('05');

        $('#Classroom_initial_time').val('07:03').trigger('focusout');
        expect($('#Classroom_initial_minute').attr('value')).toBe('00');
    });

    it('horário inválido limpa os campos ocultos e mostra o erro (o texto digitado fica)', () => {
        mount();
        $('#Classroom_initial_hour').attr('value', '07');

        $('#Classroom_initial_time').val('99:99').trigger('focusout');

        expect($('#Classroom_initial_hour').attr('value')).toBe('');
        expect(document.getElementById('Classroom_initial_time_error')?.textContent).toBe(
            'O horário deve ser válido e inferior ao horário final.',
        );
        expect($('#Classroom_initial_time').val()).toBe('99:99');
    });

    it('o horário final tem de ser maior que o inicial', () => {
        mount();
        $('#Classroom_initial_time').val('10:00');

        $('#Classroom_final_time').val('09:00').trigger('focusout');
        expect(document.getElementById('Classroom_final_time_error')?.textContent).toBe(
            'O horário deve ser válido e superior ao horário inicial.',
        );

        $('#Classroom_final_time').val('11:20').trigger('focusout');
        expect(document.getElementById('Classroom_final_time_error')).toBeNull();
        expect($('#Classroom_final_hour').attr('value')).toBe('11');
        expect($('#Classroom_final_minute').attr('value')).toBe('20');
    });

    it('o campo de horário tem a máscara 99:99', () => {
        mount();

        expect($.data($('#Classroom_initial_time')[0], 'mask')).toBeDefined();
        expect($.data($('#Classroom_final_time')[0], 'mask')).toBeDefined();
    });

    it('dias da semana: sem nenhum marcado mostra o erro; marcar tira', () => {
        mount();

        $('#Classroom_week_days').trigger('focusout');
        expect(document.getElementById('Classroom_week_days_error')?.textContent).toBe('Escolha ao menos um dia.');

        $('#Classroom_week_days_monday').prop('checked', true).trigger('change');
        expect(document.getElementById('Classroom_week_days_error')).toBeNull();

        $('#Classroom_week_days_monday').prop('checked', false).trigger('change');
        expect(document.getElementById('Classroom_week_days_error')).not.toBeNull();
    });
});

describe('classroom/form.js: salvar', () => {
    /** @returns {void} */
    function fillRequired() {
        $('#Classroom_name').val('TURMA 1');
        $('#Classroom_modality').val('1');
        $('#Classroom_edcenso_stage_vs_modality_fk').val('14');
        $('#Classroom_initial_time').val('08:00');
        $('#Classroom_final_time').val('12:00');
        $('#Classroom_week_days_monday').prop('checked', true);
        $('#Classroom_pedagogical_mediation_type').val('3');
        $('#Classroom_schooling').prop('checked', true);
    }

    it('com campos obrigatórios vazios, mostra as mensagens agregadas em .classroom-alert e não envia', () => {
        const submit = vi.spyOn(HTMLFormElement.prototype, 'submit').mockImplementation(() => {});
        mount();

        $('.save-classroom').trigger('click');

        const alert = $('.classroom-alert');
        expect(alert.hasClass('alert-error')).toBe(true);
        expect(alert.css('display')).not.toBe('none');
        expect(alert.html()).toBe(
            'Campo <b>Nome</b> é obrigatório.<br>' +
                'Campo <b>Modalidade</b> é obrigatório.<br>' +
                'Campo <b>Etapa de Ensino</b> é obrigatório.<br>' +
                'Campo <b>Horário Inicial</b> é obrigatório.<br>' +
                'Campo <b>Horário Final</b> é obrigatório.<br>' +
                'Campo <b>Dias da semana</b> é obrigatório. Selecione ao menos um dia.<br>' +
                'Campo <b>Tipo de Mediação Didático-Pedagógica</b> é obrigatório.<br>' +
                'Campo <b>Tipos de Atendimento</b> é obrigatório. Selecione ao menos uma opção.<br>',
        );
        expect(submit).not.toHaveBeenCalled();
    });

    it('mediação presencial exige o local diferenciado; atividade complementar exige o tipo', () => {
        mount();
        fillRequired();
        $('#Classroom_pedagogical_mediation_type').val('1');
        $('#Classroom_complementary_activity').prop('checked', true);
        $('#Classroom_complementary_activity_type_1').val([]);

        $('.save-classroom').trigger('click');

        const text = $('.classroom-alert').text();
        expect(text).toContain('Local de Funcionamento Diferenciado é obrigatório.');
        expect(text).toContain('Atividades Complementares é obrigatório.');
    });

    it('curso de qualificação: eixo de 1 a 99 e carga horária entre 160 e 800', () => {
        const submit = vi.spyOn(HTMLFormElement.prototype, 'submit').mockImplementation(() => {});
        mount();
        fillRequired();
        $('#Classroom_course').val('2').trigger('change');
        $('#Classroom_total_course_hours').val('100');

        $('.save-classroom').trigger('click');
        let text = $('.classroom-alert').text();
        expect(text).toContain('Eixo do curso de qualificação profissional é obrigatório, com limite de 2 dígitos.');
        expect(text).toContain(
            'Carga horária total do curso deve ter entre 160 e 800 horas para curso de qualificação profissional.',
        );

        $('#Classroom_qualification_course_axis_code').val('5');
        $('#Classroom_total_course_hours').val('400');
        $('.save-classroom').trigger('click');
        expect($('.classroom-alert').css('display')).toBe('none');
        expect(submit).toHaveBeenCalledTimes(1);
    });

    it('curso técnico: respeita a carga mínima do curso e o máximo de 2000 horas', () => {
        mount();
        fillRequired();
        $('#Classroom_course').val('1').trigger('change');
        $('#Classroom_edcenso_professional_education_course_fk').val('9');

        $('#Classroom_total_course_hours').val('1000');
        $('.save-classroom').trigger('click');
        expect($('.classroom-alert').text()).toContain('deve ser no mínimo 1200 horas para o curso selecionado.');

        $('#Classroom_total_course_hours').val('2500');
        $('.save-classroom').trigger('click');
        expect($('.classroom-alert').text()).toContain('deve ter no máximo 2000 horas para curso técnico.');

        $('#Classroom_total_course_hours').val('abc');
        $('.save-classroom').trigger('click');
        expect($('.classroom-alert').text()).toContain('é obrigatório, com limite de 4 dígitos.');
    });

    it('sem erro: esconde o aviso, preenche #teachingData e #disciplines, reabilita os campos e envia', () => {
        const submit = vi.spyOn(HTMLFormElement.prototype, 'submit').mockImplementation(() => {});
        const { config } = mount();
        fillRequired();
        $('.classroom-alert').show();
        $('#Classroom_name').prop('disabled', true);
        $('#Classroom_modality').prop('disabled', true);

        $('.save-classroom').trigger('click');

        expect($('.classroom-alert').css('display')).toBe('none');
        expect($('#teachingData').val()).toBe(JSON.stringify(config.teachingData));
        expect($('#disciplines').val()).toBe(JSON.stringify(config.disciplines));
        expect($('#Classroom_name').prop('disabled')).toBe(false);
        expect($('#Classroom_modality').prop('disabled')).toBe(false);
        expect(submit).toHaveBeenCalledTimes(1);
    });

    it('os professores e componentes adicionados vão no envio', () => {
        vi.spyOn(HTMLFormElement.prototype, 'submit').mockImplementation(() => {});
        mount({ config: { ...makeConfig(), teachingData: [], disciplines: {} } });
        $('#DisciplinesWithInstructors').empty();
        fillRequired();
        $('#Instructors').val('7');
        $('#Disciplines').val(['10']);
        $('#s2id_Disciplines li').slice(1).remove();
        $('#Role').val('1');
        dialog.options.buttons[0].click();

        $('.save-classroom').trigger('click');

        expect(JSON.parse(String($('#teachingData').val()))).toEqual([
            { Instructor: '7', Classroom: null, Role: '1', ContractType: '', RegentTeacher: 0, Disciplines: ['10'] },
        ]);
        expect(JSON.parse(String($('#disciplines').val()))).toEqual({ 10: 1 });
    });
});

describe('classroom/form.js: delegação a partir do root', () => {
    it('não escuta eventos fora do root', () => {
        mount();
        $(document.body).append('<input class="js-capacity" id="outside" value="1a">');

        $('#outside').trigger('input');

        expect($('#outside').val()).toBe('1a');
    });
});
