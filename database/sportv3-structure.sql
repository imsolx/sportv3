-- MariaDB dump 10.19  Distrib 10.4.32-MariaDB, for Win64 (AMD64)
--
-- Host: localhost    Database: sportv3
-- ------------------------------------------------------
-- Server version	10.4.32-MariaDB

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `audit_logs`
--

DROP TABLE IF EXISTS `audit_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `audit_logs` (
  `audit_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `actor_user_id` bigint(20) unsigned DEFAULT NULL,
  `tournament_id` bigint(20) unsigned DEFAULT NULL,
  `action_code` varchar(100) NOT NULL,
  `entity_table` varchar(64) NOT NULL,
  `entity_key` varchar(160) DEFAULT NULL,
  `before_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`before_json`)),
  `after_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`after_json`)),
  `request_id` varchar(100) DEFAULT NULL,
  `ip_address` varbinary(16) DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  PRIMARY KEY (`audit_id`),
  KEY `ix_audit_tournament` (`tournament_id`,`created_at`),
  KEY `ix_audit_actor` (`actor_user_id`,`created_at`),
  CONSTRAINT `fk_audit_actor` FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`user_id`),
  CONSTRAINT `fk_audit_tournament` FOREIGN KEY (`tournament_id`) REFERENCES `tournaments` (`tournament_id`)
) ENGINE=InnoDB AUTO_INCREMENT=76 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_append_audit_logs_update BEFORE UPDATE ON audit_logs FOR EACH ROW
BEGIN
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='This history table is append-only';
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_append_audit_logs_delete BEFORE DELETE ON audit_logs FOR EACH ROW
BEGIN
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='This history table is append-only';
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Table structure for table `classification_evidence`
--

