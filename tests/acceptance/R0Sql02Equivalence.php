<?php

/*
 * R0-SQL-02: compara a consulta ANTIGA (valores concatenados) com a NOVA (parâmetros) usada por
 * AdministratorController::actionMultiStageClassroomVerify, em base de DESENVOLVIMENTO e só com SELECT.
 *
 * Variáveis de ambiente (nada de credencial no repositório): TAG_DB_HOST, TAG_DB_USER, TAG_DB_PASS e
 * TAG_DB_NAME (precisa começar com "demo."). Uso: php tests/acceptance/R0Sql02Equivalence.php
 */
$name = getenv('TAG_DB_NAME') ?: '';
if (strpos($name, 'demo.') !== 0) {
    fwrite(STDERR, "Recusado: use somente uma base de desenvolvimento (TAG_DB_NAME=demo.*).\n");
    exit(1);
}
$pdo = new PDO(
    'mysql:host=' . getenv('TAG_DB_HOST') . ';dbname=' . $name . ';charset=utf8',
    getenv('TAG_DB_USER'),
    getenv('TAG_DB_PASS'),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => true]
);

const BODY = "SELECT b.name AS studentName, b.id AS studentId , c.name AS className, d.`name` as stage FROM student_enrollment a
    JOIN student_identification b ON(a.student_fk=b.`id`)
    JOIN classroom c ON(c.`id`=a.`classroom_fk`)
    JOIN edcenso_stage_vs_modality d ON(c.`edcenso_stage_vs_modality_fk`=d.`id`)
    WHERE
    %s AND
    %s AND
    (c.edcenso_stage_vs_modality_fk IN('22','24','12') OR c.edcenso_stage_vs_modality_fk > 43)";

function oldRows(PDO $pdo, string $id, $year): array
{
    return $pdo->query(sprintf(BODY, "c.school_inep_fk = $id", "c.school_year = $year"))->fetchAll(PDO::FETCH_ASSOC);
}

function newRows(PDO $pdo, string $id, $year): array
{
    $statement = $pdo->prepare(sprintf(BODY, 'c.school_inep_fk = :id', 'c.school_year = :year'));
    $statement->execute([':id' => (int) $id, ':year' => (int) $year]);
    return $statement->fetchAll(PDO::FETCH_ASSOC);
}

function same(array $a, array $b): bool
{
    return sha1(json_encode($a)) === sha1(json_encode($b));
}

// 1) Entradas legítimas: mesmo resultado, linha a linha, nos pares escola/ano que têm turmas multietapa.
$pairs = $pdo->query("SELECT DISTINCT c.school_inep_fk, c.school_year FROM classroom c
    WHERE (c.edcenso_stage_vs_modality_fk IN('22','24','12') OR c.edcenso_stage_vs_modality_fk > 43)
    ORDER BY c.school_year DESC, c.school_inep_fk LIMIT 8")->fetchAll(PDO::FETCH_NUM);
if (!$pairs) {
    fwrite(STDERR, "Sem turmas multietapa na base para comparar.\n");
    exit(1);
}
$totalRows = 0;
foreach ($pairs as [$school, $year]) {
    $old = oldRows($pdo, (string) $school, $year);
    $new = newRows($pdo, (string) $school, $year);
    if (!same($old, $new)) {
        throw new RuntimeException("Resultado diferente para escola $school, ano $year");
    }
    $totalRows += count($new);
}
echo 'Equivalência: ' . count($pairs) . " pares escola/ano idênticos ($totalRows linhas no total)\n";

// 2) O que a injeção fazia no código ANTIGO: ampliava o resultado para todas as escolas.
[$school, $year] = $pairs[0];
$valid = count(oldRows($pdo, (string) $school, $year));
$leak = count(oldRows($pdo, "$school OR 1=1", $year));
echo "Código antigo: escola $school ano $year devolve $valid linhas; com 'OR 1=1' devolve $leak linhas\n";
if ($leak <= $valid) {
    throw new RuntimeException('Esperava que o payload ampliasse o resultado no código antigo');
}

// 3) Código NOVO: o payload nem chega à consulta (a action responde 400 antes), e o parâmetro nunca é interpretado.
foreach (['1 OR 1=1', '1) OR (1=1', '1 AND SLEEP(3)', 'abc', ''] as $payload) {
    if (ctype_digit($payload)) {
        throw new RuntimeException("Payload considerado válido: $payload");
    }
}
$forced = count(newRows($pdo, "$school OR 1=1", $year)); // mesmo que alguém force o valor, o (int) neutraliza
if ($forced !== $valid) {
    throw new RuntimeException('O parâmetro com (int) deveria devolver o mesmo que o id válido');
}
echo "Código novo: ctype_digit rejeita os payloads; mesmo forçado, o (int) devolve $forced linhas (= id válido)\n";
echo "R0-SQL-02: equivalência e segurança aprovadas\n";
