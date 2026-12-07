-- ==========================================
-- Migration 007
-- Restore required stored procedures
-- MariaDB 10.4
-- ==========================================

USE sportv3;

DELIMITER $$


-- ==========================================
-- 1. ตรวจสอบสถานะการใช้งานกีฬา
-- ==========================================

CREATE PROCEDURE IF NOT EXISTS assert_sport_active(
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

END$$


-- ==========================================
-- 2. ตรวจสอบสถานะผลการแข่งขัน
-- ==========================================

CREATE PROCEDURE IF NOT EXISTS assert_draft_result(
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

END$$

DELIMITER ;
