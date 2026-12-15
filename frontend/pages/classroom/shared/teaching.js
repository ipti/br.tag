// Aba "Instrutores" do formulário da turma: a lista de professores e componentes (que o servidor desenha) e o diálogo
// "Adicionar componente/professor". Vem de `functions.js` (`removeTeachingData`, `addTeachingData`, ...) e de `dialogs.js`.
//
// O jQuery UI move o `#teachingdata-dialog-form` para o fim do `<body>` ao criar o diálogo (fora do `root` da página).
// Por isso os eventos do conteúdo do diálogo são ligados no próprio elemento (`ctx.$dialog`, capturado ANTES da criação)
// e os campos dele são buscados dentro dele, nunca no `root`. A lista de professores continua dentro do `root`.
import $ from 'jquery';
import { html, raw } from '../../../core/html.js';
import { clearFieldError, showFieldError } from '../../../ui/form-errors.js';

const ENTER_KEY_CODE = 13;
/** Quantos regentes uma turma pode ter. */
const MAX_REGENTS = 2;

/**
 * Valor entre aspas para um seletor de atributo (`li[instructor="5"]`).
 *
 * @param {unknown} value
 * @returns {string}
 */
function quoted(value) {
    return `"${String(value).replace(/["\\]/g, '\\$&')}"`;
}

/**
 * O `val()` de um campo como texto (`''` quando não há valor).
 *
 * @param {JQuery} field
 * @returns {string}
 */
function textValue(field) {
    const value = field.val();
    if (Array.isArray(value)) {
        return value.join(',');
    }
    return value === undefined || value === null ? '' : String(value);
}

/**
 * Tira da tela e do estado um professor e tudo o que ele leciona.
 *
 * @param {import('./state.js').FormContext} ctx
 * @param {string} instructor
 * @returns {void}
 */
function removeInstructor(ctx, instructor) {
    ctx.state.removeInstructor(instructor);
    ctx.$root.find(`li[instructor=${quoted(instructor)}]`).remove();
}

/**
 * Clique no "excluir" de um item da lista. Há três lugares onde o link pode estar (e cada um age de um jeito, como no
 * legado): um componente de um professor; o próprio professor; um componente sem professor.
 *
 * @param {import('./state.js').FormContext} ctx
 * @param {HTMLElement} link
 * @returns {void}
 */
function removeTeachingData(ctx, link) {
    const { $root, state } = ctx;
    const $link = $(link);
    /** @type {string | undefined} */
    let instructor = $link.parent().parent().parent().attr('instructor');
    const discipline = $link.parent().attr('discipline');
    const isRegent = $link.attr('regent');

    if (instructor === undefined) {
        instructor = $link.parent().attr('instructor');
        if (instructor === undefined) {
            // Componente sem professor
            state.disciplines[String(discipline)] = 0;
            $root.find(`#DisciplinesWithoutInstructors li[discipline=${quoted(discipline)}]`).remove();
        } else {
            // O professor inteiro. Só aqui o contador de regentes cai (como no legado).
            if (String(isRegent) === '1') {
                state.removeRegent();
            }
            removeInstructor(ctx, instructor);
        }
        return;
    }

    // Um componente de um professor; sem componentes, o professor sai junto.
    state.removeDiscipline(instructor, String(discipline));
    $root.find(`li[instructor=${quoted(instructor)}] li[discipline=${quoted(discipline)}]`).remove();
    const entry = state.getTeachingData(instructor);
    if (!entry || !entry.Disciplines || entry.Disciplines.length === 0) {
        const $instructorLi = $root.find(`li[instructor=${quoted(instructor)}]`);
        const isInstructorRegent =
            String(entry?.RegentTeacher) === '1' ||
            $instructorLi.hasClass('regent-teacher') ||
            String($instructorLi.children('a.deleteTeachingData').attr('regent')) === '1';
        if (isInstructorRegent) {
            state.removeRegent();
        }
        removeInstructor(ctx, instructor);
    }
}

/**
 * Lê o diálogo e acrescenta à tela e ao estado o professor e os componentes escolhidos (ou só os componentes, se não
 * houver professor).
 *
 * @param {import('./state.js').FormContext} ctx
 * @returns {void}
 */
