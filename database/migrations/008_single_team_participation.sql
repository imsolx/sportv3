-- ==========================================
-- Migration 008
-- Single Team Participation
--
-- Business Rule:
-- หนึ่งทีมต่อหนึ่งรายการแข่งขัน
--
-- เลือกฐานข้อมูลเป้าหมายในคำสั่ง mysql ก่อนรันไฟล์นี้
-- สำรองข้อมูลและตรวจให้คิวรีต่อไปนี้ไม่คืนแถวก่อนติดตั้ง:
-- SELECT tournament_id, tournament_sport_id, team_id, COUNT(*) AS entries
-- FROM team_sport_entries GROUP BY tournament_id, tournament_sport_id, team_id HAVING COUNT(*) > 1;
-- ALTER TABLE มี implicit commit ให้รันแยกจาก transaction จัดการข้อมูล
-- ==========================================

ALTER TABLE team_sport_entries
ADD UNIQUE KEY uq_single_team_participation (
    tournament_id,
    tournament_sport_id,
    team_id
);
