-- The existing SYSTEM permission system.cms.manage already belongs to SYSTEM_ADMIN.
-- Keep existing publication flags and use media_assets.alt_text for legacy rows.
ALTER TABLE cms_banners
    ADD COLUMN IF NOT EXISTS alt_text VARCHAR(255) NULL AFTER title,
    ADD COLUMN IF NOT EXISTS revision BIGINT UNSIGNED NOT NULL DEFAULT 1,
    ALTER COLUMN is_active SET DEFAULT 0;
