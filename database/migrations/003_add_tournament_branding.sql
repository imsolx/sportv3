
-- หน้าที่: เพิ่มข้อมูลภาพลักษณ์ทัวร์นาเมนท์
-- ใช้ media_assets สำหรับอ้างอิงโลโก้และภาพปก

USE sportv3;

ALTER TABLE tournaments

    ADD COLUMN short_name
        VARCHAR(40)
        NULL DEFAULT NULL
        AFTER name,

    ADD COLUMN logo_asset_id
        BIGINT UNSIGNED
        NULL DEFAULT NULL,

    ADD COLUMN cover_asset_id
        BIGINT UNSIGNED
        NULL DEFAULT NULL,

    ADD CONSTRAINT fk_tournaments_logo_asset
        FOREIGN KEY (logo_asset_id)
        REFERENCES media_assets (asset_id)
        ON DELETE RESTRICT,

    ADD CONSTRAINT fk_tournaments_cover_asset
        FOREIGN KEY (cover_asset_id)
        REFERENCES media_assets (asset_id)
        ON DELETE RESTRICT;
