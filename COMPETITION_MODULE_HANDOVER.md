# ส่งมอบโมดูลจัดการแข่งขัน Sport V3

## สรุปและฐานอ้างอิง

โค้ดเริ่มจาก `main` ใน `C:\xampp\htdocs\sport_v3` ที่ commit `9cf8890` ใช้ PHP 8.0.30 / PDO, MariaDB 10.4.32, Tailwind CSS 4 และ Vanilla JavaScript ผลทดสอบการเขียนข้อมูลมาจากฐานข้อมูลจำลอง `sportv3_competition_fixture_*` ที่สร้างด้วย schema จริงและข้อมูลสมมติ

### รูปแบบและขั้นตอนใช้งาน

1. เปิด **จัดการการแข่งขัน** แล้วเลือกรายการกีฬา ต้องมีทีมที่ยืนยันแล้วอย่างน้อยสองทีมและมีกติกาปัจจุบัน
2. กด **สร้างการแข่งขัน** เลือก **พบกันหมด**, **แบ่งกลุ่ม**, **แพ้คัดออก** หรือ **แบ่งชุดแข่งขัน** แล้วค้นหาและเลือกทีม
3. กำหนดแผนตามรูปแบบ การแบ่งกลุ่มและการจัดคู่เป็นคนละตัวเลือก จัดคู่เองได้โดยกำหนดรอบย่อย หรือเริ่มจากคู่ที่สร้างอัตโนมัติแล้วแก้ไขได้
4. Knockout รองรับลำดับทีมวางแบบต่อเนื่องจาก Seed 1 การจัดอัตโนมัติ การสุ่ม และการเลือกตำแหน่งในสายเอง โหมดเลือกตำแหน่งทำหน้าที่กำหนดสายโดยตรง ดู BYE และคู่ชิงอันดับ 3 ใน Preview ช่องว่างทั้งสองฝั่งในคู่เดียวกันจะถูกปฏิเสธ
5. Heat รองรับ 1–16 ชุด เลือกจำนวนช่องต่อชุดได้และเว้นช่องได้ การจัดทีมเริ่มจากกระจายอัตโนมัติหรือสุ่ม แล้วสลับตำแหน่งได้ในโหมด Manual
6. ตรวจตัวอย่าง กดย้อนกลับได้ แล้วกดยืนยันก่อนสร้างข้อมูล หากต้องจัดรอบร่างใหม่ให้เปิดเมนูสามจุดของรอบเดิมและยืนยันการแทนที่
7. กด **จัดตารางและเจ้าหน้าที่** ที่แถวของแมตช์ รายนามเจ้าหน้าที่อ้างอิงจากการมอบหมายในรายการกีฬานั้น ผู้จัดการโครงการเพิ่มสนามได้ในส่วนตาราง
8. เจ้าหน้าที่เปิด **แมตช์ที่ได้รับมอบหมาย** จากเมนูเดิมเพื่อดูเวลา สนาม และทีมที่ทราบแล้ว

### สถาปัตยกรรมและกฎ

`public/tournament-competitions.php` รับคำขอ ใช้ CSRF แล้วส่งต่อ Service และ Repository เดิม `CompetitionPlan` สร้างแผนแบบไม่เขียนฐานข้อมูล ส่วน `CompetitionMatchOperations` ดูแลตาราง สนาม และการมอบหมาย โดยใช้ transaction และ authorization ของ Repository เดิม

- การบันทึกตรวจสถานะทีม, `team_id`, scope และ Rule Version ซ้ำภายใน transaction แผน Round Robin ตรวจคู่ซ้ำโดยไม่นับลำดับฝั่ง และตรวจทีมลงแข่งซ้ำในรอบย่อย
- Knockout เก็บผู้เข้าแข่งขันจริงใน `match_participants` และช่องรอผู้ชนะหรือผู้แพ้ใน `match_dependencies` โดยชี้จากคู่ก่อนหน้าไปคู่ถัดไป ไม่มีทีมจำลองสำหรับ BYE/TBD ลำดับทีมวางและ BYE เก็บใน Audit Log ของรอบ โครงสร้างนี้ใช้กติกาที่เลือกโดยไม่ผูก Scoring Mode กับรูปแบบการจัดสาย
- ตารางใช้เวลาท้องถิ่นของทัวร์นาเมนท์และจัดเก็บ UTC ตรวจช่วงวัน เวลาทับกันของสนาม ทีมและเจ้าหน้าที่ข้ามรายการภายในทัวร์นาเมนท์เดียวกัน รวมถึงลำดับเวลา Dependency ท้ายเกม Knockout ที่ยังไม่ทราบทีมต้องตรวจความขัดแย้งซ้ำเมื่อทราบทีมจริง
- การเขียนข้อมูลล็อกแถวทัวร์นาเมนท์ก่อนตรวจความขัดแย้ง การแก้แมตช์ตรวจ `updated_at` การจัดใหม่และลบทำได้เมื่อแมตช์เป็นร่างและไม่มีผล ตาราง เจ้าหน้าที่ หรือ Dependency ภายนอกรอบ Dependency ภายในรอบลบพร้อมแผนได้ใน transaction เดียว Audit Log เดิมยังอยู่
- รองรับช่วงที่ระบบเดิมอนุญาตให้จัดเตรียม คือทัวร์นาเมนท์ `DRAFT` และกีฬาที่เปิดใช้งานในสถานะ `PREPARING` แมตช์ที่จัดตารางจะเป็น `SCHEDULED` และกลับเป็น `DRAFT` เมื่อยกเลิกตาราง

