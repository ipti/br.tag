-- =============================================================================
-- TAG Migration v3.15.9 - Limites de texto do plano de aula e do plano MACETE
-- =============================================================================
-- 1. Nomes com 255 caracteres. O nome do plano de aula e o nome do recurso
--    aceitavam 100 no banco e no modelo, mas a tela deixava digitar 500. Com um
--    nome maior que 100, o plano inteiro não era salvo. O nome do plano MACETE e
--    do plano modelo aceitavam 150, e nomes de planos modelo importados maiores
--    que isso foram cortados com "…".
-- 2. Textos longos (conteúdo, metodologia, observação, seções, avaliação,
--    adaptações, referências, descrições e anotações do registro) passam de TEXT
--    (64 KB) ou VARCHAR(500) para MEDIUMTEXT (16 MB).
-- 3. Campos curtos digitados no MACETE (unidade, título da seção, nome e
--    quantidade do recurso, título do material) passam para VARCHAR(255).
--
-- Mantém charset, collation e NULL/NOT NULL de cada coluna.
-- As tabelas do MACETE não existem em todos os bancos (5 de 44 em produção não
-- têm): cada ALTER nelas só roda se a tabela existir.
-- Idempotente: aumentar uma coluna que já tem o tamanho novo não altera nada.
-- course_class tem centenas de milhares de linhas por município: o ALTER copia a
-- tabela e pode levar alguns minutos. Rode fora do horário de uso.

-- 1. Nomes
ALTER TABLE `course_plan` MODIFY `name` VARCHAR(255) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL;

ALTER TABLE `course_class_resources` MODIFY `name` VARCHAR(255) CHARACTER SET latin1 COLLATE latin1_swedish_ci NOT NULL;

SET @limit_sql_1 := IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'macete_lesson_plan') > 0, 'ALTER TABLE `macete_lesson_plan` MODIFY `name` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL', 'SELECT 1');
PREPARE limit_statement_1 FROM @limit_sql_1;
EXECUTE limit_statement_1;

SET @limit_sql_2 := IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'macete_lesson_plan_template') > 0, 'ALTER TABLE `macete_lesson_plan_template` MODIFY `name` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL', 'SELECT 1');
PREPARE limit_statement_2 FROM @limit_sql_2;
EXECUTE limit_statement_2;

-- 2. Textos longos
ALTER TABLE `course_class` MODIFY `content` MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL;
ALTER TABLE `course_class` MODIFY `methodology` MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL;
ALTER TABLE `course_plan` MODIFY `observation` MEDIUMTEXT CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NULL;
SET @limit_sql_3 := IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'macete_lesson_material') > 0, 'ALTER TABLE `macete_lesson_material` MODIFY `description` MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL', 'SELECT 1');
PREPARE limit_statement_3 FROM @limit_sql_3;
EXECUTE limit_statement_3;
SET @limit_sql_4 := IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'macete_lesson_material_template') > 0, 'ALTER TABLE `macete_lesson_material_template` MODIFY `description` MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL', 'SELECT 1');
PREPARE limit_statement_4 FROM @limit_sql_4;
EXECUTE limit_statement_4;
SET @limit_sql_5 := IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'macete_lesson_plan') > 0, 'ALTER TABLE `macete_lesson_plan` MODIFY `territory_context` MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL', 'SELECT 1');
PREPARE limit_statement_5 FROM @limit_sql_5;
EXECUTE limit_statement_5;
SET @limit_sql_6 := IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'macete_lesson_plan') > 0, 'ALTER TABLE `macete_lesson_plan` MODIFY `knowledge_object` MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL', 'SELECT 1');
PREPARE limit_statement_6 FROM @limit_sql_6;
EXECUTE limit_statement_6;
SET @limit_sql_7 := IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'macete_lesson_plan') > 0, 'ALTER TABLE `macete_lesson_plan` MODIFY `evaluation` MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL', 'SELECT 1');
PREPARE limit_statement_7 FROM @limit_sql_7;
EXECUTE limit_statement_7;
SET @limit_sql_8 := IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'macete_lesson_plan') > 0, 'ALTER TABLE `macete_lesson_plan` MODIFY `adaptations` MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL', 'SELECT 1');
PREPARE limit_statement_8 FROM @limit_sql_8;
EXECUTE limit_statement_8;
SET @limit_sql_9 := IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'macete_lesson_plan') > 0, 'ALTER TABLE `macete_lesson_plan` MODIFY `references_text` MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL', 'SELECT 1');
PREPARE limit_statement_9 FROM @limit_sql_9;
EXECUTE limit_statement_9;
SET @limit_sql_10 := IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'macete_lesson_plan_resource') > 0, 'ALTER TABLE `macete_lesson_plan_resource` MODIFY `description` MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL', 'SELECT 1');
PREPARE limit_statement_10 FROM @limit_sql_10;
EXECUTE limit_statement_10;
SET @limit_sql_11 := IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'macete_lesson_plan_section') > 0, 'ALTER TABLE `macete_lesson_plan_section` MODIFY `content` MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL', 'SELECT 1');
PREPARE limit_statement_11 FROM @limit_sql_11;
EXECUTE limit_statement_11;
SET @limit_sql_12 := IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'macete_lesson_plan_template') > 0, 'ALTER TABLE `macete_lesson_plan_template` MODIFY `knowledge_object` MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL', 'SELECT 1');
PREPARE limit_statement_12 FROM @limit_sql_12;
EXECUTE limit_statement_12;
SET @limit_sql_13 := IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'macete_lesson_plan_template') > 0, 'ALTER TABLE `macete_lesson_plan_template` MODIFY `evaluation` MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL', 'SELECT 1');
PREPARE limit_statement_13 FROM @limit_sql_13;
EXECUTE limit_statement_13;
SET @limit_sql_14 := IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'macete_lesson_plan_template') > 0, 'ALTER TABLE `macete_lesson_plan_template` MODIFY `adaptations` MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL', 'SELECT 1');
PREPARE limit_statement_14 FROM @limit_sql_14;
EXECUTE limit_statement_14;
SET @limit_sql_15 := IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'macete_lesson_plan_template') > 0, 'ALTER TABLE `macete_lesson_plan_template` MODIFY `references_text` MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL', 'SELECT 1');
PREPARE limit_statement_15 FROM @limit_sql_15;
EXECUTE limit_statement_15;
SET @limit_sql_16 := IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'macete_lesson_plan_template_resource') > 0, 'ALTER TABLE `macete_lesson_plan_template_resource` MODIFY `description` MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL', 'SELECT 1');
PREPARE limit_statement_16 FROM @limit_sql_16;
EXECUTE limit_statement_16;
SET @limit_sql_17 := IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'macete_lesson_plan_template_section') > 0, 'ALTER TABLE `macete_lesson_plan_template_section` MODIFY `content` MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL', 'SELECT 1');
PREPARE limit_statement_17 FROM @limit_sql_17;
EXECUTE limit_statement_17;
SET @limit_sql_18 := IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'macete_lesson_record') > 0, 'ALTER TABLE `macete_lesson_record` MODIFY `executed_content` MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL', 'SELECT 1');
PREPARE limit_statement_18 FROM @limit_sql_18;
EXECUTE limit_statement_18;
SET @limit_sql_19 := IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'macete_lesson_record') > 0, 'ALTER TABLE `macete_lesson_record` MODIFY `methodology_notes` MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL', 'SELECT 1');
PREPARE limit_statement_19 FROM @limit_sql_19;
EXECUTE limit_statement_19;
SET @limit_sql_20 := IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'macete_lesson_record') > 0, 'ALTER TABLE `macete_lesson_record` MODIFY `evaluation_notes` MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL', 'SELECT 1');
PREPARE limit_statement_20 FROM @limit_sql_20;
EXECUTE limit_statement_20;
SET @limit_sql_21 := IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'macete_lesson_record') > 0, 'ALTER TABLE `macete_lesson_record` MODIFY `adaptation_notes` MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL', 'SELECT 1');
PREPARE limit_statement_21 FROM @limit_sql_21;
EXECUTE limit_statement_21;

