SET NAMES utf8mb4;

-- Repair seed names whose UTF-8 bytes were interpreted as TIS-620 on import.
-- Require an exact match so custom names and already corrected names stay intact.
UPDATE sports AS s
JOIN (
    SELECT 'FOOTBALL' AS code, 'ฟุตบอล' AS name_th
    UNION ALL SELECT 'FUTSAL', 'ฟุตซอล'
    UNION ALL SELECT 'VOLLEYBALL', 'วอลเลย์บอล'
    UNION ALL SELECT 'BASKETBALL', 'บาสเกตบอล'
    UNION ALL SELECT 'BADMINTON', 'แบดมินตัน'
    UNION ALL SELECT 'TABLE_TENNIS', 'เทเบิลเทนนิส'
    UNION ALL SELECT 'TAKRAW', 'เซปักตะกร้อ'
    UNION ALL SELECT 'ATHLETICS', 'กรีฑา'
    UNION ALL SELECT 'PETANQUE', 'เปตอง'
    UNION ALL SELECT 'SWIMMING', 'ว่ายน้ำ'
    UNION ALL SELECT 'TENNIS', 'เทนนิส'
    UNION ALL SELECT 'ESPORTS', 'อีสปอร์ต'
    UNION ALL SELECT 'TUG_OF_WAR', 'ชักเย่อ'
    UNION ALL SELECT 'CHESS', 'หมากรุก'
) AS seed ON seed.code = s.code
SET s.name_th = seed.name_th
WHERE CAST(s.name_th AS BINARY) = CAST(
    CONVERT(CONVERT(CAST(seed.name_th AS BINARY) USING tis620) USING utf8mb4)
    AS BINARY
);