| สิทธิ์เดิม | ขอบเขต |
| --- | --- |
| OPERATION_ADMIN + competition.manage | จัดแผน ตาราง และเจ้าหน้าที่ทุกกีฬาในทัวร์นาเมนท์ที่รับผิดชอบ เพิ่มสนามได้ |
| SPORT_MANAGER + competition.manage | จัดแผน ตาราง และเจ้าหน้าที่ของกีฬาที่ได้รับมอบหมายหน้าที่ MANAGER |
| MATCH_OFFICIAL + results.write | อ่านเฉพาะแมตช์ที่ได้รับมอบหมายภายในทัวร์นาเมนท์ ใช้หน้าที่ตามข้อมูลเดิม |
| PUBLIC_RELATION และผู้ใช้ทั่วไป | ไม่มีสิทธิ์เข้าถึงการจัดการแข่งขัน |

### ฐานข้อมูลและ Migration 008

ใช้ตารางรอบ กลุ่ม แมตช์ ผู้เข้าแข่งขัน สนาม และเจ้าหน้าที่เดิม ฟีเจอร์ที่เพิ่มไม่ต้องใช้ DDL ใหม่ การตรวจฐานจริงแบบอ่านอย่างเดียวพบ `uq_single_team_participation` **ยังไม่ติดตั้ง** และมีทีมซ้ำดังนี้

| ทัวร์นาเมนท์ | ทีม | รายการกีฬา | รายการเข้าร่วม | Dependency |
| --- | --- | --- | ---: | --- |
| 15 | 1 | 9 | 6 | Entry 2–6 แต่ละรายการอ้างถึง 2 รอบ, 1 กลุ่ม และ 1 แมตช์ |
| 15 | 1 | 11 | 10 | Entry 7–16 ยังไม่พบการอ้างถึงจากรอบ กลุ่ม หรือผู้เข้าแข่งขันในแมตช์ |

ขั้นตอนก่อนติดตั้ง Constraint คือสำรองข้อมูล เลือก Entry หลักร่วมกับผู้ดูแล ตรวจผลและ Audit Log ของแมตช์เดิม แล้วจัดทำแผนย้ายหรือเก็บประวัติ ตัดสินใจทีละรอบ เพราะการโยง Entry หลายรายการของทีมเดียวกันเข้าหากันอาจชนคีย์หรือเกิดแมตช์แข่งกับตัวเอง หลังแก้ข้อมูลในฐานทดสอบและได้รับอนุมัติ ให้รันคำสั่งตรวจรายการซ้ำใน `database/migrations/008_single_team_participation.sql` และติดตั้งด้วยฐานเป้าหมายที่ระบุชัดเจนใน CLI โดยรัน `ALTER TABLE` แยกจาก transaction จัดการข้อมูล

### วิธีทดสอบและผล

```powershell
& C:\xampp\php\php.exe tests/competition-plan-test.php
$env:SPORTV3_TEST_CREATE = '1'
& C:\xampp\php\php.exe tests/competition-integration-test.php
npm.cmd run build
git -c core.whitespace=cr-at-eol diff --check
```

Integration test อ่านเฉพาะโครงสร้าง `sportv3` แล้วสร้าง schema จำลองชื่อใหม่พร้อม Foreign Keys, Triggers และ Procedures ที่เกี่ยวข้อง รองรับ `SPORTV3_TEST_SERVER`, `SPORTV3_TEST_USER` และ `SPORTV3_TEST_PASSWORD` ฐานจำลองจะถูกเก็บไว้เพื่อดูผลทดสอบซ้ำ