export function addTeachingData(ctx) {
    const { $root, $dialog, state } = ctx;

    const instructorName = $dialog.find('#s2id_Instructors span').text();
    const instructorId = textValue($dialog.find('#Instructors'));
    const rawDisciplines = $dialog.find('#Disciplines').val();
    /** @type {string[]} */
    const disciplineList = Array.isArray(rawDisciplines) ? rawDisciplines.map(String) : [];
    const role = $dialog.find('#Role').val();
    const contract = $dialog.find('#ContractType').val();
    const regent = $dialog.find('#RegentTeacher').is(':checked') ? 1 : 0;
    /** @type {string[]} */
    const disciplineNameList = $dialog
        .find('#s2id_Disciplines li.select2-search-choice')
        .map((_, element) => $(element).text())
        .get();

    if (instructorId.length === 0) {
        const $without = $root.find('#DisciplinesWithoutInstructors');
        disciplineNameList.forEach((name, i) => {
            const id = disciplineList[i];
            if ($without.find(`li[discipline=${quoted(id)}]`).length === 0) {
                // O Prettier formata o HTML do template `html` e acrescentaria espaços entre os itens: não formate estes.
                // prettier-ignore
                $without.append(html`<li class="li-discipline" discipline="${id}"><span>${name}</span><a href="#" class="deleteTeachingData delete" title="Excluir"> </a> </li>`);
            }
            state.disciplines[id] = 2;
        });
    } else {
        /** @type {import('./state.js').TeachingEntry} */
        const entry = {
            Instructor: instructorId,
            Classroom: null,
            Role: role,
            ContractType: contract,
            RegentTeacher: regent,
            Disciplines: [],
        };
        const hasInstructor = $root.find(`li[instructor=${quoted(instructorId)}]`).length !== 0;
        const existing = hasInstructor ? state.getTeachingData(instructorId) : undefined;
        let regentLabel = '';

        if (!hasInstructor && regent) {
            regentLabel = ' (Regente)';
            state.addRegent();
        }

        /** @type {Array<ReturnType<typeof raw>>} */
        const newItems = [];
        disciplineNameList.forEach((name, i) => {
            const id = disciplineList[i];
            const hasDiscipline =
                $root.find(`li[instructor=${quoted(instructorId)}] li[discipline=${quoted(id)}]`).length !== 0;
            if (!hasDiscipline) {
                // prettier-ignore
                newItems.push(raw(html`<li class="li-discipline" discipline="${id}">${name}<a href="#" class="deleteTeachingData delete" title="Excluir"></a></li>`));
                if (!hasInstructor) {
                    entry.Disciplines.push(id);
                } else if (existing) {
                    existing.Disciplines.push(id);
                }
            }
            state.disciplines[id] = 1;
        });

        if (!hasInstructor) {
            state.teachingData.push(entry);
            // prettier-ignore
            $root.find('#DisciplinesWithInstructors').append(html`<li class="li-instructor" instructor="${instructorId}"><span>${instructorName}</span><span>${regentLabel}</span><a href="#" class="deleteTeachingData delete" title="Excluir" regent="${regent}"> </a><ul>${newItems}</ul></li>`);
        } else {
            $root
                .find(`#DisciplinesWithInstructors li[instructor=${quoted(instructorId)}] ul`)
                .append(html`${newItems}`);
        }
    }

    if (state.getRegentCount() === MAX_REGENTS) {
        $dialog.find('.regent-teacher-container').hide();
    }
    $dialog.find('#RegentTeacher').prop('checked', false);
}

/**
 * Cria o diálogo do jQuery UI com os botões "Criar" e "Cancelar".
 *
 * @param {import('./state.js').FormContext} ctx
 * @returns {void}
 */
function createDialog(ctx) {
    const { $dialog, config } = ctx;

    $dialog.dialog({
        autoOpen: false,
        height: 530,
        width: 402,
        modal: true,
        draggable: false,
        resizable: false,
        buttons: [
            {
                text: config.btnCreate ?? '',
                click: () => {
                    const $role = $dialog.find('#Role');
                    const role = textValue($role);
                    const instructors = textValue($dialog.find('#Instructors'));
                    if (
                        (role.length !== 0 && instructors.length !== 0) ||
                        (role.length === 0 && instructors.length === 0)
                    ) {
                        addTeachingData(ctx);
                        clearFieldError($role);
                        $dialog.dialog('close');
                    } else {
                        showFieldError($role, 'Selecione um cargo');
                    }
                },
            },
            {
                text: config.btnCancel ?? '',
                click: () => {
                    clearFieldError($dialog.find('#Role'));
                    $dialog.dialog('close');
                },
            },
        ],
    });
}

/**
 * Liga a aba de professores: exclusão na lista, diálogo, regente e o botão que abre o diálogo.
 *
 * @param {import('./state.js').FormContext} ctx
 * @returns {void}
 */
export function initTeaching(ctx) {
    const { $root, $dialog, state } = ctx;

    // O ENTER no diálogo não pode enviar nem fechar nada.
    $dialog.on('keypress', (event) => {
        if (event.keyCode === ENTER_KEY_CODE) {
            event.preventDefault();
        }
    });

    createDialog(ctx);

    // O campo "Regente" só aparece para o cargo Docente e enquanto a turma tem menos de dois regentes.
    $dialog.on('change', '#Role', (event) => {
        $dialog.find('.regent-teacher-container').hide();
        if (textValue($(event.currentTarget)) === '1' && state.getRegentCount() < MAX_REGENTS) {
            $dialog.find('.regent-teacher-container').show();
        }
    });

    $root.on('click', '.deleteTeachingData', (event) => {
        removeTeachingData(ctx, event.currentTarget);
    });

    $root.on('click', '#newDiscipline', () => {
        $dialog.find('select').val('').trigger('change');
        $dialog.dialog('open');
    });
}
