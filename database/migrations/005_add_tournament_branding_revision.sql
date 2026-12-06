-- ==================================================
-- Migration: Add Tournament Branding Revision
-- หน้าที่: ควบคุมเวอร์ชันข้อมูลภาพลักษณ์
-- ป้องกันการเปลี่ยนรูปภาพจากฟอร์มเวอร์ชันเก่า
-- ==================================================

USE sportv3;

ALTER TABLE tournaments

    ADD COLUMN branding_revision
        BIGINT UNSIGNED
        NOT NULL
        DEFAULT 1
        AFTER general_revision,

    ADD CONSTRAINT chk_tournaments_branding_revision
        CHECK (branding_revision >= 1);
