-- Atividades recentes filtram por escola e ordenam os registros por data.
-- Reutiliza um indice visivel que ja comece por escola e data.
SET @log_school_date_ddl := IF(
    EXISTS (
        SELECT 1
        FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME = 'log'
            AND INDEX_TYPE = 'BTREE'
            AND IS_VISIBLE = 'YES'
            AND SUB_PART IS NULL
            AND ((SEQ_IN_INDEX = 1 AND COLUMN_NAME = 'school_fk')
                OR (SEQ_IN_INDEX = 2 AND COLUMN_NAME = 'date'))
        GROUP BY INDEX_NAME
        HAVING COUNT(*) = 2
    ),
    'DO 0',
    'ALTER TABLE `log` ADD INDEX `idx_log_school_date` (`school_fk`, `date`), ALGORITHM=INPLACE, LOCK=NONE'
);
SET @log_school_date_old_lock_wait := @@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout = 5;
PREPARE log_school_date_stmt FROM @log_school_date_ddl;
EXECUTE log_school_date_stmt;
DEALLOCATE PREPARE log_school_date_stmt;
SET SESSION lock_wait_timeout = @log_school_date_old_lock_wait;
