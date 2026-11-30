-- =============================================================================
-- TAG Migration v3.15.9 - Nome do plano de aula e do plano MACETE com 255 caracteres
-- =============================================================================
-- O nome do plano de aula e o nome do recurso aceitavam 100 caracteres no banco e
-- no modelo, mas a tela deixava digitar 500. Com um nome maior que 100, o plano
-- inteiro não era salvo. O nome do plano MACETE e do plano modelo aceitavam 150,
-- e os nomes de planos modelo importados maiores que isso foram cortados com "…".
--
-- Os quatro passam para VARCHAR(255), mantendo charset, collation e NOT NULL.
-- Idempotente: aumentar uma coluna que já tem 255 não altera nada.

ALTER TABLE `course_plan`
    MODIFY `name` VARCHAR(255) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL;

ALTER TABLE `course_class_resources`
    MODIFY `name` VARCHAR(255) CHARACTER SET latin1 COLLATE latin1_swedish_ci NOT NULL;

ALTER TABLE `macete_lesson_plan`
    MODIFY `name` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL;

ALTER TABLE `macete_lesson_plan_template`
    MODIFY `name` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL;
