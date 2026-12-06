
-- หน้าที่: เพิ่มสิทธิ์การสร้างโครงการระดับบัญชี
-- การทำงาน:
-- 1. ปฏิเสธสิทธิ์สร้างโครงการเป็นค่าเริ่มต้น
-- 2. อนุญาตเฉพาะบัญชีระดับ TOURNAMENT
-- 3. ไม่เปลี่ยนแปลง Role ภายในโครงการเดิม

USE sportv3;

ALTER TABLE users

    ADD COLUMN can_create_tournament
        TINYINT(1) UNSIGNED
        NOT NULL DEFAULT 0
        AFTER scope,

    ADD CONSTRAINT chk_users_tournament_creation

        CHECK (
            can_create_tournament IN (0, 1)
            AND (
                can_create_tournament = 0
                OR scope = 'TOURNAMENT'
            )
        );
