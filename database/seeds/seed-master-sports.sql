-- ข้อมูลเริ่มต้นสำหรับคลังชนิดกีฬาส่วนกลาง
USE sportv3;
SET NAMES utf8mb4;

INSERT INTO sports (code, name_th, name_en)
VALUES
    ('FOOTBALL', 'ฟุตบอล', 'Football'),
    ('FUTSAL', 'ฟุตซอล', 'Futsal'),
    ('VOLLEYBALL', 'วอลเลย์บอล', 'Volleyball'),
    ('BASKETBALL', 'บาสเกตบอล', 'Basketball'),
    ('BADMINTON', 'แบดมินตัน', 'Badminton'),
    ('TABLE_TENNIS', 'เทเบิลเทนนิส', 'Table Tennis'),
    ('TAKRAW', 'เซปักตะกร้อ', 'Sepak Takraw'),
    ('ATHLETICS', 'กรีฑา', 'Athletics'),
    ('PETANQUE', 'เปตอง', 'Petanque'),
    ('SWIMMING', 'ว่ายน้ำ', 'Swimming'),
    ('TENNIS', 'เทนนิส', 'Tennis'),
    ('ESPORTS', 'อีสปอร์ต', 'Esports'),
    ('TUG_OF_WAR', 'ชักเย่อ', 'Tug of War'),
    ('CHESS', 'หมากรุก', 'Chess')
ON DUPLICATE KEY UPDATE sport_id = sport_id;
