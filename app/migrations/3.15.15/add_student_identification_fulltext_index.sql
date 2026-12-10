-- A busca de alunos por nome e filiacao usa MATCH ... AGAINST em vez de LIKE '%x%' (full scan).
-- Nao recria se ja existir um indice FULLTEXT que cubra name e filiation_1.
-- Adicionar o primeiro FULLTEXT reconstroi a tabela: ALGORITHM=INPLACE permite leitura (LOCK=SHARED) e bloqueia
-- escrita durante a criacao. Rodar fora do horario de pico.
SET @student_fulltext_ddl := IF(
    (SELECT COUNT(*)
     FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
         AND TABLE_NAME = 'student_identification'
         AND COLUMN_NAME IN ('name', 'filiation_1')) = 2
    AND NOT EXISTS (
        SELECT 1
        FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME = 'student_identification'
            AND INDEX_TYPE = 'FULLTEXT'
            AND COLUMN_NAME IN ('name', 'filiation_1')
        GROUP BY INDEX_NAME
        HAVING COUNT(*) = 2
    ),
    'ALTER TABLE `student_identification` ADD FULLTEXT INDEX `ft_student_identification_name_filiation` (`name`, `filiation_1`), ALGORITHM=INPLACE, LOCK=SHARED',
    'DO 0'
);

SET @student_fulltext_old_lock_wait := @@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout = 5;
PREPARE student_fulltext_stmt FROM @student_fulltext_ddl;
EXECUTE student_fulltext_stmt;
DEALLOCATE PREPARE student_fulltext_stmt;
SET SESSION lock_wait_timeout = @student_fulltext_old_lock_wait;
