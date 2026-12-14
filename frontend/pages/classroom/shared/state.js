// Estado do formulário da turma: os professores e os componentes curriculares que a pessoa monta na aba "Instrutores".
// Antes eram as globais `teachingData`, `disciplines` e `RegentTeacherCount` do `js/classroom/form/functions.js`; agora
// moram numa closure criada por `createFormState` e só saem dela por função. Nada aqui mexe no DOM.
//
// Os algoritmos são o do legado, inclusive o que parece defeito (veja `removeInstructor`).

/**
 * Um professor da turma, no formato que o servidor lê em `teachingData` (`Classroom::saveTeachingData`).
 *
 * @typedef {object} TeachingEntry
 * @property {string | number} Instructor id do professor
 * @property {unknown} [Inep]
 * @property {unknown} [Classroom]
 * @property {unknown} Role cargo
 * @property {unknown} ContractType tipo de contrato
 * @property {string | number} RegentTeacher `1` se é regente
 * @property {Array<string | number>} Disciplines ids dos componentes que ele leciona
 */

/**
 * Quais componentes a turma tem: id do componente para `0` (sem ninguém), `1` (com professor) ou `2` (sem professor).
 *
 * @typedef {Record<string, number>} DisciplineFlags
 */

/**
 * Configuração que a view entrega (`TFrontend::jsonScript('classroom-form-config', ...)`).
 *
 * @typedef {object} ClassroomFormConfig
 * @property {TeachingEntry[]} [teachingData]
 * @property {DisciplineFlags} [disciplines]
 * @property {Record<string, string>} [disciplinesLabels] nome de cada componente (sem consumidor vivo hoje)
 * @property {Record<string, string>} [teachingDataNames] nome de cada professor (sem consumidor vivo hoje)
 * @property {string[]} [multiStages] etapas que permitem o campo "Educação Conectada"
 * @property {number[]} [alternanciaRestrictedStages] etapas que escondem o campo "Turma de alternância"
 * @property {string} [btnCreate] texto do botão que confirma o diálogo de professor
 * @property {string} [btnCancel] texto do botão que cancela o diálogo
 */

/**
 * O que os módulos de `shared/` recebem de `form.js`: a página, o diálogo de professor (que o jQuery UI tira de dentro da
 * página, ver `teaching.js`), o estado e a configuração.
 *
 * @typedef {object} FormContext
 * @property {JQuery} $root o `[data-page="classroom/form"]` (contém o formulário e os modais)
 * @property {JQuery} $dialog o `#teachingdata-dialog-form`, capturado antes de o jQuery UI o mover
 * @property {FormState} state
 * @property {ClassroomFormConfig} config
 */

/**
 * Compara ids como o `==` do legado comparava (`"5" == 5`): os ids chegam do servidor como número ou como texto, e dos
 * atributos do DOM sempre como texto.
 *
 * @param {unknown} a
 * @param {unknown} b
 * @returns {boolean}
 */
export function sameId(a, b) {
    return String(a) === String(b);
}

/**
 * @typedef {object} FormState
 * @property {TeachingEntry[]} teachingData a lista viva de professores (mutada no lugar)
 * @property {DisciplineFlags} disciplines o mapa vivo de componentes (mutado no lugar)
 * @property {(instructor: string | number) => TeachingEntry | undefined} getTeachingData
 * @property {(instructor: string | number) => void} removeInstructor
 * @property {(instructor: string | number, discipline: string | number) => void} removeDiscipline
 * @property {() => number} getRegentCount
 * @property {() => void} addRegent
 * @property {() => void} removeRegent
 */

/**
 * Cria o estado do formulário. `teachingData` e `disciplines` são usados como vieram do servidor (a mesma referência),
 * porque o envio os serializa com `JSON.stringify` e o formato (lista ou mapa) importa para o servidor.
 *
 * @param {ClassroomFormConfig} config
 * @param {number} regentCount quantos regentes a lista já tem na tela (`.regent-teacher`)
 * @returns {FormState}
 */
export function createFormState(config, regentCount) {
    /** @type {TeachingEntry[]} */
    const teachingData = Array.isArray(config.teachingData) ? config.teachingData : [];
    /** @type {DisciplineFlags} */
    const disciplines = config.disciplines !== null && typeof config.disciplines === 'object' ? config.disciplines : {};
    let regents = regentCount;

    /**
     * @param {string | number} instructor
     * @returns {TeachingEntry | undefined}
     */
    function getTeachingData(instructor) {
        return teachingData.find((entry) => sameId(entry.Instructor, instructor));
    }

    /**
     * Tira o componente da lista do professor. Se nenhum OUTRO professor leciona o componente, ele passa a `0` no mapa
     * (e isso vale mesmo que o professor não o tivesse: o legado fazia assim).
     *
     * @param {string | number} instructor
     * @param {string | number} discipline
     * @returns {void}
     */
    function removeDiscipline(instructor, discipline) {
        let others = 0;
        for (const entry of teachingData) {
            if (!sameId(entry.Instructor, instructor)) {
                for (const taught of entry.Disciplines) {
                    if (sameId(discipline, taught)) {
                        others++;
                    }
                }
            }
        }

        for (let i = teachingData.length; i--;) {
            if (sameId(teachingData[i].Instructor, instructor)) {
                for (let j = teachingData[i].Disciplines.length - 1; j >= 0; j--) {
                    if (sameId(teachingData[i].Disciplines[j], discipline)) {
                        teachingData[i].Disciplines.splice(j, 1);
                    }
                }

                if (others === 0) {
                    disciplines[String(discipline)] = 0;
                }
            }
        }
    }

    /**
     * Tira o professor e, um a um, os componentes dele. Preserva o legado: a lista de componentes é percorrida de frente
     * para trás enquanto `removeDiscipline` a encurta, então um componente sim, outro não, fica sem passar a `0` no
     * mapa (defeito do original, registrado no Handoff do card; não corrigido aqui).
     *
     * @param {string | number} instructor
     * @returns {void}
     */
    function removeInstructor(instructor) {
        for (let i = 0; i < teachingData.length; i++) {
            if (sameId(teachingData[i].Instructor, instructor)) {
                for (let j = 0; j < teachingData[i].Disciplines.length; j++) {
                    removeDiscipline(instructor, teachingData[i].Disciplines[j]);
                }

                teachingData.splice(i, 1);
            }
        }
    }

    return {
        teachingData,
        disciplines,
        getTeachingData,
        removeInstructor,
        removeDiscipline,
        getRegentCount: () => regents,
        addRegent: () => {
            regents++;
        },
        removeRegent: () => {
            regents--;
        },
    };
}
