import $ from 'jquery';
import { html, raw } from '../../core/html.js';
import { post } from '../../core/http.js';
import { onPage } from '../../core/page.js';
import { url } from '../../core/url.js';
import { DEFAULT_CLASSDAYS, DEFAULT_GETCLASSROOMS } from '../../routes/classdiary.js';

/**
 * Cartão de turma da etapa maior retornado por `DefaultController::actionGetClassrooms`.
 *
 * @typedef {object} MajorClassroomCard
 * @property {number | string} id
 * @property {number | string} stage_fk
 * @property {number | string | null} [edcenso_discipline_fk]
 * @property {string | null} [discipline_name]
 * @property {string} name
 * @property {string} stage_name
 */

/**
 * Cartão de turma da etapa menor retornado por `DefaultController::actionGetClassrooms`.
 *
 * @typedef {object} MinorClassroomCard
 * @property {number | string} id
 * @property {number | string} stage_fk
 * @property {string} name
 * @property {string} stage_name
 */

/**
 * Resposta de `DefaultController::actionGetClassrooms`.
 *
 * @typedef {object} ClassroomsResponse
 * @property {boolean} [valid]
 * @property {MajorClassroomCard[]} [classrooms]
 * @property {MinorClassroomCard[]} [minorSchoolingClassroom]
 */

/**
 * Monta o cartão HTML (escapado) de uma turma da etapa maior com link para `classDays`.
 *
 * @param {MajorClassroomCard} element
 * @returns {string}
 */
export function majorClassroomCard(element) {
    const href = url(DEFAULT_CLASSDAYS, {
        classroomFk: element.id,
        stageFk: element.stage_fk,
        disciplineFk: element.edcenso_discipline_fk ?? '',
        disciplineName: element.discipline_name ?? '',
        classroomName: element.name,
    });

    // prettier-ignore
    return html`<div class="column clearfix no-grow"><a href="${href}" class="t-cards"><div class="t-cards-content"><div class="t-tag-primary">${element.discipline_name ?? ''}</div><div class="t-cards-title">${element.name}</div><div class="t-cards-text clear-margin--left">${element.stage_name}</div></div></a></div>`;
}

/**
 * Monta o cartão HTML (escapado) de uma turma da etapa menor com link para `classDays`.
 * Preserva `disciplineFk=''` literal do legado (o servidor ignora na etapa menor).
 *
 * @param {MinorClassroomCard} element
 * @returns {string}
 */
export function minorClassroomCard(element) {
    const href = url(DEFAULT_CLASSDAYS, {
        classroomFk: element.id,
        stageFk: element.stage_fk,
        disciplineFk: "''",
        disciplineName: '',
        classroomName: element.name,
    });

    // prettier-ignore
    return html`<div class="column clearfix no-grow"><a href="${href}" class="t-cards"><div class="t-cards-content"><div class="t-cards-title">${element.name}</div><div class="t-cards-text clear-margin--left">${element.stage_name}</div></div></a></div>`;
}

/**
 * Página inicial do Diário de Classe (`classdiary/default/index`):
 * carrega os cartões de turmas da etapa maior e menor do usuário.
 *
 * @param {HTMLElement} root elemento raiz `[data-page="classdiary/index"]`
 * @returns {void}
 */
export function initClassdiaryIndex(root) {
    const $root = $(root);
    const classroomsContainer = $root.find('.js-add-classrooms-cards');

    /**
     * @param {string} discipline
     * @returns {Promise<void>}
     */
    async function renderClassroomsCards(discipline) {
        /** @type {ClassroomsResponse} */
        let result;
        try {
            result = /** @type {ClassroomsResponse} */ (
                await post(url(DEFAULT_GETCLASSROOMS), { discipline })
            );
        } catch {
            return; // o core/http já exibe o toast de erro
        }

        if (!result || typeof result !== 'object') {
            return;
        }

        const major = Array.isArray(result.classrooms) ? result.classrooms : [];
        const minor = Array.isArray(result.minorSchoolingClassroom) ? result.minorSchoolingClassroom : [];
        const cards = [
            ...major.map((element) => raw(majorClassroomCard(element))),
            ...minor.map((element) => raw(minorClassroomCard(element))),
        ];

        // Comportamento preservado do legado: faz append sem limpar o contêiner.
        classroomsContainer.append(html`${cards}`);
    }

    // Comportamento preservado do legado: mantém o listener em `.js-select-disciplines` (seletor ausente na view atual).
    $root.on('change', '.js-select-disciplines', (event) => {
        const value = $(event.currentTarget).val();
        void renderClassroomsCards(typeof value === 'string' ? value : '');
    });

    const initialDiscipline = $root.find('.js-select-disciplines').val();
    void renderClassroomsCards(typeof initialDiscipline === 'string' ? initialDiscipline : '');
}

onPage('classdiary/index', (root) => initClassdiaryIndex(root));
