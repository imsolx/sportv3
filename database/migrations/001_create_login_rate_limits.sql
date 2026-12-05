-- หน้าที่: สร้างตารางจำกัดความถี่การเข้าสู่ระบบ
-- การทำงาน: เก็บจำนวนครั้งที่ล้มเหลว ช่วงเวลา และเวลาที่บล็อก
USE sportv3;

SET SESSION time_zone = '+00:00';

CREATE TABLE login_rate_limits (
    bucket_type ENUM('ACCOUNT_IP', 'IP') NOT NULL,

    key_hash BINARY(32) NOT NULL,

    failed_attempts INT UNSIGNED NOT NULL DEFAULT 0,

    window_started_at DATETIME(6)
        NOT NULL DEFAULT CURRENT_TIMESTAMP(6),

    blocked_until DATETIME(6) NULL,

    created_at DATETIME(6)
        NOT NULL DEFAULT CURRENT_TIMESTAMP(6),

    updated_at DATETIME(6)
        NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
        ON UPDATE CURRENT_TIMESTAMP(6),

    PRIMARY KEY (bucket_type, key_hash),

    KEY ix_login_rate_limits_updated (updated_at),

    CONSTRAINT chk_login_rate_limits_block
        CHECK (
            blocked_until IS NULL
            OR blocked_until >= window_started_at
        )
)
ENGINE = InnoDB
DEFAULT CHARSET = utf8mb4
COLLATE = utf8mb4_unicode_ci;