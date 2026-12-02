import $ from 'jquery';
import { HttpError, post } from '../../../core/http.js';
import { html, raw } from '../../../core/html.js';
import { sanitize } from '../../../core/sanitize.js';
import { url } from '../../../core/url.js';
import { decodeHtml, dropUndefined, filterFaults } from './legacy-helpers.js';

// O que gradesRelease e reportCard têm em comum: escolher turma e disciplina, carregar a tabela, filtrar o que se digita
// e salvar. As duas telas se diferenciam pela rota que carrega e salva, pela montagem da tabela, pelo filtro da nota e
// pelo que vai de cada aluno no corpo do salvamento (ver `GradesScreenVariant`).
//
// Tudo é delegado a partir de `root` (o contêiner da tela) e usa o `jQuery.trigger`, porque o select2 e o próprio
// carregamento das disciplinas disparam `change` por ele (com o argumento extra "saveGrades" depois de salvar).

const LOADING = '.js-grades-loading';
const CONTAINER = '.js-grades-container, .grades-buttons';
const ALERT = '.js-grades-alert';

/** Mensagem que aparece depois de salvar e recarregar a tabela. */
const SAVED_MESSAGE = 'Notas registradas com sucesso!';

/**
 * @typedef {object} GradesScreenConfig
 * @property {string} disciplinesRoute rota (`grades/default/getDisciplines` ou `grades/entry/getDisciplines`) que lista as disciplinas da turma
 */

/**
 * @typedef {object} GradesScreenVariant
 * @property {string} loadRoute rota que devolve os alunos e as notas
 * @property {string} saveRoute rota que grava
 * @property {(data: import('./grade-markup.js').GradesData) => string} buildTable HTML da tabela, a partir da resposta do servidor
 * @property {string} gradeSelector campos de nota que o filtro de digitação vigia
 * @property {(value: string) => string} filterGrade filtro de digitação desses campos
 * @property {(row: JQuery, grades: Array<Record<string, unknown>>) => Record<string, unknown>} student o que vai de cada aluno no corpo do salvamento
 */

/**
 * Lê a configuração da tela (o `jsonScript` da view).
 *
 * @param {Record<string, unknown>} config
 * @returns {GradesScreenConfig}
 */
export function readScreenConfig(config) {
    if (typeof config.disciplinesRoute !== 'string' || config.disciplinesRoute === '') {
        throw new Error('A tela de notas precisa de `disciplinesRoute` na configuração.');
    }
    return { disciplinesRoute: config.disciplinesRoute };
}

/**
 * Descarta o erro de rede que o `core/http` já mostrou (toast) e relança o que for defeito do código.
 *
 * @param {unknown} error
 * @returns {void}
 */
function ignoreHttpError(error) {
    if (!(error instanceof HttpError)) {
        throw error;
    }
}

/**
 * @param {HTMLElement} root
 * @param {GradesScreenConfig} config
 * @param {GradesScreenVariant} variant
 * @returns {void}
 */
