// Validações do `themes/default/js/util.js` que consultam o servidor (cadastro de aluno): nome parecido, CPF e
// certidões já vinculados a outro aluno. Mesma lógica, mesmas mensagens, mesmos argumentos do `callback`.
//
// Diferenças deliberadas (registradas no Handoff do R3-FRONT-04):
// - a URL vem de `url()` (`core/url.js`), e não de `origin + pathname + "?r="` escritos à mão: o mesmo endereço, sem os
//   dois globais `origin` e `pathname` que o `util.js` deixava soltos;
// - o nome e o id dos alunos parecidos vão ESCAPADOS no HTML dos links (o legado injetava o nome sem escapar);
// - os `console.log` de depuração do legado não foram portados;
// - a validação do formato do nome (`validateNamePerson`) segue as regras novas de `validators/person-name.js`.
import $ from 'jquery';
import { html, raw } from '../core/html.js';
import { url } from '../core/url.js';
import {
    compareSimilarName,
    normalizePersonName,
    PERSON_NAME_MESSAGES,
    validatePersonName,
} from '../validators/index.js';

/**
 * @typedef {Array<boolean | string>} CheckResult `[valido, mensagem, htmlExtra?]`, como o legado entrega ao `callback`
 */

/**
 * @typedef {(result: CheckResult) => void} CheckCallback
 */

/**
 * Pergunta ao servidor quais alunos têm nome parecido e valida o formato do nome (`validatePersonName`, em
 * `validators/`). Só chama o `callback` quando há algo a dizer (caracteres inválidos, cadastro parecido, nome sem
 * sobrenome ou a mesma letra 4 vezes seguidas); nome válido e sem parecido não chama nada. A ordem é a do legado:
 * caractere inválido, parecidos, sobrenome, letra repetida.
 *
 * Diferenças em relação ao `util.js` (issues #1311, #1312 e #1313): o nome é normalizado (espaços nas pontas e espaço
 * duplo) antes de validar e de comparar; recusa número e símbolo depois das letras; aceita minúsculas, acentos, hífen e
 * apóstrofo; recusa 4 letras iguais seguidas (e não 5); e a mensagem de caractere inválido descreve a regra.
 *
 * @param {string} personName
 * @param {CheckCallback} callback
 * @returns {void}
 */
export function validateNamePerson(personName, callback) {
    const check = validatePersonName(personName);
    /** @type {CheckResult} */
    const ret = [];

    $.ajax({ url: url('student/comparestudentname') }).done((response) => {
        /** @type {Record<string, string | number>} */
        const names = JSON.parse(String(response));
        // Os dois lados normalizados: um nome salvo com espaço duplo não pode perder o aviso de duplicado.
        const similar = Object.keys(names).filter((name) =>
            compareSimilarName(normalizePersonName(name), check.normalized),
        );
        // O prettier reformata o conteúdo de html`...` como HTML e mudaria o markup; por isso o `prettier-ignore`.
        const links = similar.map(
            (name) =>
                // prettier-ignore
                html`<a style="color: #2E33B7; font-size: 13px;" href="${url('student/student/update', { id: names[name] })}">${name}</a><br>`,
        );

        if (check.reason === 'invalid') {
            ret[0] = false;
            ret[1] = PERSON_NAME_MESSAGES.invalid;
            callback(ret);
            return;
        }
        if (similar.length > 0) {
            ret[0] = true;
            ret[1] =
                'Cadastro(s) similar(es) encontrado(s), verifique com atenção os dados. Clique para exibir registros';
            // O legado interpolava o ARRAY no texto, o que os une com vírgula; `warningMessage` tira a primeira.
            // prettier-ignore
            ret[2] = html`<p style="display: none;" id="registrosSimilares">${raw(links.join(','))}</p>`;
            callback(ret);
            return;
        }
        if (check.message !== null) {
            ret[0] = false;
            ret[1] = check.message;
            callback(ret);
        }
    });
}

/**
 * Chama o `callback` se outro aluno (diferente de `studentId`) já tem esse CPF.
 *
 * @param {string} cpf
 * @param {string | number} studentId
 * @param {CheckCallback} callback
 * @returns {void}
 */
export function existsStudentWithCPF(cpf, studentId, callback) {
    $.ajax({ url: url('student/comparestudentcpf', { student_cpf: cpf }) }).done((response) => {
        let found = false;
        $.each(JSON.parse(String(response)), (studentFk) => {
            if (studentFk != '' && studentFk != studentId) {
                found = true;
            }
        });

        if (found) {
            callback([false, 'CPF já vinculado com cadastro de aluno existente.']);
        }
    });
}

/**
 * Chama o `handler` se a certidão (número do termo) já está vinculada a um aluno.
 *
 * @param {string} termNumber
 * @param {CheckCallback} handler
 * @returns {void}
 */
export function validateCivilCertificationTermNumber(termNumber, handler) {
    $.ajax({
        url: url('student/comparestudentcertificate', { civil_certification_term_number: termNumber }),
    }).done((response) => {
        let found = false;
        $.each(JSON.parse(String(response)), (studentFk) => {
            if (studentFk != '') {
                found = true;
            }
        });

        if (found) {
            handler([false, 'Nº de certidão já vinculada com cadastro de aluno existente.']);
        }
    });
}

/**
 * Chama o `handler` se a matrícula da certidão nova (sem pontos e traço) já está vinculada a um aluno.
 *
 * @param {string} termNumber
 * @param {CheckCallback} handler
 * @returns {void}
 */
export function validateCivilRegisterEnrollmentNumber(termNumber, handler) {
    const digits = termNumber.split(/[.-]/).join('');
    $.ajax({
        url: url('student/comparestudentcivilregisterenrollmentnumber', { civil_register_enrollment_number: digits }),
    }).done((response) => {
        let found = false;
        $.each(JSON.parse(String(response)), (studentFk) => {
            if (studentFk != '') {
                found = true;
            }
        });

        if (found) {
            handler([false, 'Nº de certidão já vinculada com cadastro de aluno existente.']);
        }
    });
}
