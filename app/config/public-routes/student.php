<?php

/**
 * Módulo student.
 *
 * Nenhuma rota do módulo student é pública: todas pertencem ao cadastro escolar de alunos,
 * matrículas e acompanhamento de saúde (IMC e alergias alimentares), e rodam sob o layout
 * fullmenu que exige sessão autenticada (`loginInfos`).
 *
 * As seis antigas entradas de `student/studentimc/*` na baseline (`delete`, `index`,
 * `renderstudenttable`, `studentimcreport`, `studentindex`, `view`) só estavam abertas por
 * regra frouxa `'users' => ['*']` e foram fechadas no R4-STUDENT-01 (`view` e `admin` removidas).
 */
return [];
