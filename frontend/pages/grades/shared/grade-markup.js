import { html } from '../../../core/html.js';

// Montagem das tabelas de notas, sem tocar no DOM: cada função devolve o HTML (texto) que a tela põe no contêiner,
// depois de passar pelo DOMPurify. O texto dos templates é o do legado, até nos defeitos (marcados "mantido"), para a
// tabela montada sair igual: o spec de fluxos do Playwright compara o HTML com um snapshot.
//
// Diferença deliberada: o legado concatenava os dados do servidor sem escape (a sanitização vinha só no final); aqui
// cada valor passa pela tag `html`, que escapa. Para dados comuns o resultado é o mesmo; um nome com `<` aparece como
// texto em vez de ser interpretado.

/**
 * @typedef {object} GradeCell
 * @property {string | number | null} [value]
 * @property {string | number | null} [concept]
 * @property {string | number | null} [faults]
 * @property {string | number | null} [givenClasses]
 */

/**
 * @typedef {object} StudentRow
 * @property {string | number} enrollmentId
 * @property {string | number | null} [daily_order]
 * @property {string | null} [studentName]
 * @property {GradeCell[]} grades
 * @property {string | number | null} [finalMedia]
 * @property {string | number | null} [recFinal]
 * @property {string | number | null} [finalConcept]
 * @property {string | null} [situation]
 */

/**
 * O que `getGradesRelease` e `getReportCardGrades` devolvem quando `valid` é `true`.
 *
 * @typedef {object} GradesData
 * @property {boolean} valid
 * @property {string} [message]
 * @property {string} rule `N` (notas) ou `C` (conceitos)
 * @property {number | string} [hasRecovery]
 * @property {Record<string, string>} [concepts]
 * @property {Array<{ name?: string }>} unities
 * @property {StudentRow[]} students
 */

/**
 * Célula de nota (campo de texto) ou de conceito (select), conforme a regra.
 *
 * @param {string} rule `C` monta o select; qualquer outra coisa, o campo de texto
 * @param {unknown} grade valor atual (para o select, a chave do conceito marcado)
 * @param {Record<string, string> | undefined} conceptOptions conceitos (chave → nome)
 * @param {boolean} [isFinal] `true` no select do conceito final
 * @returns {string}
 */
export function buildInputOrSelect(rule, grade, conceptOptions, isFinal) {
    if (rule === 'C') {
        const keys = Object.keys(conceptOptions ?? {});
        const names = Object.values(conceptOptions ?? {});
        const options = names.map((name, index) => {
            // `==` de propósito, como no legado: a chave do objeto é texto e o conceito do servidor pode ser número
            const selected = keys[index] == grade ? 'selected' : '';
            // prettier-ignore
            return html`
                <option value="${keys[index]}" ${selected}>
                    ${name}
                </option>`;
        });
        return `
        <td class='grade-td'>
            <select class="grade-concept ${isFinal ? 'final-concept' : ''}" style='margin: 0px 10px 0px 10px; width: 100px'>
            <option value=""></option>
            ${options.join('')}
            </select>
        </td>
            `;
    }
    // prettier-ignore
    return html`
    <td class='grade-td'>
        <input type='text' class='grade' value='${grade}'></input>
    </td>`;
}

/**
 * Valor que vai no campo de nota: o conceito (regra `C`), a nota com uma casa ou vazio.
 *
 * @param {GradeCell | undefined} cell
 * @param {string} rule
 * @returns {string | number | null | undefined}
 */
function gradeValue(cell, rule) {
    if (rule === 'C') {
        return cell?.concept;
    }
    if (cell?.value == '' || cell?.value == null) {
        return '';
    }
    return Number.parseFloat(String(cell.value)).toFixed(1);
}

/**
 * As caixas "Aulas dadas" (uma por coluna). Cada uma leva o primeiro valor que algum aluno tem naquela coluna, e o total
 * é a soma desses valores (usado no cálculo da frequência do gradesRelease).
 *
 * @param {number} count colunas (unidades no gradesRelease; três trimestres no reportCard)
 * @param {StudentRow[]} students
 * @returns {{ markup: string, total: number }}
 */
function givenClassesFields(count, students) {
    let total = 0;
    let markup = '';
    for (let i = 0; i < count; i++) {
        const order = i + 1;
        let given = null;
        for (const student of students) {
            const value = student.grades[i]?.givenClasses;
            if (value !== undefined && value !== null) {
                given = value;
                total += Number.parseInt(String(given), 10);
                break;
            }
        }
        if (given === null) {
            given = '';
        }
        // prettier-ignore
        markup += html`
                        <div class="column is-one-tenth clearleft">
                            <div class="t-field-text">
                                <label class='t-field-text__label'>${order}° Trimestre</label>
                                <input type='text' class='givenClasses${i} t-field-text__input' value='${given}'>
                            </div>
                        </div>`;
    }
    return { markup, total };
}

