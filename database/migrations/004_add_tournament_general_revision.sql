-- ==================================================
-- Migration: Add Tournament General Revision
-- หน้าที่: รองรับ Optimistic Locking
-- ป้องกันการแก้ไขข้อมูลทั่วไปจากฟอร์มเวอร์ชันเก่า
-- ==================================================

USE sportv3;

ALTER TABLE tournaments

    ADD COLUMN general_revision
        BIGINT UNSIGNED
        NOT NULL
        DEFAULT 1
        AFTER status,

    ADD CONSTRAINT chk_tournaments_general_revision

        CHECK (general_revision >= 1);