Browser test ใช้ PHP server บน `127.0.0.1` จากสำเนาโปรเจกต์ที่เปลี่ยน `config/database.php` ให้ชี้ไปยัง schema จำลอง ใช้ `session.save_path` แบบ absolute แยกต่างหาก ตั้ง `SPORTV3_FIXTURE_PASSWORD` ก่อนสร้าง fixture และก่อนทดสอบ Browser ตั้ง `SPORTV3_FIXTURE_URL` เป็น URL ของ PHP server, `SPORTV3_PLAYWRIGHT_MODULE` เป็นตำแหน่ง Playwright หากติดตั้งภายนอกโปรเจกต์ และ `SPORTV3_CHROME_PATH` เป็น path ของ Chrome แล้วรัน `node tests/competition-browser-test.cjs` ใช้ fixture ใหม่ต่อรอบหากรันทดสอบซ้ำเพื่อไม่ให้ตารางจากรอบก่อนทับกัน

| การตรวจ | ผล |
| --- | --- |
| ตัวสร้าง Knockout 2, 3, 4, 5, 6, 8, 10, 16, 17, 32 ทีม, BYE, Seed, ชิงอันดับ 3, Heat, ช่องว่าง และข้อมูลซ้ำ | PASS |
| MariaDB จำลอง: Round Robin คู่/คี่และแบ่งกลุ่ม, Manual, ทีมซ้ำ/ถอนทีม, Rule Version, คำขอซ้ำ, scope, เปลี่ยนชื่อ/ลบ/แทนที่ร่าง, Rollback, เวลา UTC, การชนกันของสนาม ทีมและเจ้าหน้าที่, Dependency และหน้าเจ้าหน้าที่ | PASS |
| Chrome บน fixture: เปิดหน้า, ค้นหาทีม, Manual และแก้คู่, Preview/ย้อนกลับ/ยืนยัน, Knockout แบบสุ่มและ Seed, Heat แบบ Manual, จัดรอบใหม่ผ่านคีย์บอร์ด, จัดตารางและมอบหมาย, Confirmation, หน้าผู้ได้รับมอบหมาย และ malformed POST | PASS |
| Chrome 1440×900 และ Preview สายที่ 390×844 | PASS สำหรับเส้นทางและ viewport ที่ระบุ ไม่มี JavaScript error ของโมดูล เบราว์เซอร์หา favicon ที่รากของเซิร์ฟเวอร์ชั่วคราวไม่พบ |
| PHP lint, JavaScript syntax, Tailwind build และ Git diff check | PASS เมื่อกำหนด `cr-at-eol` สำหรับไฟล์ Sidebar ที่ Git เก็บเป็น CRLF อยู่เดิม |
| ติดตั้ง Unique Constraint บนข้อมูลจริง การทดสอบพร้อมกันหลาย request และการบันทึกลงฐานข้อมูลจริง | NOT TESTED |

### ไฟล์ที่สร้าง

- `app/Services/CompetitionPlan.php`, `app/Repositories/CompetitionMatchOperations.php`
- `app/Views/tournaments/competition-bracket.php`, `app/Views/tournaments/competition-operations.php`, `app/Views/tournaments/assigned-competition-matches.php`
- `public/assets/js/competition-operations.js`
- `tests/competition-plan-test.php`, `tests/competition-integration-test.php`, `tests/competition-browser-test.cjs`
- `COMPETITION_MODULE_HANDOVER.md`

### ไฟล์ที่แก้ไข

- `app/Repositories/TournamentCompetitionRepository.php`, `app/Services/TournamentCompetitionService.php`
- `app/Views/tournaments/competitions.php`, `app/Views/tournaments/competition-wizard.php`, `app/Views/components/dashboard-sidebar.php`
- `public/tournament-competitions.php`, `public/assets/js/competition-wizard.js`, `public/assets/css/styles.css`
- `database/migrations/008_single_team_participation.sql` ระบุให้ใช้ฐานที่เลือกใน CLI แทนการบังคับเลือก `sportv3`

### ข้อจำกัดและงานต่อยอด

- Double Elimination และ Final Classification ยังไม่เปิดให้สร้างจาก Wizard
- Seed เป็นข้อมูลของแผนรอบนี้ใน Audit Log และใช้สร้างสาย `team_sport_entries.seed_no` เดิมยังเป็นข้อมูลในระดับรายการกีฬา
- Bracket แสดงชื่อทีมและสัญลักษณ์ตามสีทีม การโหลดรูปจริงจาก `logo_asset_id` เป็นงานต่อยอด
- Result Management ในอนาคตควรอ่าน `source_outcome` และ `target_slot` จาก `match_dependencies` หลังผลได้รับอนุมัติ ตรวจสิทธิ์และเวลาแข่งขันอีกครั้ง แล้วเพิ่มผู้เข้าร่วมจริงในแมตช์ปลายทางภายใน transaction พร้อมเก็บ Audit Log การเลื่อนรอบ รองรับการแก้ผลเฉพาะเมื่อปลายทางยังไม่มีประวัติที่ต้องรักษา
