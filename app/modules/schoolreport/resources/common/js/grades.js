// Notas do portal dos pais: busca o JSON do boletim e preenche a tabela (JS puro, sem jQuery; texto sempre via textContent).
(function () {
    'use strict';

    var gradeBadge = function (grade) {
        // abaixo de 5: crítico; 5 ou mais: informação (mesma regra de antes, agora com os badges do design system)
        return grade < 5 ? 't-badge-critical' : 't-badge-info';
    };

    var cell = function (tr, text, className) {
        var td = document.createElement('td');
        if (className) {
            td.className = className;
        }
        if (text !== null) {
            td.textContent = text;
        }
        tr.appendChild(td);
        return td;
    };

    var gradeCell = function (tr, grade) {
        if (grade === null || grade === undefined) {
            cell(tr, null);
            return;
        }
        var td = cell(tr, null, 'center aligned');
        var span = document.createElement('span');
        span.className = gradeBadge(grade);
        span.textContent = grade;
        td.appendChild(span);
    };

    var best = function (grade, recovery) {
        return grade >= 5 ? grade : (recovery > grade ? recovery : grade);
    };

    fetch(getGradesUrl, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
        .then(function (response) { return response.json(); })
        .then(function (json) {
            var tbody = document.querySelector('#grades tbody');
            Object.keys(json).forEach(function (discipline) {
                var v = json[discipline];
                var tr = tbody.querySelector('tr[did="' + parseInt(v.discipline_fk, 10) + '"]');
                if (tr === null) {
                    tr = document.createElement('tr');
                    tr.setAttribute('did', v.discipline_fk);
                    tbody.appendChild(tr);
                }
                tr.textContent = '';

                var grade1 = best(v.grade1, v.recovery_grade1);
                var grade2 = best(v.grade2, v.recovery_grade2);
                var grade3 = best(v.grade3, v.recovery_grade3);
                var grade4 = best(v.grade4, v.recovery_grade4);
                var media = (parseInt(grade1) + parseInt(grade2) + parseInt(grade3) + parseInt(grade4)) / 4;
                media = media >= 5 ? media : (v.recovery_final_grade > media ? v.recovery_final_grade : media);

                var name = cell(tr, discipline, 'left aligned');
                name.setAttribute('did', v.discipline_fk);
                gradeCell(tr, v.grade1);
                gradeCell(tr, v.recovery_grade1);
                gradeCell(tr, v.grade2);
                gradeCell(tr, v.recovery_grade2);
                gradeCell(tr, v.grade3);
                gradeCell(tr, v.recovery_grade3);
                gradeCell(tr, v.grade4);
                gradeCell(tr, v.recovery_grade4);
                gradeCell(tr, v.recovery_final_grade);

                var finalTd = cell(tr, null, 'center aligned');
                var badge = document.createElement('span');
                badge.className = gradeBadge(media);
                badge.textContent = media + ' ' + (media >= 5 ? 'Aprovado' : 'Reprovado');
                finalTd.appendChild(badge);
            });
        })
        .catch(function () {
            // sessão expirada ou erro de rede: a tabela fica como veio do servidor (o $.getJSON antigo também falhava em silêncio)
        });
})();
