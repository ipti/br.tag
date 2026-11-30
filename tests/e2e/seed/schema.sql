
/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
DROP TABLE IF EXISTS `_course_class_has_class_type`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `_course_class_has_class_type` (
  `id` int NOT NULL AUTO_INCREMENT,
  `course_class_fk` int NOT NULL,
  `course_class_type_fk` int NOT NULL,
  PRIMARY KEY (`id`),
  KEY `course_class_fk` (`course_class_fk`),
  KEY `course_class_type_fk` (`course_class_type_fk`),
  CONSTRAINT `_course_class_has_class_type_ibfk_1` FOREIGN KEY (`course_class_fk`) REFERENCES `course_class` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `_course_class_has_class_type_ibfk_2` FOREIGN KEY (`course_class_type_fk`) REFERENCES `_course_class_types` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `_course_class_types`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `_course_class_types` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `_unusedtable_curricular_matrix`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `_unusedtable_curricular_matrix` (
  `id` int NOT NULL AUTO_INCREMENT,
  `stage_fk` int NOT NULL,
  `discipline_fk` int NOT NULL,
  `school_fk` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `workload` int NOT NULL,
  `credits` int NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `stage_fkey` (`stage_fk`),
  KEY `discipline_fk` (`discipline_fk`),
  KEY `school_fkey` (`school_fk`),
  CONSTRAINT `discipline_fk` FOREIGN KEY (`discipline_fk`) REFERENCES `edcenso_discipline` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `school_fkey` FOREIGN KEY (`school_fk`) REFERENCES `school_identification` (`inep_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `stage_fkey` FOREIGN KEY (`stage_fk`) REFERENCES `edcenso_stage_vs_modality` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `answer`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `answer` (
  `quiz_id` int NOT NULL,
  `question_id` int NOT NULL,
  `student_id` int NOT NULL,
  `seq` int NOT NULL,
  `option_id` int DEFAULT NULL,
  `value` text NOT NULL,
  `complement` text,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`quiz_id`,`question_id`,`student_id`,`seq`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ata_performance`;
/*!50001 DROP VIEW IF EXISTS `ata_performance`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `ata_performance` AS SELECT 
 1 AS `school`,
 1 AS `status`,
 1 AS `city`,
 1 AS `day`,
 1 AS `month`,
 1 AS `year`,
 1 AS `ensino`,
 1 AS `name`,
 1 AS `turn`,
 1 AS `serie`,
 1 AS `school_year`,
 1 AS `classroom_id`,
 1 AS `disciplines`*/;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `attendance`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `attendance` (
  `id_attendance` int NOT NULL AUTO_INCREMENT,
  `date` date NOT NULL,
  `local` varchar(150) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `professional_fk` int NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id_attendance`),
  KEY `attendance_FK` (`professional_fk`),
  CONSTRAINT `attendance_professional_fk` FOREIGN KEY (`professional_fk`) REFERENCES `professional` (`id_professional`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `auth_assignment`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `auth_assignment` (
  `itemname` varchar(64) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `userid` int NOT NULL,
  `bizrule` mediumtext CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci,
  `data` mediumtext CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`itemname`,`userid`),
  KEY `fk_AuthAssignment_1` (`userid`),
  CONSTRAINT `auth_assignment_ibfk_1` FOREIGN KEY (`itemname`) REFERENCES `auth_item` (`name`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_AuthAssignment_1` FOREIGN KEY (`userid`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `auth_item`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `auth_item` (
  `name` varchar(64) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `type` int NOT NULL,
  `description` mediumtext CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci,
  `bizrule` mediumtext CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci,
  `data` mediumtext CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci,
  PRIMARY KEY (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `auth_item_child`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `auth_item_child` (
  `parent` varchar(64) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `child` varchar(64) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  PRIMARY KEY (`parent`,`child`),
  KEY `child` (`child`),
  CONSTRAINT `auth_item_child_ibfk_1` FOREIGN KEY (`parent`) REFERENCES `auth_item` (`name`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `auth_item_child_ibfk_2` FOREIGN KEY (`child`) REFERENCES `auth_item` (`name`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `calendar`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `calendar` (
  `id` int NOT NULL AUTO_INCREMENT,
  `title` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `school_year` int DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `calendar_event`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `calendar_event` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `start_date` datetime NOT NULL,
  `end_date` datetime NOT NULL,
  `calendar_fk` int NOT NULL,
  `calendar_event_type_fk` int NOT NULL,
  `copyable` tinyint(1) NOT NULL,
  `school_fk` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `calendar_events` (`calendar_fk`),
  KEY `event_type` (`calendar_event_type_fk`),
  KEY `school_fk` (`school_fk`),
  CONSTRAINT `calendar_event_ibfk_1` FOREIGN KEY (`school_fk`) REFERENCES `school_identification` (`inep_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `calendar_event_ibfk_2` FOREIGN KEY (`school_fk`) REFERENCES `school_identification` (`inep_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `calendar_events` FOREIGN KEY (`calendar_fk`) REFERENCES `calendar` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `event_type` FOREIGN KEY (`calendar_event_type_fk`) REFERENCES `calendar_event_type` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `calendar_event_type`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `calendar_event_type` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `icon` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `color` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `unique_day` tinyint(1) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `calendar_stages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `calendar_stages` (
  `id` int NOT NULL AUTO_INCREMENT,
  `calendar_fk` int NOT NULL,
  `stage_fk` int NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `calendar_fk` (`calendar_fk`),
  KEY `stage_fk` (`stage_fk`),
  CONSTRAINT `calendar_stages_ibfk_1` FOREIGN KEY (`calendar_fk`) REFERENCES `calendar` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `calendar_stages_ibfk_2` FOREIGN KEY (`stage_fk`) REFERENCES `edcenso_stage_vs_modality` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `calendar_stages_ibfk_3` FOREIGN KEY (`calendar_fk`) REFERENCES `calendar` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `calendar_stages_ibfk_4` FOREIGN KEY (`stage_fk`) REFERENCES `edcenso_stage_vs_modality` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `class`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `class` (
  `id` int NOT NULL AUTO_INCREMENT,
  `discipline_fk` int DEFAULT NULL,
  `classroom_fk` int NOT NULL,
  `day` int NOT NULL,
  `month` int NOT NULL,
  `classtype` char(1) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL DEFAULT 'N',
  `given_class` tinyint NOT NULL DEFAULT '0',
  `schedule` varchar(3) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `fkid` varchar(40) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `id_UNIQUE` (`id`),
  KEY `class_discipline_fkey` (`discipline_fk`),
  KEY `class_classroom_fkey` (`classroom_fk`),
  CONSTRAINT `class_classroom_fkey` FOREIGN KEY (`classroom_fk`) REFERENCES `classroom` (`id`),
  CONSTRAINT `class_discipline_fkey` FOREIGN KEY (`discipline_fk`) REFERENCES `edcenso_discipline` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `class_board`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `class_board` (
  `id` int NOT NULL AUTO_INCREMENT,
  `discipline_fk` int NOT NULL,
  `classroom_fk` int NOT NULL,
  `instructor_fk` int DEFAULT NULL,
  `week_day_monday` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT '0',
  `week_day_tuesday` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT '0',
  `week_day_wednesday` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT '0',
  `week_day_thursday` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT '0',
  `week_day_friday` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT '0',
  `week_day_saturday` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT '0',
  `week_day_sunday` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT '0',
  `estimated_classes` int DEFAULT '0',
  `given_classes` int DEFAULT '0',
  `replaced_classes` int DEFAULT '0',
  `fkid` varchar(40) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `id_UNIQUE` (`id`),
  KEY `discipline_fkey` (`discipline_fk`),
  KEY `classroom_fkey` (`classroom_fk`),
  KEY `instructor_fkey` (`instructor_fk`),
  CONSTRAINT `classroom_fkey` FOREIGN KEY (`classroom_fk`) REFERENCES `classroom` (`id`),
  CONSTRAINT `discipline_fkey` FOREIGN KEY (`discipline_fk`) REFERENCES `edcenso_discipline` (`id`),
  CONSTRAINT `instructor_fkey` FOREIGN KEY (`instructor_fk`) REFERENCES `instructor_identification` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `class_contents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `class_contents` (
  `id` int NOT NULL AUTO_INCREMENT,
  `schedule_fk` int NOT NULL,
  `course_class_fk` int NOT NULL,
  `fkid` varchar(40) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `day` int DEFAULT NULL,
  `month` int DEFAULT NULL,
  `year` int DEFAULT NULL,
  `classroom_fk` int DEFAULT NULL,
  `discipline_fk` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `schedule_fk` (`schedule_fk`),
  KEY `course_class_fk` (`course_class_fk`),
  CONSTRAINT `class_contents_ibfk_3` FOREIGN KEY (`course_class_fk`) REFERENCES `course_class` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `class_diaries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `class_diaries` (
  `id` int NOT NULL AUTO_INCREMENT,
  `schedule_fk` int NOT NULL,
  `student_fk` int NOT NULL,
  `diary` text CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `schedule_fk` (`schedule_fk`),
  KEY `student_fk` (`student_fk`),
  CONSTRAINT `class_diaries_ibfk_1` FOREIGN KEY (`schedule_fk`) REFERENCES `schedule` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `class_diaries_ibfk_2` FOREIGN KEY (`student_fk`) REFERENCES `student_identification` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `class_faults`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `class_faults` (
  `id` int NOT NULL AUTO_INCREMENT,
  `student_fk` int NOT NULL,
  `schedule_fk` int NOT NULL,
  `fkid` varchar(40) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `justification` varchar(200) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `id_UNIQUE` (`id`),
  KEY `fk_class_faults_2` (`student_fk`),
  KEY `schedule_fk` (`schedule_fk`),
  CONSTRAINT `class_faults_ibfk_1` FOREIGN KEY (`schedule_fk`) REFERENCES `schedule` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `class_faults_ibfk_2` FOREIGN KEY (`student_fk`) REFERENCES `student_enrollment` (`student_fk`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `class_faults_ibfk_3` FOREIGN KEY (`schedule_fk`) REFERENCES `schedule` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `classroom`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `classroom` (
  `id` int NOT NULL AUTO_INCREMENT,
  `register_type` varchar(2) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL DEFAULT '20',
  `school_inep_fk` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `room_fk` int DEFAULT NULL,
  `inep_id` varchar(10) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `gov_id` tinytext CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci,
  `name` varchar(80) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `pedagogical_mediation_type` int DEFAULT NULL,
  `initial_hour` varchar(2) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `initial_minute` varchar(2) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `final_hour` varchar(2) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `final_minute` varchar(2) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `week_days_sunday` tinyint(1) NOT NULL,
  `week_days_monday` tinyint(1) NOT NULL,
  `week_days_tuesday` tinyint(1) NOT NULL,
  `week_days_wednesday` tinyint(1) NOT NULL,
  `week_days_thursday` tinyint(1) NOT NULL,
  `week_days_friday` tinyint(1) NOT NULL,
  `week_days_saturday` tinyint(1) NOT NULL,
  `complementary_activity` tinyint(1) DEFAULT NULL,
  `aee` tinyint(1) DEFAULT NULL,
  `assistance_type` smallint NOT NULL,
  `mais_educacao_participator` tinyint(1) DEFAULT NULL,
  `complementary_activity_type_1` int DEFAULT NULL,
  `complementary_activity_type_2` int DEFAULT NULL,
  `complementary_activity_type_3` int DEFAULT NULL,
  `complementary_activity_type_4` int DEFAULT NULL,
  `complementary_activity_type_5` int DEFAULT NULL,
  `complementary_activity_type_6` int DEFAULT NULL,
  `aee_braille` tinyint(1) DEFAULT NULL,
  `aee_optical_nonoptical` tinyint(1) DEFAULT NULL,
  `aee_cognitive_functions` tinyint(1) DEFAULT NULL,
  `aee_mobility_techniques` tinyint(1) DEFAULT NULL,
  `aee_libras` tinyint(1) DEFAULT NULL,
  `aee_caa` tinyint(1) DEFAULT NULL,
  `aee_curriculum_enrichment` tinyint(1) DEFAULT NULL,
  `aee_soroban` tinyint(1) DEFAULT NULL,
  `aee_accessible_teaching` tinyint(1) DEFAULT NULL,
  `aee_portuguese` tinyint(1) DEFAULT NULL,
  `aee_autonomous_life` tinyint(1) DEFAULT NULL,
  `modality` smallint DEFAULT NULL,
  `edcenso_stage_vs_modality_fk` varchar(3) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `edcenso_professional_education_course_fk` int DEFAULT NULL,
  `qualification_course_axis_code` int DEFAULT NULL,
  `total_course_hours` int DEFAULT NULL,
  `discipline_chemistry` smallint DEFAULT NULL,
  `discipline_physics` smallint DEFAULT NULL,
  `discipline_mathematics` smallint DEFAULT NULL,
  `discipline_biology` smallint DEFAULT NULL,
  `discipline_science` smallint DEFAULT NULL,
  `discipline_language_portuguese_literature` smallint DEFAULT NULL,
  `discipline_foreign_language_english` smallint DEFAULT NULL,
  `discipline_foreign_language_spanish` smallint DEFAULT NULL,
  `discipline_foreign_language_franch` smallint DEFAULT NULL,
  `discipline_foreign_language_other` smallint DEFAULT NULL,
  `discipline_arts` smallint DEFAULT NULL,
  `discipline_physical_education` smallint DEFAULT NULL,
  `discipline_history` smallint DEFAULT NULL,
  `discipline_geography` smallint DEFAULT NULL,
  `discipline_philosophy` smallint DEFAULT NULL,
  `discipline_social_study` smallint DEFAULT NULL,
  `discipline_sociology` smallint DEFAULT NULL,
  `discipline_protuguese_secondary_language` smallint DEFAULT NULL,
  `discipline_curricular_stage` smallint DEFAULT NULL,
  `discipline_informatics` smallint DEFAULT NULL,
  `discipline_professional_disciplines` smallint DEFAULT NULL,
  `discipline_special_education_and_inclusive_practices` smallint DEFAULT NULL,
  `discipline_sociocultural_diversity` smallint DEFAULT NULL,
  `discipline_libras` smallint DEFAULT NULL,
  `discipline_pedagogical` smallint DEFAULT NULL,
  `discipline_religious` smallint DEFAULT NULL,
  `discipline_native_language` smallint DEFAULT NULL,
  `discipline_others` smallint DEFAULT NULL,
  `school_year` int NOT NULL,
  `turn` varchar(45) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `create_date` timestamp NULL DEFAULT NULL,
  `hash` bigint DEFAULT NULL,
  `calendar_fk` int DEFAULT NULL,
  `schooling` tinyint(1) DEFAULT NULL,
  `diff_location` smallint DEFAULT NULL,
  `course` int DEFAULT NULL,
  `sedsp_acronym` varchar(2) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `sedsp_school_unity_fk` int DEFAULT NULL,
  `sedsp_classnumber` varchar(3) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `sedsp_sync` int DEFAULT NULL,
  `sedsp_max_physical_capacity` int DEFAULT NULL,
  `censo_own_system_code` varchar(20) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `period` smallint NOT NULL DEFAULT '0',
  `ignore_on_sagres` tinyint NOT NULL DEFAULT '0',
  `is_special_education` tinyint NOT NULL DEFAULT '0',
  `is_alternance` tinyint(1) DEFAULT NULL COMMENT '0=no, 1=yes — Alternance Training Class (INEP 2026 R20 campo 29)',
  `organization_form` tinyint(1) DEFAULT NULL COMMENT '1=serie/ano, 2=periodos semestrais, 3=ciclos, 4=grupos nao seriados, 5=modulos',
  `is_closed` tinyint NOT NULL DEFAULT '0',
  `classroom_status` int NOT NULL DEFAULT '2',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `capacity` int DEFAULT NULL,
  `is_prosic` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `id` (`id`,`school_inep_fk`),
  KEY `school_inep_fk` (`school_inep_fk`),
  KEY `edcenso_professional_education_course_fk` (`edcenso_professional_education_course_fk`),
  KEY `classroom_calendar` (`calendar_fk`),
  KEY `sedsp_school_unity_fk` (`sedsp_school_unity_fk`),
  KEY `status` (`classroom_status`),
  KEY `fk_classroom_room` (`room_fk`),
  CONSTRAINT `classroom_calendar` FOREIGN KEY (`calendar_fk`) REFERENCES `calendar` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `classroom_ibfk_1` FOREIGN KEY (`school_inep_fk`) REFERENCES `school_identification` (`inep_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `classroom_ibfk_4` FOREIGN KEY (`edcenso_professional_education_course_fk`) REFERENCES `edcenso_professional_education_course` (`id`),
  CONSTRAINT `classroom_ibfk_5` FOREIGN KEY (`sedsp_school_unity_fk`) REFERENCES `sedsp_school_unities` (`id`) ON DELETE CASCADE,
  CONSTRAINT `classroom_ibfk_6` FOREIGN KEY (`classroom_status`) REFERENCES `classroom_status` (`id`),
  CONSTRAINT `fk_classroom_room` FOREIGN KEY (`room_fk`) REFERENCES `school_room` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `classroom_enrollment`;
/*!50001 DROP VIEW IF EXISTS `classroom_enrollment`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `classroom_enrollment` AS SELECT 
 1 AS `enrollment`,
 1 AS `name`,
 1 AS `sex`,
 1 AS `birthday`,
 1 AS `situation`,
 1 AS `admission_type`,
 1 AS `status`,
 1 AS `daily_order`,
 1 AS `nation`,
 1 AS `nationality`,
 1 AS `city`,
 1 AS `uf`,
 1 AS `address`,
 1 AS `number`,
 1 AS `complement`,
 1 AS `neighborhood`,
 1 AS `cc`,
 1 AS `cc_new`,
 1 AS `cc_number`,
 1 AS `cc_book`,
 1 AS `cc_sheet`,
 1 AS `parents`,
 1 AS `deficiency`,
 1 AS `classroom_id`,
 1 AS `year`*/;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `classroom_has_course_plan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `classroom_has_course_plan` (
  `id` int NOT NULL AUTO_INCREMENT,
  `classroom_fk` int NOT NULL,
  `course_plan_fk` int NOT NULL,
  `fkid` varchar(40) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_classroom_has_course_plan_1_idx` (`classroom_fk`),
  KEY `fk_classroom_has_course_plan_2_idx` (`course_plan_fk`),
  CONSTRAINT `fk_classroom_has_course_plan_1` FOREIGN KEY (`classroom_fk`) REFERENCES `classroom` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_classroom_has_course_plan_2` FOREIGN KEY (`course_plan_fk`) REFERENCES `course_plan` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `classroom_instructors`;
/*!50001 DROP VIEW IF EXISTS `classroom_instructors`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `classroom_instructors` AS SELECT 
 1 AS `id`,
 1 AS `name`,
 1 AS `school_inep_fk`,
 1 AS `time`,
 1 AS `assistance_type`,
 1 AS `modality`,
 1 AS `stage`,
 1 AS `week_days`,
 1 AS `instructor_id`,
 1 AS `birthday_date`,
 1 AS `instructor_name`,
 1 AS `scholarity`,
 1 AS `disciplines`,
 1 AS `school_year`*/;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `classroom_qtd_students`;
/*!50001 DROP VIEW IF EXISTS `classroom_qtd_students`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `classroom_qtd_students` AS SELECT 
 1 AS `school_inep_fk`,
 1 AS `inep_id`,
 1 AS `id`,
 1 AS `name`,
 1 AS `time`,
 1 AS `schooling`,
 1 AS `complementary_activity`,
 1 AS `aee`,
 1 AS `modality`,
 1 AS `stage`,
 1 AS `students`,
 1 AS `school_year`,
 1 AS `status`*/;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `classroom_status`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `classroom_status` (
  `id` int NOT NULL,
  `name` varchar(50) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `classroom_vs_grade_rules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `classroom_vs_grade_rules` (
  `id` int NOT NULL AUTO_INCREMENT,
  `classroom_fk` int NOT NULL,
  `grade_rules_fk` int NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `classroom_vs_grade_rules_fk_classroom` (`classroom_fk`),
  KEY `classroom_vs_grade_rules_fk_grade_rules` (`grade_rules_fk`),
  CONSTRAINT `classroom_vs_grade_rules_fk_classroom` FOREIGN KEY (`classroom_fk`) REFERENCES `classroom` (`id`),
  CONSTRAINT `classroom_vs_grade_rules_fk_grade_rules` FOREIGN KEY (`grade_rules_fk`) REFERENCES `grade_rules` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `course_class`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `course_class` (
  `id` int NOT NULL AUTO_INCREMENT,
  `order` int NOT NULL,
  `content` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `course_plan_fk` int NOT NULL,
  `fkid` varchar(40) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `methodology` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_course_class_1_idx` (`course_plan_fk`),
  CONSTRAINT `fk_course_class_1` FOREIGN KEY (`course_plan_fk`) REFERENCES `course_plan` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `course_class_abilities`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `course_class_abilities` (
  `id` int NOT NULL AUTO_INCREMENT,
  `description` varchar(2000) NOT NULL,
  `code` varchar(20) DEFAULT NULL,
  `type` varchar(50) NOT NULL,
  `edcenso_discipline_fk` int NOT NULL,
  `edcenso_stage_vs_modality_fk` int NOT NULL,
  `parent_fk` int DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `edcenso_discipline_fk` (`edcenso_discipline_fk`),
  KEY `edcenso_stage_vs_modality_fk` (`edcenso_stage_vs_modality_fk`),
  KEY `parent_fk` (`parent_fk`),
  CONSTRAINT `course_class_abilities_ibfk_1` FOREIGN KEY (`edcenso_discipline_fk`) REFERENCES `edcenso_discipline` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `course_class_abilities_ibfk_2` FOREIGN KEY (`edcenso_stage_vs_modality_fk`) REFERENCES `edcenso_stage_vs_modality` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `course_class_abilities_ibfk_3` FOREIGN KEY (`parent_fk`) REFERENCES `course_class_abilities` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `course_class_has_class_ability`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `course_class_has_class_ability` (
  `id` int NOT NULL AUTO_INCREMENT,
  `course_class_fk` int NOT NULL,
  `course_class_ability_fk` int NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `course_class_fk` (`course_class_fk`),
  KEY `course_class_competence_fk` (`course_class_ability_fk`),
  CONSTRAINT `course_class_has_class_ability_ibfk_1` FOREIGN KEY (`course_class_fk`) REFERENCES `course_class` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `course_class_has_class_ability_ibfk_2` FOREIGN KEY (`course_class_ability_fk`) REFERENCES `course_class_abilities` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `course_class_has_class_resource`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `course_class_has_class_resource` (
  `id` int NOT NULL AUTO_INCREMENT,
  `course_class_fk` int NOT NULL,
  `course_class_resource_fk` int NOT NULL,
  `amount` int unsigned DEFAULT '0',
  `fkid` varchar(40) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_course_class_resource_1_idx` (`course_class_fk`),
  KEY `course_class_resource_fk` (`course_class_resource_fk`),
  CONSTRAINT `course_class_has_class_resource_ibfk_1` FOREIGN KEY (`course_class_resource_fk`) REFERENCES `course_class_resources` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_course_class_has_class_resource_1` FOREIGN KEY (`course_class_fk`) REFERENCES `course_class` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `course_class_resources`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `course_class_resources` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `course_plan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `course_plan` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `school_inep_fk` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `modality_fk` int NOT NULL,
  `discipline_fk` int DEFAULT NULL,
  `users_fk` int DEFAULT NULL,
  `creation_date` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `fkid` varchar(40) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `situation` enum('APROVADO','PENDENTE','REJEITADO') CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `start_date` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `observation` varchar(500) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_course_plan_2_idx` (`modality_fk`),
  KEY `fk_course_plan_3_idx` (`discipline_fk`),
  KEY `fk_course_plan_1_idx` (`school_inep_fk`),
  KEY `users_fk` (`users_fk`),
  CONSTRAINT `course_plan_ibfk_1` FOREIGN KEY (`users_fk`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `course_plan_ibfk_2` FOREIGN KEY (`users_fk`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `course_plan_ibfk_3` FOREIGN KEY (`users_fk`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `course_plan_ibfk_4` FOREIGN KEY (`users_fk`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_course_plan_1` FOREIGN KEY (`school_inep_fk`) REFERENCES `school_identification` (`inep_id`),
  CONSTRAINT `fk_course_plan_2` FOREIGN KEY (`modality_fk`) REFERENCES `edcenso_stage_vs_modality` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_course_plan_3` FOREIGN KEY (`discipline_fk`) REFERENCES `edcenso_discipline` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `course_plan_discipline_vs_abilities`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `course_plan_discipline_vs_abilities` (
  `id` int NOT NULL AUTO_INCREMENT,
  `course_plan_fk` int NOT NULL,
  `discipline_fk` int NOT NULL,
  `course_class_fk` int NOT NULL,
  `ability_fk` int NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `course_plan_discipline_vs_abilities_course_plan_fk` (`course_plan_fk`),
  KEY `course_plan_discipline_vs_abilities_discipline_fk` (`discipline_fk`),
  KEY `course_plan_discipline_vs_abilities_course_class_fk` (`course_class_fk`),
  KEY `course_plan_discipline_vs_abilities_ability_fk` (`ability_fk`),
  CONSTRAINT `course_plan_discipline_vs_abilities_ability_fk` FOREIGN KEY (`ability_fk`) REFERENCES `course_class_abilities` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `course_plan_discipline_vs_abilities_course_class_fk` FOREIGN KEY (`course_class_fk`) REFERENCES `course_class` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `course_plan_discipline_vs_abilities_course_plan_fk` FOREIGN KEY (`course_plan_fk`) REFERENCES `course_plan` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `course_plan_discipline_vs_abilities_discipline_fk` FOREIGN KEY (`discipline_fk`) REFERENCES `edcenso_discipline` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `curricular_matrix`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `curricular_matrix` (
  `id` int NOT NULL AUTO_INCREMENT,
  `stage_fk` int NOT NULL,
  `discipline_fk` int NOT NULL,
  `workload` float NOT NULL,
  `credits` int NOT NULL,
  `school_year` int NOT NULL,
  `hash` bigint DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `discipline_fk` (`discipline_fk`),
  KEY `stage_fk` (`stage_fk`),
  CONSTRAINT `curricular_matrix_ibfk_1` FOREIGN KEY (`stage_fk`) REFERENCES `edcenso_stage_vs_modality` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `curricular_matrix_ibfk_2` FOREIGN KEY (`discipline_fk`) REFERENCES `edcenso_discipline` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `diary_entry_lock`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `diary_entry_lock` (
  `id` int NOT NULL AUTO_INCREMENT,
  `school_inep_fk` varchar(8) NOT NULL,
  `classroom_fk` int NOT NULL DEFAULT '0',
  `entry_type` varchar(16) NOT NULL,
  `locked` tinyint(1) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `diary_entry_lock_scope` (`school_inep_fk`,`classroom_fk`,`entry_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `diary_entry_lock_year`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `diary_entry_lock_year` (
  `id` int NOT NULL AUTO_INCREMENT,
  `school_inep_fk` varchar(8) NOT NULL,
  `school_year` int NOT NULL,
  `classroom_fk` int NOT NULL DEFAULT '0',
  `entry_type` varchar(16) NOT NULL,
  `locked` tinyint(1) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `diary_entry_lock_year_scope` (`school_inep_fk`,`school_year`,`classroom_fk`,`entry_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `diary_entry_lock_year_migration`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `diary_entry_lock_year_migration` (
  `id` tinyint NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `dms_persistent_objects`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `dms_persistent_objects` (
  `DB_NAME` varchar(65) NOT NULL,
  `TABLE_NAME` varchar(65) NOT NULL,
  `OBJ_NAME` varchar(65) NOT NULL,
  `OBJ_TYPE` char(1) NOT NULL,
  `CREATE_STMT` text NOT NULL,
  `CREATE_ORDER` int DEFAULT NULL,
  `ACTIVITY_ID` char(36) NOT NULL,
  PRIMARY KEY (`DB_NAME`,`TABLE_NAME`,`OBJ_NAME`,`OBJ_TYPE`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `edcenso_aee_activity`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `edcenso_aee_activity` (
  `id` int NOT NULL,
  `name` varchar(200) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `id` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `edcenso_aggregated_stage`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `edcenso_aggregated_stage` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `edcenso_alias`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `edcenso_alias` (
  `register` int DEFAULT NULL,
  `corder` int DEFAULT NULL,
  `attr` varchar(180) DEFAULT NULL,
  `cdesc` varchar(180) DEFAULT NULL,
  `default` varchar(180) DEFAULT NULL,
  `stable` varchar(180) DEFAULT NULL,
  `year` smallint DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `edcenso_base_disciplines`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `edcenso_base_disciplines` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(200) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `id` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `edcenso_city`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `edcenso_city` (
  `id` int NOT NULL,
  `edcenso_uf_fk` int NOT NULL,
  `name` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `cep_initial` varchar(9) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `cep_final` varchar(9) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `ddd1` smallint DEFAULT NULL,
  `ddd2` smallint DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `id` (`id`),
  KEY `edcenso_uf_fk` (`edcenso_uf_fk`),
  CONSTRAINT `edcenso_city_ibfk_1` FOREIGN KEY (`edcenso_uf_fk`) REFERENCES `edcenso_uf` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `edcenso_complementary_activity_type`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `edcenso_complementary_activity_type` (
  `id` int NOT NULL,
  `name` varchar(200) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `deprecated` tinyint DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `id` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `edcenso_course_of_higher_education`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `edcenso_course_of_higher_education` (
  `cod` int NOT NULL,
  `area` varchar(45) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `id` varchar(6) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `name` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `degree` varchar(12) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `cine_id` varchar(10) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `id` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `edcenso_discipline`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `edcenso_discipline` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(200) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `edcenso_base_discipline_fk` int NOT NULL,
  `abbreviation` varchar(45) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `requires_exam` tinyint(1) NOT NULL DEFAULT '1',
  `report_text` varchar(25) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `id` (`id`),
  KEY `edcenso_discipline_FK` (`edcenso_base_discipline_fk`),
  CONSTRAINT `edcenso_discipline_FK` FOREIGN KEY (`edcenso_base_discipline_fk`) REFERENCES `edcenso_base_disciplines` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `edcenso_district`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `edcenso_district` (
  `id` int NOT NULL AUTO_INCREMENT,
  `edcenso_city_fk` int NOT NULL,
  `code` smallint NOT NULL,
  `name` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `id` (`id`),
  KEY `edcenso_city_fk` (`edcenso_city_fk`),
  CONSTRAINT `edcenso_district_ibfk_1` FOREIGN KEY (`edcenso_city_fk`) REFERENCES `edcenso_city` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `edcenso_ies`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `edcenso_ies` (
  `id` int NOT NULL,
  `name` varchar(150) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `edcenso_uf_fk` int DEFAULT NULL,
  `edcenso_city_fk` int DEFAULT NULL,
  `administrative_dependency_code` smallint DEFAULT NULL,
  `administrative_dependency_name` varchar(9) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `institution_type` varchar(15) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `working_status` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `id` (`id`),
  KEY `edcenso_uf_fk` (`edcenso_uf_fk`),
  KEY `edcenso_city_fk` (`edcenso_city_fk`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `edcenso_indigenous_people`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `edcenso_indigenous_people` (
  `id` int NOT NULL AUTO_INCREMENT,
  `id_indigenous_people` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `name` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `edcenso_nation`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `edcenso_nation` (
  `id` int NOT NULL,
  `acronym` varchar(3) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `name` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `id` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `edcenso_native_languages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `edcenso_native_languages` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `id` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `edcenso_notary_office`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `edcenso_notary_office` (
  `id` int NOT NULL AUTO_INCREMENT,
  `cod` varchar(10) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `name` varchar(300) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `city` varchar(10) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `uf` varchar(2) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `serventia` varchar(10) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `id` (`id`),
  UNIQUE KEY `cod_UNIQUE` (`cod`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `edcenso_organ_id_emitter`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `edcenso_organ_id_emitter` (
  `id` int NOT NULL,
  `name` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `id` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `edcenso_professional_education_course`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `edcenso_professional_education_course` (
  `id` int NOT NULL,
  `axis_id` tinyint unsigned DEFAULT NULL,
  `minimum_hours` smallint unsigned DEFAULT NULL,
  `name` varchar(200) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `id` (`id`),
  KEY `fk_edcenso_professional_education_course_axis` (`axis_id`),
  CONSTRAINT `fk_edcenso_professional_education_course_axis` FOREIGN KEY (`axis_id`) REFERENCES `edcenso_professional_education_course_axis` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `edcenso_professional_education_course_axis`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `edcenso_professional_education_course_axis` (
  `id` tinyint unsigned NOT NULL,
  `name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `edcenso_regional_education_organ`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `edcenso_regional_education_organ` (
  `id` int NOT NULL AUTO_INCREMENT,
  `edcenso_city_fk` int NOT NULL,
  `code` varchar(5) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `name` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`,`edcenso_city_fk`),
  KEY `edcenso_city_fk` (`edcenso_city_fk`),
  CONSTRAINT `edcenso_regional_education_organ_ibfk_1` FOREIGN KEY (`edcenso_city_fk`) REFERENCES `edcenso_city` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `edcenso_school_stages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `edcenso_school_stages` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `id` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `edcenso_stage_vs_modality`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `edcenso_stage_vs_modality` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `alias` varchar(20) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `stage` int NOT NULL,
  `edcenso_associated_stage_id` int DEFAULT NULL,
  `is_edcenso_stage` int NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `unified_frequency` int DEFAULT '0',
  `aggregated_stage` int DEFAULT NULL,
  `organization_form_sgp` int DEFAULT NULL,
  `organization_total_quantity_sgp` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `id` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `edcenso_stage_vs_modality_complementary`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `edcenso_stage_vs_modality_complementary` (
  `id` int NOT NULL AUTO_INCREMENT,
  `fk_edcenso_stage_vs_modality` int NOT NULL,
  `educational_mediation_types` tinyint(1) DEFAULT NULL,
  `modalities` tinyint(1) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_edcenso_stage_vs_modality` (`fk_edcenso_stage_vs_modality`),
  CONSTRAINT `fk_edcenso_stage_vs_modality` FOREIGN KEY (`fk_edcenso_stage_vs_modality`) REFERENCES `edcenso_stage_vs_modality` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `edcenso_uf`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `edcenso_uf` (
  `id` int NOT NULL,
  `acronym` varchar(2) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `name` varchar(20) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `id` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `enrollment_online_enrollment_solicitation`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `enrollment_online_enrollment_solicitation` (
  `id` int NOT NULL AUTO_INCREMENT,
  `school_inep_id_fk` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `enrollment_online_student_identification_fk` int NOT NULL,
  `status` int DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_enrollment_online_enrollment_solicitation_1_idx` (`school_inep_id_fk`),
  KEY `fk_enrollment_online_enrollment_solicitation_2` (`enrollment_online_student_identification_fk`),
  CONSTRAINT `fk_enrollment_online_enrollment_solicitation_1` FOREIGN KEY (`school_inep_id_fk`) REFERENCES `school_identification` (`inep_id`),
  CONSTRAINT `fk_enrollment_online_enrollment_solicitation_2` FOREIGN KEY (`enrollment_online_student_identification_fk`) REFERENCES `enrollment_online_student_identification` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `enrollment_online_event_vs_edcenso_stage`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `enrollment_online_event_vs_edcenso_stage` (
  `id` int NOT NULL AUTO_INCREMENT,
  `pre_enrollment_event_fk` int NOT NULL,
  `edcenso_stage_fk` int NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_pre_enrollment_event` (`pre_enrollment_event_fk`),
  KEY `fk_edcenso_stage` (`edcenso_stage_fk`),
  CONSTRAINT `fk_edcenso_stage` FOREIGN KEY (`edcenso_stage_fk`) REFERENCES `edcenso_stage_vs_modality` (`id`),
  CONSTRAINT `fk_pre_enrollment_event` FOREIGN KEY (`pre_enrollment_event_fk`) REFERENCES `enrollment_online_pre_enrollment_event_online` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `enrollment_online_pre_enrollment_event_online`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `enrollment_online_pre_enrollment_event_online` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `start_date` datetime NOT NULL,
  `end_date` datetime NOT NULL,
  `year` int NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `enrollment_online_student_identification`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `enrollment_online_student_identification` (
  `classroom_inep_id` varchar(12) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `classroom_fk` int DEFAULT NULL,
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `user_fk` int DEFAULT NULL,
  `birthday` varchar(10) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `cpf` varchar(11) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `sex` smallint NOT NULL,
  `color_race` smallint NOT NULL,
  `deficiency` tinyint(1) NOT NULL,
  `deficiency_type_blindness` tinyint(1) DEFAULT NULL,
  `deficiency_type_low_vision` tinyint(1) DEFAULT NULL,
  `deficiency_type_deafness` tinyint(1) DEFAULT NULL,
  `deficiency_type_disability_hearing` tinyint(1) DEFAULT NULL,
  `deficiency_type_deafblindness` tinyint(1) DEFAULT NULL,
  `deficiency_type_phisical_disability` tinyint(1) DEFAULT NULL,
  `deficiency_type_intelectual_disability` tinyint(1) DEFAULT NULL,
  `deficiency_type_multiple_disabilities` tinyint(1) DEFAULT NULL,
  `deficiency_type_autism` tinyint(1) DEFAULT NULL,
  `deficiency_type_gifted` tinyint(1) DEFAULT NULL,
  `last_change` timestamp NULL DEFAULT NULL,
  `filiation_1` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `filiation_2` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `responsable_name` varchar(90) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `responsable_cpf` varchar(11) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `responsable_telephone` varchar(11) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `cep` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `address` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `number` varchar(10) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `complement` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `neighborhood` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `residence_zone` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `edcenso_city_fk` int DEFAULT NULL,
  `edcenso_uf_fk` int DEFAULT NULL,
  `unavailable` tinyint(1) NOT NULL DEFAULT '0',
  `student_fk` int DEFAULT NULL,
  `edcenso_stage_vs_modality_fk` int DEFAULT NULL,
  `stages_vacancy_pre_registration_fk` int DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `filiation` smallint NOT NULL,
  `nationality` smallint NOT NULL,
  `edcenso_nation_fk` int NOT NULL,
  `pre_enrollment_event_fk` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `id` (`id`),
  KEY `fk_student_pre_identification_1` (`classroom_fk`),
  KEY `fk_student_pre_identification_2` (`edcenso_city_fk`),
  KEY `fk_student_pre_identification_3` (`edcenso_uf_fk`),
  KEY `fk_student_pre_identification_4` (`student_fk`),
  KEY `edcenso_stage_vs_modality_fk` (`edcenso_stage_vs_modality_fk`),
  KEY `stages_vacancy_pre_registration_fk` (`stages_vacancy_pre_registration_fk`),
  KEY `fk_oesi_user` (`user_fk`),
  KEY `fk_student_identification_pre_enrollment_event` (`pre_enrollment_event_fk`),
  CONSTRAINT `fk_oesi_city` FOREIGN KEY (`edcenso_city_fk`) REFERENCES `edcenso_city` (`id`),
  CONSTRAINT `fk_oesi_classroom` FOREIGN KEY (`classroom_fk`) REFERENCES `classroom` (`id`),
  CONSTRAINT `fk_oesi_stage_modality` FOREIGN KEY (`edcenso_stage_vs_modality_fk`) REFERENCES `edcenso_stage_vs_modality` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_oesi_student` FOREIGN KEY (`student_fk`) REFERENCES `student_identification` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_oesi_user` FOREIGN KEY (`user_fk`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_student_identification_pre_enrollment_event` FOREIGN KEY (`pre_enrollment_event_fk`) REFERENCES `enrollment_online_pre_enrollment_event_online` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `farmer_register`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `farmer_register` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `cpf` varchar(11) NOT NULL,
  `phone` varchar(11) DEFAULT NULL,
  `group_type` enum('Fornecedor Individual','Grupo Formal','Grupo Informal') DEFAULT NULL,
  `reference_id` varchar(36) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `status` enum('Inativo','Ativo') DEFAULT 'Ativo',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `feature_flags`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `feature_flags` (
  `feature_name` varchar(64) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `active` tinyint(1) NOT NULL DEFAULT '1',
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`feature_name`),
  CONSTRAINT `fk_feature_flags_auth_item` FOREIGN KEY (`feature_name`) REFERENCES `auth_item` (`name`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `food`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `food` (
  `id` int NOT NULL,
  `description` varchar(512) DEFAULT NULL,
  `category` varchar(512) DEFAULT NULL,
  `humidity_percents` varchar(512) DEFAULT NULL,
  `energy_kcal` varchar(512) DEFAULT NULL,
  `energy_kj` varchar(512) DEFAULT NULL,
  `protein_g` varchar(512) DEFAULT NULL,
  `lipidius_g` varchar(512) DEFAULT NULL,
  `cholesterol_mg` varchar(512) DEFAULT NULL,
  `carbohydrate_g` varchar(512) DEFAULT NULL,
  `fiber_g` varchar(512) DEFAULT NULL,
  `ashes_g` varchar(512) DEFAULT NULL,
  `calcium_mg` varchar(512) DEFAULT NULL,
  `magnesium_mg` varchar(512) DEFAULT NULL,
  `manganese_mg` varchar(512) DEFAULT NULL,
  `phosphorus_mg` varchar(512) DEFAULT NULL,
  `iron_mg` varchar(512) DEFAULT NULL,
  `sodium_mg` varchar(512) DEFAULT NULL,
  `potassium_mg` varchar(512) DEFAULT NULL,
  `copper_mg` varchar(512) DEFAULT NULL,
  `zinc_mg` varchar(512) DEFAULT NULL,
  `retinol_mcg` varchar(512) DEFAULT NULL,
  `re_mcg` varchar(512) DEFAULT NULL,
  `rae_mcg` varchar(512) DEFAULT NULL,
  `tiamina_mg` varchar(512) DEFAULT NULL,
  `riboflavin_mg` varchar(512) DEFAULT NULL,
  `pyridoxine_mg` varchar(512) DEFAULT NULL,
  `niacin_mg` varchar(512) DEFAULT NULL,
  `vitaminC_mg` varchar(512) DEFAULT NULL,
  `alias_id` int DEFAULT NULL,
  `measurementUnit` enum('g','l','u') DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `food_expiration_alert_group`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `food_expiration_alert_group` (
  `id` int NOT NULL AUTO_INCREMENT,
  `school_fk` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `alert_days` int NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_food_expiration_alert_group_school_fk` (`school_fk`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `food_expiration_alert_group_food`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `food_expiration_alert_group_food` (
  `group_fk` int NOT NULL,
  `food_fk` int NOT NULL,
  PRIMARY KEY (`group_fk`,`food_fk`),
  KEY `idx_food_expiration_alert_group_food_food_fk` (`food_fk`),
  CONSTRAINT `fk_faegf_food` FOREIGN KEY (`food_fk`) REFERENCES `food` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_faegf_group` FOREIGN KEY (`group_fk`) REFERENCES `food_expiration_alert_group` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `food_expiration_alert_school_config`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `food_expiration_alert_school_config` (
  `school_fk` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `default_days` int DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`school_fk`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `food_ingredient`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `food_ingredient` (
  `id` int NOT NULL AUTO_INCREMENT,
  `observation` varchar(191) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `amount` int NOT NULL,
  `replaceable` tinyint(1) DEFAULT NULL,
  `food_menu_meal_componentId` int DEFAULT NULL,
  `food_measurement_fk` int DEFAULT NULL,
  `food_id_fk` int NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `measurement_for_unit` enum('g','ml','Kg','L') CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `amount_for_unit` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `id` (`id`),
  KEY `food_ingredient_food_menu_meal_componentId_fkey` (`food_menu_meal_componentId`),
  KEY `food_measurement_fk` (`food_measurement_fk`),
  KEY `food_ingredient_food_id_fk_key` (`food_id_fk`),
  CONSTRAINT `food_ingredient_food_menu_meal_componentId_fkey` FOREIGN KEY (`food_menu_meal_componentId`) REFERENCES `food_menu_meal_component` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `food_ingredient_ibfk_1` FOREIGN KEY (`food_measurement_fk`) REFERENCES `food_measurement` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `food_ingredient_alternatives`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `food_ingredient_alternatives` (
  `id` int NOT NULL AUTO_INCREMENT,
  `food_ingredient_fk` int NOT NULL,
  `food_fk` int NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_food_ingredient_alternatives_1` (`food_ingredient_fk`),
  KEY `fk_food_ingredient_alternatives_2` (`food_fk`),
  CONSTRAINT `fk_food_ingredient_alternatives_1` FOREIGN KEY (`food_ingredient_fk`) REFERENCES `food_ingredient` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `food_inventory`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `food_inventory` (
  `id` int NOT NULL AUTO_INCREMENT,
  `school_fk` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `food_fk` int NOT NULL,
  `supplier` varchar(255) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `amount` float NOT NULL,
  `measurementUnit` enum('g','Kg','l','pacote','unidade') CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `expiration_date` date DEFAULT NULL,
  `status` enum('Disponivel','Acabando','Emfalta') CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT 'Disponivel',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_school_inventory` (`school_fk`),
  KEY `fk_food_inventory` (`food_fk`),
  CONSTRAINT `fk_school_inventory` FOREIGN KEY (`school_fk`) REFERENCES `school_identification` (`inep_id`) ON UPDATE CASCADE,
  CONSTRAINT `food_fk` FOREIGN KEY (`food_fk`) REFERENCES `food` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `food_inventory_received`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `food_inventory_received` (
  `id` int NOT NULL AUTO_INCREMENT,
  `amount` float NOT NULL,
  `foodSource` enum('Varejista','Agricultura_Familiar') CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `date` datetime DEFAULT CURRENT_TIMESTAMP,
  `food_inventory_fk` int NOT NULL,
  `food_fk` int DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `received_food_inventories` (`food_inventory_fk`),
  KEY `food_inventory_received_food_fk` (`food_fk`),
  CONSTRAINT `food_inventory_received_food_fk` FOREIGN KEY (`food_fk`) REFERENCES `food` (`id`),
  CONSTRAINT `received_food_inventories` FOREIGN KEY (`food_inventory_fk`) REFERENCES `food_inventory` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `food_inventory_spent`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `food_inventory_spent` (
  `id` int NOT NULL AUTO_INCREMENT,
  `amount` float NOT NULL,
  `date` datetime DEFAULT CURRENT_TIMESTAMP,
  `motivation` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `food_inventory_fk` int NOT NULL,
  `food_fk` int DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `spent_food_inventories` (`food_inventory_fk`),
  KEY `food_inventory_spent_food_fk` (`food_fk`),
  CONSTRAINT `food_inventory_spent_food_fk` FOREIGN KEY (`food_fk`) REFERENCES `food` (`id`),
  CONSTRAINT `spent_food_inventories` FOREIGN KEY (`food_inventory_fk`) REFERENCES `food_inventory` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `food_meal_type`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `food_meal_type` (
  `id` int NOT NULL AUTO_INCREMENT,
  `description` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `food_measurement`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `food_measurement` (
  `id` int NOT NULL AUTO_INCREMENT,
  `unit` enum('Concha','Colher','Cálice','Caneca','Dedo','Dedo de copo','Dedo de caneca','Pitada','Punhado') NOT NULL,
  `value` float NOT NULL,
  `measure` enum('Kg','mg','g','ml','L') NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `food_menu`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `food_menu` (
  `id` int NOT NULL AUTO_INCREMENT,
  `description` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `observation` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `start_date` date NOT NULL,
  `final_date` date NOT NULL,
  `adjusted` tinyint(1) DEFAULT '0',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `include_saturday` tinyint(1) DEFAULT '0',
  `week` varchar(1) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `food_menu_meal`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `food_menu_meal` (
  `id` int NOT NULL AUTO_INCREMENT,
  `description` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `observation` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `sequence` int DEFAULT NULL,
  `food_meal_type_fk` int NOT NULL,
  `friday` tinyint(1) NOT NULL DEFAULT '0',
  `monday` tinyint(1) NOT NULL DEFAULT '0',
  `saturday` tinyint(1) NOT NULL DEFAULT '0',
  `sunday` tinyint(1) NOT NULL DEFAULT '0',
  `thursday` tinyint(1) NOT NULL DEFAULT '0',
  `tuesday` tinyint(1) NOT NULL DEFAULT '0',
  `wednesday` tinyint(1) NOT NULL DEFAULT '0',
  `food_menuId` int DEFAULT NULL,
  `meal_time` time DEFAULT NULL,
  `turn` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `meal_type_food_menu_meal` (`food_meal_type_fk`),
  KEY `food_menu_meal_food_menuId_fkey` (`food_menuId`),
  CONSTRAINT `food_menu_meal_food_menuId_fkey` FOREIGN KEY (`food_menuId`) REFERENCES `food_menu` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `meal_type_food_menu_meal` FOREIGN KEY (`food_meal_type_fk`) REFERENCES `food_meal_type` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `food_menu_meal_component`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `food_menu_meal_component` (
  `id` int NOT NULL AUTO_INCREMENT,
  `description` varchar(191) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `observation` varchar(191) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `food_menu_mealId` int DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `food_menu_meal_component_food_menu_mealId_fkey` (`food_menu_mealId`),
  CONSTRAINT `food_menu_meal_component_food_menu_mealId_fkey` FOREIGN KEY (`food_menu_mealId`) REFERENCES `food_menu_meal` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `food_menu_vs_edcenso_stage_vs_modality`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `food_menu_vs_edcenso_stage_vs_modality` (
  `id` int NOT NULL AUTO_INCREMENT,
  `edcenso_stage_vs_modality_fk` int NOT NULL,
  `food_menu_fk` int NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `edcenso_stage_vs_modality_fk` (`edcenso_stage_vs_modality_fk`),
  KEY `food_menu_fk` (`food_menu_fk`),
  CONSTRAINT `food_menu_vs_edcenso_stage_vs_modality_ibfk_1` FOREIGN KEY (`edcenso_stage_vs_modality_fk`) REFERENCES `edcenso_stage_vs_modality` (`id`),
  CONSTRAINT `food_menu_vs_edcenso_stage_vs_modality_ibfk_2` FOREIGN KEY (`food_menu_fk`) REFERENCES `food_menu` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `food_menu_vs_food_public_target`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `food_menu_vs_food_public_target` (
  `id` int NOT NULL AUTO_INCREMENT,
  `food_menu_fk` int DEFAULT NULL,
  `food_public_target_fk` int DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `food_menu_vs_food_public_target_UN` (`id`),
  KEY `food_menu_vs_food_public_target_FK` (`food_menu_fk`),
  KEY `food_menu_vs_food_public_target_FK_1` (`food_public_target_fk`),
  CONSTRAINT `food_menu_vs_food_public_target_FK` FOREIGN KEY (`food_menu_fk`) REFERENCES `food_menu` (`id`),
  CONSTRAINT `food_menu_vs_food_public_target_FK_1` FOREIGN KEY (`food_public_target_fk`) REFERENCES `food_public_target` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `food_notice`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `food_notice` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `date` date NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `status` enum('Inativo','Ativo') DEFAULT 'Ativo',
  `reference_id` varchar(36) DEFAULT NULL,
  `file_name` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `food_notice_item`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `food_notice_item` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `description` varchar(1000) DEFAULT NULL,
  `measurement` varchar(20) NOT NULL,
  `year_amount` varchar(20) DEFAULT NULL,
  `food_id` int DEFAULT NULL,
  `foodNotice_fk` int DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_food_notice_item_food_notice` (`foodNotice_fk`),
  KEY `fk_food_notice_item_food` (`food_id`),
  CONSTRAINT `fk_food_notice_item_food` FOREIGN KEY (`food_id`) REFERENCES `food` (`id`),
  CONSTRAINT `fk_food_notice_item_food_notice` FOREIGN KEY (`foodNotice_fk`) REFERENCES `food_notice` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `food_public_target`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `food_public_target` (
  `name` varchar(100) DEFAULT NULL,
  `id` int NOT NULL AUTO_INCREMENT,
  PRIMARY KEY (`id`),
  UNIQUE KEY `food_public_target_UN` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `food_request`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `food_request` (
  `id` int NOT NULL AUTO_INCREMENT,
  `date` datetime DEFAULT CURRENT_TIMESTAMP,
  `status` enum('Em andamento','Finalizado') DEFAULT 'Em andamento',
  `notice_fk` int DEFAULT NULL,
  `reference_id` varchar(36) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_food_request_food_notice` (`notice_fk`),
  CONSTRAINT `fk_food_request_food_notice` FOREIGN KEY (`notice_fk`) REFERENCES `food_notice` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `food_request_item`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `food_request_item` (
  `id` int NOT NULL AUTO_INCREMENT,
  `food_fk` int DEFAULT NULL,
  `amount` float DEFAULT NULL,
  `measurementUnit` enum('g','Kg','l','pacote','unidade') DEFAULT NULL,
  `food_request_fk` int DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_food_request_item_food` (`food_fk`),
  KEY `fk_food_request_item_food_request` (`food_request_fk`),
  CONSTRAINT `fk_food_request_item_food` FOREIGN KEY (`food_fk`) REFERENCES `food` (`id`),
  CONSTRAINT `fk_food_request_item_food_request` FOREIGN KEY (`food_request_fk`) REFERENCES `food_request` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `food_request_item_received`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `food_request_item_received` (
  `id` int NOT NULL AUTO_INCREMENT,
  `food_fk` int DEFAULT NULL,
  `farmer_fk` int DEFAULT NULL,
  `food_request_fk` int DEFAULT NULL,
  `amount` float DEFAULT NULL,
  `measurementUnit` enum('g','Kg','l','pacote','unidade') DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `date` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_food_request_item_received_food_fk` (`food_fk`),
  KEY `fk_food_request_item_received_farmer_fk` (`farmer_fk`),
  KEY `fk_food_request_item_received_food_requestfk` (`food_request_fk`),
  CONSTRAINT `fk_food_request_item_received_farmer_fk` FOREIGN KEY (`farmer_fk`) REFERENCES `farmer_register` (`id`),
  CONSTRAINT `fk_food_request_item_received_food_fk` FOREIGN KEY (`food_fk`) REFERENCES `food` (`id`),
  CONSTRAINT `fk_food_request_item_received_food_requestfk` FOREIGN KEY (`food_request_fk`) REFERENCES `food_request` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `food_request_vs_farmer_register`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `food_request_vs_farmer_register` (
  `id` int NOT NULL AUTO_INCREMENT,
  `farmer_fk` int DEFAULT NULL,
  `food_request_fk` int DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_farmer_fk` (`farmer_fk`),
  KEY `fk_food_request_fk` (`food_request_fk`),
  CONSTRAINT `fk_farmer_fk` FOREIGN KEY (`farmer_fk`) REFERENCES `farmer_register` (`id`),
  CONSTRAINT `fk_food_request_fk` FOREIGN KEY (`food_request_fk`) REFERENCES `food_request` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `food_request_vs_school_identification`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `food_request_vs_school_identification` (
  `id` int NOT NULL AUTO_INCREMENT,
  `school_fk` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `food_request_fk` int DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `food_request_school_fk` (`school_fk`),
  KEY `school_food_request_fk` (`food_request_fk`),
  CONSTRAINT `food_request_school_fk` FOREIGN KEY (`school_fk`) REFERENCES `school_identification` (`inep_id`) ON UPDATE CASCADE,
  CONSTRAINT `school_food_request_fk` FOREIGN KEY (`food_request_fk`) REFERENCES `food_request` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `frequency_and_mean_by_discipline`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `frequency_and_mean_by_discipline` (
  `id` int NOT NULL AUTO_INCREMENT,
  `enrollment_fk` int NOT NULL,
  `discipline_fk` int NOT NULL,
  `annual_average` float unsigned DEFAULT NULL,
  `final_average` float unsigned DEFAULT NULL,
  `absences` smallint DEFAULT NULL,
  `frequency` float unsigned DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `enrollment_fk` (`enrollment_fk`,`discipline_fk`),
  KEY `index_fk_grade` (`enrollment_fk`),
  KEY `index_class_discipline` (`discipline_fk`),
  CONSTRAINT `fk_grade` FOREIGN KEY (`enrollment_fk`) REFERENCES `student_enrollment` (`id`),
  CONSTRAINT `fkey_class_discipline` FOREIGN KEY (`discipline_fk`) REFERENCES `edcenso_discipline` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `frequency_by_exam`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `frequency_by_exam` (
  `id` int NOT NULL AUTO_INCREMENT,
  `enrollment_fk` int NOT NULL,
  `exam` tinyint(1) NOT NULL,
  `absences` smallint DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `enrollment_fk` (`enrollment_fk`,`exam`),
  KEY `fk_grade_index` (`enrollment_fk`),
  CONSTRAINT `grade_fk` FOREIGN KEY (`enrollment_fk`) REFERENCES `student_enrollment` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `grade`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `grade` (
  `id` int NOT NULL AUTO_INCREMENT,
  `grade` float DEFAULT NULL,
  `grade_concept_fk` int DEFAULT NULL,
  `enrollment_fk` int NOT NULL,
  `discipline_fk` int NOT NULL,
  `grade_unity_modality_fk` int DEFAULT NULL,
  `grade_partial_recovery_fk` int DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_grade_2_idx` (`enrollment_fk`),
  KEY `grade_unity_modality_fk` (`grade_unity_modality_fk`),
  KEY `discipline_fk` (`discipline_fk`),
  KEY `grade_concept_fk` (`grade_concept_fk`),
  KEY `fk_grade_partial_recovery` (`grade_partial_recovery_fk`),
  CONSTRAINT `fk_grade_2` FOREIGN KEY (`enrollment_fk`) REFERENCES `student_enrollment` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_grade_partial_recovery` FOREIGN KEY (`grade_partial_recovery_fk`) REFERENCES `grade_partial_recovery` (`id`),
  CONSTRAINT `grade_ibfk_2` FOREIGN KEY (`grade_unity_modality_fk`) REFERENCES `grade_unity_modality` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `grade_ibfk_3` FOREIGN KEY (`discipline_fk`) REFERENCES `edcenso_discipline` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `grade_ibfk_4` FOREIGN KEY (`grade_concept_fk`) REFERENCES `grade_concept` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `grade_calculation`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `grade_calculation` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL,
  `formula` varchar(50) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `grade_concept`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `grade_concept` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `acronym` varchar(5) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `value` float DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `grade_old`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `grade_old` (
  `id` int NOT NULL AUTO_INCREMENT,
  `grade1` float unsigned DEFAULT NULL,
  `grade2` float unsigned DEFAULT NULL,
  `grade3` float unsigned DEFAULT NULL,
  `grade4` float unsigned DEFAULT NULL,
  `recovery_grade1` float unsigned DEFAULT NULL,
  `recovery_grade2` float unsigned DEFAULT NULL,
  `recovery_grade3` float unsigned DEFAULT NULL,
  `recovery_grade4` float unsigned DEFAULT NULL,
  `recovery_final_grade` float unsigned DEFAULT NULL,
  `discipline_fk` int NOT NULL,
  `enrollment_fk` int NOT NULL,
  `fkid` varchar(40) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `discipline` (`discipline_fk`),
  KEY `fk_grade_2_idx` (`enrollment_fk`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `grade_partial_recovery`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `grade_partial_recovery` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL,
  `order_partial_recovery` int NOT NULL,
  `grade_rules_fk` int NOT NULL,
  `grade_calculation_fk` int NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `semester` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_grade_partial_recovery_rules` (`grade_rules_fk`),
  KEY `fk_grade_partial_recovery_calculation` (`grade_calculation_fk`),
  CONSTRAINT `fk_grade_partial_recovery_calculation` FOREIGN KEY (`grade_calculation_fk`) REFERENCES `grade_calculation` (`id`),
  CONSTRAINT `fk_grade_partial_recovery_rules` FOREIGN KEY (`grade_rules_fk`) REFERENCES `grade_rules` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `grade_partial_recovery_weights`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `grade_partial_recovery_weights` (
  `id` int NOT NULL AUTO_INCREMENT,
  `weight` int NOT NULL,
  `unity_fk` int DEFAULT NULL,
  `partial_recovery_fk` int NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `unity_fk` (`unity_fk`),
  KEY `partial_recovery_fk` (`partial_recovery_fk`),
  CONSTRAINT `grade_partial_recovery_weights_ibfk_1` FOREIGN KEY (`unity_fk`) REFERENCES `grade_unity` (`id`),
  CONSTRAINT `grade_partial_recovery_weights_ibfk_2` FOREIGN KEY (`partial_recovery_fk`) REFERENCES `grade_partial_recovery` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `grade_results`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `grade_results` (
  `id` int NOT NULL AUTO_INCREMENT,
  `grade_1` float DEFAULT NULL,
  `grade_2` float DEFAULT NULL,
  `grade_3` float DEFAULT NULL,
  `grade_4` float DEFAULT NULL,
  `grade_5` float DEFAULT NULL,
  `grade_6` float DEFAULT NULL,
  `grade_7` float DEFAULT NULL,
  `grade_8` float DEFAULT NULL,
  `rec_partial_1` float DEFAULT NULL,
  `rec_partial_2` float DEFAULT NULL,
  `rec_partial_3` float DEFAULT NULL,
  `rec_partial_4` float DEFAULT NULL,
  `rec_partial_5` float DEFAULT NULL,
  `rec_partial_6` float DEFAULT NULL,
  `rec_partial_7` float DEFAULT NULL,
  `rec_partial_8` float DEFAULT NULL,
  `sem_rec_partial_1` float DEFAULT NULL,
  `sem_rec_partial_2` float DEFAULT NULL,
  `sem_rec_partial_3` float DEFAULT NULL,
  `sem_rec_partial_4` float DEFAULT NULL,
  `rec_final` float DEFAULT NULL,
  `final_media` float DEFAULT NULL,
  `grade_concept_1` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `grade_concept_2` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `grade_concept_3` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `grade_concept_4` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `grade_concept_5` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `grade_concept_6` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `grade_concept_7` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `grade_concept_8` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `situation` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `enrollment_fk` int NOT NULL,
  `discipline_fk` int NOT NULL,
  `grade_faults_1` int DEFAULT NULL,
  `grade_faults_2` int DEFAULT NULL,
  `grade_faults_3` int DEFAULT NULL,
  `grade_faults_4` int DEFAULT NULL,
  `grade_faults_5` int DEFAULT NULL,
  `grade_faults_6` int DEFAULT NULL,
  `grade_faults_7` int DEFAULT NULL,
  `grade_faults_8` int DEFAULT NULL,
  `final_concept` int DEFAULT NULL,
  `given_classes_1` int DEFAULT NULL,
  `given_classes_2` int DEFAULT NULL,
  `given_classes_3` int DEFAULT NULL,
  `given_classes_4` int DEFAULT NULL,
  `given_classes_5` int DEFAULT NULL,
  `given_classes_6` int DEFAULT NULL,
  `given_classes_7` int DEFAULT NULL,
  `given_classes_8` int DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `sem_avarage_1` float DEFAULT NULL,
  `sem_avarage_2` float DEFAULT NULL,
  `grade_concept_9` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `grade_concept_10` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `grade_concept_11` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `grade_concept_12` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `enrollment_fk` (`enrollment_fk`),
  KEY `discipline_fk` (`discipline_fk`),
  CONSTRAINT `grade_results_ibfk_1` FOREIGN KEY (`enrollment_fk`) REFERENCES `student_enrollment` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `grade_results_ibfk_2` FOREIGN KEY (`discipline_fk`) REFERENCES `edcenso_discipline` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `grade_rules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `grade_rules` (
  `id` int NOT NULL AUTO_INCREMENT,
  `edcenso_stage_vs_modality_fk` int DEFAULT NULL,
  `approvation_media` float DEFAULT NULL,
  `final_recover_media` float DEFAULT NULL,
  `grade_calculation_fk` int NOT NULL DEFAULT '2',
  `has_final_recovery` tinyint(1) NOT NULL DEFAULT '0',
  `rule_type` varchar(1) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL DEFAULT 'N',
  `has_partial_recovery` tinyint NOT NULL DEFAULT '0',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `name` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `school_year` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `edcenso_stage_vs_modality_fk` (`edcenso_stage_vs_modality_fk`),
  KEY `grade_rules_FK` (`grade_calculation_fk`),
  CONSTRAINT `grade_rules_FK` FOREIGN KEY (`grade_calculation_fk`) REFERENCES `grade_calculation` (`id`),
  CONSTRAINT `grade_rules_ibfk_1` FOREIGN KEY (`edcenso_stage_vs_modality_fk`) REFERENCES `edcenso_stage_vs_modality` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `grade_rules_vs_edcenso_stage_vs_modality`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `grade_rules_vs_edcenso_stage_vs_modality` (
  `id` int NOT NULL AUTO_INCREMENT,
  `edcenso_stage_vs_modality_fk` int NOT NULL,
  `grade_rules_fk` int NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_edcenso_stage_vs_modality_fk` (`edcenso_stage_vs_modality_fk`),
  KEY `idx_grade_rules_fk` (`grade_rules_fk`),
  CONSTRAINT `grade_rules_vs_edcenso_stage_vs_modality_ibfk_1` FOREIGN KEY (`edcenso_stage_vs_modality_fk`) REFERENCES `edcenso_stage_vs_modality` (`id`),
  CONSTRAINT `grade_rules_vs_edcenso_stage_vs_modality_ibfk_2` FOREIGN KEY (`grade_rules_fk`) REFERENCES `grade_rules` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `grade_unity`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `grade_unity` (
  `id` int NOT NULL AUTO_INCREMENT,
  `edcenso_stage_vs_modality_fk` int DEFAULT NULL,
  `name` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `weight` float DEFAULT NULL,
  `type` varchar(2) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `grade_calculation_fk` int NOT NULL,
  `parcial_recovery_fk` int DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `semester` int DEFAULT NULL,
  `final_recovery_avarage_formula` varchar(25) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `weight_final_media` int DEFAULT NULL,
  `weight_final_recovery` int DEFAULT NULL,
  `grade_rules_fk` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `grade_calculation_fk` (`grade_calculation_fk`),
  KEY `edcenso_stage_vs_modality_fk` (`edcenso_stage_vs_modality_fk`),
  KEY `fk_grade_unity_parcial_recovery` (`parcial_recovery_fk`),
  KEY `fk_grade_rules` (`grade_rules_fk`),
  CONSTRAINT `fk_grade_rules` FOREIGN KEY (`grade_rules_fk`) REFERENCES `grade_rules` (`id`),
  CONSTRAINT `fk_grade_unity_parcial_recovery` FOREIGN KEY (`parcial_recovery_fk`) REFERENCES `grade_partial_recovery` (`id`) ON DELETE SET NULL,
  CONSTRAINT `grade_unity_ibfk_1` FOREIGN KEY (`grade_calculation_fk`) REFERENCES `grade_calculation` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `grade_unity_ibfk_2` FOREIGN KEY (`edcenso_stage_vs_modality_fk`) REFERENCES `edcenso_stage_vs_modality` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `grade_unity_modality`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `grade_unity_modality` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `type` varchar(2) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `weight` int DEFAULT NULL,
  `grade_unity_fk` int NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `grade_unity_fk` (`grade_unity_fk`),
  CONSTRAINT `grade_unity_modality_ibfk_1` FOREIGN KEY (`grade_unity_fk`) REFERENCES `grade_unity` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `grade_unity_periods`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `grade_unity_periods` (
  `id` int NOT NULL AUTO_INCREMENT,
  `initial_date` date NOT NULL,
  `grade_unity_fk` int NOT NULL,
  `calendar_fk` int NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `grade_unity_fk` (`grade_unity_fk`),
  KEY `calendar_fk` (`calendar_fk`),
  CONSTRAINT `grade_unity_periods_ibfk_1` FOREIGN KEY (`grade_unity_fk`) REFERENCES `grade_unity` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `grade_unity_periods_ibfk_2` FOREIGN KEY (`calendar_fk`) REFERENCES `calendar` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `imob_classroom`;
/*!50001 DROP VIEW IF EXISTS `imob_classroom`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `imob_classroom` AS SELECT 
 1 AS `c_total`,
 1 AS `year`,
 1 AS `school_inep_fk`*/;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `imob_student_enrollment`;
/*!50001 DROP VIEW IF EXISTS `imob_student_enrollment`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `imob_student_enrollment` AS SELECT 
 1 AS `se_total`,
 1 AS `se_half1`,
 1 AS `se_half2`,
 1 AS `year`*/;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `inconsistency_sagres`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inconsistency_sagres` (
  `id` int NOT NULL AUTO_INCREMENT,
  `enrollment` varchar(100) NOT NULL,
  `school` varchar(200) NOT NULL,
  `description` varchar(250) NOT NULL,
  `action` varchar(200) NOT NULL,
  `inep_id` varchar(50) DEFAULT NULL,
  `idClass` int DEFAULT NULL,
  `idSchool` varchar(10) DEFAULT NULL,
  `identifier` tinyint DEFAULT NULL,
  `idStudent` int DEFAULT NULL,
  `idProfessional` int DEFAULT NULL,
  `idLunch` int DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `instance_config`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `instance_config` (
  `id` int NOT NULL AUTO_INCREMENT,
  `parameter_key` varchar(40) NOT NULL,
  `parameter_name` varchar(150) NOT NULL,
  `value` varchar(250) DEFAULT NULL,
  `superuseraccess` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `instance_config_un` (`parameter_key`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `instructor_disciplines`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `instructor_disciplines` (
  `id` int NOT NULL AUTO_INCREMENT,
  `stage_vs_modality_fk` int NOT NULL,
  `discipline_fk` int NOT NULL,
  `instructor_fk` int NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `instructor_instructor_discipline` (`instructor_fk`),
  KEY `discipline_instructor_discipline` (`discipline_fk`),
  KEY `stage_instructor_discipline` (`stage_vs_modality_fk`),
  CONSTRAINT `discipline_instructor_discipline` FOREIGN KEY (`discipline_fk`) REFERENCES `edcenso_discipline` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `instructor_instructor_discipline` FOREIGN KEY (`instructor_fk`) REFERENCES `instructor_identification` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `stage_instructor_discipline` FOREIGN KEY (`stage_vs_modality_fk`) REFERENCES `edcenso_stage_vs_modality` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `instructor_documents_and_address`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `instructor_documents_and_address` (
  `register_type` varchar(2) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL DEFAULT '40',
  `school_inep_id_fk` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `inep_id` varchar(12) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `id` int NOT NULL AUTO_INCREMENT,
  `cpf` varchar(11) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `area_of_residence` smallint DEFAULT NULL,
  `diff_location` smallint DEFAULT NULL,
  `cep` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `address` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `address_number` varchar(10) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `complement` varchar(20) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `neighborhood` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `edcenso_uf_fk` int DEFAULT NULL,
  `edcenso_city_fk` int DEFAULT NULL,
  `hash` bigint DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `id` (`id`),
  KEY `school_inep_id_fk` (`school_inep_id_fk`),
  KEY `edcenso_uf_fk` (`edcenso_uf_fk`),
  KEY `edcenso_city_fk` (`edcenso_city_fk`),
  CONSTRAINT `instructor_documents_and_address_ibfk_1` FOREIGN KEY (`school_inep_id_fk`) REFERENCES `school_identification` (`inep_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `instructor_documents_and_address_ibfk_2` FOREIGN KEY (`edcenso_uf_fk`) REFERENCES `edcenso_uf` (`id`),
  CONSTRAINT `instructor_documents_and_address_ibfk_3` FOREIGN KEY (`edcenso_city_fk`) REFERENCES `edcenso_city` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `instructor_faults`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `instructor_faults` (
  `id` int NOT NULL AUTO_INCREMENT,
  `instructor_fk` int NOT NULL,
  `schedule_fk` int NOT NULL,
  `justification` varchar(200) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `id_UNIQUE` (`id`),
  KEY `fk_instructor_faults_2` (`instructor_fk`),
  KEY `instructor_faults_FK` (`schedule_fk`),
  CONSTRAINT `instructor_faults_FK` FOREIGN KEY (`schedule_fk`) REFERENCES `schedule` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `instructor_identification`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `instructor_identification` (
  `register_type` varchar(2) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL DEFAULT '30',
  `school_inep_id_fk` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `inep_id` varchar(12) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `civil_name` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `email` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `nis` varchar(11) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `birthday_date` varchar(10) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `sex` smallint NOT NULL,
  `color_race` smallint NOT NULL,
  `filiation` tinyint(1) DEFAULT '1',
  `filiation_1` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `filiation_2` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `nationality` smallint NOT NULL,
  `edcenso_nation_fk` int NOT NULL,
  `edcenso_uf_fk` int DEFAULT NULL,
  `edcenso_city_fk` int DEFAULT NULL,
  `deficiency` tinyint(1) NOT NULL,
  `deficiency_type_blindness` tinyint(1) DEFAULT NULL,
  `deficiency_type_low_vision` tinyint(1) DEFAULT NULL,
  `deficiency_type_monocular_vision` tinyint(1) DEFAULT NULL,
  `deficiency_type_deafness` tinyint(1) DEFAULT NULL,
  `deficiency_type_disability_hearing` tinyint(1) DEFAULT NULL,
  `deficiency_type_deafblindness` tinyint(1) DEFAULT NULL,
  `deficiency_type_phisical_disability` tinyint(1) DEFAULT NULL,
  `deficiency_type_intelectual_disability` tinyint(1) DEFAULT NULL,
  `deficiency_type_multiple_disabilities` tinyint(1) DEFAULT NULL,
  `deficiency_type_autism` tinyint(1) DEFAULT NULL,
  `deficiency_type_gifted` tinyint(1) DEFAULT NULL,
  `hash` bigint DEFAULT NULL,
  `users_fk` int DEFAULT NULL,
  `censo_own_system_code` varchar(20) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `id_indigenous_people` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  UNIQUE KEY `id` (`id`),
  KEY `edcenso_nation_fk` (`edcenso_nation_fk`),
  KEY `edcenso_uf_fk` (`edcenso_uf_fk`),
  KEY `edcenso_city_fk` (`edcenso_city_fk`),
  KEY `users_fk` (`users_fk`),
  CONSTRAINT `instructor_identification_ibfk_1` FOREIGN KEY (`edcenso_nation_fk`) REFERENCES `edcenso_nation` (`id`),
  CONSTRAINT `instructor_identification_ibfk_2` FOREIGN KEY (`edcenso_uf_fk`) REFERENCES `edcenso_uf` (`id`),
  CONSTRAINT `instructor_identification_ibfk_3` FOREIGN KEY (`edcenso_city_fk`) REFERENCES `edcenso_city` (`id`),
  CONSTRAINT `instructor_identification_ibfk_4` FOREIGN KEY (`users_fk`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `instructor_identification_ibfk_5` FOREIGN KEY (`users_fk`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `instructor_identification_ibfk_6` FOREIGN KEY (`users_fk`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `instructor_school`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `instructor_school` (
  `id` int NOT NULL AUTO_INCREMENT,
  `school_fk` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `instructor_fk` int NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `instructor_instructor_school` (`instructor_fk`),
  KEY `school_instructor_school` (`school_fk`),
  CONSTRAINT `instructor_instructor_school` FOREIGN KEY (`instructor_fk`) REFERENCES `instructor_identification` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `school_instructor_school` FOREIGN KEY (`school_fk`) REFERENCES `school_identification` (`inep_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `instructor_teaching_data`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `instructor_teaching_data` (
  `register_type` varchar(2) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL DEFAULT '51',
  `school_inep_id_fk` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `instructor_inep_id` varchar(12) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `instructor_fk` int NOT NULL,
  `classroom_inep_id` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `classroom_id_fk` int NOT NULL,
  `role` smallint NOT NULL,
  `contract_type` smallint DEFAULT NULL,
  `discipline_1_fk` int DEFAULT NULL,
  `discipline_2_fk` int DEFAULT NULL,
  `discipline_3_fk` int DEFAULT NULL,
  `discipline_4_fk` int DEFAULT NULL,
  `discipline_5_fk` int DEFAULT NULL,
  `discipline_6_fk` int DEFAULT NULL,
  `discipline_7_fk` int DEFAULT NULL,
  `discipline_8_fk` int DEFAULT NULL,
  `discipline_9_fk` int DEFAULT NULL,
  `discipline_10_fk` int DEFAULT NULL,
  `discipline_11_fk` int DEFAULT NULL,
  `discipline_12_fk` int DEFAULT NULL,
  `discipline_13_fk` int DEFAULT NULL,
  `discipline_14_fk` int DEFAULT NULL,
  `discipline_15_fk` int DEFAULT NULL,
  `id` int NOT NULL AUTO_INCREMENT,
  `hash` int DEFAULT NULL,
  `hash_instructor` int DEFAULT NULL,
  `hash_classroom` int DEFAULT NULL,
  `regent` tinyint DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `id_UNIQUE` (`id`),
  KEY `school_inep_id_fk` (`school_inep_id_fk`),
  KEY `discipline_1_fk` (`discipline_1_fk`),
  KEY `discipline_2_fk` (`discipline_2_fk`),
  KEY `discipline_3_fk` (`discipline_3_fk`),
  KEY `discipline_4_fk` (`discipline_4_fk`),
  KEY `discipline_5_fk` (`discipline_5_fk`),
  KEY `discipline_6_fk` (`discipline_6_fk`),
  KEY `discipline_7_fk` (`discipline_7_fk`),
  KEY `discipline_8_fk` (`discipline_8_fk`),
  KEY `discipline_9_fk` (`discipline_9_fk`),
  KEY `discipline_10_fk` (`discipline_10_fk`),
  KEY `discipline_11_fk` (`discipline_11_fk`),
  KEY `discipline_12_fk` (`discipline_12_fk`),
  KEY `discipline_13_fk` (`discipline_13_fk`),
  KEY `fk_instructor_teaching_data_1` (`instructor_fk`),
  KEY `fk_instructor_teaching_data_2` (`classroom_id_fk`),
  KEY `fk_instructor_teaching_data_3` (`discipline_1_fk`),
  CONSTRAINT `fk_instructor_teaching_data_1` FOREIGN KEY (`instructor_fk`) REFERENCES `instructor_identification` (`id`),
  CONSTRAINT `fk_instructor_teaching_data_2` FOREIGN KEY (`classroom_id_fk`) REFERENCES `classroom` (`id`),
  CONSTRAINT `fk_instructor_teaching_data_3` FOREIGN KEY (`discipline_1_fk`) REFERENCES `edcenso_discipline` (`id`),
  CONSTRAINT `instructor_teaching_data_ibfk_1` FOREIGN KEY (`school_inep_id_fk`) REFERENCES `school_identification` (`inep_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `instructor_teaching_data_ibfk_10` FOREIGN KEY (`discipline_10_fk`) REFERENCES `edcenso_discipline` (`id`),
  CONSTRAINT `instructor_teaching_data_ibfk_11` FOREIGN KEY (`discipline_11_fk`) REFERENCES `edcenso_discipline` (`id`),
  CONSTRAINT `instructor_teaching_data_ibfk_12` FOREIGN KEY (`discipline_12_fk`) REFERENCES `edcenso_discipline` (`id`),
  CONSTRAINT `instructor_teaching_data_ibfk_13` FOREIGN KEY (`discipline_13_fk`) REFERENCES `edcenso_discipline` (`id`),
  CONSTRAINT `instructor_teaching_data_ibfk_2` FOREIGN KEY (`discipline_2_fk`) REFERENCES `edcenso_discipline` (`id`),
  CONSTRAINT `instructor_teaching_data_ibfk_3` FOREIGN KEY (`discipline_3_fk`) REFERENCES `edcenso_discipline` (`id`),
  CONSTRAINT `instructor_teaching_data_ibfk_4` FOREIGN KEY (`discipline_4_fk`) REFERENCES `edcenso_discipline` (`id`),
  CONSTRAINT `instructor_teaching_data_ibfk_5` FOREIGN KEY (`discipline_5_fk`) REFERENCES `edcenso_discipline` (`id`),
  CONSTRAINT `instructor_teaching_data_ibfk_6` FOREIGN KEY (`discipline_6_fk`) REFERENCES `edcenso_discipline` (`id`),
  CONSTRAINT `instructor_teaching_data_ibfk_7` FOREIGN KEY (`discipline_7_fk`) REFERENCES `edcenso_discipline` (`id`),
  CONSTRAINT `instructor_teaching_data_ibfk_8` FOREIGN KEY (`discipline_8_fk`) REFERENCES `edcenso_discipline` (`id`),
  CONSTRAINT `instructor_teaching_data_ibfk_9` FOREIGN KEY (`discipline_9_fk`) REFERENCES `edcenso_discipline` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `instructor_variable_data`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `instructor_variable_data` (
  `register_type` varchar(2) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL DEFAULT '50',
  `school_inep_id_fk` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `inep_id` varchar(12) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `id` int NOT NULL AUTO_INCREMENT,
  `scholarity` smallint NOT NULL,
  `high_education_situation_1` smallint DEFAULT NULL,
  `high_education_formation_1` tinyint(1) DEFAULT NULL,
  `high_education_course_code_1_fk` varchar(6) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `high_education_initial_year_1` varchar(4) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `high_education_final_year_1` varchar(4) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `high_education_institution_code_1_fk` int DEFAULT NULL,
  `high_education_situation_2` smallint DEFAULT NULL,
  `high_education_formation_2` tinyint(1) DEFAULT NULL,
  `high_education_course_code_2_fk` varchar(6) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `high_education_initial_year_2` varchar(4) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `high_education_final_year_2` varchar(4) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `high_education_institution_code_2_fk` int DEFAULT NULL,
  `high_education_situation_3` smallint DEFAULT NULL,
  `high_education_formation_3` tinyint(1) DEFAULT NULL,
  `high_education_course_code_3_fk` varchar(6) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `high_education_initial_year_3` varchar(4) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `high_education_final_year_3` varchar(4) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `high_education_institution_code_3_fk` int DEFAULT NULL,
  `post_graduation_specialization` tinyint(1) DEFAULT NULL,
  `post_graduation_master` tinyint(1) DEFAULT NULL,
  `post_graduation_doctorate` tinyint(1) DEFAULT NULL,
  `post_graduation_none` tinyint(1) DEFAULT NULL,
  `other_courses_nursery` tinyint(1) NOT NULL,
  `other_courses_pre_school` tinyint(1) NOT NULL,
  `other_courses_literacy` tinyint(1) NOT NULL DEFAULT '0',
  `other_courses_basic_education_initial_years` tinyint(1) NOT NULL,
  `other_courses_basic_education_final_years` tinyint(1) NOT NULL,
  `other_courses_high_school` tinyint(1) NOT NULL,
  `other_courses_education_of_youth_and_adults` tinyint(1) NOT NULL,
  `other_courses_special_education` tinyint(1) NOT NULL,
  `other_courses_native_education` tinyint(1) NOT NULL,
  `other_courses_field_education` tinyint(1) NOT NULL,
  `other_courses_environment_education` tinyint(1) NOT NULL,
  `other_courses_human_rights_education` tinyint(1) NOT NULL,
  `other_courses_bilingual_education_for_the_deaf` tinyint(1) NOT NULL,
  `other_courses_education_and_tic` tinyint(1) NOT NULL,
  `other_courses_full_time_education` tinyint(1) NOT NULL COMMENT 'Educacao integral em tempo integral (INEP 2026 R302 campo 103)',
  `other_courses_sexual_education` tinyint(1) NOT NULL,
  `other_courses_child_and_teenage_rights` tinyint(1) NOT NULL,
  `other_courses_ethnic_education` tinyint(1) NOT NULL,
  `other_courses_other` tinyint(1) NOT NULL,
  `other_courses_none` tinyint(1) NOT NULL,
  `hash` int DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `id` (`id`),
  KEY `high_education_course_code_1_fk` (`high_education_course_code_1_fk`),
  KEY `high_education_institution_code_1_fk` (`high_education_institution_code_1_fk`),
  KEY `high_education_course_code_2_fk` (`high_education_course_code_2_fk`),
  KEY `high_education_institution_code_2_fk` (`high_education_institution_code_2_fk`),
  KEY `high_education_course_code_3_fk` (`high_education_course_code_3_fk`),
  KEY `high_education_institution_code_3_fk` (`high_education_institution_code_3_fk`),
  CONSTRAINT `instructor_higher_education_ibfk_1` FOREIGN KEY (`high_education_course_code_1_fk`) REFERENCES `edcenso_course_of_higher_education` (`id`),
  CONSTRAINT `instructor_higher_education_ibfk_2` FOREIGN KEY (`high_education_institution_code_1_fk`) REFERENCES `edcenso_ies` (`id`),
  CONSTRAINT `instructor_higher_education_ibfk_3` FOREIGN KEY (`high_education_course_code_2_fk`) REFERENCES `edcenso_course_of_higher_education` (`id`),
  CONSTRAINT `instructor_higher_education_ibfk_4` FOREIGN KEY (`high_education_institution_code_2_fk`) REFERENCES `edcenso_ies` (`id`),
  CONSTRAINT `instructor_higher_education_ibfk_5` FOREIGN KEY (`high_education_course_code_3_fk`) REFERENCES `edcenso_course_of_higher_education` (`id`),
  CONSTRAINT `instructor_higher_education_ibfk_6` FOREIGN KEY (`high_education_institution_code_3_fk`) REFERENCES `edcenso_ies` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `inventory_item`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inventory_item` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(255) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `unit` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL COMMENT 'e.g., Kg, Unidade, Caixa',
  `description` text CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci,
  `minimum_stock` decimal(10,2) DEFAULT '0.00',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `inventory_movement`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inventory_movement` (
  `id` int NOT NULL AUTO_INCREMENT,
  `item_id` int NOT NULL,
  `school_inep_fk` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `user_id` int NOT NULL,
  `type` tinyint(1) NOT NULL COMMENT '1: Entrada, 2: Saída',
  `quantity` decimal(10,2) NOT NULL,
  `destination` varchar(255) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL COMMENT 'Para onde foi enviado / De onde veio',
  `date` date NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `item_id` (`item_id`),
  KEY `school_inep_fk` (`school_inep_fk`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `inventory_movement_ibfk_1` FOREIGN KEY (`item_id`) REFERENCES `inventory_item` (`id`) ON DELETE CASCADE,
  CONSTRAINT `inventory_movement_ibfk_2` FOREIGN KEY (`school_inep_fk`) REFERENCES `school_identification` (`inep_id`) ON DELETE CASCADE,
  CONSTRAINT `inventory_movement_ibfk_3` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `inventory_quotation`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inventory_quotation` (
  `id` int NOT NULL AUTO_INCREMENT,
  `title` varchar(255) COLLATE utf8mb3_unicode_ci NOT NULL,
  `date` date NOT NULL,
  `status` tinyint(1) NOT NULL DEFAULT '0' COMMENT '0: Aberta, 1: Encerrada',
  `observation` text COLLATE utf8mb3_unicode_ci,
  `user_id` int NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `inventory_quotation_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `inventory_quotation_item`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inventory_quotation_item` (
  `id` int NOT NULL AUTO_INCREMENT,
  `quotation_id` int NOT NULL,
  `item_id` int NOT NULL,
  `supplier_id` int NOT NULL,
  `quoted_value` decimal(10,2) NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `quotation_id` (`quotation_id`),
  KEY `item_id` (`item_id`),
  KEY `supplier_id` (`supplier_id`),
  CONSTRAINT `inventory_quotation_item_ibfk_1` FOREIGN KEY (`quotation_id`) REFERENCES `inventory_quotation` (`id`) ON DELETE CASCADE,
  CONSTRAINT `inventory_quotation_item_ibfk_2` FOREIGN KEY (`item_id`) REFERENCES `inventory_item` (`id`) ON DELETE CASCADE,
  CONSTRAINT `inventory_quotation_item_ibfk_3` FOREIGN KEY (`supplier_id`) REFERENCES `inventory_supplier` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `inventory_request`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inventory_request` (
  `id` int NOT NULL AUTO_INCREMENT,
  `school_inep_fk` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `item_id` int NOT NULL,
  `quantity` decimal(10,2) NOT NULL,
  `user_id` int NOT NULL,
  `status` tinyint(1) DEFAULT '0' COMMENT '0: Pendente, 1: Aprovado, 2: Rejeitado, 3: Entregue',
  `justification` text CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci,
  `observation` text CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci,
  `requested_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `item_id` (`item_id`),
  KEY `school_inep_fk` (`school_inep_fk`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `inventory_request_ibfk_1` FOREIGN KEY (`item_id`) REFERENCES `inventory_item` (`id`) ON DELETE CASCADE,
  CONSTRAINT `inventory_request_ibfk_2` FOREIGN KEY (`school_inep_fk`) REFERENCES `school_identification` (`inep_id`) ON DELETE CASCADE,
  CONSTRAINT `inventory_request_ibfk_3` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `inventory_stock`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inventory_stock` (
  `id` int NOT NULL AUTO_INCREMENT,
  `item_id` int NOT NULL,
  `school_inep_fk` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `quantity` decimal(10,2) DEFAULT '0.00',
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `item_id` (`item_id`),
  KEY `school_inep_fk` (`school_inep_fk`),
  CONSTRAINT `inventory_stock_ibfk_1` FOREIGN KEY (`item_id`) REFERENCES `inventory_item` (`id`) ON DELETE CASCADE,
  CONSTRAINT `inventory_stock_ibfk_2` FOREIGN KEY (`school_inep_fk`) REFERENCES `school_identification` (`inep_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `inventory_supplier`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inventory_supplier` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb3_unicode_ci NOT NULL,
  `document` varchar(20) COLLATE utf8mb3_unicode_ci DEFAULT NULL COMMENT 'CNPJ ou CPF',
  `phone` varchar(20) COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `email` varchar(150) COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `log` (
  `id` int NOT NULL AUTO_INCREMENT,
  `reference` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `reference_ids` varchar(20) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `crud` char(1) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `date` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `additional_info` text CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci,
  `school_fk` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `user_fk` int NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `log_school_fkey` (`school_fk`),
  KEY `log_user_fkey` (`user_fk`),
  CONSTRAINT `log_school_fkey` FOREIGN KEY (`school_fk`) REFERENCES `school_identification` (`inep_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `log_user_fkey` FOREIGN KEY (`user_fk`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `lunch_inventory`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `lunch_inventory` (
  `id` int NOT NULL AUTO_INCREMENT,
  `school_fk` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `item_fk` int NOT NULL,
  `amount` float NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `school_inventories` (`school_fk`),
  CONSTRAINT `school_inventories` FOREIGN KEY (`school_fk`) REFERENCES `school_identification` (`inep_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `lunch_item`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `lunch_item` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(45) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `description` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `unity_fk` int NOT NULL,
  `measure` float NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `item_unity` (`unity_fk`),
  CONSTRAINT `item_unity` FOREIGN KEY (`unity_fk`) REFERENCES `lunch_unity` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `lunch_meal`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `lunch_meal` (
  `id` int NOT NULL AUTO_INCREMENT,
  `restrictions` varchar(1000) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `lunch_meal_portion`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `lunch_meal_portion` (
  `id` int NOT NULL AUTO_INCREMENT,
  `meal_fk` int NOT NULL,
  `portion_fk` int NOT NULL,
  `amount` float NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `portions_meals` (`meal_fk`),
  KEY `meals_portions` (`portion_fk`),
  CONSTRAINT `meals_portions` FOREIGN KEY (`portion_fk`) REFERENCES `lunch_portion` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `portions_meals` FOREIGN KEY (`meal_fk`) REFERENCES `lunch_meal` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `lunch_menu`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `lunch_menu` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(200) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `date` datetime DEFAULT CURRENT_TIMESTAMP,
  `adjusted` tinyint DEFAULT NULL,
  `school_fk` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `turn` varchar(45) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL DEFAULT 'M',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `school_menus` (`school_fk`),
  CONSTRAINT `school_menus` FOREIGN KEY (`school_fk`) REFERENCES `school_identification` (`inep_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `lunch_menu_meal`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `lunch_menu_meal` (
  `id` int NOT NULL AUTO_INCREMENT,
  `menu_fk` int NOT NULL,
  `meal_fk` int NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `meals_menus` (`menu_fk`),
  KEY `menus_meals` (`meal_fk`),
  CONSTRAINT `meals_menus` FOREIGN KEY (`menu_fk`) REFERENCES `lunch_menu` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `menus_meals` FOREIGN KEY (`meal_fk`) REFERENCES `lunch_meal` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `lunch_portion`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `lunch_portion` (
  `id` int NOT NULL AUTO_INCREMENT,
  `amount` int NOT NULL,
  `unity_fk` int NOT NULL,
  `measure` float NOT NULL,
  `food_fk` int NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `portion_unity` (`unity_fk`),
  KEY `fk_lunch_portion_food` (`food_fk`),
  CONSTRAINT `fk_lunch_portion_food` FOREIGN KEY (`food_fk`) REFERENCES `food` (`id`),
  CONSTRAINT `fk_lunch_unity_fk` FOREIGN KEY (`unity_fk`) REFERENCES `food_measurement` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `lunch_received`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `lunch_received` (
  `id` int NOT NULL AUTO_INCREMENT,
  `date` datetime DEFAULT CURRENT_TIMESTAMP,
  `inventory_fk` int NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `received_inventories` (`inventory_fk`),
  CONSTRAINT `received_inventories` FOREIGN KEY (`inventory_fk`) REFERENCES `lunch_inventory` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `lunch_spent`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `lunch_spent` (
  `id` int NOT NULL AUTO_INCREMENT,
  `date` datetime DEFAULT CURRENT_TIMESTAMP,
  `motivation` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `inventory_fk` int NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `spent_inventories` (`inventory_fk`),
  CONSTRAINT `spent_inventories` FOREIGN KEY (`inventory_fk`) REFERENCES `lunch_inventory` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `lunch_unity`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `lunch_unity` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(45) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `acronym` varchar(10) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `macete_lesson_material`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `macete_lesson_material` (
  `id` int NOT NULL AUTO_INCREMENT,
  `lesson_plan_fk` int NOT NULL,
  `title` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `material_type` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `file_path` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_macete_lesson_material_plan` (`lesson_plan_fk`),
  CONSTRAINT `fk_macete_lesson_material_plan` FOREIGN KEY (`lesson_plan_fk`) REFERENCES `macete_lesson_plan` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `macete_lesson_material_template`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `macete_lesson_material_template` (
  `id` int NOT NULL AUTO_INCREMENT,
  `lesson_plan_template_fk` int NOT NULL,
  `title` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `material_type` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `file_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_macete_lmt_template` (`lesson_plan_template_fk`),
  CONSTRAINT `fk_macete_lmt_template` FOREIGN KEY (`lesson_plan_template_fk`) REFERENCES `macete_lesson_plan_template` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `macete_lesson_plan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `macete_lesson_plan` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `code` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `origin_template_fk` int DEFAULT NULL,
  `theme` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `school_inep_fk` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `classroom_fk` int DEFAULT NULL,
  `edcenso_stage_vs_modality_fk` int NOT NULL,
  `edcenso_discipline_fk` int DEFAULT NULL,
  `users_fk` int NOT NULL,
  `school_year` int NOT NULL,
  `unit` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `territory_context` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `knowledge_object` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `evaluation` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `adaptations` text COLLATE utf8mb4_unicode_ci,
  `references_text` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_macete_lesson_plan_school_year` (`school_inep_fk`,`school_year`),
  KEY `idx_macete_lesson_plan_classroom` (`classroom_fk`),
  KEY `idx_macete_lesson_plan_stage` (`edcenso_stage_vs_modality_fk`),
  KEY `idx_macete_lesson_plan_discipline` (`edcenso_discipline_fk`),
  KEY `idx_macete_lesson_plan_user` (`users_fk`),
  KEY `idx_macete_lesson_plan_code` (`code`),
  KEY `idx_macete_lesson_plan_origin_template` (`origin_template_fk`),
  CONSTRAINT `fk_macete_lesson_plan_classroom` FOREIGN KEY (`classroom_fk`) REFERENCES `classroom` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_macete_lesson_plan_discipline` FOREIGN KEY (`edcenso_discipline_fk`) REFERENCES `edcenso_discipline` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_macete_lesson_plan_school` FOREIGN KEY (`school_inep_fk`) REFERENCES `school_identification` (`inep_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_macete_lesson_plan_stage` FOREIGN KEY (`edcenso_stage_vs_modality_fk`) REFERENCES `edcenso_stage_vs_modality` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_macete_lesson_plan_user` FOREIGN KEY (`users_fk`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `macete_lesson_plan_ability`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `macete_lesson_plan_ability` (
  `id` int NOT NULL AUTO_INCREMENT,
  `lesson_plan_fk` int NOT NULL,
  `ability_fk` int NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_macete_lesson_plan_ability` (`lesson_plan_fk`,`ability_fk`),
  KEY `idx_macete_lesson_plan_ability_ability` (`ability_fk`),
  CONSTRAINT `fk_macete_lesson_plan_ability_ability` FOREIGN KEY (`ability_fk`) REFERENCES `course_class_abilities` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_macete_lesson_plan_ability_plan` FOREIGN KEY (`lesson_plan_fk`) REFERENCES `macete_lesson_plan` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `macete_lesson_plan_resource`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `macete_lesson_plan_resource` (
  `id` int NOT NULL AUTO_INCREMENT,
  `lesson_plan_fk` int NOT NULL,
  `resource_type` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `amount` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_macete_lesson_plan_resource_plan` (`lesson_plan_fk`),
  CONSTRAINT `fk_macete_lesson_plan_resource_plan` FOREIGN KEY (`lesson_plan_fk`) REFERENCES `macete_lesson_plan` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `macete_lesson_plan_section`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `macete_lesson_plan_section` (
  `id` int NOT NULL AUTO_INCREMENT,
  `lesson_plan_fk` int NOT NULL,
  `section_type` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `title` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `target_group` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `content` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `position` int NOT NULL DEFAULT '0',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_macete_lesson_plan_section_plan` (`lesson_plan_fk`),
  KEY `idx_macete_lesson_plan_section_type` (`section_type`),
  CONSTRAINT `fk_macete_lesson_plan_section_plan` FOREIGN KEY (`lesson_plan_fk`) REFERENCES `macete_lesson_plan` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `macete_lesson_plan_stage`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `macete_lesson_plan_stage` (
  `id` int NOT NULL AUTO_INCREMENT,
  `lesson_plan_fk` int NOT NULL,
  `edcenso_stage_vs_modality_fk` int NOT NULL,
  `edcenso_discipline_fk` int DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_macete_lesson_plan_stage` (`lesson_plan_fk`,`edcenso_stage_vs_modality_fk`),
  KEY `idx_macete_lesson_plan_stage_stage` (`edcenso_stage_vs_modality_fk`),
  CONSTRAINT `fk_macete_lesson_plan_stage_plan` FOREIGN KEY (`lesson_plan_fk`) REFERENCES `macete_lesson_plan` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_macete_lesson_plan_stage_stage` FOREIGN KEY (`edcenso_stage_vs_modality_fk`) REFERENCES `edcenso_stage_vs_modality` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `macete_lesson_plan_template`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `macete_lesson_plan_template` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `code` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `theme` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `edcenso_stage_vs_modality_fk` int NOT NULL,
  `edcenso_discipline_fk` int DEFAULT NULL,
  `school_year` int DEFAULT NULL,
  `created_by_users_fk` int DEFAULT NULL,
  `unit` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `knowledge_object` text COLLATE utf8mb4_unicode_ci,
  `evaluation` text COLLATE utf8mb4_unicode_ci,
  `adaptations` text COLLATE utf8mb4_unicode_ci,
  `references_text` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_macete_lpt_stage` (`edcenso_stage_vs_modality_fk`),
  KEY `idx_macete_lpt_discipline` (`edcenso_discipline_fk`),
  KEY `idx_macete_lpt_code` (`code`),
  KEY `fk_macete_lpt_user` (`created_by_users_fk`),
  KEY `idx_macete_lpt_school_year` (`school_year`),
  CONSTRAINT `fk_macete_lpt_discipline` FOREIGN KEY (`edcenso_discipline_fk`) REFERENCES `edcenso_discipline` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_macete_lpt_stage` FOREIGN KEY (`edcenso_stage_vs_modality_fk`) REFERENCES `edcenso_stage_vs_modality` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_macete_lpt_user` FOREIGN KEY (`created_by_users_fk`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `macete_lesson_plan_template_ability`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `macete_lesson_plan_template_ability` (
  `id` int NOT NULL AUTO_INCREMENT,
  `lesson_plan_template_fk` int NOT NULL,
  `ability_fk` int NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_macete_lpt_ability` (`lesson_plan_template_fk`,`ability_fk`),
  KEY `idx_macete_lpt_ability_ability` (`ability_fk`),
  CONSTRAINT `fk_macete_lpt_ability_ability` FOREIGN KEY (`ability_fk`) REFERENCES `course_class_abilities` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_macete_lpt_ability_template` FOREIGN KEY (`lesson_plan_template_fk`) REFERENCES `macete_lesson_plan_template` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `macete_lesson_plan_template_resource`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `macete_lesson_plan_template_resource` (
  `id` int NOT NULL AUTO_INCREMENT,
  `lesson_plan_template_fk` int NOT NULL,
  `resource_type` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `amount` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_macete_lpt_resource_template` (`lesson_plan_template_fk`),
  CONSTRAINT `fk_macete_lpt_resource_template` FOREIGN KEY (`lesson_plan_template_fk`) REFERENCES `macete_lesson_plan_template` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `macete_lesson_plan_template_section`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `macete_lesson_plan_template_section` (
  `id` int NOT NULL AUTO_INCREMENT,
  `lesson_plan_template_fk` int NOT NULL,
  `section_type` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `title` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `target_group` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `content` text COLLATE utf8mb4_unicode_ci,
  `position` int NOT NULL DEFAULT '0',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_macete_lpt_section_template` (`lesson_plan_template_fk`),
  KEY `idx_macete_lpt_section_type` (`section_type`),
  CONSTRAINT `fk_macete_lpt_section_template` FOREIGN KEY (`lesson_plan_template_fk`) REFERENCES `macete_lesson_plan_template` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `macete_lesson_plan_template_stage`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `macete_lesson_plan_template_stage` (
  `id` int NOT NULL AUTO_INCREMENT,
  `lesson_plan_template_fk` int NOT NULL,
  `edcenso_stage_vs_modality_fk` int NOT NULL,
  `edcenso_discipline_fk` int NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_macete_lpt_stage` (`lesson_plan_template_fk`,`edcenso_stage_vs_modality_fk`),
  KEY `idx_macete_lpt_stage_stage` (`edcenso_stage_vs_modality_fk`),
  KEY `idx_macete_lpt_stage_discipline` (`edcenso_discipline_fk`),
  CONSTRAINT `fk_macete_lpt_stage_discipline` FOREIGN KEY (`edcenso_discipline_fk`) REFERENCES `edcenso_discipline` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_macete_lpt_stage_stage` FOREIGN KEY (`edcenso_stage_vs_modality_fk`) REFERENCES `edcenso_stage_vs_modality` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_macete_lpt_stage_template` FOREIGN KEY (`lesson_plan_template_fk`) REFERENCES `macete_lesson_plan_template` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `macete_lesson_record`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `macete_lesson_record` (
  `id` int NOT NULL AUTO_INCREMENT,
  `lesson_plan_fk` int NOT NULL,
  `school_inep_fk` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `classroom_fk` int NOT NULL,
  `edcenso_stage_vs_modality_fk` int NOT NULL,
  `edcenso_discipline_fk` int DEFAULT NULL,
  `users_fk` int NOT NULL,
  `lesson_date` date NOT NULL,
  `executed_content` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `methodology_notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `evaluation_notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `adaptation_notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_macete_lesson_record_plan` (`lesson_plan_fk`),
  KEY `idx_macete_lesson_record_school_date` (`school_inep_fk`,`lesson_date`),
  KEY `idx_macete_lesson_record_classroom` (`classroom_fk`),
  KEY `idx_macete_lesson_record_stage` (`edcenso_stage_vs_modality_fk`),
  KEY `idx_macete_lesson_record_discipline` (`edcenso_discipline_fk`),
  KEY `idx_macete_lesson_record_user` (`users_fk`),
  CONSTRAINT `fk_macete_lesson_record_classroom` FOREIGN KEY (`classroom_fk`) REFERENCES `classroom` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_macete_lesson_record_discipline` FOREIGN KEY (`edcenso_discipline_fk`) REFERENCES `edcenso_discipline` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_macete_lesson_record_plan` FOREIGN KEY (`lesson_plan_fk`) REFERENCES `macete_lesson_plan` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_macete_lesson_record_school` FOREIGN KEY (`school_inep_fk`) REFERENCES `school_identification` (`inep_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_macete_lesson_record_stage` FOREIGN KEY (`edcenso_stage_vs_modality_fk`) REFERENCES `edcenso_stage_vs_modality` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_macete_lesson_record_user` FOREIGN KEY (`users_fk`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `macete_lesson_record_ability`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `macete_lesson_record_ability` (
  `id` int NOT NULL AUTO_INCREMENT,
  `lesson_record_fk` int NOT NULL,
  `ability_fk` int NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_macete_lesson_record_ability` (`lesson_record_fk`,`ability_fk`),
  KEY `idx_macete_lesson_record_ability_ability` (`ability_fk`),
  CONSTRAINT `fk_macete_lesson_record_ability_ability` FOREIGN KEY (`ability_fk`) REFERENCES `course_class_abilities` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_macete_lesson_record_ability_record` FOREIGN KEY (`lesson_record_fk`) REFERENCES `macete_lesson_record` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `manager_identification`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `manager_identification` (
  `register_type` varchar(2) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL DEFAULT '30',
  `id` int NOT NULL AUTO_INCREMENT,
  `school_inep_id_fk` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `inep_id` varchar(12) DEFAULT NULL,
  `name` varchar(100) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `birthday_date` varchar(10) DEFAULT NULL,
  `sex` smallint DEFAULT NULL,
  `color_race` smallint DEFAULT NULL,
  `nationality` smallint DEFAULT NULL,
  `role` int DEFAULT NULL,
  `residence_zone` smallint DEFAULT NULL,
  `access_criterion` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `contract_type` smallint DEFAULT NULL,
  `cpf` varchar(11) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `number_ato` varchar(30) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `filiation` smallint DEFAULT NULL,
  `filiation_1` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `filiation_2` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `filiation_1_rg` varchar(45) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `filiation_1_cpf` varchar(11) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `filiation_1_scholarity` smallint DEFAULT NULL,
  `filiation_1_job` varchar(45) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `filiation_2_rg` varchar(45) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `filiation_2_cpf` varchar(11) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `filiation_2_scholarity` smallint DEFAULT NULL,
  `filiation_2_job` varchar(45) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `edcenso_nation_fk` int DEFAULT NULL,
  `edcenso_uf_fk` int DEFAULT NULL,
  `edcenso_city_fk` int DEFAULT NULL,
  `users_fk` int DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `edcenso_nation_fk` (`edcenso_nation_fk`),
  KEY `edcenso_uf_fk` (`edcenso_uf_fk`),
  KEY `edcenso_city_fk` (`edcenso_city_fk`),
  KEY `users_fk` (`users_fk`),
  KEY `manager_identification_ibfk_5` (`school_inep_id_fk`),
  CONSTRAINT `manager_identification_ibfk_1` FOREIGN KEY (`edcenso_nation_fk`) REFERENCES `edcenso_nation` (`id`),
  CONSTRAINT `manager_identification_ibfk_2` FOREIGN KEY (`edcenso_uf_fk`) REFERENCES `edcenso_uf` (`id`),
  CONSTRAINT `manager_identification_ibfk_3` FOREIGN KEY (`edcenso_city_fk`) REFERENCES `edcenso_city` (`id`),
  CONSTRAINT `manager_identification_ibfk_4` FOREIGN KEY (`users_fk`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `manager_identification_ibfk_5` FOREIGN KEY (`school_inep_id_fk`) REFERENCES `school_identification` (`inep_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `notification`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `notification` (
  `id` int NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `body` text NOT NULL,
  `type` enum('info','warning','error','success') DEFAULT 'info',
  `source` enum('admin','system') DEFAULT 'admin',
  `source_event` varchar(100) DEFAULT NULL,
  `source_url` varchar(500) DEFAULT NULL,
  `created_by` int DEFAULT NULL,
  `school_fk` int DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT NULL,
  `expires_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_created` (`created_at`),
  KEY `idx_school` (`school_fk`),
  KEY `idx_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `notification_recipient`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `notification_recipient` (
  `id` int NOT NULL AUTO_INCREMENT,
  `notification_fk` int NOT NULL,
  `user_fk` int NOT NULL,
  `is_read` tinyint(1) DEFAULT '0',
  `read_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_user_unread` (`user_fk`,`is_read`),
  KEY `fk_nr_notification` (`notification_fk`),
  CONSTRAINT `fk_nr_notification` FOREIGN KEY (`notification_fk`) REFERENCES `notification` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `professional`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `professional` (
  `id_professional` int NOT NULL AUTO_INCREMENT,
  `name` varchar(200) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `cpf_professional` varchar(14) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `speciality` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `inep_id_fk` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `fundeb` tinyint(1) NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id_professional`),
  KEY `professional_FK` (`inep_id_fk`),
  CONSTRAINT `professional_school_identification_fk` FOREIGN KEY (`inep_id_fk`) REFERENCES `school_identification` (`inep_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `professional_allocation`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `professional_allocation` (
  `id` int NOT NULL AUTO_INCREMENT,
  `professional_fk` int NOT NULL,
  `location_type` enum('school','secretariat','other') CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL DEFAULT 'school',
  `location_name` varchar(255) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `school_inep_fk` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `role` int NOT NULL,
  `contract_type` int NOT NULL,
  `workload` int NOT NULL,
  `school_year` int NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `status` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  KEY `fk_professional_allocation_professional` (`professional_fk`),
  KEY `fk_professional_allocation_school` (`school_inep_fk`),
  CONSTRAINT `fk_professional_allocation_professional` FOREIGN KEY (`professional_fk`) REFERENCES `professional` (`id_professional`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_professional_allocation_school` FOREIGN KEY (`school_inep_fk`) REFERENCES `school_identification` (`inep_id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `provision_accounts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `provision_accounts` (
  `id` int NOT NULL AUTO_INCREMENT,
  `cod_unidade_gestora` varchar(30) NOT NULL,
  `name_unidade_gestora` varchar(150) NOT NULL,
  `cpf_responsavel` varchar(14) NOT NULL,
  `cpf_gestor` varchar(14) NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `question`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `question` (
  `id` int NOT NULL AUTO_INCREMENT,
  `type` tinyint(1) NOT NULL,
  `description` text NOT NULL,
  `status` tinyint(1) NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `question_group`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `question_group` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(150) NOT NULL,
  `quiz_id` int NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_question_group_quiz1_idx` (`quiz_id`),
  CONSTRAINT `fk_question_group_quiz1` FOREIGN KEY (`quiz_id`) REFERENCES `quiz` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `question_group_question`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `question_group_question` (
  `question_group_id` int NOT NULL,
  `question_id` int NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`question_group_id`,`question_id`),
  KEY `fk_question_group_has_question_question1_idx` (`question_id`),
  KEY `fk_question_group_has_question_question_group1_idx` (`question_group_id`),
  CONSTRAINT `fk_question_group_has_question_question1` FOREIGN KEY (`question_id`) REFERENCES `question` (`id`),
  CONSTRAINT `fk_question_group_has_question_question_group1` FOREIGN KEY (`question_group_id`) REFERENCES `question_group` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `question_option`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `question_option` (
  `id` int NOT NULL AUTO_INCREMENT,
  `description` varchar(150) NOT NULL,
  `answer` varchar(45) NOT NULL,
  `complement` tinyint(1) NOT NULL DEFAULT '0',
  `question_id` int NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_question_option_question_idx` (`question_id`),
  CONSTRAINT `fk_question_option_question` FOREIGN KEY (`question_id`) REFERENCES `question` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `quiz`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `quiz` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(150) NOT NULL,
  `description` text,
  `status` tinyint(1) NOT NULL,
  `init_date` date NOT NULL,
  `final_date` date NOT NULL,
  `create_date` datetime NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `quiz_question`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `quiz_question` (
  `quiz_id` int NOT NULL,
  `question_id` int NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`quiz_id`,`question_id`),
  KEY `fk_question_has_quiz_quiz1_idx` (`quiz_id`),
  KEY `fk_question_has_quiz_question1_idx` (`question_id`),
  CONSTRAINT `fk_question_has_quiz_question1` FOREIGN KEY (`question_id`) REFERENCES `question` (`id`),
  CONSTRAINT `fk_question_has_quiz_quiz1` FOREIGN KEY (`quiz_id`) REFERENCES `quiz` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `schedule`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `schedule` (
  `id` int NOT NULL AUTO_INCREMENT,
  `instructor_fk` int DEFAULT NULL,
  `discipline_fk` int NOT NULL,
  `classroom_fk` int NOT NULL,
  `day` int NOT NULL,
  `month` int NOT NULL,
  `year` int NOT NULL,
  `week` int NOT NULL,
  `week_day` int NOT NULL,
  `schedule` int DEFAULT NULL,
  `turn` varchar(45) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `unavailable` int NOT NULL,
  `diary` text CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci,
  `fkid` varchar(40) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `hash` bigint DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `substitute_instructor_fk` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `instructor_schedule` (`instructor_fk`),
  KEY `discipline_schedule` (`discipline_fk`),
  KEY `classroom_schedule` (`classroom_fk`),
  KEY `fk_substitute_instructor` (`substitute_instructor_fk`),
  CONSTRAINT `classroom_schedule` FOREIGN KEY (`classroom_fk`) REFERENCES `classroom` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `discipline_schedule` FOREIGN KEY (`discipline_fk`) REFERENCES `edcenso_discipline` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_substitute_instructor` FOREIGN KEY (`substitute_instructor_fk`) REFERENCES `substitute_instructor` (`id`),
  CONSTRAINT `instructor_schedule` FOREIGN KEY (`instructor_fk`) REFERENCES `instructor_identification` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `school_configuration`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `school_configuration` (
  `id` int NOT NULL AUTO_INCREMENT,
  `school_inep_id_fk` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `morning_initial` time DEFAULT NULL,
  `morning_final` time DEFAULT NULL,
  `afternoom_initial` time DEFAULT NULL,
  `afternoom_final` time DEFAULT NULL,
  `night_initial` time DEFAULT NULL,
  `night_final` time DEFAULT NULL,
  `allday_initial` time DEFAULT NULL,
  `allday_final` time DEFAULT NULL,
  `exam1` date DEFAULT NULL,
  `exam2` date DEFAULT NULL,
  `exam3` date DEFAULT NULL,
  `exam4` date DEFAULT NULL,
  `recovery1` date DEFAULT NULL,
  `recovery2` date DEFAULT NULL,
  `recovery3` date DEFAULT NULL,
  `recovery4` date DEFAULT NULL,
  `recovery_final` date DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_school_configuration_1_idx` (`school_inep_id_fk`),
  CONSTRAINT `fk_school_configuration_1` FOREIGN KEY (`school_inep_id_fk`) REFERENCES `school_identification` (`inep_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `school_identification`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `school_identification` (
  `register_type` varchar(2) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL DEFAULT '00',
  `inep_id` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `manager_cpf` varchar(11) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `manager_name` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `manager_role` int DEFAULT NULL,
  `manager_email` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `manager_access_criterion` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `manager_contract_type` smallint DEFAULT NULL,
  `situation` smallint NOT NULL DEFAULT '1',
  `initial_date` varchar(10) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `final_date` varchar(10) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `number_ato` varchar(30) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `name` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `territory_context` text COLLATE utf8mb3_unicode_ci,
  `latitude` varchar(20) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `longitude` varchar(20) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `cep` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `address` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `address_number` varchar(10) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `address_complement` varchar(20) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `address_neighborhood` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `edcenso_uf_fk` int NOT NULL,
  `edcenso_city_fk` int NOT NULL,
  `edcenso_district_fk` int NOT NULL,
  `ddd` varchar(2) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `phone_number` varchar(9) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `public_phone_number` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `other_phone_number` varchar(9) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `fax_number` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `email` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `edcenso_regional_education_organ_fk` varchar(5) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `administrative_dependence` smallint NOT NULL,
  `location` smallint NOT NULL,
  `id_difflocation` smallint DEFAULT NULL,
  `linked_mec` tinyint(1) DEFAULT NULL,
  `linked_army` tinyint(1) DEFAULT NULL,
  `linked_helth` tinyint(1) DEFAULT NULL,
  `linked_other` tinyint(1) DEFAULT NULL,
  `private_school_category` smallint DEFAULT NULL,
  `public_contract` smallint DEFAULT NULL,
  `private_school_business_or_individual` tinyint(1) DEFAULT NULL,
  `private_school_syndicate_or_association` tinyint(1) DEFAULT NULL,
  `private_school_ong_or_oscip` tinyint(1) DEFAULT NULL,
  `private_school_non_profit_institutions` tinyint(1) DEFAULT NULL,
  `private_school_s_system` tinyint(1) DEFAULT NULL,
  `private_school_organization_civil_society` tinyint(1) DEFAULT NULL,
  `private_school_maintainer_cnpj` varchar(14) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `private_school_cnpj` varchar(14) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `regulation` smallint DEFAULT NULL,
  `regulation_organ` smallint DEFAULT NULL,
  `regulation_organ_federal` tinyint(1) DEFAULT NULL,
  `regulation_organ_state` tinyint(1) DEFAULT NULL,
  `regulation_organ_municipal` tinyint(1) DEFAULT NULL,
  `regulation_organ_sphere` tinyint(1) DEFAULT NULL,
  `offer_or_linked_unity` int NOT NULL DEFAULT '-1',
  `inep_head_school` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `ies_code` varchar(14) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `logo_file_name` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `logo_file_type` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `logo_file_content` mediumblob,
  `act_of_acknowledgement` text CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci,
  `hash` bigint DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`inep_id`),
  UNIQUE KEY `inep_id` (`inep_id`),
  KEY `edcenso_uf_fk` (`edcenso_uf_fk`),
  KEY `edcenso_city_fk` (`edcenso_city_fk`),
  KEY `edcenso_district_fk` (`edcenso_district_fk`),
  CONSTRAINT `school_identification_ibfk_1` FOREIGN KEY (`edcenso_uf_fk`) REFERENCES `edcenso_uf` (`id`),
  CONSTRAINT `school_identification_ibfk_2` FOREIGN KEY (`edcenso_city_fk`) REFERENCES `edcenso_city` (`id`),
  CONSTRAINT `school_identification_ibfk_3` FOREIGN KEY (`edcenso_district_fk`) REFERENCES `edcenso_district` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `school_room`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `school_room` (
  `id` int NOT NULL AUTO_INCREMENT,
  `school_inep_fk` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `name` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `number` varchar(45) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `capacity` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unq_school_room_number` (`school_inep_fk`,`number`),
  CONSTRAINT `fk_school_room_school` FOREIGN KEY (`school_inep_fk`) REFERENCES `school_identification` (`inep_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `school_stages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `school_stages` (
  `id` int NOT NULL AUTO_INCREMENT,
  `school_fk` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `edcenso_stage_vs_modality_fk` int NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `edcenso_stage_vs_modality_fk` (`edcenso_stage_vs_modality_fk`),
  KEY `school_fk` (`school_fk`),
  CONSTRAINT `school_stages_ibfk_1` FOREIGN KEY (`edcenso_stage_vs_modality_fk`) REFERENCES `edcenso_stage_vs_modality` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `school_stages_ibfk_2` FOREIGN KEY (`school_fk`) REFERENCES `school_identification` (`inep_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `school_stages_ibfk_3` FOREIGN KEY (`edcenso_stage_vs_modality_fk`) REFERENCES `edcenso_stage_vs_modality` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `school_stages_ibfk_4` FOREIGN KEY (`school_fk`) REFERENCES `school_identification` (`inep_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `school_stages_ibfk_5` FOREIGN KEY (`edcenso_stage_vs_modality_fk`) REFERENCES `edcenso_stage_vs_modality` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `school_stages_ibfk_6` FOREIGN KEY (`school_fk`) REFERENCES `school_identification` (`inep_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `school_structure`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `school_structure` (
  `register_type` varchar(2) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL DEFAULT '10',
  `school_inep_id_fk` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `operation_location_building` tinyint(1) DEFAULT NULL,
  `operation_location_temple` tinyint(1) DEFAULT NULL,
  `operation_location_businness_room` tinyint(1) DEFAULT NULL,
  `operation_location_instructor_house` tinyint(1) DEFAULT NULL,
  `operation_location_other_school_room` tinyint(1) DEFAULT NULL,
  `operation_location_barracks` tinyint(1) DEFAULT NULL,
  `operation_location_socioeducative_unity` tinyint(1) DEFAULT NULL,
  `operation_location_prison_unity` tinyint(1) DEFAULT NULL,
  `operation_location_other` tinyint(1) DEFAULT NULL,
  `building_occupation_situation` smallint DEFAULT NULL,
  `shared_building_with_school` tinyint(1) DEFAULT NULL,
  `shared_school_inep_id_1` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `shared_school_inep_id_2` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `shared_school_inep_id_3` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `shared_school_inep_id_4` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `shared_school_inep_id_5` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `shared_school_inep_id_6` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `consumed_water_type` smallint DEFAULT NULL,
  `provide_potable_water` tinyint(1) DEFAULT NULL,
  `water_supply_public` tinyint(1) DEFAULT NULL,
  `water_supply_artesian_well` tinyint(1) DEFAULT NULL,
  `water_supply_well` tinyint(1) DEFAULT NULL,
  `water_supply_river` tinyint(1) DEFAULT NULL,
  `water_supply_car` tinyint(1) DEFAULT NULL,
  `water_supply_inexistent` tinyint(1) DEFAULT NULL,
  `energy_supply_public` tinyint(1) DEFAULT NULL,
  `energy_supply_generator_alternative` tinyint(1) DEFAULT NULL,
  `energy_supply_generator` tinyint(1) DEFAULT NULL,
  `energy_supply_other` tinyint(1) DEFAULT NULL,
  `energy_supply_inexistent` tinyint(1) DEFAULT NULL,
  `sewage_public` tinyint(1) DEFAULT NULL,
  `sewage_fossa` tinyint(1) DEFAULT NULL,
  `sewage_fossa_common` tinyint(1) DEFAULT NULL,
  `sewage_inexistent` tinyint(1) DEFAULT NULL,
  `garbage_destination_collect` tinyint(1) DEFAULT NULL,
  `garbage_destination_burn` tinyint(1) DEFAULT NULL,
  `garbage_destination_throw_away` tinyint(1) DEFAULT NULL,
  `garbage_destination_recycle` tinyint(1) DEFAULT NULL,
  `garbage_destination_bury` tinyint(1) DEFAULT NULL,
  `garbage_destination_public` tinyint(1) DEFAULT NULL,
  `garbage_destination_other` tinyint(1) DEFAULT NULL,
  `treatment_garbage_parting_garbage` tinyint(1) DEFAULT NULL,
  `treatment_garbage_resuse` tinyint(1) DEFAULT NULL,
  `traetment_garbage_inexistent` tinyint(1) DEFAULT NULL,
  `dependencies_principal_room` tinyint(1) DEFAULT NULL,
  `dependencies_instructors_room` tinyint(1) DEFAULT NULL,
  `dependencies_secretary_room` tinyint(1) DEFAULT NULL,
  `dependencies_info_lab` tinyint(1) DEFAULT NULL,
  `dependencies_robotics_lab` tinyint(1) NOT NULL DEFAULT '0',
  `dependencies_science_lab` tinyint(1) DEFAULT NULL,
  `dependencies_aee_room` tinyint(1) DEFAULT NULL,
  `dependencies_indoor_sports_court` tinyint(1) DEFAULT NULL,
  `dependencies_outdoor_sports_court` tinyint(1) DEFAULT NULL,
  `dependencies_kitchen` tinyint(1) DEFAULT NULL,
  `dependencies_library` tinyint(1) DEFAULT NULL,
  `dependencies_reading_room` tinyint(1) DEFAULT NULL,
  `dependencies_playground` tinyint(1) DEFAULT NULL,
  `dependencies_nursery` tinyint(1) DEFAULT NULL,
  `dependencies_outside_bathroom` tinyint(1) DEFAULT NULL,
  `dependencies_inside_bathroom` tinyint(1) DEFAULT NULL,
  `dependencies_child_bathroom` tinyint(1) DEFAULT NULL,
  `dependencies_bathroom_workes` tinyint(1) DEFAULT NULL,
  `dependencies_prysical_disability_bathroom` tinyint(1) DEFAULT NULL,
  `dependencies_physical_disability_support` tinyint(1) DEFAULT NULL,
  `dependencies_bathroom_with_shower` tinyint(1) DEFAULT NULL,
  `dependencies_refectory` tinyint(1) DEFAULT NULL,
  `dependencies_arts_room` tinyint(1) DEFAULT NULL,
  `dependencies_music_room` tinyint(1) DEFAULT NULL,
  `dependencies_dance_room` tinyint(1) DEFAULT NULL,
  `dependencies_multiuse_room` tinyint(1) DEFAULT NULL,
  `dependencies_yardzao` tinyint(1) DEFAULT NULL,
  `dependencies_vivarium` tinyint(1) DEFAULT NULL,
  `dependencies_student_repose_room` tinyint(1) DEFAULT NULL,
  `dependencies_storeroom` tinyint(1) DEFAULT NULL,
  `dependencies_warehouse` tinyint(1) DEFAULT NULL,
  `dependencies_auditorium` tinyint(1) DEFAULT NULL,
  `dependencies_covered_patio` tinyint(1) DEFAULT NULL,
  `dependencies_uncovered_patio` tinyint(1) DEFAULT NULL,
  `dependencies_pool` tinyint(1) DEFAULT NULL,
  `dependencies_student_accomodation` tinyint(1) DEFAULT NULL,
  `dependencies_instructor_accomodation` tinyint(1) DEFAULT NULL,
  `dependencies_green_area` tinyint(1) DEFAULT NULL,
  `dependencies_laundry` tinyint(1) DEFAULT NULL,
  `dependencies_professional_specific_lab` tinyint(1) DEFAULT NULL,
  `dependencies_vocational_education_workshop` tinyint(1) DEFAULT NULL,
  `dependencies_recording_and_editing_studio` tinyint(1) DEFAULT NULL,
  `dependencies_garden_planting_agricultural` tinyint(1) DEFAULT NULL,
  `dependencies_none` tinyint(1) DEFAULT NULL,
  `acessability_handrails_guardrails` tinyint(1) DEFAULT NULL,
  `acessability_elevator` tinyint(1) DEFAULT NULL,
  `acessability_tactile_floor` tinyint(1) DEFAULT NULL,
  `acessability_doors_80cm` tinyint(1) DEFAULT NULL,
  `acessability_ramps` tinyint(1) DEFAULT NULL,
  `acessability_light_signaling` tinyint(1) DEFAULT NULL,
  `acessability_sound_signaling` tinyint(1) DEFAULT NULL,
  `acessability_tactile_singnaling` tinyint(1) DEFAULT NULL,
  `acessability_visual_signaling` tinyint(1) DEFAULT NULL,
  `acessabilty_inexistent` tinyint(1) DEFAULT NULL,
  `dependencies_outside_roomspublic` smallint DEFAULT NULL,
  `dependencies_indoor_roomspublic` smallint DEFAULT NULL,
  `dependencies_climate_roomspublic` smallint DEFAULT NULL,
  `dependencies_acessibility_roomspublic` smallint DEFAULT NULL,
  `classroom_count` smallint DEFAULT NULL,
  `used_classroom_count` smallint DEFAULT NULL,
  `equipments_tv` smallint DEFAULT NULL,
  `equipments_qtd_blackboard` smallint DEFAULT NULL,
  `equipments_qtd_notebookstudent` smallint DEFAULT NULL,
  `equipments_qtd_tabletstudent` smallint DEFAULT NULL,
  `equipments_qtd_desktop` smallint DEFAULT NULL,
  `equipments_vcr` smallint DEFAULT NULL,
  `equipments_dvd` smallint DEFAULT NULL,
  `equipments_satellite_dish` smallint DEFAULT NULL,
  `equipments_copier` smallint DEFAULT NULL,
  `equipments_overhead_projector` smallint DEFAULT NULL,
  `equipments_printer` smallint DEFAULT NULL,
  `equipments_stereo_system` smallint DEFAULT NULL,
  `equipments_data_show` smallint DEFAULT NULL,
  `equipments_fax` smallint DEFAULT NULL,
  `equipments_camera` smallint DEFAULT NULL,
  `equipments_computer` smallint DEFAULT NULL,
  `equipments_multifunctional_printer` smallint DEFAULT NULL,
  `equipments_scanner` tinyint(1) DEFAULT NULL,
  `equipments_inexistent` tinyint(1) DEFAULT NULL,
  `administrative_computers_count` smallint DEFAULT NULL,
  `student_computers_count` smallint DEFAULT NULL,
  `internet_access` tinyint(1) DEFAULT NULL,
  `internet_access_administrative` tinyint(1) DEFAULT NULL,
  `internet_access_educative_process` tinyint(1) DEFAULT NULL,
  `internet_access_student` tinyint(1) DEFAULT NULL,
  `internet_access_community` tinyint(1) DEFAULT NULL,
  `internet_access_inexistent` tinyint(1) DEFAULT NULL,
  `internet_access_connected_personaldevice` tinyint(1) DEFAULT NULL,
  `internet_access_connected_desktop` tinyint(1) DEFAULT NULL,
  `internet_access_broadband` tinyint(1) DEFAULT NULL,
  `internet_access_local_cable` tinyint(1) DEFAULT NULL,
  `internet_access_local_wireless` tinyint(1) DEFAULT NULL,
  `internet_access_local_inexistet` tinyint(1) DEFAULT NULL,
  `bandwidth` tinyint(1) DEFAULT NULL,
  `workers_garden_planting_agricultural` smallint DEFAULT NULL,
  `workers_social_worker` int DEFAULT NULL,
  `workers_administrative_assistant` smallint DEFAULT NULL,
  `workers_service_assistant` smallint DEFAULT NULL,
  `workers_librarian` smallint DEFAULT NULL,
  `workers_firefighter` smallint DEFAULT NULL,
  `workers_coordinator_shift` smallint DEFAULT NULL,
  `workers_speech_therapist` smallint DEFAULT NULL,
  `workers_nutritionist` smallint DEFAULT NULL,
  `workers_psychologist` smallint DEFAULT NULL,
  `workers_cooker` smallint DEFAULT NULL,
  `workers_support_professionals` smallint DEFAULT NULL,
  `workers_school_secretary` smallint DEFAULT NULL,
  `workers_security_guards` smallint DEFAULT NULL,
  `workers_monitors` smallint DEFAULT NULL,
  `workers_braille` smallint DEFAULT NULL,
  `employees_count` smallint DEFAULT NULL,
  `feeding` tinyint(1) DEFAULT NULL,
  `org_teaching_series_year` tinyint(1) DEFAULT NULL,
  `org_teaching_semester_periods` tinyint(1) DEFAULT NULL,
  `org_teaching_elementary_cycle` tinyint(1) DEFAULT NULL,
  `org_teaching_non_serialgroups` tinyint(1) DEFAULT NULL,
  `org_teaching_modules` tinyint(1) DEFAULT NULL,
  `org_teaching_regular_alternation` tinyint(1) DEFAULT NULL,
  `equipments_multimedia_collection` tinyint(1) DEFAULT NULL,
  `equipments_toys_early` tinyint(1) DEFAULT NULL,
  `equipments_scientific_materials` tinyint(1) DEFAULT NULL,
  `equipments_equipment_amplification` tinyint(1) DEFAULT NULL,
  `equipments_audiovisual_student_production` tinyint(1) NOT NULL DEFAULT '0',
  `equipments_garden_planting_agricultural` tinyint(1) DEFAULT NULL,
  `equipments_robotics_kit` tinyint(1) NOT NULL DEFAULT '0',
  `equipments_musical_instruments` tinyint(1) DEFAULT NULL,
  `equipments_educational_games` tinyint(1) DEFAULT NULL,
  `equipments_emotional_education_materials` tinyint(1) NOT NULL DEFAULT '0',
  `equipments_material_cultural` tinyint(1) DEFAULT NULL,
  `equipments_material_sports` tinyint(1) DEFAULT NULL,
  `equipments_material_teachingdeafs` tinyint(1) DEFAULT NULL,
  `equipments_material_teachingindian` tinyint(1) DEFAULT NULL,
  `equipments_material_teachingethnic` tinyint(1) DEFAULT NULL,
  `equipments_material_teachingrural` tinyint(1) DEFAULT NULL,
  `equipments_material_teachingquilombola` tinyint(1) DEFAULT NULL,
  `equipments_material_teachingspecial` tinyint(1) DEFAULT NULL,
  `equipments_material_professional_education` tinyint(1) DEFAULT NULL,
  `instruments_inexistent` tinyint(1) DEFAULT NULL,
  `aee` smallint DEFAULT NULL,
  `complementary_activities` smallint DEFAULT NULL,
  `modalities_regular` tinyint(1) DEFAULT NULL,
  `modalities_especial` tinyint(1) DEFAULT NULL,
  `modalities_eja` tinyint(1) DEFAULT NULL,
  `modalities_professional` tinyint(1) DEFAULT NULL,
  `basic_education_cycle_organized` tinyint(1) DEFAULT NULL,
  `different_location` smallint DEFAULT NULL,
  `sociocultural_didactic_material_none` tinyint(1) DEFAULT NULL,
  `sociocultural_didactic_material_quilombola` tinyint(1) DEFAULT NULL,
  `sociocultural_didactic_material_native` tinyint(1) DEFAULT NULL,
  `native_education` tinyint(1) DEFAULT NULL,
  `native_education_language_native` tinyint(1) DEFAULT NULL,
  `native_education_language_portuguese` tinyint(1) DEFAULT NULL,
  `native_education_language` tinyint DEFAULT NULL COMMENT '0=nao indigena, 1=lingua indigena, 2=lingua portuguesa, 3=ambas',
  `edcenso_native_languages_fk` int DEFAULT NULL,
  `edcenso_native_languages_fk2` int DEFAULT NULL,
  `edcenso_native_languages_fk3` int DEFAULT NULL,
  `select_adimission` tinyint(1) DEFAULT NULL,
  `booking_enrollment_self_declaredskin` tinyint(1) DEFAULT NULL,
  `booking_enrollment_income` tinyint(1) DEFAULT NULL,
  `booking_enrollment_public_school` tinyint(1) DEFAULT NULL,
  `booking_enrollment_disabled_person` tinyint(1) DEFAULT NULL,
  `booking_enrollment_others` tinyint(1) DEFAULT NULL,
  `booking_enrollment_inexistent` tinyint(1) DEFAULT NULL,
  `website` tinyint(1) DEFAULT NULL,
  `community_integration` tinyint(1) DEFAULT NULL,
  `space_schoolenviroment` tinyint(1) DEFAULT NULL,
  `board_organ_association_parent` tinyint(1) DEFAULT NULL,
  `board_organ_association_parentinstructors` tinyint(1) DEFAULT NULL,
  `board_organ_board_school` tinyint(1) DEFAULT NULL,
  `board_organ_student_guild` tinyint(1) DEFAULT NULL,
  `board_organ_others` tinyint(1) DEFAULT NULL,
  `board_organ_inexistent` tinyint(1) DEFAULT NULL,
  `ppp_updated` tinyint(1) DEFAULT NULL,
  `brazil_literate` tinyint(1) DEFAULT '0',
  `open_weekend` tinyint(1) DEFAULT '0',
  `pedagogical_formation_by_alternance` tinyint(1) DEFAULT '0',
  `building_otherschool` tinyint(1) DEFAULT NULL,
  `supply_food` tinyint(1) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `dependencies_reading_corners` int DEFAULT '0',
  PRIMARY KEY (`school_inep_id_fk`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sedsp_school_unities`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `sedsp_school_unities` (
  `id` int NOT NULL AUTO_INCREMENT,
  `code` int NOT NULL,
  `description` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `school_inep_id_fk` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `school_inep_id_fk` (`school_inep_id_fk`),
  CONSTRAINT `sedsp_school_unities_ibfk_1` FOREIGN KEY (`school_inep_id_fk`) REFERENCES `school_identification` (`inep_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `student_aee_record`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `student_aee_record` (
  `id` int NOT NULL AUTO_INCREMENT,
  `date` datetime DEFAULT CURRENT_TIMESTAMP,
  `learning_needs` varchar(1000) DEFAULT NULL,
  `characterization` varchar(3000) DEFAULT NULL,
  `student_fk` int NOT NULL,
  `school_fk` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `classroom_fk` int NOT NULL,
  `instructor_fk` int NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `student_aee_record_student_fk` (`student_fk`),
  KEY `student_aee_record_school_fk` (`school_fk`),
  KEY `student_aee_record_classroom_fk` (`classroom_fk`),
  KEY `student_aee_record_instructor_fk` (`instructor_fk`),
  CONSTRAINT `student_aee_record_classroom_fk` FOREIGN KEY (`classroom_fk`) REFERENCES `classroom` (`id`),
  CONSTRAINT `student_aee_record_instructor_fk` FOREIGN KEY (`instructor_fk`) REFERENCES `instructor_identification` (`id`),
  CONSTRAINT `student_aee_record_school_fk` FOREIGN KEY (`school_fk`) REFERENCES `school_identification` (`inep_id`) ON UPDATE CASCADE,
  CONSTRAINT `student_aee_record_student_fk` FOREIGN KEY (`student_fk`) REFERENCES `student_identification` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `student_disorder`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `student_disorder` (
  `id` int NOT NULL AUTO_INCREMENT,
  `student_fk` int NOT NULL,
  `tdah` tinyint(1) NOT NULL DEFAULT '0',
  `depressao` tinyint(1) NOT NULL DEFAULT '0',
  `tab` tinyint(1) NOT NULL DEFAULT '0',
  `toc` tinyint(1) NOT NULL DEFAULT '0',
  `tag` tinyint(1) NOT NULL DEFAULT '0',
  `tod` tinyint(1) NOT NULL DEFAULT '0',
  `tcne` tinyint(1) NOT NULL DEFAULT '0',
  `others` varchar(200) DEFAULT '',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `disorders_impact_learning` tinyint(1) DEFAULT '0',
  `dyscalculia` tinyint(1) DEFAULT '0',
  `dysgraphia` tinyint(1) DEFAULT '0',
  `dyslalia` tinyint(1) DEFAULT '0',
  `dyslexia` tinyint(1) DEFAULT '0',
  `tpac` tinyint(1) DEFAULT '0',
  `iron_deficiency_anemia` tinyint DEFAULT NULL,
  `hypovitaminosis_a` tinyint DEFAULT NULL,
  `rickets` tinyint DEFAULT NULL,
  `scurvy` tinyint DEFAULT NULL,
  `iodine_deficiency` tinyint DEFAULT NULL,
  `protein_energy_malnutrition` tinyint DEFAULT NULL,
  `overweight` tinyint DEFAULT NULL,
  `obesity` tinyint DEFAULT NULL,
  `dyslipidemia` tinyint DEFAULT NULL,
  `hyperglycemia_prediabetes` tinyint DEFAULT NULL,
  `type2_diabetes_mellitus` tinyint DEFAULT NULL,
  `anorexia_nervosa` tinyint DEFAULT NULL,
  `bulimia_nervosa` tinyint DEFAULT NULL,
  `binge_eating_disorder` tinyint DEFAULT NULL,
  `lactose_intolerance` tinyint DEFAULT NULL,
  `celiac_disease` tinyint DEFAULT NULL,
  `food_allergies` tinyint DEFAULT NULL,
  `asthma` tinyint DEFAULT NULL,
  `chronic_bronchitis` tinyint DEFAULT NULL,
  `allergic_rhinitis` tinyint DEFAULT NULL,
  `chronic_sinusitis` tinyint DEFAULT NULL,
  `diabetes_mellitus` tinyint DEFAULT NULL,
  `hypothyroidism` tinyint DEFAULT NULL,
  `hyperthyroidism` tinyint DEFAULT NULL,
  `dyslipidemia_metabolic` tinyint DEFAULT NULL,
  `arterial_hypertension` tinyint DEFAULT NULL,
  `congenital_heart_disease` tinyint DEFAULT NULL,
  `chronic_gastritis` tinyint DEFAULT NULL,
  `gastroesophageal_reflux_disease` tinyint DEFAULT NULL,
  `epilepsy` tinyint DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `student_disorder_FK` (`student_fk`),
  CONSTRAINT `student_disorder_FK` FOREIGN KEY (`student_fk`) REFERENCES `student_identification` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `student_disorder_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `student_disorder_history` (
  `id` int NOT NULL AUTO_INCREMENT,
  `student_disorder_fk` int DEFAULT NULL,
  `student_imc_fk` int DEFAULT NULL,
  `student_fk` int NOT NULL,
  `tdah` tinyint(1) NOT NULL DEFAULT '0',
  `depressao` tinyint(1) NOT NULL DEFAULT '0',
  `tab` tinyint(1) NOT NULL DEFAULT '0',
  `toc` tinyint(1) NOT NULL DEFAULT '0',
  `tag` tinyint(1) NOT NULL DEFAULT '0',
  `tod` tinyint(1) NOT NULL DEFAULT '0',
  `tcne` tinyint(1) NOT NULL DEFAULT '0',
  `others` varchar(200) DEFAULT '',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `disorders_impact_learning` tinyint(1) DEFAULT '0',
  `dyscalculia` tinyint(1) DEFAULT '0',
  `dysgraphia` tinyint(1) DEFAULT '0',
  `dyslalia` tinyint(1) DEFAULT '0',
  `dyslexia` tinyint(1) DEFAULT '0',
  `tpac` tinyint(1) DEFAULT '0',
  `iron_deficiency_anemia` tinyint DEFAULT NULL,
  `hypovitaminosis_a` tinyint DEFAULT NULL,
  `rickets` tinyint DEFAULT NULL,
  `scurvy` tinyint DEFAULT NULL,
  `iodine_deficiency` tinyint DEFAULT NULL,
  `protein_energy_malnutrition` tinyint DEFAULT NULL,
  `overweight` tinyint DEFAULT NULL,
  `obesity` tinyint DEFAULT NULL,
  `dyslipidemia` tinyint DEFAULT NULL,
  `hyperglycemia_prediabetes` tinyint DEFAULT NULL,
  `type2_diabetes_mellitus` tinyint DEFAULT NULL,
  `anorexia_nervosa` tinyint DEFAULT NULL,
  `bulimia_nervosa` tinyint DEFAULT NULL,
  `binge_eating_disorder` tinyint DEFAULT NULL,
  `lactose_intolerance` tinyint DEFAULT NULL,
  `celiac_disease` tinyint DEFAULT NULL,
  `food_allergies` tinyint DEFAULT NULL,
  `asthma` tinyint DEFAULT NULL,
  `chronic_bronchitis` tinyint DEFAULT NULL,
  `allergic_rhinitis` tinyint DEFAULT NULL,
  `chronic_sinusitis` tinyint DEFAULT NULL,
  `diabetes_mellitus` tinyint DEFAULT NULL,
  `hypothyroidism` tinyint DEFAULT NULL,
  `hyperthyroidism` tinyint DEFAULT NULL,
  `dyslipidemia_metabolic` tinyint DEFAULT NULL,
  `arterial_hypertension` tinyint DEFAULT NULL,
  `congenital_heart_disease` tinyint DEFAULT NULL,
  `chronic_gastritis` tinyint DEFAULT NULL,
  `gastroesophageal_reflux_disease` tinyint DEFAULT NULL,
  `epilepsy` tinyint DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `student_disorder_FK` (`student_fk`),
  KEY `fk_student_disorder_history_disorder` (`student_disorder_fk`),
  KEY `fk_student_disorder_history_imc` (`student_imc_fk`),
  CONSTRAINT `fk_student_disorder_history_disorder` FOREIGN KEY (`student_disorder_fk`) REFERENCES `student_disorder` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_student_disorder_history_imc` FOREIGN KEY (`student_imc_fk`) REFERENCES `student_imc` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `student_documents_and_address`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `student_documents_and_address` (
  `register_type` varchar(2) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL DEFAULT '70',
  `school_inep_id_fk` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `student_fk` varchar(12) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `gov_id` tinytext CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci,
  `id` int NOT NULL AUTO_INCREMENT,
  `rg_number` varchar(20) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `rg_number_edcenso_organ_id_emitter_fk` int DEFAULT NULL,
  `rg_number_edcenso_uf_fk` int DEFAULT NULL,
  `rg_number_expediction_date` varchar(10) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `civil_certification` smallint DEFAULT NULL,
  `civil_certification_type` smallint DEFAULT NULL,
  `civil_certification_term_number` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `civil_certification_sheet` varchar(4) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `civil_certification_book` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `civil_certification_date` varchar(10) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `notary_office_uf_fk` int DEFAULT NULL,
  `notary_office_city_fk` int DEFAULT NULL,
  `edcenso_notary_office_fk` int DEFAULT NULL,
  `civil_register_enrollment_number` varchar(32) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `cpf` varchar(11) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `foreign_document_or_passport` varchar(20) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `nis` varchar(11) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `residence_zone` smallint NOT NULL,
  `diff_location` smallint DEFAULT NULL,
  `cep` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `address` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `number` varchar(10) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `complement` varchar(20) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `neighborhood` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `edcenso_uf_fk` int DEFAULT NULL,
  `edcenso_city_fk` int DEFAULT NULL,
  `received_cc` tinyint(1) DEFAULT NULL,
  `received_address` tinyint(1) DEFAULT NULL,
  `received_photo` tinyint(1) DEFAULT NULL,
  `received_nis` tinyint(1) DEFAULT NULL,
  `received_history` tinyint(1) DEFAULT NULL,
  `received_responsable_rg` tinyint(1) DEFAULT NULL,
  `received_responsable_cpf` tinyint(1) DEFAULT NULL,
  `received_student_cpf` tinyint(1) DEFAULT NULL,
  `received_student_rg` tinyint(1) DEFAULT NULL,
  `received_sus_card` tinyint(1) DEFAULT NULL,
  `cns` varchar(20) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `hash` int DEFAULT NULL,
  `justice_restriction` tinyint(1) DEFAULT NULL,
  `consent_form` tinyint(1) DEFAULT NULL,
  `DNE_city_code` varchar(10) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `cpf_reason` smallint NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  KEY `school_inep_id_fk` (`school_inep_id_fk`),
  KEY `student_fk` (`student_fk`),
  KEY `rg_number_edcenso_organ_id_emitter_fk` (`rg_number_edcenso_organ_id_emitter_fk`),
  KEY `rg_number_edcenso_uf_fk` (`rg_number_edcenso_uf_fk`),
  KEY `edcenso_uf_fk` (`edcenso_uf_fk`),
  KEY `edcenso_city_fk` (`edcenso_city_fk`),
  KEY `notary_office_uf_fk` (`edcenso_uf_fk`),
  KEY `notary_office_city_fk` (`edcenso_city_fk`),
  KEY `edcenso_notary_office_fk` (`edcenso_notary_office_fk`),
  KEY `student_documents_and_address_ibfk_7` (`notary_office_uf_fk`),
  KEY `student_documents_and_address_ibfk_8` (`notary_office_city_fk`),
  CONSTRAINT `student_documents_and_address_ibfk_1` FOREIGN KEY (`school_inep_id_fk`) REFERENCES `school_identification` (`inep_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `student_documents_and_address_ibfk_3` FOREIGN KEY (`rg_number_edcenso_organ_id_emitter_fk`) REFERENCES `edcenso_organ_id_emitter` (`id`),
  CONSTRAINT `student_documents_and_address_ibfk_4` FOREIGN KEY (`rg_number_edcenso_uf_fk`) REFERENCES `edcenso_uf` (`id`),
  CONSTRAINT `student_documents_and_address_ibfk_5` FOREIGN KEY (`edcenso_uf_fk`) REFERENCES `edcenso_uf` (`id`),
  CONSTRAINT `student_documents_and_address_ibfk_6` FOREIGN KEY (`edcenso_city_fk`) REFERENCES `edcenso_city` (`id`),
  CONSTRAINT `student_documents_and_address_ibfk_7` FOREIGN KEY (`notary_office_uf_fk`) REFERENCES `edcenso_uf` (`id`),
  CONSTRAINT `student_documents_and_address_ibfk_8` FOREIGN KEY (`notary_office_city_fk`) REFERENCES `edcenso_city` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `student_enrollment`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `student_enrollment` (
  `register_type` varchar(2) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL DEFAULT '80',
  `school_inep_id_fk` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `student_inep_id` varchar(12) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `student_fk` int NOT NULL,
  `classroom_inep_id` varchar(12) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `classroom_fk` int NOT NULL,
  `enrollment_id` varchar(12) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `unified_class` smallint DEFAULT NULL,
  `edcenso_stage_vs_modality_fk` int DEFAULT NULL,
  `integrated_course_hours` int DEFAULT NULL,
  `multi` int DEFAULT NULL,
  `another_scholarization_place` smallint DEFAULT '1',
  `public_transport` tinyint(1) DEFAULT '0',
  `transport_responsable_government` smallint DEFAULT NULL,
  `vehicle_type_van` tinyint(1) DEFAULT NULL,
  `vehicle_type_microbus` tinyint(1) DEFAULT NULL,
  `vehicle_type_bus` tinyint(1) DEFAULT NULL,
  `vehicle_type_bike` tinyint(1) DEFAULT NULL,
  `vehicle_type_animal_vehicle` tinyint(1) DEFAULT NULL,
  `vehicle_type_other_vehicle` tinyint(1) DEFAULT NULL,
  `vehicle_type_waterway_boat_5` tinyint(1) DEFAULT NULL,
  `vehicle_type_waterway_boat_5_15` tinyint(1) DEFAULT NULL,
  `vehicle_type_waterway_boat_15_35` tinyint(1) DEFAULT NULL,
  `vehicle_type_waterway_boat_35` tinyint(1) DEFAULT NULL,
  `vehicle_type_metro_or_train` tinyint(1) DEFAULT NULL,
  `student_entry_form` smallint DEFAULT NULL,
  `id` int NOT NULL AUTO_INCREMENT,
  `create_date` timestamp NULL DEFAULT NULL,
  `hash` int DEFAULT NULL,
  `current_stage_situation` tinyint(1) DEFAULT NULL,
  `previous_stage_situation` tinyint(1) DEFAULT NULL,
  `admission_type` tinyint(1) DEFAULT NULL,
  `hash_classroom` int DEFAULT NULL,
  `hash_student` int DEFAULT NULL,
  `status` tinyint(1) DEFAULT NULL,
  `date_cancellation_enrollment` date DEFAULT NULL,
  `aee_cognitive_functions` tinyint(1) DEFAULT NULL,
  `aee_autonomous_life` tinyint(1) DEFAULT NULL,
  `aee_curriculum_enrichment` tinyint(1) DEFAULT NULL,
  `aee_accessible_teaching` tinyint(1) DEFAULT NULL,
  `aee_libras` tinyint(1) DEFAULT NULL,
  `aee_portuguese` tinyint(1) DEFAULT NULL,
  `aee_soroban` tinyint(1) DEFAULT NULL,
  `aee_braille` tinyint(1) DEFAULT NULL,
  `aee_mobility_techniques` tinyint(1) DEFAULT NULL,
  `aee_caa` tinyint(1) DEFAULT NULL,
  `aee_optical_nonoptical` tinyint(1) DEFAULT NULL,
  `observation` varchar(200) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `daily_order` int DEFAULT NULL,
  `transfer_date` date DEFAULT NULL,
  `reenrollment` tinyint(1) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `class_transfer_date` varchar(20) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `school_readmission_date` varchar(20) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `enrollment_date` date DEFAULT NULL,
  `current_enrollment` tinyint DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `id` (`student_fk`,`classroom_fk`),
  UNIQUE KEY `id_UNIQUE` (`id`),
  KEY `school_inep_id_fk` (`school_inep_id_fk`),
  KEY `student_fk` (`student_fk`),
  KEY `edcenso_stage_vs_modality_fk` (`edcenso_stage_vs_modality_fk`),
  KEY `fk_student_enrollment_1` (`student_fk`),
  KEY `fk_student_enrollment_2` (`classroom_fk`),
  CONSTRAINT `fk_student_enrollment_2` FOREIGN KEY (`classroom_fk`) REFERENCES `classroom` (`id`),
  CONSTRAINT `student_enrollment_ibfk_1` FOREIGN KEY (`school_inep_id_fk`) REFERENCES `school_identification` (`inep_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `student_enrollment_ibfk_4` FOREIGN KEY (`edcenso_stage_vs_modality_fk`) REFERENCES `edcenso_stage_vs_modality` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `student_enrollment_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `student_enrollment_history` (
  `id` int NOT NULL AUTO_INCREMENT,
  `student_enrollment_fk` int NOT NULL,
  `status` int NOT NULL,
  `enrollment_date` date DEFAULT NULL,
  `transfer_date` date DEFAULT NULL,
  `class_transfer_date` date DEFAULT NULL,
  `school_readmission_date` date DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `student_enrollment_fk` (`student_enrollment_fk`),
  CONSTRAINT `student_enrollment_history_ibfk_1` FOREIGN KEY (`student_enrollment_fk`) REFERENCES `student_enrollment` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `student_food_allergy`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `student_food_allergy` (
  `id` int NOT NULL AUTO_INCREMENT,
  `student_fk` int NOT NULL,
  `allergy_type` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_student_food_allergy` (`student_fk`,`allergy_type`),
  KEY `idx_student_food_allergy_type` (`allergy_type`),
  CONSTRAINT `fk_student_food_allergy_student` FOREIGN KEY (`student_fk`) REFERENCES `student_identification` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `student_identification`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `student_identification` (
  `register_type` varchar(2) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL DEFAULT '60',
  `school_inep_id_fk` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `inep_id` varchar(12) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `gov_id` tinytext CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci,
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `civil_name` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `birthday` varchar(10) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `sex` smallint NOT NULL,
  `color_race` smallint NOT NULL,
  `filiation` smallint NOT NULL,
  `filiation_1` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `filiation_2` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `nationality` smallint NOT NULL,
  `uf` varchar(2) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `no_document_desc` smallint DEFAULT NULL,
  `scholarity` smallint DEFAULT NULL,
  `id_email` varchar(255) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `email_responsable` varchar(255) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `edcenso_nation_fk` int NOT NULL,
  `edcenso_uf_fk` int DEFAULT NULL,
  `edcenso_city_fk` int DEFAULT NULL,
  `deficiency` tinyint(1) NOT NULL,
  `deficiency_type_blindness` tinyint(1) DEFAULT NULL,
  `deficiency_type_low_vision` tinyint(1) DEFAULT NULL,
  `deficiency_type_monocular_vision` tinyint(1) DEFAULT NULL,
  `deficiency_type_deafness` tinyint(1) DEFAULT NULL,
  `deficiency_type_disability_hearing` tinyint(1) DEFAULT NULL,
  `deficiency_type_deafblindness` tinyint(1) DEFAULT NULL,
  `deficiency_type_phisical_disability` tinyint(1) DEFAULT NULL,
  `deficiency_type_intelectual_disability` tinyint(1) DEFAULT NULL,
  `deficiency_type_multiple_disabilities` tinyint(1) DEFAULT NULL,
  `deficiency_type_autism` tinyint(1) DEFAULT NULL,
  `deficiency_type_aspenger_syndrome` tinyint(1) DEFAULT NULL,
  `deficiency_type_rett_syndrome` tinyint(1) DEFAULT NULL,
  `deficiency_type_childhood_disintegrative_disorder` tinyint(1) DEFAULT NULL,
  `deficiency_type_gifted` tinyint(1) DEFAULT NULL,
  `resource_aid_lector` tinyint(1) DEFAULT NULL,
  `resource_aid_transcription` tinyint(1) DEFAULT NULL,
  `resource_interpreter_guide` tinyint(1) DEFAULT NULL,
  `resource_interpreter_libras` tinyint(1) DEFAULT NULL,
  `resource_lip_reading` tinyint(1) DEFAULT NULL,
  `resource_zoomed_test_16` tinyint(1) DEFAULT NULL,
  `resource_zoomed_test_18` tinyint(1) DEFAULT NULL,
  `resource_zoomed_test_20` tinyint(1) DEFAULT NULL,
  `resource_zoomed_test_24` tinyint(1) DEFAULT NULL,
  `resource_cd_audio` tinyint(1) DEFAULT NULL,
  `resource_proof_language` tinyint(1) DEFAULT NULL,
  `resource_video_libras` tinyint(1) DEFAULT NULL,
  `resource_braille_test` tinyint(1) DEFAULT NULL,
  `resource_none` tinyint(1) DEFAULT NULL,
  `send_year` int NOT NULL,
  `last_change` timestamp NULL DEFAULT NULL,
  `responsable` smallint DEFAULT NULL,
  `responsable_name` varchar(90) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `responsable_rg` varchar(45) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `responsable_cpf` varchar(11) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `responsable_nis` varchar(45) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `responsable_scholarity` smallint DEFAULT NULL,
  `responsable_job` varchar(45) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `bf_participator` tinyint(1) DEFAULT NULL,
  `food_restrictions` text CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci,
  `responsable_telephone` varchar(11) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `hash` bigint DEFAULT NULL,
  `filiation_1_rg` varchar(45) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `filiation_1_cpf` varchar(11) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `filiation_1_scholarity` smallint DEFAULT NULL,
  `filiation_1_job` varchar(45) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `filiation_2_rg` varchar(45) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `filiation_2_cpf` varchar(11) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `filiation_2_scholarity` smallint DEFAULT NULL,
  `filiation_2_job` varchar(45) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `filiation_1_birthday` varchar(10) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `filiation_2_birthday` varchar(10) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `sedsp_sync` tinyint(1) NOT NULL DEFAULT '0',
  `tag_to_sed` tinyint(1) NOT NULL DEFAULT '0',
  `censo_own_system_code` varchar(20) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `id_indigenous_people` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `resource_additional_time` tinyint DEFAULT '0',
  `resource_braille_material` tinyint DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `id` (`id`),
  KEY `edcenso_nation_fk` (`edcenso_nation_fk`),
  KEY `edcenso_uf_fk` (`edcenso_uf_fk`),
  KEY `edcenso_city_fk` (`edcenso_city_fk`),
  KEY `school_inep_id_fk` (`school_inep_id_fk`),
  KEY `student_identification_birthday_idx` (`birthday`) USING BTREE,
  KEY `student_identification_filiation_1_idx` (`filiation_1`) USING BTREE,
  KEY `student_identification_inep_id_idx` (`inep_id`) USING BTREE,
  KEY `student_identification_name_idx` (`name`) USING BTREE,
  CONSTRAINT `student_identification_ibfk_1` FOREIGN KEY (`edcenso_nation_fk`) REFERENCES `edcenso_nation` (`id`),
  CONSTRAINT `student_identification_ibfk_2` FOREIGN KEY (`edcenso_uf_fk`) REFERENCES `edcenso_uf` (`id`),
  CONSTRAINT `student_identification_ibfk_3` FOREIGN KEY (`edcenso_city_fk`) REFERENCES `edcenso_city` (`id`),
  CONSTRAINT `student_identification_ibfk_6` FOREIGN KEY (`school_inep_id_fk`) REFERENCES `school_identification` (`inep_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `student_imc`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `student_imc` (
  `id` int NOT NULL AUTO_INCREMENT,
  `height` int NOT NULL,
  `weight` float NOT NULL,
  `IMC` float NOT NULL,
  `observations` varchar(500) DEFAULT NULL,
  `student_fk` int NOT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `student_imc_classification_fk` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_student_IMC_student_identification` (`student_fk`),
  KEY `fk_student_imc_classification` (`student_imc_classification_fk`),
  CONSTRAINT `fk_student_imc_classification` FOREIGN KEY (`student_imc_classification_fk`) REFERENCES `student_imc_classification` (`id`),
  CONSTRAINT `fk_student_IMC_student_identification` FOREIGN KEY (`student_fk`) REFERENCES `student_identification` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `student_imc_classification`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `student_imc_classification` (
  `id` int NOT NULL AUTO_INCREMENT,
  `classification` varchar(50) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `student_restrictions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `student_restrictions` (
  `id` int NOT NULL AUTO_INCREMENT,
  `student_fk` int NOT NULL,
  `celiac` tinyint(1) NOT NULL DEFAULT '0',
  `diabetes` tinyint(1) NOT NULL DEFAULT '0',
  `hypertension` tinyint(1) NOT NULL DEFAULT '0',
  `iron_deficiency_anemia` tinyint(1) NOT NULL DEFAULT '0',
  `sickle_cell_anemia` tinyint(1) NOT NULL DEFAULT '0',
  `lactose_intolerance` tinyint(1) NOT NULL DEFAULT '0',
  `malnutrition` tinyint(1) NOT NULL DEFAULT '0',
  `obesity` tinyint(1) NOT NULL DEFAULT '0',
  `others` varchar(200) DEFAULT '',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `student_food_restrictions_FK` (`student_fk`),
  CONSTRAINT `student_food_restrictions_FK` FOREIGN KEY (`student_fk`) REFERENCES `student_identification` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `student_vaccine`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `student_vaccine` (
  `id` int NOT NULL AUTO_INCREMENT,
  `student_id` int DEFAULT NULL,
  `vaccine_id` int DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `vaccine_id` (`vaccine_id`),
  KEY `student_id` (`student_id`),
  CONSTRAINT `student_vaccine_ibfk_1` FOREIGN KEY (`vaccine_id`) REFERENCES `vaccine` (`id`),
  CONSTRAINT `student_vaccine_ibfk_2` FOREIGN KEY (`student_id`) REFERENCES `student_identification` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `studentsdeclaration`;
/*!50001 DROP VIEW IF EXISTS `studentsdeclaration`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `studentsdeclaration` AS SELECT 
 1 AS `name`,
 1 AS `birthday`,
 1 AS `birth_city`,
 1 AS `birth_uf`,
 1 AS `cc`,
 1 AS `cc_new`,
 1 AS `cc_number`,
 1 AS `cc_book`,
 1 AS `cc_sheet`,
 1 AS `cc_city`,
 1 AS `cc_uf`,
 1 AS `mother`,
 1 AS `father`,
 1 AS `year`,
 1 AS `classroom`,
 1 AS `turn`,
 1 AS `stage`,
 1 AS `classroom_id`,
 1 AS `student_id`,
 1 AS `enrollment_id`*/;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `studentsfile`;
/*!50001 DROP VIEW IF EXISTS `studentsfile`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `studentsfile` AS SELECT 
 1 AS `id`,
 1 AS `enrollment_id`,
 1 AS `stage`,
 1 AS `class`,
 1 AS `stage_name`,
 1 AS `stage_id`,
 1 AS `enrollment_stage_name`,
 1 AS `inep_id`,
 1 AS `nis`,
 1 AS `name`,
 1 AS `birth_city`,
 1 AS `gender`,
 1 AS `color`,
 1 AS `birthday`,
 1 AS `birth_uf`,
 1 AS `nation`,
 1 AS `address`,
 1 AS `adddress_city`,
 1 AS `address_uf`,
 1 AS `number`,
 1 AS `cep`,
 1 AS `rg`,
 1 AS `cpf`,
 1 AS `cns`,
 1 AS `cc`,
 1 AS `cc_type`,
 1 AS `cc_name`,
 1 AS `cc_new`,
 1 AS `cc_number`,
 1 AS `cc_book`,
 1 AS `cc_sheet`,
 1 AS `cc_city`,
 1 AS `cc_uf`,
 1 AS `mother`,
 1 AS `mother_rg`,
 1 AS `mother_cpf`,
 1 AS `mother_job`,
 1 AS `father`,
 1 AS `father_rg`,
 1 AS `father_cpf`,
 1 AS `father_job`,
 1 AS `responsable`,
 1 AS `responsable_name`,
 1 AS `responsable_rg`,
 1 AS `responsable_cpf`,
 1 AS `responsable_scholarity`,
 1 AS `mother_scholarity`,
 1 AS `father_scholarity`,
 1 AS `responsable_job`,
 1 AS `received_documents`,
 1 AS `enrollment_date`,
 1 AS `current_stage_situation`,
 1 AS `previous_stage_situation`,
 1 AS `bf_participator`,
 1 AS `food_restrictions`,
 1 AS `transport_responsable_government`,
 1 AS `vehicle_type_van`,
 1 AS `vehicle_type_microbus`,
 1 AS `vehicle_type_bus`,
 1 AS `vehicle_type_bike`,
 1 AS `vehicle_type_animal_vehicle`,
 1 AS `vehicle_type_other_vehicle`,
 1 AS `vehicle_type_waterway_boat_5`,
 1 AS `vehicle_type_waterway_boat_5_15`,
 1 AS `vehicle_type_waterway_boat_15_35`,
 1 AS `vehicle_type_waterway_boat_35`,
 1 AS `vehicle_type_metro_or_train`,
 1 AS `status`,
 1 AS `public_transport`,
 1 AS `responsable_telephone`,
 1 AS `deficiency`,
 1 AS `justice_restriction`,
 1 AS `celiac`,
 1 AS `diabetes`,
 1 AS `hypertension`,
 1 AS `iron_deficiency_anemia`,
 1 AS `sickle_cell_anemia`,
 1 AS `lactose_intolerance`,
 1 AS `malnutrition`,
 1 AS `obesity`,
 1 AS `others`,
 1 AS `food_allergies_detail`,
 1 AS `consent_form`*/;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `studentsfile2`;
/*!50001 DROP VIEW IF EXISTS `studentsfile2`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `studentsfile2` AS SELECT 
 1 AS `id`,
 1 AS `name`,
 1 AS `birth_city`,
 1 AS `birthday`,
 1 AS `birth_uf`,
 1 AS `nation`,
 1 AS `address`,
 1 AS `adddress_city`,
 1 AS `address_uf`,
 1 AS `cep`,
 1 AS `rg`,
 1 AS `cc`,
 1 AS `cc_new`,
 1 AS `cc_number`,
 1 AS `cc_book`,
 1 AS `cc_sheet`,
 1 AS `cc_city`,
 1 AS `cc_uf`,
 1 AS `mother`,
 1 AS `father`*/;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `substitute_instructor`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `substitute_instructor` (
  `id` int NOT NULL AUTO_INCREMENT,
  `instructor_fk` int NOT NULL,
  `teaching_data_fk` int NOT NULL,
  PRIMARY KEY (`id`),
  KEY `instructor_fk` (`instructor_fk`),
  CONSTRAINT `substitute_instructor_ibfk_1` FOREIGN KEY (`instructor_fk`) REFERENCES `instructor_identification` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tbl_migration`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `tbl_migration` (
  `version` varchar(255) NOT NULL,
  `apply_time` int DEFAULT NULL,
  PRIMARY KEY (`version`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `teaching_matrixes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `teaching_matrixes` (
  `id` int NOT NULL AUTO_INCREMENT,
  `teaching_data_fk` int NOT NULL,
  `curricular_matrix_fk` int NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `teaching_data_fk` (`teaching_data_fk`),
  KEY `curricular_matrix_fk` (`curricular_matrix_fk`),
  CONSTRAINT `teaching_matrixes_ibfk_1` FOREIGN KEY (`teaching_data_fk`) REFERENCES `instructor_teaching_data` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `teaching_matrixes_ibfk_2` FOREIGN KEY (`curricular_matrix_fk`) REFERENCES `curricular_matrix` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `unavailability`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `unavailability` (
  `id` int NOT NULL AUTO_INCREMENT,
  `instructor_school_fk` int DEFAULT NULL,
  `week_day` int NOT NULL,
  `schedule` int DEFAULT NULL,
  `turn` int DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `instructor_school_unavailability` (`instructor_school_fk`),
  CONSTRAINT `instructor_school_unavailability` FOREIGN KEY (`instructor_school_fk`) REFERENCES `instructor_school` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(150) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `username` varchar(32) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `password` varchar(255) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
  `active` smallint NOT NULL DEFAULT '1',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `users_school`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `users_school` (
  `id` int NOT NULL AUTO_INCREMENT,
  `school_fk` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `user_fk` int NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_users_school_1` (`school_fk`),
  KEY `fk_users_school_2` (`user_fk`),
  CONSTRAINT `fk_users_school_1` FOREIGN KEY (`school_fk`) REFERENCES `school_identification` (`inep_id`),
  CONSTRAINT `fk_users_school_2` FOREIGN KEY (`user_fk`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vaccine`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `vaccine` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `code` varchar(10) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci DEFAULT NULL,
  `description` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `work_by_discipline`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `work_by_discipline` (
  `id` int NOT NULL AUTO_INCREMENT,
  `classroom_fk` int NOT NULL,
  `discipline_fk` int NOT NULL,
  `school_days` smallint DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `classroom_fk` (`classroom_fk`,`discipline_fk`),
  KEY `class_classroom_idx` (`classroom_fk`),
  KEY `class_discipline_idx` (`discipline_fk`),
  CONSTRAINT `class_classroom_fk2` FOREIGN KEY (`classroom_fk`) REFERENCES `classroom` (`id`),
  CONSTRAINT `class_discipline_fk` FOREIGN KEY (`discipline_fk`) REFERENCES `edcenso_discipline` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `work_by_exam`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `work_by_exam` (
  `id` int NOT NULL AUTO_INCREMENT,
  `classroom_fk` int NOT NULL,
  `exam` tinyint(1) NOT NULL,
  `school_days` smallint DEFAULT NULL,
  `workload` smallint DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `classroom_fk` (`classroom_fk`,`exam`),
  KEY `class_classroom_fkey` (`classroom_fk`),
  CONSTRAINT `class_classroom_fk` FOREIGN KEY (`classroom_fk`) REFERENCES `classroom` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50001 DROP VIEW IF EXISTS `ata_performance`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013  SQL SECURITY INVOKER */
/*!50001 VIEW `ata_performance` AS select `s`.`name` AS `school`,`se`.`status` AS `status`,concat(`ec`.`name`,' - ',`eu`.`acronym`) AS `city`,date_format(now(),'%d') AS `day`,date_format(now(),'%m') AS `month`,date_format(now(),'%Y') AS `year`,substring_index(`svm`.`name`,' - ',1) AS `ensino`,`c`.`name` AS `name`,(case `c`.`turn` when 'M' then 'Matutino' when 'T' then 'Vespertino' else 'Noturno' end) AS `turn`,substring_index(`svm`.`name`,' - ',-(1)) AS `serie`,`c`.`school_year` AS `school_year`,`c`.`id` AS `classroom_id`,concat_ws('|',if((`c`.`discipline_biology` = 1),'Biologia',NULL),if((`c`.`discipline_science` = 1),'Ciência',NULL),if((`c`.`discipline_physical_education` = 1),'Educação Física',NULL),if((`c`.`discipline_religious` = 1),'Ensino Religioso',NULL),if((`c`.`discipline_philosophy` = 1),'Filosofia',NULL),if((`c`.`discipline_physics` = 1),'Física',NULL),if((`c`.`discipline_geography` = 1),'Geografia',NULL),if((`c`.`discipline_history` = 1),'História',NULL),if((`c`.`discipline_native_language` = 1),'Lingua Nativa',NULL),if((`c`.`discipline_mathematics` = 1),'Matemática',NULL),if((`c`.`discipline_pedagogical` = 1),'Pedagogia',NULL),if((`c`.`discipline_language_portuguese_literature` = 1),'Português',NULL),if((`c`.`discipline_chemistry` = 1),'Química',NULL),if((`c`.`discipline_arts` = 1),'Ártes',NULL),if((`c`.`discipline_professional_disciplines` = 1),'Disciplina Proficionalizante',NULL),if((`c`.`discipline_foreign_language_spanish` = 1),'Espanhol',NULL),if((`c`.`discipline_social_study` = 1),'Estudo Social',NULL),if((`c`.`discipline_foreign_language_franch` = 1),'Francês',NULL),if((`c`.`discipline_foreign_language_english` = 1),'Inglês',NULL),if((`c`.`discipline_informatics` = 1),'Informática',NULL),if((`c`.`discipline_libras` = 1),'Libras',NULL),if((`c`.`discipline_foreign_language_other` = 1),'Outro Idioma',NULL),if((`c`.`discipline_sociocultural_diversity` = 1),'Sociedade e Cultura',NULL),if((`c`.`discipline_others` = 1),'Outras',NULL)) AS `disciplines` from (((((`classroom` `c` join `school_identification` `s` on((`c`.`school_inep_fk` = `s`.`inep_id`))) join `student_enrollment` `se` on((`s`.`inep_id` = `se`.`school_inep_id_fk`))) left join `edcenso_city` `ec` on((`s`.`edcenso_city_fk` = `ec`.`id`))) left join `edcenso_uf` `eu` on((`s`.`edcenso_uf_fk` = `eu`.`id`))) left join `edcenso_stage_vs_modality` `svm` on((`c`.`edcenso_stage_vs_modality_fk` = `svm`.`id`))) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `classroom_enrollment`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013  SQL SECURITY INVOKER */
/*!50001 VIEW `classroom_enrollment` AS select `s`.`id` AS `enrollment`,`s`.`name` AS `name`,if((`s`.`sex` = 1),'M','F') AS `sex`,`s`.`birthday` AS `birthday`,`se`.`current_stage_situation` AS `situation`,`se`.`admission_type` AS `admission_type`,`se`.`status` AS `status`,`se`.`daily_order` AS `daily_order`,`en`.`acronym` AS `nation`,`en`.`name` AS `nationality`,`ec`.`name` AS `city`,`euf`.`acronym` AS `uf`,`sd`.`address` AS `address`,`sd`.`number` AS `number`,`sd`.`complement` AS `complement`,`sd`.`neighborhood` AS `neighborhood`,`sd`.`civil_certification` AS `cc`,`sd`.`civil_register_enrollment_number` AS `cc_new`,`sd`.`civil_certification_term_number` AS `cc_number`,`sd`.`civil_certification_book` AS `cc_book`,`sd`.`civil_certification_sheet` AS `cc_sheet`,concat(`s`.`filiation_1`,'<br>',`s`.`filiation_2`) AS `parents`,`s`.`deficiency` AS `deficiency`,`c`.`id` AS `classroom_id`,`c`.`school_year` AS `year` from ((((((`student_identification` `s` join `student_documents_and_address` `sd` on((`s`.`id` = `sd`.`id`))) left join `edcenso_nation` `en` on((`s`.`edcenso_nation_fk` = `en`.`id`))) left join `edcenso_uf` `euf` on((`s`.`edcenso_uf_fk` = `euf`.`id`))) left join `edcenso_city` `ec` on((`s`.`edcenso_city_fk` = `ec`.`id`))) join `student_enrollment` `se` on((`s`.`id` = `se`.`student_fk`))) join `classroom` `c` on((`se`.`classroom_fk` = `c`.`id`))) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `classroom_instructors`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013  SQL SECURITY INVOKER */
/*!50001 VIEW `classroom_instructors` AS select `c`.`id` AS `id`,`c`.`name` AS `name`,`c`.`school_inep_fk` AS `school_inep_fk`,concat_ws(' - ',concat_ws(':',`c`.`initial_hour`,`c`.`initial_minute`),concat_ws(':',`c`.`final_hour`,`c`.`final_minute`)) AS `time`,(case `c`.`assistance_type` when 0 then 'NÃO SE APLICA' when 1 then 'CLASSE HOSPITALAR' when 2 then 'UNIDADE DE ATENDIMENTO SOCIOEDUCATIVO' when 3 then 'UNIDADE PRISIONAL ATIVIDADE COMPLEMENTAR' else 'ATENDIMENTO EDUCACIONALESPECIALIZADO (AEE)' end) AS `assistance_type`,(case `c`.`modality` when 1 then 'REGULAR' when 2 then 'ESPECIAL' else 'EJA' end) AS `modality`,`esm`.`name` AS `stage`,concat_ws(' - ',if((`c`.`week_days_sunday` = 1),'DOMINGO',NULL),if((`c`.`week_days_monday` = 1),'SEGUNDA',NULL),if((`c`.`week_days_tuesday` = 1),'TERÇA',NULL),if((`c`.`week_days_wednesday` = 1),'QUARTA',NULL),if((`c`.`week_days_thursday` = 1),'QUINTA',NULL),if((`c`.`week_days_friday` = 1),'SEXTA',NULL),if((`c`.`week_days_saturday` = 1),'SÁBADO',NULL)) AS `week_days`,`inf`.`id` AS `instructor_id`,`inf`.`birthday_date` AS `birthday_date`,`inf`.`name` AS `instructor_name`,(case `ivd`.`scholarity` when 1 then 'Fundamental Incompleto' when 2 then 'Fundamental Completo' when 3 then 'Ensino Médio Normal/Magistério' when 4 then 'Ensino Médio Normal/Magistério Indígena' when 5 then 'Ensino Médio' else 'Superior' end) AS `scholarity`,concat_ws('<br>',`d1`.`name`,`d2`.`name`,`d3`.`name`,`d4`.`name`,`d5`.`name`,`d6`.`name`,`d7`.`name`,`d8`.`name`,`d9`.`name`,`d10`.`name`,`d11`.`name`,`d12`.`name`,`d13`.`name`) AS `disciplines`,`c`.`school_year` AS `school_year` from (((((((((((((((((`classroom` `c` join `instructor_teaching_data` `itd` on((`itd`.`classroom_id_fk` = `c`.`id`))) join `instructor_identification` `inf` on((`inf`.`id` = `itd`.`instructor_fk`))) left join `instructor_variable_data` `ivd` on((`inf`.`id` = `ivd`.`id`))) left join `edcenso_stage_vs_modality` `esm` on((`c`.`edcenso_stage_vs_modality_fk` = `esm`.`id`))) left join `edcenso_discipline` `d1` on((`d1`.`id` = `itd`.`discipline_1_fk`))) left join `edcenso_discipline` `d2` on((`d2`.`id` = `itd`.`discipline_2_fk`))) left join `edcenso_discipline` `d3` on((`d3`.`id` = `itd`.`discipline_3_fk`))) left join `edcenso_discipline` `d4` on((`d4`.`id` = `itd`.`discipline_4_fk`))) left join `edcenso_discipline` `d5` on((`d5`.`id` = `itd`.`discipline_5_fk`))) left join `edcenso_discipline` `d6` on((`d6`.`id` = `itd`.`discipline_6_fk`))) left join `edcenso_discipline` `d7` on((`d7`.`id` = `itd`.`discipline_7_fk`))) left join `edcenso_discipline` `d8` on((`d8`.`id` = `itd`.`discipline_8_fk`))) left join `edcenso_discipline` `d9` on((`d9`.`id` = `itd`.`discipline_9_fk`))) left join `edcenso_discipline` `d10` on((`d10`.`id` = `itd`.`discipline_10_fk`))) left join `edcenso_discipline` `d11` on((`d11`.`id` = `itd`.`discipline_11_fk`))) left join `edcenso_discipline` `d12` on((`d12`.`id` = `itd`.`discipline_12_fk`))) left join `edcenso_discipline` `d13` on((`d13`.`id` = `itd`.`discipline_13_fk`))) order by `c`.`id` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `classroom_qtd_students`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013  SQL SECURITY INVOKER */
/*!50001 VIEW `classroom_qtd_students` AS select `c`.`school_inep_fk` AS `school_inep_fk`,`c`.`inep_id` AS `inep_id`,`c`.`id` AS `id`,`c`.`name` AS `name`,concat_ws(' - ',concat_ws(':',`c`.`initial_hour`,`c`.`initial_minute`),concat_ws(':',`c`.`final_hour`,`c`.`final_minute`)) AS `time`,`c`.`schooling` AS `schooling`,`c`.`complementary_activity` AS `complementary_activity`,`c`.`aee` AS `aee`,(case `c`.`modality` when 1 then 'Ensino Regular' when 2 then 'Educação Especial' when 3 then 'Educação de Jovens e Adultos (EJA)' when 4 then 'Educação Profissional' when 5 then 'Atendimento Educacional Especializado (AEE)' else 'Não se Aplica' end) AS `modality`,`esm`.`name` AS `stage`,count(`c`.`id`) AS `students`,`c`.`school_year` AS `school_year`,`se`.`status` AS `status` from ((`classroom` `c` join `student_enrollment` `se` on((`c`.`id` = `se`.`classroom_fk`))) left join `edcenso_stage_vs_modality` `esm` on((`c`.`edcenso_stage_vs_modality_fk` = `esm`.`id`))) where ((`se`.`status` in (1,6,7,8,9,10)) or (`se`.`status` is null)) group by `c`.`id` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `imob_classroom`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013  SQL SECURITY INVOKER */
/*!50001 VIEW `imob_classroom` AS select count(distinct `c`.`id`) AS `c_total`,`c`.`school_year` AS `year`,`c`.`school_inep_fk` AS `school_inep_fk` from `classroom` `c` group by `c`.`school_year`,`c`.`school_inep_fk` order by `c`.`school_year` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `imob_student_enrollment`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013  SQL SECURITY INVOKER */
/*!50001 VIEW `imob_student_enrollment` AS select count(distinct `se`.`id`) AS `se_total`,sum((case when ((month(`se`.`create_date`) >= 1) and (month(`se`.`create_date`) < 6)) then 1 else 0 end)) AS `se_half1`,sum((case when ((month(`se`.`create_date`) >= 6) and (month(`se`.`create_date`) < 12)) then 1 else 0 end)) AS `se_half2`,`c`.`school_year` AS `year` from (`student_enrollment` `se` join `classroom` `c` on((`se`.`classroom_fk` = `c`.`id`))) group by `c`.`school_year` order by `c`.`school_year` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `studentsdeclaration`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013  SQL SECURITY INVOKER */
/*!50001 VIEW `studentsdeclaration` AS select `s`.`name` AS `name`,`s`.`birthday` AS `birthday`,`ec`.`name` AS `birth_city`,`eu`.`acronym` AS `birth_uf`,`sd`.`civil_certification` AS `cc`,`sd`.`civil_register_enrollment_number` AS `cc_new`,`sd`.`civil_certification_term_number` AS `cc_number`,`sd`.`civil_certification_book` AS `cc_book`,`sd`.`civil_certification_sheet` AS `cc_sheet`,`ecn`.`name` AS `cc_city`,`eun`.`acronym` AS `cc_uf`,`s`.`filiation_1` AS `mother`,`s`.`filiation_2` AS `father`,`c`.`school_year` AS `year`,`c`.`name` AS `classroom`,`c`.`turn` AS `turn`,`edsm`.`name` AS `stage`,`c`.`id` AS `classroom_id`,`s`.`id` AS `student_id`,`se`.`id` AS `enrollment_id` from (((((((((`student_identification` `s` left join `edcenso_uf` `eu` on((`s`.`edcenso_uf_fk` = `eu`.`id`))) left join `edcenso_city` `ec` on((`s`.`edcenso_city_fk` = `ec`.`id`))) left join `edcenso_nation` `en` on((`s`.`edcenso_nation_fk` = `en`.`id`))) join `student_documents_and_address` `sd` on((`s`.`id` = `sd`.`id`))) left join `edcenso_uf` `eun` on((`sd`.`notary_office_uf_fk` = `eun`.`id`))) left join `edcenso_city` `ecn` on((`sd`.`notary_office_city_fk` = `ecn`.`id`))) join `student_enrollment` `se` on((`s`.`id` = `se`.`student_fk`))) join `classroom` `c` on(((`se`.`classroom_fk` = `c`.`id`) and (`c`.`assistance_type` <> 4)))) left join `edcenso_stage_vs_modality` `edsm` on((((`se`.`edcenso_stage_vs_modality_fk` is not null) and (`edsm`.`id` = `se`.`edcenso_stage_vs_modality_fk`)) or (`edsm`.`id` = `c`.`edcenso_stage_vs_modality_fk`)))) order by `s`.`name` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `studentsfile`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_unicode_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013  SQL SECURITY INVOKER */
/*!50001 VIEW `studentsfile` AS select `s`.`id` AS `id`,`se`.`id` AS `enrollment_id`,(case `svm`.`stage` when '1' then 'EDUCAÇÃO INFANTIL' when '2' then 'ENSINO FUNDAMENTAL' when '3' then 'ENSINO FUNDAMENTAL' when '4' then 'ENSINO MÉDIO' when '5' then 'EDUCAÇÃO PROFISSIONAL' when '6' then 'EDUCAÇÃO DE JOVENS E ADULTOS' when '7' then (case `svm`.`id` when '56' then 'MULTIETAPA' else 'ENSINO FUNDAMENTAL' end) end) AS `stage`,concat((case when (`svm`.`id` in (1,2,3,4,5,6,7,8,9,10,11,25,26,27,28,29,30,31,32,33,34,35,36,37,38)) then 'NA ' when (`svm`.`id` in (14,15,16,17,18,19,20,21,41)) then 'NO ' else '' end),(case when (`svm`.`id` = 1) then 'CRECHE' when (`svm`.`id` = 2) then 'PRÉ-ESCOLA' when (`svm`.`id` = 3) then 'EDUCAÇÃO INFANTIL' when (`svm`.`id` in (4,14,25,30,35)) then '1' when (`svm`.`id` in (5,15,26,31,36)) then '2' when (`svm`.`id` in (6,16,27,32,37)) then '3' when (`svm`.`id` in (7,17,28,33,38)) then '4' when (`svm`.`id` in (8,18)) then '5' when (`svm`.`id` in (9,19)) then '6' when (`svm`.`id` in (10,20)) then '7' when (`svm`.`id` in (11,21)) then '8' when (`svm`.`id` = 41) then '9' else '' end),(case when (`svm`.`id` in (1,2,3)) then '' when (`svm`.`id` in (4,5,6,7,8,9,10,11,25,26,27,28,29,30,31,32,33,34,35,36,37,38)) then 'ª SÉRIE' when (`svm`.`id` in (14,15,16,17,18,19,20,21,41)) then 'º ANO' else 'NA ____________________' end)) AS `class`,`svm`.`name` AS `stage_name`,`svm`.`id` AS `stage_id`,`svm2`.`name` AS `enrollment_stage_name`,`s`.`inep_id` AS `inep_id`,`sd`.`nis` AS `nis`,`s`.`name` AS `name`,`ec`.`name` AS `birth_city`,if((`s`.`sex` = 1),'Masculino','Feminino') AS `gender`,(case `s`.`color_race` when '1' then 'Branca' when '2' then 'Preta' when '3' then 'Parda' when '4' then 'Amarela' when '5' then 'Indígena' else 'Não Declarada' end) AS `color`,`s`.`birthday` AS `birthday`,`eu`.`acronym` AS `birth_uf`,`en`.`name` AS `nation`,`sd`.`address` AS `address`,`eca`.`name` AS `adddress_city`,`eua`.`acronym` AS `address_uf`,`sd`.`number` AS `number`,`sd`.`cep` AS `cep`,`sd`.`rg_number` AS `rg`,`sd`.`cpf` AS `cpf`,`sd`.`cns` AS `cns`,`sd`.`civil_certification` AS `cc`,if((`sd`.`civil_certification_type` = 2),'Casamento','Nascimento') AS `cc_type`,`eno`.`name` AS `cc_name`,`sd`.`civil_register_enrollment_number` AS `cc_new`,`sd`.`civil_certification_term_number` AS `cc_number`,`sd`.`civil_certification_book` AS `cc_book`,`sd`.`civil_certification_sheet` AS `cc_sheet`,`ecn`.`name` AS `cc_city`,`eun`.`acronym` AS `cc_uf`,`s`.`filiation_1` AS `mother`,`s`.`filiation_1_rg` AS `mother_rg`,`s`.`filiation_1_cpf` AS `mother_cpf`,`s`.`filiation_1_job` AS `mother_job`,`s`.`filiation_2` AS `father`,`s`.`filiation_2_rg` AS `father_rg`,`s`.`filiation_2_cpf` AS `father_cpf`,`s`.`filiation_2_job` AS `father_job`,`s`.`responsable` AS `responsable`,(case `s`.`responsable` when '0' then concat(`s`.`filiation_2`,' (PAI)') when '1' then concat(`s`.`filiation_1`,' (MÃE)') when '2' then `s`.`responsable_name` end) AS `responsable_name`,`s`.`responsable_rg` AS `responsable_rg`,`s`.`responsable_cpf` AS `responsable_cpf`,(case `s`.`responsable_scholarity` when '0' then 'Não sabe Ler e Escrever' when '1' then 'Sabe Ler e Escrever' when '2' then 'Ensino Fundamental Incompleto' when '3' then 'Ensino Fundamental Completo' when '4' then 'Ensino Médio Incompleto' when '5' then 'Ensino Médio Completo' when '6' then 'Ensino Superior Incompleto' when '7' then 'Ensino Superior Completo' end) AS `responsable_scholarity`,(case `s`.`filiation_1_scholarity` when '0' then 'Não sabe Ler e Escrever' when '1' then 'Sabe Ler e Escrever' when '2' then 'Ensino Fundamental Incompleto' when '3' then 'Ensino Fundamental Completo' when '4' then 'Ensino Médio Incompleto' when '5' then 'Ensino Médio Completo' when '6' then 'Ensino Superior Incompleto' when '7' then 'Ensino Superior Completo' end) AS `mother_scholarity`,(case `s`.`filiation_2_scholarity` when '0' then 'Não sabe Ler e Escrever' when '1' then 'Sabe Ler e Escrever' when '2' then 'Ensino Fundamental Incompleto' when '3' then 'Ensino Fundamental Completo' when '4' then 'Ensino Médio Incompleto' when '5' then 'Ensino Médio Completo' when '6' then 'Ensino Superior Incompleto' when '7' then 'Ensino Superior Completo' end) AS `father_scholarity`,`s`.`responsable_job` AS `responsable_job`,concat_ws('; ',if((`sd`.`received_cc` = 1),'Certidão de nascimento',NULL),if((`sd`.`received_address` = 1),'Comprovante de endereço',NULL),if((`sd`.`received_photo` = 1),'Foto 3x4',NULL),if((`sd`.`received_nis` = 1),'Comprovante NIS',NULL),if((`sd`.`received_history` = 1),'Histórico',NULL),if((`sd`.`received_responsable_rg` = 1),'Cópia RG (responsável)',NULL),if((`sd`.`received_responsable_cpf` = 1),'Cópia CPF (responsável)',NULL)) AS `received_documents`,if((`se`.`enrollment_date` is null),NULL,`se`.`enrollment_date`) AS `enrollment_date`,(case `se`.`current_stage_situation` when 0 then 'Primeira matrícula no curso (nível e/ou modalidade de ensino)' when 1 then 'Promovido na série anterior do mesmo curso (nível e/ou modalidade de ensino)' when 2 then 'Repetente' end) AS `current_stage_situation`,(case `se`.`previous_stage_situation` when 0 then 'Não frequentou' when 1 then 'Reprovado' when 2 then 'Afastado por transferência' when 3 then 'Afastado por abandono' when 4 then 'Matrícula final em Educação Infantil' end) AS `previous_stage_situation`,if((`s`.`bf_participator` = 0),'Não','Sim') AS `bf_participator`,`s`.`food_restrictions` AS `food_restrictions`,`se`.`transport_responsable_government` AS `transport_responsable_government`,`se`.`vehicle_type_van` AS `vehicle_type_van`,`se`.`vehicle_type_microbus` AS `vehicle_type_microbus`,`se`.`vehicle_type_bus` AS `vehicle_type_bus`,`se`.`vehicle_type_bike` AS `vehicle_type_bike`,`se`.`vehicle_type_animal_vehicle` AS `vehicle_type_animal_vehicle`,`se`.`vehicle_type_other_vehicle` AS `vehicle_type_other_vehicle`,`se`.`vehicle_type_waterway_boat_5` AS `vehicle_type_waterway_boat_5`,`se`.`vehicle_type_waterway_boat_5_15` AS `vehicle_type_waterway_boat_5_15`,`se`.`vehicle_type_waterway_boat_15_35` AS `vehicle_type_waterway_boat_15_35`,`se`.`vehicle_type_waterway_boat_35` AS `vehicle_type_waterway_boat_35`,`se`.`vehicle_type_metro_or_train` AS `vehicle_type_metro_or_train`,`se`.`status` AS `status`,if(((`se`.`vehicle_type_bus` is null) or (`se`.`vehicle_type_bus` = 0)),'Não',concat_ws(': ','Sim',concat_ws('; ',if((`se`.`vehicle_type_van` = 1),'Van / Kombi',if((`se`.`vehicle_type_van` is null),'Van / Kombi',NULL)),if((`se`.`vehicle_type_microbus` = 1),'Microônibus',if((`se`.`vehicle_type_microbus` is null),'Microônibus',NULL)),if((`se`.`vehicle_type_bus` = 1),'Ônibus',if((`se`.`vehicle_type_bus` is null),'Ônibus',NULL)),if((`se`.`vehicle_type_bike` = 1),'Bicicleta',if((`se`.`vehicle_type_bike` is null),'Bicicleta',NULL)),if((`se`.`vehicle_type_animal_vehicle` = 1),'Tração animal',if((`se`.`vehicle_type_animal_vehicle` is null),'Tração animal',NULL)),if((`se`.`vehicle_type_other_vehicle` = 1),'Rodoviário - Outro',if((`se`.`vehicle_type_other_vehicle` is null),'Rodoviário - Outro',NULL)),if((`se`.`vehicle_type_waterway_boat_5` = 1),'Embarcação - Até 5 alunos',if((`se`.`vehicle_type_waterway_boat_5` is null),'Embarcação - Até 5 alunos',NULL)),if((`se`.`vehicle_type_waterway_boat_5_15` = 1),'Embarcação - De 5 a 15 alunos',if((`se`.`vehicle_type_waterway_boat_5_15` is null),'Embarcação - De 5 a 15 alunos',NULL)),if((`se`.`vehicle_type_waterway_boat_15_35` = 1),'Embarcação - De 15 a 35 alunos',if((`se`.`vehicle_type_waterway_boat_15_35` is null),'Embarcação - De 15 a 35 alunos',NULL)),if((`se`.`vehicle_type_waterway_boat_35` = 1),'Embarcação - Acima de 35 alunos',if((`se`.`vehicle_type_waterway_boat_35` is null),'Embarcação - Acima de 35 alunos',NULL)),if((`se`.`vehicle_type_metro_or_train` = 1),'Trem / Metrô',if((`se`.`vehicle_type_metro_or_train` is null),'Trem / Metrô',NULL))))) AS `public_transport`,`s`.`responsable_telephone` AS `responsable_telephone`,if((`s`.`deficiency` = 0),'Não',concat_ws(': ','Possui',concat_ws(', ',if((`s`.`deficiency_type_blindness` = 1),'Cegueira',NULL),if((`s`.`deficiency_type_low_vision` = 1),'Baixa visão',NULL),if((`s`.`deficiency_type_deafness` = 1),'Surdez',NULL),if((`s`.`deficiency_type_disability_hearing` = 1),'Deficiência Auditiva',NULL),if((`s`.`deficiency_type_deafblindness` = 1),'Surdocegueira',NULL),if((`s`.`deficiency_type_phisical_disability` = 1),'Deficiência Física',NULL),if((`s`.`deficiency_type_intelectual_disability` = 1),'Deficiência Intelectual',NULL),if((`s`.`deficiency_type_multiple_disabilities` = 1),'Deficiência Múltipla',NULL),if((`s`.`deficiency_type_autism` = 1),'Autismo Infantil',NULL),if((`s`.`deficiency_type_aspenger_syndrome` = 1),'Síndrome de Asperger',NULL),if((`s`.`deficiency_type_rett_syndrome` = 1),'Síndrome de Rett',NULL),if((`s`.`deficiency_type_childhood_disintegrative_disorder` = 1),'Transtorno Desintegrativo da Infância',NULL),if((`s`.`deficiency_type_gifted` = 1),'Altas habilidades / Superdotação',NULL)))) AS `deficiency`,(case `sd`.`justice_restriction` when 1 then 'LA - Liberdade Assistida' when 2 then 'PSC - Prestação de Serviços Comunitários' else 'Não' end) AS `justice_restriction`,`sr`.`celiac` AS `celiac`,`sr`.`diabetes` AS `diabetes`,`sr`.`hypertension` AS `hypertension`,`sr`.`iron_deficiency_anemia` AS `iron_deficiency_anemia`,`sr`.`sickle_cell_anemia` AS `sickle_cell_anemia`,`sr`.`lactose_intolerance` AS `lactose_intolerance`,`sr`.`malnutrition` AS `malnutrition`,`sr`.`obesity` AS `obesity`,`sr`.`others` AS `others`,(select group_concat((case `fa`.`allergy_type` when 'LEITE' then 'Leite' when 'OVO' then 'Ovo' when 'PEIXE' then 'Peixe' when 'CRUSTACEOS_MOLUSCOS' then 'Crustáceos e molusco' when 'AMENDOIM' then 'Amendoim' when 'ABACAXI' then 'Abacaxi' when 'CASTANHAS_OLEAGINOSAS' then 'Castanhas e outras oleaginosas' when 'SOJA' then 'Soja' when 'TRIGO' then 'Trigo' when 'GERGELIM' then 'Gergelim' when 'OUTRAS' then coalesce(`fa`.`description`,'Outras') else `fa`.`allergy_type` end) separator ', ') from `student_food_allergy` `fa` where (`fa`.`student_fk` = `s`.`id`)) AS `food_allergies_detail`,`sd`.`consent_form` AS `consent_form` from ((((((((((((((`student_identification` `s` join `student_documents_and_address` `sd` on((`s`.`id` = `sd`.`id`))) join `student_enrollment` `se` on((`s`.`id` = `se`.`student_fk`))) left join `classroom` `c` on((`se`.`classroom_fk` = `c`.`id`))) left join `edcenso_stage_vs_modality` `svm` on((`c`.`edcenso_stage_vs_modality_fk` = `svm`.`id`))) left join `edcenso_uf` `eu` on((`s`.`edcenso_uf_fk` = `eu`.`id`))) left join `edcenso_city` `ec` on((`s`.`edcenso_city_fk` = `ec`.`id`))) left join `edcenso_nation` `en` on((`s`.`edcenso_nation_fk` = `en`.`id`))) left join `edcenso_uf` `eua` on((`sd`.`edcenso_uf_fk` = `eua`.`id`))) left join `edcenso_city` `eca` on((`sd`.`edcenso_city_fk` = `eca`.`id`))) left join `edcenso_uf` `eun` on((`sd`.`notary_office_uf_fk` = `eun`.`id`))) left join `edcenso_city` `ecn` on((`sd`.`notary_office_city_fk` = `ecn`.`id`))) left join `edcenso_notary_office` `eno` on((`sd`.`edcenso_notary_office_fk` = `eno`.`cod`))) left join `student_restrictions` `sr` on((`sr`.`student_fk` = `s`.`id`))) left join `edcenso_stage_vs_modality` `svm2` on((`svm2`.`id` = `se`.`edcenso_stage_vs_modality_fk`))) order by `s`.`name` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `studentsfile2`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013  SQL SECURITY INVOKER */
/*!50001 VIEW `studentsfile2` AS select `s`.`id` AS `id`,`s`.`name` AS `name`,`ec`.`name` AS `birth_city`,`s`.`birthday` AS `birthday`,`eu`.`acronym` AS `birth_uf`,`en`.`name` AS `nation`,`sd`.`address` AS `address`,`eca`.`name` AS `adddress_city`,`eua`.`acronym` AS `address_uf`,`sd`.`cep` AS `cep`,`sd`.`rg_number` AS `rg`,`sd`.`civil_certification` AS `cc`,`sd`.`civil_register_enrollment_number` AS `cc_new`,`sd`.`civil_certification_term_number` AS `cc_number`,`sd`.`civil_certification_book` AS `cc_book`,`sd`.`civil_certification_sheet` AS `cc_sheet`,`ecn`.`name` AS `cc_city`,`eun`.`acronym` AS `cc_uf`,`s`.`filiation_1` AS `mother`,`s`.`filiation_2` AS `father` from ((((((((`student_identification` `s` left join `edcenso_uf` `eu` on((`s`.`edcenso_uf_fk` = `eu`.`id`))) left join `edcenso_city` `ec` on((`s`.`edcenso_city_fk` = `ec`.`id`))) left join `edcenso_nation` `en` on((`s`.`edcenso_nation_fk` = `en`.`id`))) join `student_documents_and_address` `sd` on((`s`.`id` = `sd`.`id`))) left join `edcenso_uf` `eua` on((`sd`.`edcenso_uf_fk` = `eua`.`id`))) left join `edcenso_city` `eca` on((`sd`.`edcenso_city_fk` = `eca`.`id`))) left join `edcenso_uf` `eun` on((`sd`.`notary_office_uf_fk` = `eun`.`id`))) left join `edcenso_city` `ecn` on((`sd`.`notary_office_city_fk` = `ecn`.`id`))) order by `s`.`name` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

