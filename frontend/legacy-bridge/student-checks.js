// Validações do `themes/default/js/util.js` que consultam o servidor (cadastro de aluno): nome parecido, CPF e
// certidões já vinculados a outro aluno. Mesma lógica, mesmas mensagens, mesmos argumentos do `callback`.
//
// Diferenças deliberadas (registradas no Handoff do R3-FRONT-04):
// - a URL vem de `url()` (`core/url.js`), e não de `origin + pathname + "?r="` escritos à mão: o mesmo endereço, sem os
//   dois globais `origin` e `pathname` que o `util.js` deixava soltos;
// - o nome e o id dos alunos parecidos vão ESCAPADOS no HTML dos links (o legado injetava o nome sem escapar);
// - os `console.log` de depuração do legado não foram portados.
import $ from 'jquery';
import { html, raw } from '../core/html.js';
import { url } from '../core/url.js';
import { compareSimilarName, matchesRule, stringRules } from '../validators/index.js';
import { isset } from './util-pure.js';

/**
 * @typedef {Array<boolean | string>} CheckResult `[valido, mensagem, htmlExtra?]`, como o legado entrega ao `callback`
 */

/**
 * @typedef {(result: CheckResult) => void} CheckCallback
 */

/**
 * Pergunta ao servidor quais alunos têm nome parecido e valida o formato do nome. Só chama o `callback` quando há algo a
 * dizer (cadastro parecido, nome sem sobrenome, mesma letra mais de 4 vezes seguidas ou caracteres inválidos); nome
 * válido e sem parecido não chama nada.
 *
 * @param {string} personName
 * @param {CheckCallback} callback
 * @returns {void}
 */
export function validateNamePerson(personName, callback) {
    const completeName = personName.trim().split(' ');
    let passExp = true;
    /** @type {CheckResult} */
    const ret = [];
    for (const part of completeName) {
        if (!matchesRule(part, stringRules.personName)) {
            passExp = false;
            break;
        }
    }

    $.ajax({ url: url('student/comparestudentname') }).done((response) => {
        /** @type {Record<string, string | number>} */
        const names = JSON.parse(String(response));
        const similar = Object.keys(names).filter((name) => compareSimilarName(name, personName));
        // O prettier reformata o conteúdo de html`...` como HTML e mudaria o markup; por isso o `prettier-ignore`.
        const links = similar.map(
            (name) =>
                // prettier-ignore
                html`<a style="color: #2E33B7; font-size: 13px;" href="${url('student/student/update', { id: names[name] })}">${name}</a><br>`,
        );

        if (!passExp) {
            ret[0] = false;
            ret[1] =
                'O campo aceita somente caracteres maiúsculos de A a Z, sem cedilhas e/ou acentos. Tamanho mínimo: 1.';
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
        if (!isset(completeName[1])) {
            ret[0] = false;
            ret[1] = 'Nome sem sobrenome.';
            callback(ret);
            return;
        }
        let previous = null;
        let run = 0;
        // Por posição (unidade UTF-16), como o legado: `for...of` leria pontos de código e mudaria o resultado com emoji.
        for (let i = 0; i < personName.length; i++) {
            const letter = personName[i];
            if (letter === previous) {
                run++;
            } else {
                previous = letter;
                run = 1;
            }
            if (run > 4) {
                ret[0] = false;
                ret[1] = 'O nome não deve possuir a mesma letra 4 vezes seguidas.';
                callback(ret);
                return;
            }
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
