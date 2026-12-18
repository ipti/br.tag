-- Consultas de notas por matrícula, disciplina e modalidade da unidade.
-- O diário de classe busca conteúdos por turma, disciplina, ano, mês e dia.
SET @tag_query_indexes_lock_wait := @@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout = 5;

SET @tag_grade_lookup_ddl := IF(
    (SELECT COUNT(*)
     FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
         AND TABLE_NAME = 'grade'
         AND COLUMN_NAME IN ('enrollment_fk', 'discipline_fk', 'grade_unity_modality_fk')) = 3
    AND NOT EXISTS (
        SELECT 1
        FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME = 'grade'
            AND INDEX_TYPE = 'BTREE'
            AND IS_VISIBLE = 'YES'
            AND SUB_PART IS NULL
            AND ((SEQ_IN_INDEX = 1 AND COLUMN_NAME = 'enrollment_fk')
                OR (SEQ_IN_INDEX = 2 AND COLUMN_NAME = 'discipline_fk')
                OR (SEQ_IN_INDEX = 3 AND COLUMN_NAME = 'grade_unity_modality_fk'))
        GROUP BY INDEX_NAME
        HAVING COUNT(*) = 3
    ),
    'ALTER TABLE `grade` ADD INDEX `idx_grade_enrollment_discipline_modality` (`enrollment_fk`, `discipline_fk`, `grade_unity_modality_fk`), ALGORITHM=INPLACE, LOCK=NONE',
    'DO 0'
);
PREPARE tag_grade_lookup_stmt FROM @tag_grade_lookup_ddl;
EXECUTE tag_grade_lookup_stmt;
DEALLOCATE PREPARE tag_grade_lookup_stmt;

SET @tag_class_contents_lookup_ddl := IF(
    (SELECT COUNT(*)
     FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
         AND TABLE_NAME = 'class_contents'
         AND COLUMN_NAME IN ('classroom_fk', 'discipline_fk', 'year', 'month', 'day')) = 5
    AND NOT EXISTS (
        SELECT 1
        FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME = 'class_contents'
            AND INDEX_TYPE = 'BTREE'
            AND IS_VISIBLE = 'YES'
            AND SUB_PART IS NULL
            AND ((SEQ_IN_INDEX = 1 AND COLUMN_NAME = 'classroom_fk')
                OR (SEQ_IN_INDEX = 2 AND COLUMN_NAME = 'discipline_fk')
                OR (SEQ_IN_INDEX = 3 AND COLUMN_NAME = 'year')
                OR (SEQ_IN_INDEX = 4 AND COLUMN_NAME = 'month')
                OR (SEQ_IN_INDEX = 5 AND COLUMN_NAME = 'day'))
        GROUP BY INDEX_NAME
        HAVING COUNT(*) = 5
    ),
    'ALTER TABLE `class_contents` ADD INDEX `idx_class_contents_classroom_discipline_date` (`classroom_fk`, `discipline_fk`, `year`, `month`, `day`), ALGORITHM=INPLACE, LOCK=NONE',
    'DO 0'
);
PREPARE tag_class_contents_lookup_stmt FROM @tag_class_contents_lookup_ddl;
EXECUTE tag_class_contents_lookup_stmt;
DEALLOCATE PREPARE tag_class_contents_lookup_stmt;

SET SESSION lock_wait_timeout = @tag_query_indexes_lock_wait;