/**
 * Tabela do gradesRelease (lançamento por unidade).
 *
 * `previousFrequency` e o `frequency` devolvido mantêm um defeito do legado: a frequência era uma variável da página, que
 * sobrevivia a cada recarga da tabela. Sem aulas dadas (total zero) o cálculo não roda, e a linha mostra o último valor
 * calculado (zero na primeira carga). O percentual usa as aulas dadas do primeiro aluno que tem valor em cada unidade e
 * é truncado (`parseInt`).
 *
 * @param {GradesData} data
 * @param {number} previousFrequency
 * @returns {{ markup: string, frequency: number }}
 */
export function buildReleaseTable(data, previousFrequency) {
    let frequency = previousFrequency;
    const { markup: fields, total: totalGivenClasses } = givenClassesFields(data.unities.length, data.students);

    let out = `
                    <h3>Aulas Dadas</h3>
                    <div><div class="t-badge-info t-margin-none--left"><span class="t-info_positive t-badge-info__icon"></span>Para o cáculo da frequência preencha as aulas dadas e as faltas</div></div>
                    <div class="row">
                    `;
    out += fields;
    out += '</div>';

    // Mantido: `colspan=14'` tem uma aspa solta (o navegador lê o valor `14'`)
    // prettier-ignore
    out += html`
                    <table class='grades-table table table-bordered' concept="${data.rule}">
                        <thead>
                            <tr>
                                <th colspan=14' class='table-title'>Lançamento de Notas</th>
                            </tr>
                            <tr>
                                <th rowspan='2' style='width:2%;vertical-align:middle;'>Ordem</th>
                                <th rowspan='2' style='min-width:250px;vertical-align:middle;'>Nome</th>
                        `;
    for (const unity of data.unities) {
        // prettier-ignore
        out += html`<th colspan='2' style='width:20%;'>${unity.name}</th>`;
    }

    // `==` de propósito: o servidor manda 0/1 como número ou como texto
    const hasRecovery = data.hasRecovery == 1;
    if (data.rule === 'N') {
        if (hasRecovery) {
            out += `
                                <th rowspan='2' style='width:10%;vertical-align:middle;'>Recuperação Final</th>
                            `;
        }
        out += `
                            <th rowspan='2' style='width:10%;vertical-align:middle;'>Média Final</th>
                        `;
    } else {
        out += `
                            <th rowspan='2' style='width:10%;vertical-align:middle;'>Conceito Final</th>
                        `;
    }
    out += `

                                <th rowspan='2' style='width:2%;vertical-align:middle;'>Frequência</th>
                                <th rowspan='2' style='width:10%;vertical-align:middle;'>Situação</th>
                            </tr>
                            <tr>
                    `;
    for (let i = 0; i < data.unities.length; i++) {
        out += `<th>Nota</th><th>Faltas</th>\n`;
    }
    out += `
                            </tr>
                        </thead>
                    <tbody>`;

    data.students.forEach((student, index) => {
        const order = student.daily_order || index + 1;
        let totalFaults = 0;
        // prettier-ignore
        out += html`<tr>
                            <td class='grade-student-order final-media'>
                            ${order}
                            </td>
                            <td class='grade-student-name'><input type='hidden' class='enrollment-id' value='${student.enrollmentId}'>
                            ${String(student.studentName ?? '').trim()}
                            </td>
                        `;
        for (const cell of student.grades) {
            const valueGrade = gradeValue(cell, data.rule);

            let faults;
            if (cell.faults === undefined || cell.faults === null) {
                faults = '';
            } else {
                faults = cell.faults;
                totalFaults += Number.parseInt(String(cell.faults), 10);
            }
            out += buildInputOrSelect(data.rule, valueGrade, data.concepts);

            // prettier-ignore
            out += html`
                                <td class='grade-td'>
                                    <input type='text' class='faults' style='width:50px;text-align:center;margin-bottom: 0px' value='${faults}'>
                                </td>
                            `;
        }

        if (totalGivenClasses !== 0) {
            frequency = Number.parseInt(String(((totalGivenClasses - totalFaults) / totalGivenClasses) * 100), 10);
        }

        if (data.rule === 'N') {
            if (hasRecovery) {
                // prettier-ignore
                out += html`
                                <td class='grade-td rec-final-td'>
                                    <input type='text' class='rec-final' value='${student.recFinal}'>
                                </td>
                                `;
            }
            // prettier-ignore
            out += html`
                                <td style='font-weight: bold;font-size: 16px;' class='final-media'> ${student.finalMedia}</td>
                            `;
        } else {
            out += buildInputOrSelect(data.rule, student.finalConcept, data.concepts, true);
        }

        // prettier-ignore
        out += html`
                            <td class="final-media">${frequency}%</td>
                            <td class="grade-td situation">${student.situation}</td>
                        </tr>`;
    });

    out += '</tbody></table>';
    return { markup: out, frequency };
}

