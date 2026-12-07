-- Atividades recentes filtram por escola e ordenam os registros por data.
-- Reutiliza um indice visivel que ja comece por escola e data.
SELECT COALESCE(MAX(IS_VISIBLE = 'YES'), 0),
       COALESCE(MAX(INDEX_NAME = 'idx_log_school_date' AND IS_VISIBLE = 'NO'), 0)
INTO @log_school_date_visible, @log_school_date_named_invisible
FROM (
        SELECT INDEX_NAME, IS_VISIBLE
        FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME = 'log'
            AND INDEX_TYPE = 'BTREE'
            AND SUB_PART IS NULL
            AND ((SEQ_IN_INDEX = 1 AND COLUMN_NAME = 'school_fk')
                OR (SEQ_IN_INDEX = 2 AND COLUMN_NAME = 'date'))
        GROUP BY INDEX_NAME, IS_VISIBLE
        HAVING COUNT(*) = 2
) AS log_school_date_indexes;

-- Se o nome ja estiver em uso por outro indice, deixa o MySQL escolher um nome livre.
SET @log_school_date_ddl := CASE
    WHEN @log_school_date_visible THEN 'DO 0'
    WHEN @log_school_date_named_invisible THEN
        'ALTER TABLE `log` ALTER INDEX `idx_log_school_date` VISIBLE, ALGORITHM=INPLACE, LOCK=NONE'
    WHEN EXISTS (
        SELECT 1
        FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'log' AND INDEX_NAME = 'idx_log_school_date'
    ) THEN
        'ALTER TABLE `log` ADD INDEX (`school_fk`, `date`), ALGORITHM=INPLACE, LOCK=NONE'
    ELSE
        'ALTER TABLE `log` ADD INDEX `idx_log_school_date` (`school_fk`, `date`), ALGORITHM=INPLACE, LOCK=NONE'
END;
SET @log_school_date_old_lock_wait := @@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout = 5;
PREPARE log_school_date_stmt FROM @log_school_date_ddl;
EXECUTE log_school_date_stmt;
DEALLOCATE PREPARE log_school_date_stmt;
SET SESSION lock_wait_timeout = @log_school_date_old_lock_wait;