-- 3. Campos curtos do MACETE
SET @limit_sql_22 := IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'macete_lesson_material') > 0, 'ALTER TABLE `macete_lesson_material` MODIFY `title` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL', 'SELECT 1');
PREPARE limit_statement_22 FROM @limit_sql_22;
EXECUTE limit_statement_22;
SET @limit_sql_23 := IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'macete_lesson_material_template') > 0, 'ALTER TABLE `macete_lesson_material_template` MODIFY `title` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL', 'SELECT 1');
PREPARE limit_statement_23 FROM @limit_sql_23;
EXECUTE limit_statement_23;
SET @limit_sql_24 := IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'macete_lesson_plan') > 0, 'ALTER TABLE `macete_lesson_plan` MODIFY `unit` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL', 'SELECT 1');
PREPARE limit_statement_24 FROM @limit_sql_24;
EXECUTE limit_statement_24;
SET @limit_sql_25 := IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'macete_lesson_plan_resource') > 0, 'ALTER TABLE `macete_lesson_plan_resource` MODIFY `name` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL', 'SELECT 1');
PREPARE limit_statement_25 FROM @limit_sql_25;
EXECUTE limit_statement_25;
SET @limit_sql_26 := IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'macete_lesson_plan_resource') > 0, 'ALTER TABLE `macete_lesson_plan_resource` MODIFY `amount` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL', 'SELECT 1');
PREPARE limit_statement_26 FROM @limit_sql_26;
EXECUTE limit_statement_26;
SET @limit_sql_27 := IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'macete_lesson_plan_section') > 0, 'ALTER TABLE `macete_lesson_plan_section` MODIFY `title` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL', 'SELECT 1');
PREPARE limit_statement_27 FROM @limit_sql_27;
EXECUTE limit_statement_27;
SET @limit_sql_28 := IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'macete_lesson_plan_template') > 0, 'ALTER TABLE `macete_lesson_plan_template` MODIFY `unit` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL', 'SELECT 1');
PREPARE limit_statement_28 FROM @limit_sql_28;
EXECUTE limit_statement_28;
SET @limit_sql_29 := IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'macete_lesson_plan_template_resource') > 0, 'ALTER TABLE `macete_lesson_plan_template_resource` MODIFY `name` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL', 'SELECT 1');
PREPARE limit_statement_29 FROM @limit_sql_29;
EXECUTE limit_statement_29;
SET @limit_sql_30 := IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'macete_lesson_plan_template_resource') > 0, 'ALTER TABLE `macete_lesson_plan_template_resource` MODIFY `amount` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL', 'SELECT 1');
PREPARE limit_statement_30 FROM @limit_sql_30;
EXECUTE limit_statement_30;
SET @limit_sql_31 := IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'macete_lesson_plan_template_section') > 0, 'ALTER TABLE `macete_lesson_plan_template_section` MODIFY `title` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL', 'SELECT 1');
PREPARE limit_statement_31 FROM @limit_sql_31;
EXECUTE limit_statement_31;