DROP TABLE IF EXISTS `classification_evidence`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `classification_evidence` (
  `tournament_id` bigint(20) unsigned NOT NULL,
  `tournament_sport_id` bigint(20) unsigned NOT NULL,
  `classification_match_id` bigint(20) unsigned NOT NULL,
  `classification_result_id` bigint(20) unsigned NOT NULL,
  `source_match_id` bigint(20) unsigned NOT NULL,
  `source_result_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`classification_result_id`,`source_result_id`),
  KEY `fk_evidence_final` (`tournament_id`,`tournament_sport_id`,`classification_match_id`,`classification_result_id`),
  KEY `fk_evidence_source` (`tournament_id`,`tournament_sport_id`,`source_match_id`,`source_result_id`),
  CONSTRAINT `fk_evidence_final` FOREIGN KEY (`tournament_id`, `tournament_sport_id`, `classification_match_id`, `classification_result_id`) REFERENCES `match_results` (`tournament_id`, `tournament_sport_id`, `match_id`, `result_id`),
  CONSTRAINT `fk_evidence_source` FOREIGN KEY (`tournament_id`, `tournament_sport_id`, `source_match_id`, `source_result_id`) REFERENCES `match_results` (`tournament_id`, `tournament_sport_id`, `match_id`, `result_id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`classification_match_id` <> `source_match_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_evidence_insert BEFORE INSERT ON classification_evidence FOR EACH ROW
BEGIN
 CALL assert_draft_result(NEW.classification_result_id);

 IF NOT EXISTS (SELECT 1 FROM matches WHERE match_id=NEW.classification_match_id AND purpose='FINAL_CLASSIFICATION')
 OR NOT EXISTS (SELECT 1 FROM matches WHERE match_id=NEW.source_match_id AND purpose='COMPETITION') THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Evidence must link classification to competition';
 END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_evidence_update BEFORE UPDATE ON classification_evidence FOR EACH ROW
BEGIN
 CALL assert_draft_result(NEW.classification_result_id);
 IF NEW.classification_result_id<>OLD.classification_result_id THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Classification evidence identity is immutable';
 END IF;

 IF NOT EXISTS (SELECT 1 FROM matches WHERE match_id=NEW.classification_match_id AND purpose='FINAL_CLASSIFICATION')
 OR NOT EXISTS (SELECT 1 FROM matches WHERE match_id=NEW.source_match_id AND purpose='COMPETITION') THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Evidence must link classification to competition';
 END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_evidence_delete BEFORE DELETE ON classification_evidence FOR EACH ROW
BEGIN
 CALL assert_draft_result(OLD.classification_result_id);

 IF NOT EXISTS (SELECT 1 FROM matches WHERE match_id=OLD.classification_match_id AND purpose='FINAL_CLASSIFICATION')
 OR NOT EXISTS (SELECT 1 FROM matches WHERE match_id=OLD.source_match_id AND purpose='COMPETITION') THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Evidence must link classification to competition';
 END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Table structure for table `cms_banners`
--

DROP TABLE IF EXISTS `cms_banners`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cms_banners` (
  `banner_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(160) NOT NULL,
  `asset_id` bigint(20) unsigned NOT NULL,
  `target_url` varchar(2048) DEFAULT NULL,
  `sort_order` int(10) unsigned NOT NULL DEFAULT 0,
  `starts_at` datetime(6) DEFAULT NULL,
  `ends_at` datetime(6) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`banner_id`),
  KEY `fk_banner_asset` (`asset_id`),
  CONSTRAINT `fk_banner_asset` FOREIGN KEY (`asset_id`) REFERENCES `media_assets` (`asset_id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`is_active` in (0,1)),
  CONSTRAINT `CONSTRAINT_2` CHECK (`ends_at` is null or `starts_at` is null or `ends_at` > `starts_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `cms_navigation`
--

DROP TABLE IF EXISTS `cms_navigation`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cms_navigation` (
  `navigation_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `parent_id` bigint(20) unsigned DEFAULT NULL,
  `label` varchar(100) NOT NULL,
  `target_url` varchar(2048) NOT NULL,
  `sort_order` int(10) unsigned NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`navigation_id`),
  KEY `fk_nav_parent` (`parent_id`),
  CONSTRAINT `fk_nav_parent` FOREIGN KEY (`parent_id`) REFERENCES `cms_navigation` (`navigation_id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`is_active` in (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `cms_pages`
--

DROP TABLE IF EXISTS `cms_pages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cms_pages` (
  `page_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(160) NOT NULL,
  `title` varchar(255) NOT NULL,
  `body` longtext NOT NULL,
  `status` enum('DRAFT','PUBLISHED','ARCHIVED') NOT NULL DEFAULT 'DRAFT',
  `publish_at` datetime(6) DEFAULT NULL,
  `editor_user_id` bigint(20) unsigned NOT NULL,
  `scope` enum('SYSTEM','TOURNAMENT') NOT NULL DEFAULT 'SYSTEM',
  `created_at` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  `updated_at` datetime(6) NOT NULL DEFAULT current_timestamp(6) ON UPDATE current_timestamp(6),
  PRIMARY KEY (`page_id`),
  UNIQUE KEY `uq_cms_slug` (`slug`),
  KEY `fk_cms_editor` (`editor_user_id`,`scope`),
  CONSTRAINT `fk_cms_editor` FOREIGN KEY (`editor_user_id`, `scope`) REFERENCES `users` (`user_id`, `scope`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`scope` = 'SYSTEM'),
  CONSTRAINT `CONSTRAINT_2` CHECK (`status` <> 'PUBLISHED' or `publish_at` is not null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `competition_groups`
--

DROP TABLE IF EXISTS `competition_groups`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `competition_groups` (
  `group_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tournament_id` bigint(20) unsigned NOT NULL,
  `tournament_sport_id` bigint(20) unsigned NOT NULL,
  `stage_id` bigint(20) unsigned NOT NULL,
  `name` varchar(80) NOT NULL,
  PRIMARY KEY (`group_id`),
  UNIQUE KEY `uq_group_name` (`tournament_id`,`tournament_sport_id`,`stage_id`,`name`),
  UNIQUE KEY `uq_group_context` (`tournament_id`,`tournament_sport_id`,`stage_id`,`group_id`),
  CONSTRAINT `fk_group_stage` FOREIGN KEY (`tournament_id`, `tournament_sport_id`, `stage_id`) REFERENCES `competition_stages` (`tournament_id`, `tournament_sport_id`, `stage_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_active_competition_groups_insert BEFORE INSERT ON competition_groups FOR EACH ROW
BEGIN
 CALL assert_sport_active(NEW.tournament_id,NEW.tournament_sport_id);
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_active_competition_groups_update BEFORE UPDATE ON competition_groups FOR EACH ROW
BEGIN
 CALL assert_sport_active(NEW.tournament_id,NEW.tournament_sport_id);
 IF NEW.tournament_id<>OLD.tournament_id OR NEW.tournament_sport_id<>OLD.tournament_sport_id THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Sport context is immutable';
 END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Table structure for table `competition_stages`
--

DROP TABLE IF EXISTS `competition_stages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `competition_stages` (
  `stage_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tournament_id` bigint(20) unsigned NOT NULL,
  `tournament_sport_id` bigint(20) unsigned NOT NULL,
  `name` varchar(160) NOT NULL,
  `format` enum('ROUND_ROBIN','KNOCKOUT','DOUBLE_ELIMINATION','HEATS','FINAL_CLASSIFICATION') NOT NULL,
  `sort_order` int(10) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY (`stage_id`),
  UNIQUE KEY `uq_stage_name` (`tournament_id`,`tournament_sport_id`,`name`),
  UNIQUE KEY `uq_stage_context` (`tournament_id`,`tournament_sport_id`,`stage_id`),
  CONSTRAINT `fk_stage_ts` FOREIGN KEY (`tournament_id`, `tournament_sport_id`) REFERENCES `tournament_sports` (`tournament_id`, `tournament_sport_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_active_competition_stages_insert BEFORE INSERT ON competition_stages FOR EACH ROW
BEGIN
 CALL assert_sport_active(NEW.tournament_id,NEW.tournament_sport_id);
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_active_competition_stages_update BEFORE UPDATE ON competition_stages FOR EACH ROW
BEGIN
 CALL assert_sport_active(NEW.tournament_id,NEW.tournament_sport_id);
 IF NEW.tournament_id<>OLD.tournament_id OR NEW.tournament_sport_id<>OLD.tournament_sport_id THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Sport context is immutable';
 END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Table structure for table `group_entries`
--

DROP TABLE IF EXISTS `group_entries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `group_entries` (
  `tournament_id` bigint(20) unsigned NOT NULL,
  `tournament_sport_id` bigint(20) unsigned NOT NULL,
  `stage_id` bigint(20) unsigned NOT NULL,
  `group_id` bigint(20) unsigned NOT NULL,
  `entry_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`tournament_id`,`tournament_sport_id`,`stage_id`,`group_id`,`entry_id`),
  UNIQUE KEY `uq_group_once` (`tournament_id`,`tournament_sport_id`,`stage_id`,`entry_id`),
  CONSTRAINT `fk_ge_entry` FOREIGN KEY (`tournament_id`, `tournament_sport_id`, `stage_id`, `entry_id`) REFERENCES `stage_entries` (`tournament_id`, `tournament_sport_id`, `stage_id`, `entry_id`),
  CONSTRAINT `fk_ge_group` FOREIGN KEY (`tournament_id`, `tournament_sport_id`, `stage_id`, `group_id`) REFERENCES `competition_groups` (`tournament_id`, `tournament_sport_id`, `stage_id`, `group_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_active_group_entries_insert BEFORE INSERT ON group_entries FOR EACH ROW
BEGIN
 CALL assert_sport_active(NEW.tournament_id,NEW.tournament_sport_id);
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_active_group_entries_update BEFORE UPDATE ON group_entries FOR EACH ROW
BEGIN
 CALL assert_sport_active(NEW.tournament_id,NEW.tournament_sport_id);
 IF NEW.tournament_id<>OLD.tournament_id OR NEW.tournament_sport_id<>OLD.tournament_sport_id THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Sport context is immutable';
 END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Table structure for table `invitations`
--

DROP TABLE IF EXISTS `invitations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `invitations` (
  `invitation_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `email` varchar(254) NOT NULL,
  `scope` enum('SYSTEM','TOURNAMENT') NOT NULL,
  `tournament_id` bigint(20) unsigned DEFAULT NULL,
  `role_code` varchar(40) NOT NULL,
  `token_hash` binary(32) NOT NULL,
  `invited_by` bigint(20) unsigned NOT NULL,
  `status` enum('PENDING','ACCEPTED','REVOKED','EXPIRED') NOT NULL DEFAULT 'PENDING',
  `expires_at` datetime(6) NOT NULL,
  `accepted_at` datetime(6) DEFAULT NULL,
  `accepted_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  PRIMARY KEY (`invitation_id`),
  UNIQUE KEY `uq_invitation_token` (`token_hash`),
  KEY `ix_invitation_email` (`email`,`status`),
  KEY `fk_inv_role` (`role_code`,`scope`),
  KEY `fk_inv_tournament` (`tournament_id`),
  KEY `fk_inv_sender` (`invited_by`),
  KEY `fk_inv_acceptor` (`accepted_by`,`scope`),
  CONSTRAINT `fk_inv_acceptor` FOREIGN KEY (`accepted_by`, `scope`) REFERENCES `users` (`user_id`, `scope`),
  CONSTRAINT `fk_inv_role` FOREIGN KEY (`role_code`, `scope`) REFERENCES `roles` (`role_code`, `scope`),
  CONSTRAINT `fk_inv_sender` FOREIGN KEY (`invited_by`) REFERENCES `users` (`user_id`),
  CONSTRAINT `fk_inv_tournament` FOREIGN KEY (`tournament_id`) REFERENCES `tournaments` (`tournament_id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`scope` = 'SYSTEM' and `tournament_id` is null or `scope` = 'TOURNAMENT' and `tournament_id` is not null),
  CONSTRAINT `CONSTRAINT_2` CHECK (`expires_at` > `created_at`),
  CONSTRAINT `CONSTRAINT_3` CHECK (`status` = 'ACCEPTED' and `accepted_at` is not null and `accepted_by` is not null and `accepted_at` < `expires_at` and `accepted_at` >= `created_at` or `status` <> 'ACCEPTED' and `accepted_at` is null and `accepted_by` is null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `login_rate_limits`
--

DROP TABLE IF EXISTS `login_rate_limits`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `login_rate_limits` (
  `bucket_type` enum('ACCOUNT_IP','IP') NOT NULL,
  `key_hash` binary(32) NOT NULL,
  `failed_attempts` int(10) unsigned NOT NULL DEFAULT 0,
  `window_started_at` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  `blocked_until` datetime(6) DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  `updated_at` datetime(6) NOT NULL DEFAULT current_timestamp(6) ON UPDATE current_timestamp(6),
  PRIMARY KEY (`bucket_type`,`key_hash`),
  KEY `ix_login_rate_limits_updated` (`updated_at`),
  CONSTRAINT `chk_login_rate_limits_block` CHECK (`blocked_until` is null or `blocked_until` >= `window_started_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `match_dependencies`
--

DROP TABLE IF EXISTS `match_dependencies`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `match_dependencies` (
  `tournament_id` bigint(20) unsigned NOT NULL,
  `tournament_sport_id` bigint(20) unsigned NOT NULL,
  `source_match_id` bigint(20) unsigned NOT NULL,
  `target_match_id` bigint(20) unsigned NOT NULL,
  `target_slot` int(10) unsigned NOT NULL,
  `source_outcome` enum('WINNER','LOSER','PLACEMENT') NOT NULL,
  `source_placement` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`target_match_id`,`target_slot`),
  KEY `fk_dep_source` (`tournament_id`,`tournament_sport_id`,`source_match_id`),
  KEY `fk_dep_target` (`tournament_id`,`tournament_sport_id`,`target_match_id`),
  CONSTRAINT `fk_dep_source` FOREIGN KEY (`tournament_id`, `tournament_sport_id`, `source_match_id`) REFERENCES `matches` (`tournament_id`, `tournament_sport_id`, `match_id`),
  CONSTRAINT `fk_dep_target` FOREIGN KEY (`tournament_id`, `tournament_sport_id`, `target_match_id`) REFERENCES `matches` (`tournament_id`, `tournament_sport_id`, `match_id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`source_match_id` <> `target_match_id`),
  CONSTRAINT `CONSTRAINT_2` CHECK (`target_slot` > 0),
  CONSTRAINT `CONSTRAINT_3` CHECK (`source_outcome` = 'PLACEMENT' and `source_placement` is not null and `source_placement` > 0 or `source_outcome` <> 'PLACEMENT' and `source_placement` is null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_active_match_dependencies_insert BEFORE INSERT ON match_dependencies FOR EACH ROW
BEGIN
 CALL assert_sport_active(NEW.tournament_id,NEW.tournament_sport_id);
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_active_match_dependencies_update BEFORE UPDATE ON match_dependencies FOR EACH ROW
BEGIN
 CALL assert_sport_active(NEW.tournament_id,NEW.tournament_sport_id);
 IF NEW.tournament_id<>OLD.tournament_id OR NEW.tournament_sport_id<>OLD.tournament_sport_id THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Sport context is immutable';
 END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Table structure for table `match_officials`
--

DROP TABLE IF EXISTS `match_officials`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `match_officials` (
  `tournament_id` bigint(20) unsigned NOT NULL,
  `tournament_sport_id` bigint(20) unsigned NOT NULL,
  `match_id` bigint(20) unsigned NOT NULL,
  `staff_id` bigint(20) unsigned NOT NULL,
  `duty` enum('MANAGER','REFEREE','SCORER','REVIEWER','PR') NOT NULL,
  PRIMARY KEY (`match_id`,`staff_id`,`duty`),
  KEY `fk_mo_match` (`tournament_id`,`tournament_sport_id`,`match_id`),
  KEY `fk_mo_staff` (`tournament_id`,`tournament_sport_id`,`staff_id`,`duty`),
  CONSTRAINT `fk_mo_match` FOREIGN KEY (`tournament_id`, `tournament_sport_id`, `match_id`) REFERENCES `matches` (`tournament_id`, `tournament_sport_id`, `match_id`),
  CONSTRAINT `fk_mo_staff` FOREIGN KEY (`tournament_id`, `tournament_sport_id`, `staff_id`, `duty`) REFERENCES `sport_staff_assignments` (`tournament_id`, `tournament_sport_id`, `staff_id`, `duty`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_active_match_officials_insert BEFORE INSERT ON match_officials FOR EACH ROW
BEGIN
 CALL assert_sport_active(NEW.tournament_id,NEW.tournament_sport_id);
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_active_match_officials_update BEFORE UPDATE ON match_officials FOR EACH ROW
BEGIN
 CALL assert_sport_active(NEW.tournament_id,NEW.tournament_sport_id);
 IF NEW.tournament_id<>OLD.tournament_id OR NEW.tournament_sport_id<>OLD.tournament_sport_id THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Sport context is immutable';
 END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Table structure for table `match_participants`
--

DROP TABLE IF EXISTS `match_participants`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `match_participants` (
  `participant_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tournament_id` bigint(20) unsigned NOT NULL,
  `tournament_sport_id` bigint(20) unsigned NOT NULL,
  `stage_id` bigint(20) unsigned NOT NULL,
  `match_id` bigint(20) unsigned NOT NULL,
  `entry_id` bigint(20) unsigned NOT NULL,
  `slot_no` int(10) unsigned NOT NULL,
  `lane_label` varchar(40) DEFAULT NULL,
  PRIMARY KEY (`participant_id`),
  UNIQUE KEY `uq_participant_entry` (`match_id`,`entry_id`),
  UNIQUE KEY `uq_participant_slot` (`match_id`,`slot_no`),
  UNIQUE KEY `uq_participant_match` (`tournament_id`,`tournament_sport_id`,`match_id`,`participant_id`),
  KEY `fk_mp_match` (`tournament_id`,`tournament_sport_id`,`stage_id`,`match_id`),
  KEY `fk_mp_entry` (`tournament_id`,`tournament_sport_id`,`stage_id`,`entry_id`),
  CONSTRAINT `fk_mp_entry` FOREIGN KEY (`tournament_id`, `tournament_sport_id`, `stage_id`, `entry_id`) REFERENCES `stage_entries` (`tournament_id`, `tournament_sport_id`, `stage_id`, `entry_id`),
  CONSTRAINT `fk_mp_match` FOREIGN KEY (`tournament_id`, `tournament_sport_id`, `stage_id`, `match_id`) REFERENCES `matches` (`tournament_id`, `tournament_sport_id`, `stage_id`, `match_id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`slot_no` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_active_match_participants_insert BEFORE INSERT ON match_participants FOR EACH ROW
BEGIN
 CALL assert_sport_active(NEW.tournament_id,NEW.tournament_sport_id);
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_participant_guard_insert BEFORE INSERT ON match_participants FOR EACH ROW
BEGIN
 IF EXISTS (SELECT 1 FROM match_results WHERE match_id=NEW.match_id) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Participant list with result history is frozen';
 END IF;
 IF EXISTS (SELECT 1 FROM matches m WHERE m.match_id=NEW.match_id AND m.group_id IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM group_entries g WHERE g.tournament_id=m.tournament_id
    AND g.tournament_sport_id=m.tournament_sport_id AND g.stage_id=m.stage_id
    AND g.group_id=m.group_id AND g.entry_id=NEW.entry_id)) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Participant must belong to match group';
 END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_active_match_participants_update BEFORE UPDATE ON match_participants FOR EACH ROW
BEGIN
 CALL assert_sport_active(NEW.tournament_id,NEW.tournament_sport_id);
 IF NEW.tournament_id<>OLD.tournament_id OR NEW.tournament_sport_id<>OLD.tournament_sport_id THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Sport context is immutable';
 END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_participant_guard_update BEFORE UPDATE ON match_participants FOR EACH ROW
BEGIN
 IF EXISTS (SELECT 1 FROM match_results WHERE match_id=NEW.match_id) OR EXISTS (SELECT 1 FROM match_results WHERE match_id=OLD.match_id) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Participant list with result history is frozen';
 END IF;
 IF EXISTS (SELECT 1 FROM matches m WHERE m.match_id=NEW.match_id AND m.group_id IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM group_entries g WHERE g.tournament_id=m.tournament_id
    AND g.tournament_sport_id=m.tournament_sport_id AND g.stage_id=m.stage_id
    AND g.group_id=m.group_id AND g.entry_id=NEW.entry_id)) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Participant must belong to match group';
 END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_participant_guard_delete BEFORE DELETE ON match_participants FOR EACH ROW
BEGIN
 IF EXISTS (SELECT 1 FROM match_results WHERE match_id=OLD.match_id) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Participant list with result history is frozen';
 END IF;
 IF EXISTS (SELECT 1 FROM matches m WHERE m.match_id=OLD.match_id AND m.group_id IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM group_entries g WHERE g.tournament_id=m.tournament_id
    AND g.tournament_sport_id=m.tournament_sport_id AND g.stage_id=m.stage_id
    AND g.group_id=m.group_id AND g.entry_id=OLD.entry_id)) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Participant must belong to match group';
 END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Table structure for table `match_results`
--

DROP TABLE IF EXISTS `match_results`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `match_results` (
  `result_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tournament_id` bigint(20) unsigned NOT NULL,
  `tournament_sport_id` bigint(20) unsigned NOT NULL,
  `match_id` bigint(20) unsigned NOT NULL,
  `revision_no` int(10) unsigned NOT NULL,
  `entered_by_staff_id` bigint(20) unsigned NOT NULL,
  `status` enum('DRAFT','SUBMITTED','APPROVED','REJECTED','VOID') NOT NULL DEFAULT 'DRAFT',
  `submitted_at` datetime(6) DEFAULT NULL,
  `approved_at` datetime(6) DEFAULT NULL,
  `note` text DEFAULT NULL,
  `approved_match_id` bigint(20) unsigned GENERATED ALWAYS AS (case when `status` = 'APPROVED' then `match_id` else NULL end) STORED,
  `created_at` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  `updated_at` datetime(6) NOT NULL DEFAULT current_timestamp(6) ON UPDATE current_timestamp(6),
  PRIMARY KEY (`result_id`),
  UNIQUE KEY `uq_result_revision` (`match_id`,`revision_no`),
  UNIQUE KEY `uq_result_context` (`tournament_id`,`tournament_sport_id`,`match_id`,`result_id`),
  UNIQUE KEY `uq_result_approved` (`approved_match_id`),
  KEY `fk_result_author` (`tournament_id`,`entered_by_staff_id`),
  CONSTRAINT `fk_result_author` FOREIGN KEY (`tournament_id`, `entered_by_staff_id`) REFERENCES `tournament_staff` (`tournament_id`, `staff_id`),
  CONSTRAINT `fk_result_match` FOREIGN KEY (`tournament_id`, `tournament_sport_id`, `match_id`) REFERENCES `matches` (`tournament_id`, `tournament_sport_id`, `match_id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`revision_no` > 0),
  CONSTRAINT `CONSTRAINT_2` CHECK (`status` <> 'SUBMITTED' or `submitted_at` is not null),
  CONSTRAINT `CONSTRAINT_3` CHECK (`status` <> 'APPROVED' or `approved_at` is not null and `submitted_at` is not null and `approved_at` >= `submitted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_result_insert BEFORE INSERT ON match_results FOR EACH ROW
BEGIN
 CALL assert_sport_active(NEW.tournament_id,NEW.tournament_sport_id);
 IF NEW.status<>'DRAFT' THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='New results must start in DRAFT';
 END IF;
 IF NOT EXISTS (SELECT 1 FROM tournament_staff s JOIN sport_staff_assignments a
   ON a.tournament_id=s.tournament_id AND a.staff_id=s.staff_id
   WHERE s.tournament_id=NEW.tournament_id AND s.staff_id=NEW.entered_by_staff_id
   AND s.status='ACTIVE' AND a.tournament_sport_id=NEW.tournament_sport_id
   AND ((s.role_code='SPORT_MANAGER' AND a.duty='MANAGER') OR
    (s.role_code='MATCH_OFFICIAL' AND a.duty IN ('SCORER','REFEREE') AND EXISTS
     (SELECT 1 FROM match_officials mo WHERE mo.match_id=NEW.match_id
      AND mo.staff_id=s.staff_id AND mo.duty IN ('SCORER','REFEREE'))))) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Result author must be an active assigned scorer/referee';
 END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_result_update BEFORE UPDATE ON match_results FOR EACH ROW
BEGIN
 DECLARE v_lines INT DEFAULT 0;
 DECLARE v_participants INT DEFAULT 0;
 CALL assert_sport_active(NEW.tournament_id,NEW.tournament_sport_id);
 IF NEW.result_id<>OLD.result_id OR NEW.tournament_id<>OLD.tournament_id
 OR NEW.tournament_sport_id<>OLD.tournament_sport_id OR NEW.match_id<>OLD.match_id
 OR NEW.revision_no<>OLD.revision_no OR NEW.entered_by_staff_id<>OLD.entered_by_staff_id THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Result identity is immutable';
 END IF;
 IF NOT ((OLD.status='DRAFT' AND NEW.status IN ('DRAFT','SUBMITTED'))
 OR (OLD.status='SUBMITTED' AND NEW.status IN ('APPROVED','REJECTED'))
 OR (OLD.status='APPROVED' AND NEW.status='VOID')) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Invalid result transition; create a new revision';
 END IF;
 IF OLD.status<>'DRAFT' AND NOT (NEW.note<=>OLD.note) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Submitted result content is immutable';
 END IF;
 IF NEW.status='SUBMITTED' AND OLD.status='DRAFT' THEN
  SET NEW.submitted_at=UTC_TIMESTAMP(6);
 END IF;
 IF NEW.status IN ('APPROVED','REJECTED') THEN
  IF NOT EXISTS (SELECT 1 FROM result_reviews WHERE result_id=OLD.result_id
   AND ((NEW.status='APPROVED' AND decision='APPROVE') OR (NEW.status='REJECTED' AND decision IN ('REJECT','REQUEST_CHANGES')))) THEN
   SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='A matching independent review is required';
  END IF;
 END IF;
 IF NEW.status='APPROVED' THEN
  SELECT COUNT(*) INTO v_participants FROM match_participants WHERE match_id=NEW.match_id;
  SELECT COUNT(*) INTO v_lines FROM result_lines WHERE result_id=NEW.result_id;
  IF v_participants=0 OR v_lines<>v_participants THEN
   SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Every participant requires exactly one result line';
  END IF;
  IF EXISTS (SELECT 1 FROM result_lines l JOIN matches m ON m.match_id=l.match_id
   WHERE l.result_id=NEW.result_id AND
   ((m.purpose='FINAL_CLASSIFICATION' AND l.outcome NOT IN ('DNS','DNF','DQ') AND l.placement IS NULL)
   OR (m.purpose='COMPETITION' AND l.outcome NOT IN ('DNS','DNF','DQ') AND l.score_value IS NULL))) THEN
   SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='A valid score or final placement is required';
  END IF;
  IF EXISTS (SELECT 1 FROM result_lines l JOIN matches m ON m.match_id=l.match_id
   JOIN sport_rules r ON r.rule_id=m.rule_id WHERE l.result_id=NEW.result_id
   AND l.outcome='DRAW' AND r.allow_draw=FALSE) THEN
   SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='This rule does not allow draws';
  END IF;
  IF EXISTS (SELECT 1 FROM matches WHERE match_id=NEW.match_id AND purpose='FINAL_CLASSIFICATION') THEN
   IF NOT EXISTS (SELECT 1 FROM classification_evidence WHERE classification_result_id=NEW.result_id)
    OR EXISTS (SELECT 1 FROM classification_evidence e JOIN match_results r ON r.result_id=e.source_result_id
     WHERE e.classification_result_id=NEW.result_id AND r.status<>'APPROVED') THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Classification needs approved source competition results';
   END IF;
  END IF;
  SET NEW.approved_at=UTC_TIMESTAMP(6);
 ELSEIF OLD.status<>'APPROVED' THEN
  SET NEW.approved_at=NULL;
 END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_result_no_delete BEFORE DELETE ON match_results FOR EACH ROW
BEGIN
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Keep result revision history; use VOID';
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Table structure for table `matches`
--

DROP TABLE IF EXISTS `matches`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `matches` (
  `match_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tournament_id` bigint(20) unsigned NOT NULL,
  `tournament_sport_id` bigint(20) unsigned NOT NULL,
  `stage_id` bigint(20) unsigned NOT NULL,
  `group_id` bigint(20) unsigned DEFAULT NULL,
  `rule_id` bigint(20) unsigned NOT NULL,
  `venue_id` bigint(20) unsigned DEFAULT NULL,
  `match_code` varchar(80) NOT NULL,
  `purpose` enum('COMPETITION','FINAL_CLASSIFICATION') NOT NULL DEFAULT 'COMPETITION',
  `round_no` int(10) unsigned NOT NULL DEFAULT 1,
  `starts_at` datetime(6) DEFAULT NULL,
  `ends_at` datetime(6) DEFAULT NULL,
  `status` enum('DRAFT','SCHEDULED','LIVE','FINISHED','POSTPONED','CANCELLED') NOT NULL DEFAULT 'DRAFT',
  `classification_sport_id` bigint(20) unsigned GENERATED ALWAYS AS (case when `purpose` = 'FINAL_CLASSIFICATION' and `status` <> 'CANCELLED' then `tournament_sport_id` else NULL end) STORED,
  `created_at` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  `updated_at` datetime(6) NOT NULL DEFAULT current_timestamp(6) ON UPDATE current_timestamp(6),
  PRIMARY KEY (`match_id`),
  UNIQUE KEY `uq_match_code` (`tournament_id`,`match_code`),
  UNIQUE KEY `uq_match_sport` (`tournament_id`,`tournament_sport_id`,`match_id`),
  UNIQUE KEY `uq_match_stage` (`tournament_id`,`tournament_sport_id`,`stage_id`,`match_id`),
  UNIQUE KEY `uq_classification` (`classification_sport_id`),
  KEY `ix_match_schedule` (`tournament_id`,`status`,`starts_at`),
  KEY `ix_venue_schedule` (`venue_id`,`starts_at`),
  KEY `fk_match_group` (`tournament_id`,`tournament_sport_id`,`stage_id`,`group_id`),
  KEY `fk_match_rule` (`tournament_id`,`tournament_sport_id`,`rule_id`),
  KEY `fk_match_venue` (`tournament_id`,`venue_id`),
  CONSTRAINT `fk_match_group` FOREIGN KEY (`tournament_id`, `tournament_sport_id`, `stage_id`, `group_id`) REFERENCES `competition_groups` (`tournament_id`, `tournament_sport_id`, `stage_id`, `group_id`),
  CONSTRAINT `fk_match_rule` FOREIGN KEY (`tournament_id`, `tournament_sport_id`, `rule_id`) REFERENCES `sport_rules` (`tournament_id`, `tournament_sport_id`, `rule_id`),
  CONSTRAINT `fk_match_stage` FOREIGN KEY (`tournament_id`, `tournament_sport_id`, `stage_id`) REFERENCES `competition_stages` (`tournament_id`, `tournament_sport_id`, `stage_id`),
  CONSTRAINT `fk_match_venue` FOREIGN KEY (`tournament_id`, `venue_id`) REFERENCES `venues` (`tournament_id`, `venue_id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`round_no` > 0),
  CONSTRAINT `CONSTRAINT_2` CHECK (`ends_at` is null or `starts_at` is null or `ends_at` > `starts_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_active_matches_insert BEFORE INSERT ON matches FOR EACH ROW
BEGIN
 CALL assert_sport_active(NEW.tournament_id,NEW.tournament_sport_id);
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_active_matches_update BEFORE UPDATE ON matches FOR EACH ROW
BEGIN
 CALL assert_sport_active(NEW.tournament_id,NEW.tournament_sport_id);
 IF NEW.tournament_id<>OLD.tournament_id OR NEW.tournament_sport_id<>OLD.tournament_sport_id THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Sport context is immutable';
 END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_match_freeze BEFORE UPDATE ON matches FOR EACH ROW
BEGIN
 IF EXISTS (SELECT 1 FROM match_results WHERE match_id=OLD.match_id) AND
 (NEW.rule_id<>OLD.rule_id OR NEW.stage_id<>OLD.stage_id OR NOT (NEW.group_id<=>OLD.group_id)
  OR NEW.purpose<>OLD.purpose OR NEW.status='CANCELLED') THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Match context with result history is frozen';
 END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Table structure for table `media_assets`
--

DROP TABLE IF EXISTS `media_assets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `media_assets` (
  `asset_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `uploaded_by` bigint(20) unsigned NOT NULL,
  `storage_key` varchar(512) NOT NULL,
  `original_name` varchar(255) NOT NULL,
  `mime_type` varchar(100) NOT NULL,
  `byte_size` bigint(20) unsigned NOT NULL,
  `alt_text` varchar(255) DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  PRIMARY KEY (`asset_id`),
  UNIQUE KEY `uq_asset_key` (`storage_key`),
  KEY `fk_media_user` (`uploaded_by`),
  CONSTRAINT `fk_media_user` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`user_id`)
) ENGINE=InnoDB AUTO_INCREMENT=20 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `permissions`
--

DROP TABLE IF EXISTS `permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `permissions` (
  `permission_code` varchar(80) NOT NULL,
  `scope` enum('SYSTEM','TOURNAMENT') NOT NULL,
  `description_th` varchar(255) NOT NULL,
  PRIMARY KEY (`permission_code`),
  UNIQUE KEY `uq_permission_scope` (`permission_code`,`scope`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `pr_post_media`
--

DROP TABLE IF EXISTS `pr_post_media`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `pr_post_media` (
  `tournament_id` bigint(20) unsigned NOT NULL,
  `post_id` bigint(20) unsigned NOT NULL,
  `asset_id` bigint(20) unsigned NOT NULL,
  `sort_order` int(10) unsigned NOT NULL DEFAULT 0,
  `caption` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`post_id`,`asset_id`),
  KEY `fk_ppm_post` (`tournament_id`,`post_id`),
  KEY `fk_ppm_asset` (`asset_id`),
  CONSTRAINT `fk_ppm_asset` FOREIGN KEY (`asset_id`) REFERENCES `media_assets` (`asset_id`),
  CONSTRAINT `fk_ppm_post` FOREIGN KEY (`tournament_id`, `post_id`) REFERENCES `pr_posts` (`tournament_id`, `post_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `pr_posts`
--

DROP TABLE IF EXISTS `pr_posts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `pr_posts` (
  `post_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tournament_id` bigint(20) unsigned NOT NULL,
  `author_staff_id` bigint(20) unsigned NOT NULL,
  `slug` varchar(160) NOT NULL,
  `post_type` enum('NEWS','ANNOUNCEMENT','HIGHLIGHT') NOT NULL,
  `title` varchar(255) NOT NULL,
  `excerpt` text DEFAULT NULL,
  `body` longtext NOT NULL,
  `status` enum('DRAFT','SCHEDULED','PUBLISHED','ARCHIVED') NOT NULL DEFAULT 'DRAFT',
  `publish_at` datetime(6) DEFAULT NULL,
  `pinned` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  `updated_at` datetime(6) NOT NULL DEFAULT current_timestamp(6) ON UPDATE current_timestamp(6),
  PRIMARY KEY (`post_id`),
  UNIQUE KEY `uq_pr_slug` (`tournament_id`,`slug`),
  UNIQUE KEY `uq_pr_context` (`tournament_id`,`post_id`),
  KEY `ix_pr_public` (`tournament_id`,`status`,`publish_at`),
  KEY `fk_pr_author` (`tournament_id`,`author_staff_id`),
  CONSTRAINT `fk_pr_author` FOREIGN KEY (`tournament_id`, `author_staff_id`) REFERENCES `tournament_staff` (`tournament_id`, `staff_id`),
  CONSTRAINT `fk_pr_tournament` FOREIGN KEY (`tournament_id`) REFERENCES `tournaments` (`tournament_id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`pinned` in (0,1)),
  CONSTRAINT `CONSTRAINT_2` CHECK (`status` not in ('SCHEDULED','PUBLISHED') or `publish_at` is not null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `result_lines`
--

DROP TABLE IF EXISTS `result_lines`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `result_lines` (
  `tournament_id` bigint(20) unsigned NOT NULL,
  `tournament_sport_id` bigint(20) unsigned NOT NULL,
  `match_id` bigint(20) unsigned NOT NULL,
  `result_id` bigint(20) unsigned NOT NULL,
  `participant_id` bigint(20) unsigned NOT NULL,
  `outcome` enum('WIN','DRAW','LOSS','PLACED','DNS','DNF','DQ') NOT NULL,
  `score_value` decimal(18,6) DEFAULT NULL,
  `placement` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`result_id`,`participant_id`),
  KEY `fk_line_result` (`tournament_id`,`tournament_sport_id`,`match_id`,`result_id`),
  KEY `fk_line_participant` (`tournament_id`,`tournament_sport_id`,`match_id`,`participant_id`),
  CONSTRAINT `fk_line_participant` FOREIGN KEY (`tournament_id`, `tournament_sport_id`, `match_id`, `participant_id`) REFERENCES `match_participants` (`tournament_id`, `tournament_sport_id`, `match_id`, `participant_id`),
  CONSTRAINT `fk_line_result` FOREIGN KEY (`tournament_id`, `tournament_sport_id`, `match_id`, `result_id`) REFERENCES `match_results` (`tournament_id`, `tournament_sport_id`, `match_id`, `result_id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`score_value` is null or `score_value` >= 0),
  CONSTRAINT `CONSTRAINT_2` CHECK (`placement` is null or `placement` > 0),
  CONSTRAINT `CONSTRAINT_3` CHECK (`outcome` <> 'PLACED' or `placement` is not null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_draft_result_lines_insert BEFORE INSERT ON result_lines FOR EACH ROW
BEGIN
 CALL assert_draft_result(NEW.result_id);
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_draft_result_lines_update BEFORE UPDATE ON result_lines FOR EACH ROW
BEGIN
 CALL assert_draft_result(NEW.result_id);
 IF NEW.result_id<>OLD.result_id OR NEW.participant_id<>OLD.participant_id THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Result line identity is immutable';
 END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_draft_result_lines_delete BEFORE DELETE ON result_lines FOR EACH ROW
BEGIN
 CALL assert_draft_result(OLD.result_id);
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Table structure for table `result_reviews`
--

DROP TABLE IF EXISTS `result_reviews`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `result_reviews` (
  `review_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tournament_id` bigint(20) unsigned NOT NULL,
  `tournament_sport_id` bigint(20) unsigned NOT NULL,
  `match_id` bigint(20) unsigned NOT NULL,
  `result_id` bigint(20) unsigned NOT NULL,
  `reviewer_staff_id` bigint(20) unsigned NOT NULL,
  `decision` enum('APPROVE','REJECT','REQUEST_CHANGES') NOT NULL,
  `comment` text DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  PRIMARY KEY (`review_id`),
  UNIQUE KEY `uq_review_once` (`result_id`,`reviewer_staff_id`),
  KEY `fk_review_result` (`tournament_id`,`tournament_sport_id`,`match_id`,`result_id`),
  KEY `fk_review_staff` (`tournament_id`,`reviewer_staff_id`),
  CONSTRAINT `fk_review_result` FOREIGN KEY (`tournament_id`, `tournament_sport_id`, `match_id`, `result_id`) REFERENCES `match_results` (`tournament_id`, `tournament_sport_id`, `match_id`, `result_id`),
  CONSTRAINT `fk_review_staff` FOREIGN KEY (`tournament_id`, `reviewer_staff_id`) REFERENCES `tournament_staff` (`tournament_id`, `staff_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_review_insert BEFORE INSERT ON result_reviews FOR EACH ROW
BEGIN
 DECLARE v_author BIGINT UNSIGNED;
 DECLARE v_status VARCHAR(20);
 SELECT entered_by_staff_id,status INTO v_author,v_status FROM match_results
 WHERE result_id=NEW.result_id FOR UPDATE;
 IF v_status<>'SUBMITTED' OR v_author=NEW.reviewer_staff_id THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Review requires a submitted result and a different reviewer';
 END IF;
 CALL assert_sport_active(NEW.tournament_id,NEW.tournament_sport_id);
 IF NOT EXISTS (SELECT 1 FROM tournament_staff s
  WHERE s.tournament_id=NEW.tournament_id AND s.staff_id=NEW.reviewer_staff_id
  AND s.status='ACTIVE' AND s.role_code='OPERATION_ADMIN') THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Reviewer must be an active project operation admin';
 END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_append_result_reviews_update BEFORE UPDATE ON result_reviews FOR EACH ROW
BEGIN
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='This history table is append-only';
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_append_result_reviews_delete BEFORE DELETE ON result_reviews FOR EACH ROW
BEGIN
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='This history table is append-only';
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Table structure for table `result_segments`
--

DROP TABLE IF EXISTS `result_segments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `result_segments` (
  `result_id` bigint(20) unsigned NOT NULL,
  `participant_id` bigint(20) unsigned NOT NULL,
  `segment_no` int(10) unsigned NOT NULL,
  `attempt_no` int(10) unsigned NOT NULL DEFAULT 1,
  `score_value` decimal(18,6) DEFAULT NULL,
  `is_valid` tinyint(1) NOT NULL DEFAULT 1,
  `note` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`result_id`,`participant_id`,`segment_no`,`attempt_no`),
  CONSTRAINT `fk_segment_line` FOREIGN KEY (`result_id`, `participant_id`) REFERENCES `result_lines` (`result_id`, `participant_id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`segment_no` > 0 and `attempt_no` > 0),
  CONSTRAINT `CONSTRAINT_2` CHECK (`score_value` is null or `score_value` >= 0),
  CONSTRAINT `CONSTRAINT_3` CHECK (`is_valid` in (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_draft_result_segments_insert BEFORE INSERT ON result_segments FOR EACH ROW
BEGIN
 CALL assert_draft_result(NEW.result_id);
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_draft_result_segments_update BEFORE UPDATE ON result_segments FOR EACH ROW
BEGIN
 CALL assert_draft_result(NEW.result_id);
 IF NEW.result_id<>OLD.result_id OR NEW.participant_id<>OLD.participant_id THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Result line identity is immutable';
 END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_draft_result_segments_delete BEFORE DELETE ON result_segments FOR EACH ROW
BEGIN
 CALL assert_draft_result(OLD.result_id);
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Table structure for table `role_permissions`
--

DROP TABLE IF EXISTS `role_permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `role_permissions` (
  `role_code` varchar(40) NOT NULL,
  `permission_code` varchar(80) NOT NULL,
  `scope` enum('SYSTEM','TOURNAMENT') NOT NULL,
  PRIMARY KEY (`role_code`,`permission_code`),
  KEY `fk_rp_role` (`role_code`,`scope`),
  KEY `fk_rp_permission` (`permission_code`,`scope`),
  CONSTRAINT `fk_rp_permission` FOREIGN KEY (`permission_code`, `scope`) REFERENCES `permissions` (`permission_code`, `scope`),
  CONSTRAINT `fk_rp_role` FOREIGN KEY (`role_code`, `scope`) REFERENCES `roles` (`role_code`, `scope`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `roles`
--

DROP TABLE IF EXISTS `roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `roles` (
  `role_code` varchar(40) NOT NULL,
  `scope` enum('SYSTEM','TOURNAMENT') NOT NULL,
  `name_th` varchar(100) NOT NULL,
  PRIMARY KEY (`role_code`),
  UNIQUE KEY `uq_role_scope` (`role_code`,`scope`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `rule_rank_points`
--

DROP TABLE IF EXISTS `rule_rank_points`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `rule_rank_points` (
  `rule_id` bigint(20) unsigned NOT NULL,
  `placement` int(10) unsigned NOT NULL,
  `points` decimal(12,3) NOT NULL,
  PRIMARY KEY (`rule_id`,`placement`),
  CONSTRAINT `fk_rank_rule` FOREIGN KEY (`rule_id`) REFERENCES `sport_rules` (`rule_id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`placement` > 0),
  CONSTRAINT `CONSTRAINT_2` CHECK (`points` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_rank_freeze_insert BEFORE INSERT ON rule_rank_points FOR EACH ROW
BEGIN
 IF EXISTS (SELECT 1 FROM matches WHERE rule_id=NEW.rule_id) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Rank awards for a referenced rule are immutable';
 END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_rank_freeze_update BEFORE UPDATE ON rule_rank_points FOR EACH ROW
BEGIN
 IF EXISTS (SELECT 1 FROM matches WHERE rule_id=NEW.rule_id) OR EXISTS (SELECT 1 FROM matches WHERE rule_id=OLD.rule_id) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Rank awards for a referenced rule are immutable';
 END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_rank_freeze_delete BEFORE DELETE ON rule_rank_points FOR EACH ROW
BEGIN
 IF EXISTS (SELECT 1 FROM matches WHERE rule_id=OLD.rule_id) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Rank awards for a referenced rule are immutable';
 END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Table structure for table `sport_rules`
--

DROP TABLE IF EXISTS `sport_rules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sport_rules` (
  `rule_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tournament_id` bigint(20) unsigned NOT NULL,
  `tournament_sport_id` bigint(20) unsigned NOT NULL,
  `version_no` int(10) unsigned NOT NULL,
  `scoring_mode` enum('SCORE','SET','ROUND','TIME','DISTANCE','HEIGHT') NOT NULL,
  `lower_is_better` tinyint(1) NOT NULL DEFAULT 0,
  `allow_draw` tinyint(1) NOT NULL DEFAULT 0,
  `win_points` decimal(12,3) NOT NULL DEFAULT 3.000,
  `draw_points` decimal(12,3) NOT NULL DEFAULT 1.000,
  `loss_points` decimal(12,3) NOT NULL DEFAULT 0.000,
  `measurement_unit` varchar(24) DEFAULT NULL,
  `rules_text` text DEFAULT NULL,
  `configuration` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`configuration`)),
  `created_at` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  PRIMARY KEY (`rule_id`),
  UNIQUE KEY `uq_rule_version` (`tournament_id`,`tournament_sport_id`,`version_no`),
  UNIQUE KEY `uq_rule_context` (`tournament_id`,`tournament_sport_id`,`rule_id`),
  CONSTRAINT `fk_rule_ts` FOREIGN KEY (`tournament_id`, `tournament_sport_id`) REFERENCES `tournament_sports` (`tournament_id`, `tournament_sport_id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`version_no` > 0),
  CONSTRAINT `CONSTRAINT_2` CHECK (`lower_is_better` in (0,1)),
  CONSTRAINT `CONSTRAINT_3` CHECK (`allow_draw` in (0,1)),
  CONSTRAINT `CONSTRAINT_4` CHECK (`win_points` >= 0 and `draw_points` >= 0 and `loss_points` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_active_sport_rules_insert BEFORE INSERT ON sport_rules FOR EACH ROW
BEGIN
 CALL assert_sport_active(NEW.tournament_id,NEW.tournament_sport_id);
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_active_sport_rules_update BEFORE UPDATE ON sport_rules FOR EACH ROW
BEGIN
 CALL assert_sport_active(NEW.tournament_id,NEW.tournament_sport_id);
 IF NEW.tournament_id<>OLD.tournament_id OR NEW.tournament_sport_id<>OLD.tournament_sport_id THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Sport context is immutable';
 END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_rule_freeze_update BEFORE UPDATE ON sport_rules FOR EACH ROW
BEGIN
 IF EXISTS (SELECT 1 FROM matches WHERE rule_id=OLD.rule_id) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Referenced rule is immutable; create a new version';
 END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Table structure for table `sport_staff_assignments`
--

DROP TABLE IF EXISTS `sport_staff_assignments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sport_staff_assignments` (
  `tournament_id` bigint(20) unsigned NOT NULL,
  `tournament_sport_id` bigint(20) unsigned NOT NULL,
  `staff_id` bigint(20) unsigned NOT NULL,
  `duty` enum('MANAGER','REFEREE','SCORER','REVIEWER','PR') NOT NULL,
  PRIMARY KEY (`tournament_id`,`tournament_sport_id`,`staff_id`,`duty`),
  KEY `fk_ssa_staff` (`tournament_id`,`staff_id`),
  CONSTRAINT `fk_ssa_staff` FOREIGN KEY (`tournament_id`, `staff_id`) REFERENCES `tournament_staff` (`tournament_id`, `staff_id`),
  CONSTRAINT `fk_ssa_ts` FOREIGN KEY (`tournament_id`, `tournament_sport_id`) REFERENCES `tournament_sports` (`tournament_id`, `tournament_sport_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_active_sport_staff_assignments_insert BEFORE INSERT ON sport_staff_assignments FOR EACH ROW
BEGIN
 CALL assert_sport_active(NEW.tournament_id,NEW.tournament_sport_id);
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_active_sport_staff_assignments_update BEFORE UPDATE ON sport_staff_assignments FOR EACH ROW
BEGIN
 CALL assert_sport_active(NEW.tournament_id,NEW.tournament_sport_id);
 IF NEW.tournament_id<>OLD.tournament_id OR NEW.tournament_sport_id<>OLD.tournament_sport_id THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Sport context is immutable';
 END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Table structure for table `sports`
--

DROP TABLE IF EXISTS `sports`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sports` (
  `sport_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(80) NOT NULL,
  `name_th` varchar(160) NOT NULL,
  `name_en` varchar(160) DEFAULT NULL,
  `icon_asset_id` bigint(20) unsigned DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  `updated_at` datetime(6) NOT NULL DEFAULT current_timestamp(6) ON UPDATE current_timestamp(6),
  PRIMARY KEY (`sport_id`),
  UNIQUE KEY `uq_sport_code` (`code`),
  KEY `fk_sport_icon` (`icon_asset_id`),
  CONSTRAINT `fk_sport_icon` FOREIGN KEY (`icon_asset_id`) REFERENCES `media_assets` (`asset_id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`is_active` in (0,1))
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `stage_entries`
--

DROP TABLE IF EXISTS `stage_entries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `stage_entries` (
  `tournament_id` bigint(20) unsigned NOT NULL,
  `tournament_sport_id` bigint(20) unsigned NOT NULL,
  `stage_id` bigint(20) unsigned NOT NULL,
  `entry_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`tournament_id`,`tournament_sport_id`,`stage_id`,`entry_id`),
  KEY `fk_se_entry` (`tournament_id`,`tournament_sport_id`,`entry_id`),
  CONSTRAINT `fk_se_entry` FOREIGN KEY (`tournament_id`, `tournament_sport_id`, `entry_id`) REFERENCES `team_sport_entries` (`tournament_id`, `tournament_sport_id`, `entry_id`),
  CONSTRAINT `fk_se_stage` FOREIGN KEY (`tournament_id`, `tournament_sport_id`, `stage_id`) REFERENCES `competition_stages` (`tournament_id`, `tournament_sport_id`, `stage_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_active_stage_entries_insert BEFORE INSERT ON stage_entries FOR EACH ROW
BEGIN
 CALL assert_sport_active(NEW.tournament_id,NEW.tournament_sport_id);
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_active_stage_entries_update BEFORE UPDATE ON stage_entries FOR EACH ROW
BEGIN
 CALL assert_sport_active(NEW.tournament_id,NEW.tournament_sport_id);
 IF NEW.tournament_id<>OLD.tournament_id OR NEW.tournament_sport_id<>OLD.tournament_sport_id THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Sport context is immutable';
 END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Table structure for table `system_settings`
--

DROP TABLE IF EXISTS `system_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `system_settings` (
  `setting_key` varchar(100) NOT NULL,
  `value_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`value_json`)),
  `updated_by` bigint(20) unsigned NOT NULL,
  `scope` enum('SYSTEM','TOURNAMENT') NOT NULL DEFAULT 'SYSTEM',
  `updated_at` datetime(6) NOT NULL DEFAULT current_timestamp(6) ON UPDATE current_timestamp(6),
  PRIMARY KEY (`setting_key`),
  KEY `fk_setting_user` (`updated_by`,`scope`),
  CONSTRAINT `fk_setting_user` FOREIGN KEY (`updated_by`, `scope`) REFERENCES `users` (`user_id`, `scope`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`scope` = 'SYSTEM')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `system_user_roles`
--

DROP TABLE IF EXISTS `system_user_roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `system_user_roles` (
  `user_id` bigint(20) unsigned NOT NULL,
  `role_code` varchar(40) NOT NULL,
  `scope` enum('SYSTEM','TOURNAMENT') NOT NULL DEFAULT 'SYSTEM',
  PRIMARY KEY (`user_id`,`role_code`),
  KEY `fk_sur_user` (`user_id`,`scope`),
  KEY `fk_sur_role` (`role_code`,`scope`),
  CONSTRAINT `fk_sur_role` FOREIGN KEY (`role_code`, `scope`) REFERENCES `roles` (`role_code`, `scope`),
  CONSTRAINT `fk_sur_user` FOREIGN KEY (`user_id`, `scope`) REFERENCES `users` (`user_id`, `scope`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`scope` = 'SYSTEM')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `team_sport_entries`
--

DROP TABLE IF EXISTS `team_sport_entries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `team_sport_entries` (
  `entry_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tournament_id` bigint(20) unsigned NOT NULL,
  `tournament_sport_id` bigint(20) unsigned NOT NULL,
  `team_id` bigint(20) unsigned NOT NULL,
  `entry_code` varchar(40) NOT NULL DEFAULT 'A',
  `display_name` varchar(160) DEFAULT NULL,
  `status` enum('REGISTERED','CONFIRMED','WITHDRAWN','DISQUALIFIED') NOT NULL DEFAULT 'REGISTERED',
  `seed_no` int(10) unsigned DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  `updated_at` datetime(6) NOT NULL DEFAULT current_timestamp(6) ON UPDATE current_timestamp(6),
  PRIMARY KEY (`entry_id`),
  UNIQUE KEY `uq_entry_team` (`tournament_id`,`tournament_sport_id`,`team_id`,`entry_code`),
  UNIQUE KEY `uq_entry_context` (`tournament_id`,`tournament_sport_id`,`entry_id`),
  KEY `fk_entry_team` (`tournament_id`,`team_id`),
  CONSTRAINT `fk_entry_team` FOREIGN KEY (`tournament_id`, `team_id`) REFERENCES `teams` (`tournament_id`, `team_id`),
  CONSTRAINT `fk_entry_ts` FOREIGN KEY (`tournament_id`, `tournament_sport_id`) REFERENCES `tournament_sports` (`tournament_id`, `tournament_sport_id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`seed_no` is null or `seed_no` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_active_team_sport_entries_insert BEFORE INSERT ON team_sport_entries FOR EACH ROW
BEGIN
 CALL assert_sport_active(NEW.tournament_id,NEW.tournament_sport_id);
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_active_team_sport_entries_update BEFORE UPDATE ON team_sport_entries FOR EACH ROW
BEGIN
 CALL assert_sport_active(NEW.tournament_id,NEW.tournament_sport_id);
 IF NEW.tournament_id<>OLD.tournament_id OR NEW.tournament_sport_id<>OLD.tournament_sport_id THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Sport context is immutable';
 END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Table structure for table `teams`
--

DROP TABLE IF EXISTS `teams`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `teams` (
  `team_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tournament_id` bigint(20) unsigned NOT NULL,
  `code` varchar(40) NOT NULL,
  `name` varchar(160) NOT NULL,
  `short_name` varchar(40) DEFAULT NULL,
  `logo_asset_id` bigint(20) unsigned DEFAULT NULL,
  `color_hex` char(7) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  `updated_at` datetime(6) NOT NULL DEFAULT current_timestamp(6) ON UPDATE current_timestamp(6),
  PRIMARY KEY (`team_id`),
  UNIQUE KEY `uq_team_code` (`tournament_id`,`code`),
  UNIQUE KEY `uq_team_context` (`tournament_id`,`team_id`),
  KEY `fk_team_logo` (`logo_asset_id`),
  CONSTRAINT `fk_team_logo` FOREIGN KEY (`logo_asset_id`) REFERENCES `media_assets` (`asset_id`),
  CONSTRAINT `fk_team_tournament` FOREIGN KEY (`tournament_id`) REFERENCES `tournaments` (`tournament_id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`is_active` in (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `tournament_settings`
--

DROP TABLE IF EXISTS `tournament_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tournament_settings` (
  `tournament_id` bigint(20) unsigned NOT NULL,
  `setting_key` varchar(100) NOT NULL,
  `value_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`value_json`)),
  `updated_by_staff_id` bigint(20) unsigned NOT NULL,
  `updated_at` datetime(6) NOT NULL DEFAULT current_timestamp(6) ON UPDATE current_timestamp(6),
  PRIMARY KEY (`tournament_id`,`setting_key`),
  KEY `fk_tsetting_staff` (`tournament_id`,`updated_by_staff_id`),
  CONSTRAINT `fk_tsetting_staff` FOREIGN KEY (`tournament_id`, `updated_by_staff_id`) REFERENCES `tournament_staff` (`tournament_id`, `staff_id`),
  CONSTRAINT `fk_tsetting_tournament` FOREIGN KEY (`tournament_id`) REFERENCES `tournaments` (`tournament_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `tournament_sports`
--

DROP TABLE IF EXISTS `tournament_sports`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tournament_sports` (
  `tournament_sport_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tournament_id` bigint(20) unsigned NOT NULL,
  `sport_id` bigint(20) unsigned NOT NULL,
  `event_code` varchar(80) NOT NULL,
  `display_name` varchar(160) NOT NULL,
  `category_label` varchar(100) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `competition_status` enum('PREPARING','SCHEDULED','ONGOING','COMPLETED','CANCELLED') NOT NULL DEFAULT 'PREPARING',
  `default_match_duration_minutes` smallint(5) unsigned DEFAULT NULL CHECK (`default_match_duration_minutes` between 1 and 1440),
  `default_match_break_minutes` smallint(5) unsigned DEFAULT NULL CHECK (`default_match_break_minutes` between 0 and 1440),
  `created_at` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  `updated_at` datetime(6) NOT NULL DEFAULT current_timestamp(6) ON UPDATE current_timestamp(6),
  PRIMARY KEY (`tournament_sport_id`),
  UNIQUE KEY `uq_ts_code` (`tournament_id`,`event_code`),
  UNIQUE KEY `uq_ts_context` (`tournament_id`,`tournament_sport_id`),
  KEY `fk_ts_sport` (`sport_id`),
  CONSTRAINT `fk_ts_sport` FOREIGN KEY (`sport_id`) REFERENCES `sports` (`sport_id`),
  CONSTRAINT `fk_ts_tournament` FOREIGN KEY (`tournament_id`) REFERENCES `tournaments` (`tournament_id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`is_active` in (0,1))
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_sport_disable BEFORE UPDATE ON tournament_sports FOR EACH ROW
BEGIN
 IF NEW.is_active=FALSE AND OLD.is_active=TRUE AND EXISTS
 (SELECT 1 FROM matches WHERE tournament_sport_id=OLD.tournament_sport_id AND status='LIVE') THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Finish live matches before disabling sport';
 END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Table structure for table `tournament_staff`
--

DROP TABLE IF EXISTS `tournament_staff`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tournament_staff` (
  `staff_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tournament_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `role_code` varchar(40) NOT NULL,
  `scope` enum('SYSTEM','TOURNAMENT') NOT NULL DEFAULT 'TOURNAMENT',
  `status` enum('ACTIVE','SUSPENDED','REMOVED') NOT NULL DEFAULT 'ACTIVE',
  `job_title` varchar(160) DEFAULT NULL,
  `joined_at` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  PRIMARY KEY (`staff_id`),
  UNIQUE KEY `uq_staff_user` (`tournament_id`,`user_id`),
  UNIQUE KEY `uq_staff_context` (`tournament_id`,`staff_id`),
  KEY `fk_staff_user` (`user_id`,`scope`),
  KEY `fk_staff_role` (`role_code`,`scope`),
  CONSTRAINT `fk_staff_role` FOREIGN KEY (`role_code`, `scope`) REFERENCES `roles` (`role_code`, `scope`),
  CONSTRAINT `fk_staff_tournament` FOREIGN KEY (`tournament_id`) REFERENCES `tournaments` (`tournament_id`),
  CONSTRAINT `fk_staff_user` FOREIGN KEY (`user_id`, `scope`) REFERENCES `users` (`user_id`, `scope`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`scope` = 'TOURNAMENT')
) ENGINE=InnoDB AUTO_INCREMENT=29 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `tournaments`
--

DROP TABLE IF EXISTS `tournaments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tournaments` (
  `tournament_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(160) NOT NULL,
  `name` varchar(255) NOT NULL,
  `short_name` varchar(40) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `organizer_name` varchar(255) DEFAULT NULL,
  `location_text` varchar(255) DEFAULT NULL,
  `starts_on` date DEFAULT NULL,
  `ends_on` date DEFAULT NULL,
  `timezone_name` varchar(64) NOT NULL DEFAULT 'Asia/Bangkok',
  `status` enum('DRAFT','PUBLISHED','ONGOING','COMPLETED','CANCELLED','ARCHIVED') NOT NULL DEFAULT 'DRAFT',
  `general_revision` bigint(20) unsigned NOT NULL DEFAULT 1,
  `branding_revision` bigint(20) unsigned NOT NULL DEFAULT 1,
  `status_revision` bigint(20) unsigned NOT NULL DEFAULT 1,
  `deleted_at` datetime(6) DEFAULT NULL,
  `owner_user_id` bigint(20) unsigned NOT NULL,
  `scope` enum('SYSTEM','TOURNAMENT') NOT NULL DEFAULT 'TOURNAMENT',
  `created_at` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  `updated_at` datetime(6) NOT NULL DEFAULT current_timestamp(6) ON UPDATE current_timestamp(6),
  `logo_asset_id` bigint(20) unsigned DEFAULT NULL,
  `cover_asset_id` bigint(20) unsigned DEFAULT NULL,
  PRIMARY KEY (`tournament_id`),
  UNIQUE KEY `uq_tournament_slug` (`slug`),
  KEY `fk_tournament_owner` (`owner_user_id`,`scope`),
  KEY `fk_tournaments_logo_asset` (`logo_asset_id`),
  KEY `fk_tournaments_cover_asset` (`cover_asset_id`),
  CONSTRAINT `fk_tournament_owner` FOREIGN KEY (`owner_user_id`, `scope`) REFERENCES `users` (`user_id`, `scope`),
  CONSTRAINT `fk_tournaments_cover_asset` FOREIGN KEY (`cover_asset_id`) REFERENCES `media_assets` (`asset_id`),
  CONSTRAINT `fk_tournaments_logo_asset` FOREIGN KEY (`logo_asset_id`) REFERENCES `media_assets` (`asset_id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`scope` = 'TOURNAMENT'),
  CONSTRAINT `CONSTRAINT_2` CHECK (`ends_on` is null or `starts_on` is null or `ends_on` >= `starts_on`),
  CONSTRAINT `chk_tournaments_general_revision` CHECK (`general_revision` >= 1),
  CONSTRAINT `chk_tournaments_branding_revision` CHECK (`branding_revision` >= 1),
  CONSTRAINT `chk_tournaments_status_revision` CHECK (`status_revision` >= 1)
) ENGINE=InnoDB AUTO_INCREMENT=21 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `user_sessions`
--

DROP TABLE IF EXISTS `user_sessions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `user_sessions` (
  `session_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `token_hash` binary(32) NOT NULL,
  `expires_at` datetime(6) NOT NULL,
  `revoked_at` datetime(6) DEFAULT NULL,
  `last_seen_at` datetime(6) DEFAULT NULL,
  `ip_address` varbinary(16) DEFAULT NULL,
  `user_agent` varchar(512) DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  PRIMARY KEY (`session_id`),
  UNIQUE KEY `uq_session_token` (`token_hash`),
  KEY `ix_session_user` (`user_id`,`expires_at`),
  CONSTRAINT `fk_session_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`expires_at` > `created_at`),
  CONSTRAINT `CONSTRAINT_2` CHECK (`revoked_at` is null or `revoked_at` >= `created_at`)
) ENGINE=InnoDB AUTO_INCREMENT=76 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `users` (
  `user_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `scope` enum('SYSTEM','TOURNAMENT') NOT NULL,
  `can_create_tournament` tinyint(1) unsigned NOT NULL DEFAULT 0,
  `email` varchar(254) NOT NULL,
  `password_hash` varchar(255) DEFAULT NULL,
  `display_name` varchar(160) NOT NULL,
  `status` enum('INVITED','ACTIVE','SUSPENDED','ARCHIVED') NOT NULL DEFAULT 'INVITED',
  `email_verified_at` datetime(6) DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  `updated_at` datetime(6) NOT NULL DEFAULT current_timestamp(6) ON UPDATE current_timestamp(6),
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `uq_user_email` (`email`),
  UNIQUE KEY `uq_user_scope` (`user_id`,`scope`),
  CONSTRAINT `chk_users_tournament_creation` CHECK (`can_create_tournament` in (0,1) and (`can_create_tournament` = 0 or `scope` = 'TOURNAMENT'))
) ENGINE=InnoDB AUTO_INCREMENT=18 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Temporary table structure for view `v_approved_result_lines`
--

DROP TABLE IF EXISTS `v_approved_result_lines`;
/*!50001 DROP VIEW IF EXISTS `v_approved_result_lines`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8;
/*!50001 CREATE VIEW `v_approved_result_lines` AS SELECT
 1 AS `tournament_id`,
  1 AS `tournament_sport_id`,
  1 AS `match_id`,
  1 AS `result_id`,
  1 AS `stage_id`,
  1 AS `group_id`,
  1 AS `rule_id`,
  1 AS `purpose`,
  1 AS `entry_id`,
  1 AS `team_id`,
  1 AS `participant_id`,
  1 AS `outcome`,
  1 AS `score_value`,
  1 AS `placement` */;
SET character_set_client = @saved_cs_client;

--
-- Temporary table structure for view `v_league_standings`
--

DROP TABLE IF EXISTS `v_league_standings`;
/*!50001 DROP VIEW IF EXISTS `v_league_standings`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8;
/*!50001 CREATE VIEW `v_league_standings` AS SELECT
 1 AS `tournament_id`,
  1 AS `tournament_sport_id`,
  1 AS `stage_id`,
  1 AS `group_id`,
  1 AS `entry_id`,
  1 AS `team_id`,
  1 AS `played`,
  1 AS `wins`,
  1 AS `draws`,
  1 AS `losses`,
  1 AS `non_finishes`,
  1 AS `league_points`,
  1 AS `score_total` */;
SET character_set_client = @saved_cs_client;

--
-- Temporary table structure for view `v_overall_standings`
--

DROP TABLE IF EXISTS `v_overall_standings`;
/*!50001 DROP VIEW IF EXISTS `v_overall_standings`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8;
/*!50001 CREATE VIEW `v_overall_standings` AS SELECT
 1 AS `tournament_id`,
  1 AS `team_id`,
  1 AS `team_name`,
  1 AS `total_points`,
  1 AS `gold`,
  1 AS `silver`,
  1 AS `bronze`,
  1 AS `overall_rank` */;
SET character_set_client = @saved_cs_client;

--
-- Temporary table structure for view `v_public_pr_posts`
--

DROP TABLE IF EXISTS `v_public_pr_posts`;
/*!50001 DROP VIEW IF EXISTS `v_public_pr_posts`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8;
/*!50001 CREATE VIEW `v_public_pr_posts` AS SELECT
 1 AS `post_id`,
  1 AS `tournament_id`,
  1 AS `slug`,
  1 AS `post_type`,
  1 AS `title`,
  1 AS `excerpt`,
  1 AS `body`,
  1 AS `publish_at`,
  1 AS `pinned` */;
SET character_set_client = @saved_cs_client;

--
-- Temporary table structure for view `v_sport_standings`
--

DROP TABLE IF EXISTS `v_sport_standings`;
/*!50001 DROP VIEW IF EXISTS `v_sport_standings`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8;
/*!50001 CREATE VIEW `v_sport_standings` AS SELECT
 1 AS `tournament_id`,
  1 AS `tournament_sport_id`,
  1 AS `entry_id`,
  1 AS `team_id`,
  1 AS `placement`,
  1 AS `outcome`,
  1 AS `overall_points`,
  1 AS `gold`,
  1 AS `silver`,
  1 AS `bronze` */;
SET character_set_client = @saved_cs_client;

--
-- Table structure for table `venues`
--

DROP TABLE IF EXISTS `venues`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `venues` (
  `venue_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tournament_id` bigint(20) unsigned NOT NULL,
  `name` varchar(160) NOT NULL,
  `address_text` text DEFAULT NULL,
  `map_url` varchar(2048) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`venue_id`),
  UNIQUE KEY `uq_venue_name` (`tournament_id`,`name`),
  UNIQUE KEY `uq_venue_context` (`tournament_id`,`venue_id`),
  CONSTRAINT `fk_venue_tournament` FOREIGN KEY (`tournament_id`) REFERENCES `tournaments` (`tournament_id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`is_active` in (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping routines for database 'sportv3'
--
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `assert_draft_result` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = tis620 */ ;
/*!50003 SET character_set_results = tis620 */ ;
/*!50003 SET collation_connection  = tis620_thai_ci */ ;
DELIMITER ;;
CREATE DEFINER=`root`@`localhost` PROCEDURE `assert_draft_result`(
    IN p_result_id BIGINT UNSIGNED
)
    READS SQL DATA
BEGIN

    DECLARE v_status VARCHAR(20) DEFAULT NULL;

    DECLARE CONTINUE HANDLER FOR NOT FOUND
        SET v_status = NULL;

    SELECT status
    INTO v_status

    FROM match_results

    WHERE result_id = p_result_id

    FOR UPDATE;

    IF v_status IS NULL OR v_status <> 'DRAFT' THEN

        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT =
            'Only draft results can be modified';

    END IF;

END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `assert_sport_active` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = tis620 */ ;
/*!50003 SET character_set_results = tis620 */ ;
/*!50003 SET collation_connection  = tis620_thai_ci */ ;
DELIMITER ;;
CREATE DEFINER=`root`@`localhost` PROCEDURE `assert_sport_active`(
    IN p_tournament_id BIGINT UNSIGNED,
    IN p_tournament_sport_id BIGINT UNSIGNED
)
    READS SQL DATA
BEGIN

    DECLARE v_is_active TINYINT DEFAULT NULL;

    DECLARE CONTINUE HANDLER FOR NOT FOUND
        SET v_is_active = NULL;

    SELECT is_active
    INTO v_is_active

    FROM tournament_sports

    WHERE tournament_id = p_tournament_id
      AND tournament_sport_id = p_tournament_sport_id

    FOR UPDATE;

    IF v_is_active IS NULL OR v_is_active <> 1 THEN

        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT =
            'Tournament sport is inactive or does not exist';

    END IF;

END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Final view structure for view `v_approved_result_lines`
--

/*!50001 DROP VIEW IF EXISTS `v_approved_result_lines`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_unicode_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY INVOKER */
/*!50001 VIEW `v_approved_result_lines` AS select `r`.`tournament_id` AS `tournament_id`,`r`.`tournament_sport_id` AS `tournament_sport_id`,`r`.`match_id` AS `match_id`,`r`.`result_id` AS `result_id`,`m`.`stage_id` AS `stage_id`,`m`.`group_id` AS `group_id`,`m`.`rule_id` AS `rule_id`,`m`.`purpose` AS `purpose`,`p`.`entry_id` AS `entry_id`,`e`.`team_id` AS `team_id`,`l`.`participant_id` AS `participant_id`,`l`.`outcome` AS `outcome`,`l`.`score_value` AS `score_value`,`l`.`placement` AS `placement` from ((((`match_results` `r` join `matches` `m` on(`m`.`match_id` = `r`.`match_id`)) join `result_lines` `l` on(`l`.`result_id` = `r`.`result_id`)) join `match_participants` `p` on(`p`.`participant_id` = `l`.`participant_id`)) join `team_sport_entries` `e` on(`e`.`entry_id` = `p`.`entry_id`)) where `r`.`status` = 'APPROVED' and `m`.`status` <> 'CANCELLED' */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `v_league_standings`
--

/*!50001 DROP VIEW IF EXISTS `v_league_standings`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_unicode_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY INVOKER */
/*!50001 VIEW `v_league_standings` AS select `a`.`tournament_id` AS `tournament_id`,`a`.`tournament_sport_id` AS `tournament_sport_id`,`a`.`stage_id` AS `stage_id`,`a`.`group_id` AS `group_id`,`a`.`entry_id` AS `entry_id`,`a`.`team_id` AS `team_id`,count(0) AS `played`,sum(`a`.`outcome` = 'WIN') AS `wins`,sum(`a`.`outcome` = 'DRAW') AS `draws`,sum(`a`.`outcome` = 'LOSS') AS `losses`,sum(`a`.`outcome` in ('DNS','DNF','DQ')) AS `non_finishes`,sum(case `a`.`outcome` when 'WIN' then `r`.`win_points` when 'DRAW' then `r`.`draw_points` when 'LOSS' then `r`.`loss_points` else 0 end) AS `league_points`,sum(coalesce(`a`.`score_value`,0)) AS `score_total` from (`v_approved_result_lines` `a` join `sport_rules` `r` on(`r`.`rule_id` = `a`.`rule_id`)) where `a`.`purpose` = 'COMPETITION' group by `a`.`tournament_id`,`a`.`tournament_sport_id`,`a`.`stage_id`,`a`.`group_id`,`a`.`entry_id`,`a`.`team_id` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `v_overall_standings`
--

/*!50001 DROP VIEW IF EXISTS `v_overall_standings`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_unicode_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY INVOKER */
/*!50001 VIEW `v_overall_standings` AS select `t`.`tournament_id` AS `tournament_id`,`t`.`team_id` AS `team_id`,`t`.`name` AS `team_name`,coalesce(sum(`s`.`overall_points`),0) AS `total_points`,coalesce(sum(`s`.`gold`),0) AS `gold`,coalesce(sum(`s`.`silver`),0) AS `silver`,coalesce(sum(`s`.`bronze`),0) AS `bronze`,dense_rank() over ( partition by `t`.`tournament_id` order by coalesce(sum(`s`.`overall_points`),0) desc,coalesce(sum(`s`.`gold`),0) desc,coalesce(sum(`s`.`silver`),0) desc,coalesce(sum(`s`.`bronze`),0) desc) AS `overall_rank` from (`teams` `t` left join `v_sport_standings` `s` on(`s`.`tournament_id` = `t`.`tournament_id` and `s`.`team_id` = `t`.`team_id`)) group by `t`.`tournament_id`,`t`.`team_id`,`t`.`name` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `v_public_pr_posts`
--

/*!50001 DROP VIEW IF EXISTS `v_public_pr_posts`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_unicode_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY INVOKER */
/*!50001 VIEW `v_public_pr_posts` AS select `p`.`post_id` AS `post_id`,`p`.`tournament_id` AS `tournament_id`,`p`.`slug` AS `slug`,`p`.`post_type` AS `post_type`,`p`.`title` AS `title`,`p`.`excerpt` AS `excerpt`,`p`.`body` AS `body`,`p`.`publish_at` AS `publish_at`,`p`.`pinned` AS `pinned` from (`pr_posts` `p` join `tournaments` `t` on(`t`.`tournament_id` = `p`.`tournament_id`)) where `p`.`status` in ('PUBLISHED','SCHEDULED') and `p`.`publish_at` is not null and `p`.`publish_at` <= utc_timestamp(6) and `t`.`deleted_at` is null and `t`.`status` in ('PUBLISHED','ONGOING','COMPLETED') */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `v_sport_standings`
--

/*!50001 DROP VIEW IF EXISTS `v_sport_standings`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_unicode_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY INVOKER */
/*!50001 VIEW `v_sport_standings` AS select `a`.`tournament_id` AS `tournament_id`,`a`.`tournament_sport_id` AS `tournament_sport_id`,`a`.`entry_id` AS `entry_id`,`a`.`team_id` AS `team_id`,`a`.`placement` AS `placement`,`a`.`outcome` AS `outcome`,case when `a`.`outcome` in ('DNS','DNF','DQ') then 0 else coalesce(`p`.`points`,0) end AS `overall_points`,`a`.`placement` = 1 and `a`.`outcome` not in ('DNS','DNF','DQ') AS `gold`,`a`.`placement` = 2 and `a`.`outcome` not in ('DNS','DNF','DQ') AS `silver`,`a`.`placement` = 3 and `a`.`outcome` not in ('DNS','DNF','DQ') AS `bronze` from (`v_approved_result_lines` `a` left join `rule_rank_points` `p` on(`p`.`rule_id` = `a`.`rule_id` and `p`.`placement` = `a`.`placement`)) where `a`.`purpose` = 'FINAL_CLASSIFICATION' and exists(select 1 from `classification_evidence` `e` where `e`.`classification_result_id` = `a`.`result_id` limit 1) and !exists(select 1 from (`classification_evidence` `e` join `match_results` `r` on(`r`.`result_id` = `e`.`source_result_id`)) where `e`.`classification_result_id` = `a`.`result_id` and `r`.`status` <> 'APPROVED' limit 1) */;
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

-- Dump completed on 2026-12-07 10:52:48
