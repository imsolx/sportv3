-- Migration 016
-- รองรับข่าวที่ตั้งเวลาและถึงกำหนดเผยแพร่แล้ว
-- ไม่เปลี่ยนข้อมูลภายในตาราง pr_posts

CREATE OR REPLACE
    ALGORITHM = UNDEFINED
    SQL SECURITY INVOKER
VIEW v_public_pr_posts AS

SELECT
    p.post_id,
    p.tournament_id,
    p.slug,
    p.post_type,
    p.title,
    p.excerpt,
    p.body,
    p.publish_at,
    p.pinned

FROM pr_posts AS p

JOIN tournaments AS t
    ON t.tournament_id = p.tournament_id

WHERE p.status IN (
    'PUBLISHED',
    'SCHEDULED'
)

AND p.publish_at IS NOT NULL

AND p.publish_at <= UTC_TIMESTAMP(6)

AND t.deleted_at IS NULL

AND t.status IN (
    'PUBLISHED',
    'ONGOING',
    'COMPLETED'
);