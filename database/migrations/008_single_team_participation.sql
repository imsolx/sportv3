-- ==========================================
-- Migration 008
-- Single Team Participation
--
-- Business Rule:
-- หนึ่งทีมต่อหนึ่งรายการแข่งขัน
--
-- ต้องจัดการข้อมูลซ้ำก่อนติดตั้ง
-- ==========================================

USE sportv3;

ALTER TABLE team_sport_entries
ADD UNIQUE KEY uq_single_team_participation (
    tournament_id,
    tournament_sport_id,
    team_id
);