export function initGradesScreen(root, config, variant) {
    const $root = $(root);

    /** @returns {JQuery} */
    const $classroom = () => $root.find('#classroom');
    /** @returns {JQuery} */
    const $discipline = () => $root.find('#discipline');

    /** Fica de "carregando": roda o indicador e trava a tabela. */
    function lock() {
        $root.find(LOADING).css('display', 'inline-block');
        $root.find(CONTAINER).css('overflow', 'auto').css('opacity', '0.4').css('pointer-events', 'none');
    }

    /** Libera a tabela. */
    function unlock() {
        $root.find(CONTAINER).css('overflow', 'auto').css('opacity', '1').css('pointer-events', 'auto');
    }

    $root.on('change', '#classroom', (event) => {
        const classroom = $(event.currentTarget).val();
        if (classroom === '') {
            $root.find(`${CONTAINER}, ${ALERT}`).hide();
            return;
        }
        $root.find(LOADING).css('display', 'inline-block');
        $discipline().attr('disabled', 'disabled');
        post(url(config.disciplinesRoute), { classroom: $classroom().val() })
            .then((response) => {
                if (response === '' || response === null) {
                    $discipline().html("<option value='-1'></option>").trigger('change').show();
                } else {
                    $discipline()
                        .html(html`${raw(sanitize(decodeHtml(String(response))))}`)
                        .trigger('change')
                        .show();
                }
                $root.find(LOADING).hide();
                $discipline().removeAttr('disabled');
            })
            .catch(ignoreHttpError);
    });

    $root.on('change', '#discipline', (event, triggerEvent) => {
        if ($(event.currentTarget).val() === '') {
            $root.find(`${CONTAINER}, ${ALERT}`).hide();
            return;
        }
        $root.find(ALERT).hide();
        $root.find(LOADING).css('display', 'inline-block');
        $root.find(CONTAINER).css('opacity', '0.4').css('overflow', 'auto').css('pointer-events', 'none');
        $root.find('#grades-save-button').removeClass('hide');
        post(url(variant.loadRoute), { classroom: $classroom().val(), discipline: $discipline().val() })
            .then((response) => {
                // O servidor responde `text/html`; o `core/http` já converte o JSON. Um texto que não seja JSON era um erro de
                // `JSON.parse` no legado (a tela ficava travada): aqui é o mesmo defeito, agora com a mensagem no console.
                if (response === null || typeof response !== 'object') {
                    throw new Error(`Resposta inesperada de ${variant.loadRoute}.`);
                }
                const data = /** @type {import('./grade-markup.js').GradesData} */ (response);
                if (data.valid) {
                    $root
                        .find('.js-grades-container')
                        .html(html`${raw(sanitize(variant.buildTable(data), { ADD_ATTR: ['concept', 'target'] }))}`);
                    if (triggerEvent === 'saveGrades') {
                        $root
                            .find(ALERT)
                            .removeClass('alert-error')
                            .addClass('alert-success')
                            .text(SAVED_MESSAGE)
                            .show();
                    }
                    $root.find(CONTAINER).show();
                } else {
                    $root
                        .find(ALERT)
                        .addClass('alert-error')
                        .removeClass('alert-success')
                        .text(data.message ?? '')
                        .show();
                }
                $root.find(LOADING).hide();
                unlock();
            })
            .catch(ignoreHttpError);
    });

    $root.on('click', '#save', (event) => {
        event.preventDefault();
        $root.find(ALERT).hide();

        const isConcept = $root.find('.grades-table').attr('concept') === 'C';
        const students = $root
            .find('.grades-table tbody tr')
            .map((_, rowElement) => {
                const $row = $(rowElement);
                /** @type {Array<Record<string, unknown>>} */
                const grades = [];
                $row.find(isConcept ? '.grade-concept' : '.grade').each((index, field) => {
                    grades.push({
                        value: $(field).val(),
                        // Mantido: o select do conceito final também tem a classe `grade-concept` e entra aqui como mais
                        // uma "nota", com `faults` e `givenClasses` indefinidos (que o `dropUndefined` tira do corpo).
                        faults: $(field).parent().next().children().val(),
                        givenClasses: $root.find(`.givenClasses${index}`).val(),
                    });
                });
                return variant.student($row, grades);
            })
            .get();

        lock();
        post(
            url(variant.saveRoute),
            dropUndefined({
                classroom: $classroom().val(),
                discipline: $discipline().val(),
                students,
                rule: $root.find('.grades-table').attr('concept'),
            }),
            { silent: true },
        )
            .then(() => {
                $discipline().trigger('change', ['saveGrades']);
            })
            .catch((error) => {
                ignoreHttpError(error);
                showSaveError(/** @type {HttpError} */ (error));
            });
    });

    /**
     * O servidor recusou ou falhou ao salvar (inclusive o 403 do bloqueio de lançamentos): mostra a mensagem dele, ou uma
     * padrão, na área de aviso e libera a tabela. 401 não mostra nada (a sessão expirou e o `core/http` já redirecionou).
     *
     * @param {HttpError} error
     * @returns {void}
     */
    function showSaveError(error) {
        $root.find(LOADING).css('display', 'none');
        if (error.status === 401) {
            return;
        }
        const fallback =
            error.status === 403
                ? 'Você não tem permissão para salvar as notas.'
                : 'Não foi possível salvar as notas. Verifique os dados informados.';
        const body = /** @type {{ message?: unknown } | null} */ (error.body);
        const message =
            (body && typeof body === 'object' && typeof body.message === 'string' && body.message) || fallback;
        $root.find(ALERT).removeClass('alert-success').addClass('alert-error').text(message).show();
        $root.find(CONTAINER).css('opacity', '1').css('pointer-events', 'auto');
    }

    $root.on('keyup', 'input.faults', (event) => {
        const field = /** @type {HTMLInputElement} */ (event.currentTarget);
        field.value = filterFaults(field.value);
    });

    $root.on('keyup', variant.gradeSelector, (event) => {
        const field = /** @type {HTMLInputElement} */ (event.currentTarget);
        field.value = variant.filterGrade(field.value);
    });
}