/**
 * Tabela do reportCard (boletim: sempre três trimestres).
 *
 * @param {GradesData} data
 * @param {(enrollmentId: string | number) => string} recordUrl endereço da ficha individual do aluno (a página usa `url()` das rotas geradas)
 * @returns {string}
 */
export function buildReportCardTable(data, recordUrl) {
    let out = `
                    <h3>Aulas Dadas</h3>
                    <div class="row">
                    `;
    out += givenClassesFields(3, data.students).markup;
    out += '</div>';

    // Mantido: `colspan=14'` tem uma aspa solta (o navegador lê o valor `14'`)
    // prettier-ignore
    out += html`
                    <table class='grades-table table table-bordered table-striped'  concept="${data.rule}">
                        <thead>
                            <tr>
                                <th colspan=14' class='table-title'>Lançamento de Notas</th>
                            </tr>
                            <tr>
                                <th rowspan='2' style='width:2%;'>Ordem</th>
                                <th rowspan='2' style='width:2%;'>Ficha individual</th>
                                <th rowspan='2' style='width:10%;'>Nome</th>
                                <th colspan='2' style='width:20%;'>1° Trimestre</th>
                                <th colspan='2' style='width:20%;'>2° Trimestre</th>
                                <th colspan='2' style='width:20%;'>3° Trimestre</th>
                    `;
    if (data.rule === 'N') {
        out += `<th rowspan='2' style='width:10%;vertical-align:middle;'>Média Final</th>`;
    } else {
        out += `
                            <th rowspan='2' style='width:10%;vertical-align:middle;'>Conceito Final</th>
                            <th rowspan='2' style='width:10%;vertical-align:middle;'>Situação</th>
                        `;
    }

    out += `
                            </tr>
                            <tr>
                            <th>Nota</th><th>Faltas</th>\n
                            <th>Nota</th><th>Faltas</th>\n
                            <th>Nota</th><th>Faltas</th>\n
                            </tr>
                        </thead>
                    <tbody>`;

    data.students.forEach((student, index) => {
        const order = student.daily_order || index + 1;
        // prettier-ignore
        out += html`<tr>
                            <td class='grade-student-order final-media'>
                            ${order}
                            </td>
                            <td class="final-media">
                            <a class='t-link-button--info' rel='noopener' target='_blank' href='${recordUrl(student.enrollmentId)}'>
                                <span class="t-icon-printer"></span>
                            </a>
                            </td>
                            <td class='grade-student-name final-media'><input type='hidden' class='enrollment-id' value='${student.enrollmentId}'>
                            ${String(student.studentName ?? '').trim()}
                            </td>
                        `;
        for (let slot = 0; slot < 3; slot++) {
            const element = student.grades[slot];
            // Mantido: com a regra de conceitos o legado lia `element.concept` direto (lança se faltar a célula)
            const valueGrade =
                data.rule === 'C' ? /** @type {GradeCell} */ (element).concept : gradeValue(element, data.rule);
            const faults = element?.faults === undefined || element?.faults === null ? '' : element.faults;

            out += buildInputOrSelect(data.rule, valueGrade, data.concepts);

            // prettier-ignore
            out += html`
                                <td class='grade-td'>
                                    <input type='text' class='faults' style='width:50px;text-align:center;' value='${faults}'>
                                </td>
                            `;
        }

        if (data.rule === 'N') {
            // prettier-ignore
            out += html`<td style='font-weight: bold;font-size: 16px;' class='final-media'> ${student.finalMedia}</td>`;
        } else {
            out += buildInputOrSelect(data.rule, student.finalConcept, data.concepts, true);
            // prettier-ignore
            out += html`<td class="grade-td situation">${student.situation}</td>`;
        }

        out += '</tr>';
    });
    out += '</tbody></table>';
    return out;
}
