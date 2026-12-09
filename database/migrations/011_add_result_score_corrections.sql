ALTER TABLE match_results
    ADD COLUMN IF NOT EXISTS corrected_by_staff_id BIGINT UNSIGNED NULL,
    ADD CONSTRAINT fk_result_corrector
        FOREIGN KEY IF NOT EXISTS (tournament_id, corrected_by_staff_id)
        REFERENCES tournament_staff (tournament_id, staff_id);

DELIMITER $$

CREATE OR REPLACE TRIGGER trg_result_insert BEFORE INSERT ON match_results FOR EACH ROW
BEGIN
    CALL assert_sport_active(NEW.tournament_id, NEW.tournament_sport_id);
    IF NEW.status <> 'DRAFT' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'New results must start in DRAFT';
    END IF;

    IF NEW.corrected_by_staff_id IS NOT NULL THEN
        IF NOT EXISTS (
            SELECT 1
            FROM tournament_staff s
            JOIN users u ON u.user_id = s.user_id AND u.scope = s.scope
            JOIN role_permissions rp ON rp.role_code = s.role_code AND rp.scope = s.scope
            WHERE s.tournament_id = NEW.tournament_id
              AND s.staff_id = NEW.corrected_by_staff_id
              AND s.staff_id <> NEW.entered_by_staff_id
              AND s.role_code = 'OPERATION_ADMIN' AND s.scope = 'TOURNAMENT'
              AND s.status = 'ACTIVE' AND u.status = 'ACTIVE'
              AND rp.permission_code = 'tournament.results.review'
        ) OR NOT EXISTS (
            SELECT 1
            FROM match_results r
            JOIN result_reviews rv ON rv.result_id = r.result_id
            WHERE r.tournament_id = NEW.tournament_id
              AND r.tournament_sport_id = NEW.tournament_sport_id
              AND r.match_id = NEW.match_id
              AND r.revision_no + 1 = NEW.revision_no
              AND r.entered_by_staff_id = NEW.entered_by_staff_id
              AND r.status = 'REJECTED'
              AND rv.reviewer_staff_id = NEW.corrected_by_staff_id
              AND rv.decision = 'REQUEST_CHANGES'
        ) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Correction requires an authorized reviewer and a returned source revision';
        END IF;
    ELSEIF NOT EXISTS (
        SELECT 1
        FROM tournament_staff s
        JOIN sport_staff_assignments a ON a.tournament_id = s.tournament_id AND a.staff_id = s.staff_id
        WHERE s.tournament_id = NEW.tournament_id AND s.staff_id = NEW.entered_by_staff_id
          AND s.status = 'ACTIVE' AND a.tournament_sport_id = NEW.tournament_sport_id
          AND ((s.role_code = 'SPORT_MANAGER' AND a.duty = 'MANAGER') OR
               (s.role_code = 'MATCH_OFFICIAL' AND a.duty IN ('SCORER', 'REFEREE') AND EXISTS (
                   SELECT 1 FROM match_officials mo WHERE mo.match_id = NEW.match_id
                     AND mo.staff_id = s.staff_id AND mo.duty IN ('SCORER', 'REFEREE')
               )))
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Result author must be an active assigned scorer/referee';
    END IF;
END$$

CREATE OR REPLACE TRIGGER trg_result_corrector_immutable BEFORE UPDATE ON match_results FOR EACH ROW
BEGIN
    IF NOT (NEW.corrected_by_staff_id <=> OLD.corrected_by_staff_id) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Result corrector is immutable';
    END IF;
END$$

DELIMITER ;
