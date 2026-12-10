-- A lista de responsáveis agrupa os planos pendentes por usuário.
SET @course_plan_lookup_ddl := IF(
    (SELECT COUNT(*)
     FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
         AND TABLE_NAME = 'course_plan'
         AND COLUMN_NAME IN ('situation', 'users_fk')) = 2
    AND NOT EXISTS (
        SELECT 1
        FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME = 'course_plan'
            AND INDEX_TYPE = 'BTREE'
            AND IS_VISIBLE = 'YES'
            AND SUB_PART IS NULL
            AND ((SEQ_IN_INDEX = 1 AND COLUMN_NAME = 'situation')
                OR (SEQ_IN_INDEX = 2 AND COLUMN_NAME = 'users_fk'))
        GROUP BY INDEX_NAME
        HAVING COUNT(*) = 2
    ),
    'ALTER TABLE `course_plan` ADD INDEX `idx_course_plan_situation_users` (`situation`, `users_fk`), ALGORITHM=INPLACE, LOCK=NONE',
    'DO 0'
);

SET @course_plan_old_lock_wait := @@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout = 5;
PREPARE course_plan_lookup_stmt FROM @course_plan_lookup_ddl;
EXECUTE course_plan_lookup_stmt;
DEALLOCATE PREPARE course_plan_lookup_stmt;
SET SESSION lock_wait_timeout = @course_plan_old_lock_wait;
