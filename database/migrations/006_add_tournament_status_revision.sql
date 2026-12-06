-- ==================================================
-- Migration: Add Tournament Status Revision
--
-- หน้าที่:
-- ควบคุมเวอร์ชันการเปลี่ยนสถานะทัวร์นาเมนท์
-- รองรับ Optimistic Locking
-- แยกจาก General Revision และ Branding Revision
-- ==================================================

USE sportv3;

ALTER TABLE tournaments

    ADD COLUMN status_revision
        BIGINT UNSIGNED
        NOT NULL
        DEFAULT 1
        AFTER branding_revision,

    ADD CONSTRAINT chk_tournaments_status_revision
        CHECK (status_revision >= 1);
