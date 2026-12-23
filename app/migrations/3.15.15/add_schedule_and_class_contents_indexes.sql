-- Indices para as consultas mais lentas do slow log do prod (10/12/2026).
--  * schedule: COUNT(*) por turma + disciplina + unavailable (frequencia por disciplina, executado por aluno)
--    e a busca por turma + disciplina + ano + mes. Examinavam centenas de milhares de linhas.
--  * class_contents: conteudos por turma + ano + mes + disciplina + dia (diario de classe).
-- Cada bloco e idempotente: nao recria se ja houver um indice visivel com essas colunas na mesma ordem.
-- Sem bloqueio de leitura/escrita (ALGORITHM=INPLACE, LOCK=NONE).

-- schedule(classroom_fk, discipline_fk, unavailable, year, month)
SET @idx_schedule_classroom_discipline_unavailable_ddl := IF(
    (SELECT COUNT(*)
     FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
         AND TABLE_NAME = 'schedule'
         AND COLUMN_NAME IN ('classroom_fk', 'discipline_fk', 'unavailable', 'year', 'month')) = 5
    AND NOT EXISTS (
        SELECT 1
        FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME = 'schedule'
            AND INDEX_TYPE = 'BTREE'
            AND IS_VISIBLE = 'YES'
            AND SUB_PART IS NULL
        GROUP BY INDEX_NAME
        HAVING SUM((SEQ_IN_INDEX = 1 AND COLUMN_NAME = 'classroom_fk') + (SEQ_IN_INDEX = 2 AND COLUMN_NAME = 'discipline_fk') + (SEQ_IN_INDEX = 3 AND COLUMN_NAME = 'unavailable') + (SEQ_IN_INDEX = 4 AND COLUMN_NAME = 'year') + (SEQ_IN_INDEX = 5 AND COLUMN_NAME = 'month')) = 5
    ),
    'ALTER TABLE `schedule` ADD INDEX `idx_schedule_classroom_discipline_unavailable` (`classroom_fk`, `discipline_fk`, `unavailable`, `year`, `month`), ALGORITHM=INPLACE, LOCK=NONE',
    'DO 0'
);
SET @idx_schedule_classroom_discipline_unavailable_lock := @@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout = 5;
PREPARE idx_schedule_classroom_discipline_unavailable_stmt FROM @idx_schedule_classroom_discipline_unavailable_ddl;
EXECUTE idx_schedule_classroom_discipline_unavailable_stmt;
DEALLOCATE PREPARE idx_schedule_classroom_discipline_unavailable_stmt;
SET SESSION lock_wait_timeout = @idx_schedule_classroom_discipline_unavailable_lock;

-- class_contents(classroom_fk, year, month, discipline_fk, day)
SET @idx_class_contents_classroom_period_discipline_ddl := IF(
    (SELECT COUNT(*)
     FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
         AND TABLE_NAME = 'class_contents'
         AND COLUMN_NAME IN ('classroom_fk', 'year', 'month', 'discipline_fk', 'day')) = 5
    AND NOT EXISTS (
        SELECT 1
        FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME = 'class_contents'
            AND INDEX_TYPE = 'BTREE'
            AND IS_VISIBLE = 'YES'
            AND SUB_PART IS NULL
        GROUP BY INDEX_NAME
        HAVING SUM((SEQ_IN_INDEX = 1 AND COLUMN_NAME = 'classroom_fk') + (SEQ_IN_INDEX = 2 AND COLUMN_NAME = 'year') + (SEQ_IN_INDEX = 3 AND COLUMN_NAME = 'month') + (SEQ_IN_INDEX = 4 AND COLUMN_NAME = 'discipline_fk') + (SEQ_IN_INDEX = 5 AND COLUMN_NAME = 'day')) = 5
    ),
    'ALTER TABLE `class_contents` ADD INDEX `idx_class_contents_classroom_period_discipline` (`classroom_fk`, `year`, `month`, `discipline_fk`, `day`), ALGORITHM=INPLACE, LOCK=NONE',
    'DO 0'
);
SET @idx_class_contents_classroom_period_discipline_lock := @@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout = 5;
PREPARE idx_class_contents_classroom_period_discipline_stmt FROM @idx_class_contents_classroom_period_discipline_ddl;
EXECUTE idx_class_contents_classroom_period_discipline_stmt;
DEALLOCATE PREPARE idx_class_contents_classroom_period_discipline_stmt;
SET SESSION lock_wait_timeout = @idx_class_contents_classroom_period_discipline_lock;

