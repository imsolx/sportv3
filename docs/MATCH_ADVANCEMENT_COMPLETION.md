# Match Advancement Management

## ขอบเขต

รองรับ SCORE / KNOCKOUT แบบแพ้คัดออกครั้งเดียว ไม่แบ่งกลุ่ม ใช้สองทีมต่อแมตช์และไม่อนุญาตผลเสมอ รองรับ BYE, สายผู้ชนะ และคู่ชิงอันดับ 3 จากสายผู้แพ้ การส่งทีมจำกัดอยู่ในทัวร์นาเมนท์ กีฬา และ Stage เดียวกัน

## การทำงาน

1. ผู้จัดการโครงการหรือผู้จัดการกีฬาที่ได้รับมอบหมายสร้างสาย จัดตาราง สนาม และผู้บันทึกคะแนนผ่านหน้าจัดการการแข่งขัน
2. การเผยแพร่และเริ่มโครงการตรวจสถานะกีฬา กติกา สนาม เวลา สิทธิ์เจ้าหน้าที่ และช่องแข่งขัน แต่ละช่องต้องมีทีมจริงหรือ Dependency ที่ถูกต้อง แมตช์ต้นทางต้องอยู่ก่อนปลายทางทั้งในลำดับรอบและตารางเวลา ลำดับรอบที่เพิ่มขึ้นเสมอป้องกันวงจร
3. ผู้บันทึกคะแนนที่มีสิทธิ์เปิดแมตช์ที่ได้รับมอบหมายและส่งคะแนน Repository ตรวจว่าทีมทั้งสองครบและตรงกับผลต้นทางที่อนุมัติแล้วเมื่อมี Dependency คำนวณผลแพ้–ชนะจากคะแนน DECIMAL ตามกติกาของแต่ละแมตช์
4. ผู้จัดการโครงการที่มีสิทธิ์ตรวจผลอนุมัติ Revision ล่าสุด หลังจากล็อกทัวร์นาเมนท์ ตรวจบทบาท สถานะ เวอร์ชัน และผู้บันทึก ระบบเขียนคำตัดสิน เปลี่ยนผลเป็น APPROVED และปิดแมตช์เป็น FINISHED
5. `MatchAdvancementRepository::applyWithinApproval()` ใช้ PDO และ Transaction เดียวกับการอนุมัติ ตรวจปลายทางทั้งหมดก่อนเพิ่มผู้แข่งขันและเขียน Audit Log เวอร์ชันแมตช์ปลายทางเปลี่ยนเพื่อปฏิเสธฟอร์มเดิม
6. เมื่อเปิดหน้าสายการแข่งขันอีกครั้ง ผู้ใช้เห็นทีม คะแนน สถานะ และผลแพ้–ชนะจากข้อมูลในฐาน รวมถึงลิงก์ไปยังต้นทาง แมตช์สุดท้ายอนุมัติได้โดยมีรายการส่งทีมว่าง

### กฎการแก้ไขผล

- ผล Knockout ที่รอตรวจสอบแก้คะแนนและอนุมัติเป็น Revision ใหม่ได้ผ่านการตรวจทีมและกติกาเดิม การอนุมัติฉบับใหม่นำไปส่งทีมใน Transaction เดียวกัน
- การแก้ฉุกเฉินของผล Knockout ที่อนุมัติแล้วถูกปิดทั้งใน View และ Repository จนกว่าจะมีกลไกย้อนสายและส่งทีมใหม่ครบถ้วน
- ROUND_ROBIN ใช้ขั้นตอนบันทึก ตรวจผล และแก้คะแนนเดิม

### ธุรกรรมและสิทธิ์

ล็อกระดับทัวร์นาเมนท์ก่อนตรวจผู้อนุมัติ กีฬา และแมตช์ การอนุมัติซ้ำจากฟอร์มเก่าถูกปฏิเสธด้วยเวอร์ชัน เมื่อช่องปลายทางมีทีมอื่น ทีมซ้ำ ตารางของทีมชน ปลายทางมีประวัติผล หรือเขียน Audit Log ล้มเหลว การอนุมัติ การปิดแมตช์ และการส่งทีมทั้งหมดถูกย้อนกลับ การเรียกส่งทีมซ้ำสำหรับตำแหน่งที่มีทีมตรงกันไม่มีการเขียนซ้ำ

เส้นทางเว็บยังใช้ Session และ CSRF เดิม ตรวจ Scope ของทัวร์นาเมนท์ กีฬา แมตช์ และ Revision ซ้ำในฐานข้อมูล ผู้อนุมัติต้องมี `tournament.results.review` และไม่ใช่ผู้บันทึกผลรายการนั้น Sport Manager และ Match Official ยังใช้ข้อจำกัดการมอบหมายเดิม

## ฐานข้อมูล

Phase นี้ใช้ Schema เดิม ไม่เพิ่ม Migration และใช้ 011–012 ที่มีอยู่แล้วสำหรับการแก้คะแนนใน Revision ใหม่ ตารางหลัก ได้แก่ `matches`, `match_dependencies`, `match_participants`, `match_results`, `result_lines`, `result_reviews`, `sport_rules`, `competition_stages`, `stage_entries`, `team_sport_entries`, `teams`, `tournaments`, `tournament_sports`, `venues`, ตารางการมอบหมายและสิทธิ์ และ `audit_logs`

## ไฟล์

| เพิ่ม | หน้าที่ |
|---|---|
| `app/Repositories/MatchScoreDependencies.php` | ตรวจผลต้นทางและทีมในช่องปลายทางร่วมกันระหว่างการบันทึกและอนุมัติ |
| `tests/knockout-score-calculator-test.php` | ทดสอบคะแนนและ regression ของ ROUND_ROBIN |
| `tests/knockout-result-repository-test.php` | ทดสอบฐาน MariaDB จริงด้วย Schema จำลองแยก |
| `tests/knockout-advancement-browser-test.cjs` | ทดสอบสายการแข่งขันและการบันทึกจนอนุมัติผ่าน HTTP |

ไฟล์ที่แก้ประกอบด้วย `ScoreCalculator.php`, `TournamentResultRepository.php`, `TournamentResultReviewRepository.php`, `TournamentLifecycleRepository.php`, `TournamentCompetitionRepository.php`, `MatchAdvancementRepository.php`, `result-entry.php`, `competitions.php`, `competition-bracket.php`, `match-advancement-planner-test.php` และ `match-advancement-repository-test.php`

## การทดสอบ

### CLI บนข้อมูลจำลอง

```powershell
$php = 'C:\xampp\php\php.exe'
& $php tests/match-advancement-planner-test.php
& $php tests/match-advancement-repository-test.php
& $php tests/knockout-score-calculator-test.php
& $php tests/standings-acceptance-test.php
& $php tests/competition-plan-test.php

$env:SPORTV3_TEST_CREATE = '1'
$env:SPORTV3_FIXTURE_PASSWORD = 'Fixture-only-2026-pass!'
& $php -d "session.save_path=$env:TEMP" tests/knockout-result-repository-test.php

npm.cmd run build:css
git -c core.whitespace=cr-at-eol diff --check
```

Integration test สร้างฐานชื่อ `sportv3_competition_fixture_...` เอง ใช้โครงสร้างจาก `sportv3` และเพิ่มข้อมูลจำลองเท่านั้น สามารถชี้ไปที่ MariaDB แยกด้วย `SPORTV3_TEST_SERVER` ซึ่งเป็น DSN ที่ไม่มีชื่อฐานข้อมูล

### Browser

ใช้ Schema และหมายเลขแมตช์ `final` ที่ CLI พิมพ์ไว้ รัน Migration 010 กับ **ฐานจำลอง** สำหรับเมนูแจ้งเตือน แล้วเปิด PHP บน loopback ด้วย router สำหรับทดสอบที่ตั้ง `App\Core\Database::$connection` ให้ชี้ไปยัง Schema จำลองก่อน public endpoint ทำงาน ใช้ session save path ที่เขียนได้ ตั้งค่า `SPORTV3_FIXTURE_URL`, `SPORTV3_FIXTURE_PASSWORD`, `SPORTV3_KNOCKOUT_FINAL` และตัวเลือก Playwright/Chrome ตามเครื่องทดสอบ

```powershell
node tests/knockout-advancement-browser-test.cjs
node tests/competition-browser-test.cjs
```

### ตรวจด้วยหน้าจอ

1. สร้าง Knockout สี่ทีมพร้อมคู่ชิงอันดับ 3 แล้วจัดตารางทุกแมตช์ สนาม และมอบหมายผู้บันทึก
2. เผยแพร่และเริ่มโครงการ ตรวจว่าปลายทางมีข้อความรอผู้ชนะหรือผู้แพ้
3. ส่งคะแนนรอบรอง 3–1 และ 2–0 ก่อนอนุมัติ ตรวจว่ารอบชิงยังไม่มีทีมที่ผ่านเข้ารอบ
4. อนุมัติคู่แรก ตรวจว่าทีมเข้ารอบชิงและชิงอันดับ 3 อย่างละหนึ่งทีม และหน้าคะแนนรอบชิงยังเป็นแบบอ่านอย่างเดียว
5. อนุมัติคู่ที่สอง เปิดสายใหม่ ตรวจทั้งสองทีมในแต่ละแมตช์ แล้วบันทึกและอนุมัติรอบชิง
6. ทดสอบสายสามทีม ตรวจชื่อทีมที่ได้ BYE และยืนยันว่าปลายทางเปิดบันทึกได้เมื่อผู้ชนะจากอีกช่องได้รับอนุมัติ

## ผลทดสอบที่รันจริง

| ชุด | ผล |
|---|---|
| Planner, Advancement Repository (mock PDO), Score Calculator, Standings Calculator และ Competition Plan | PASS 94 จาก 94 |
| MariaDB 10.4.32 บน Schema จำลอง | PASS 75 เคส regression เดิม และ 22 เคส Knockout เพิ่มเติม |
| คำขออนุมัติพร้อมกันผ่าน PDO สอง connection | PASS อนุมัติหนึ่งครั้ง อีกคำขอตอบ 409 และมีคำตัดสินอนุมัติเพียงแถวเดียว |
| Playwright + Chrome | PASS 3 กลุ่มสำหรับ Knockout และ 14 กลุ่ม regression ของการแข่งขัน รวม ROUND_ROBIN และการแก้คะแนนฉุกเฉิน |
| PHP lint, JavaScript syntax, Tailwind build, Git whitespace check | PASS |
| หน้าตารางอันดับผ่าน HTTP | BLOCKED ที่ endpoint เดิมซึ่งยังเป็นไฟล์ว่าง ส่วน Calculator ผ่าน |

ใช้ข้อมูลจำลองในทุกการทดสอบที่เขียนฐาน Browser ทดสอบบทบาทและ CSRF ผ่านการล็อกอินจริงใน fixture และข้าม stylesheet ของ Font Awesome CDN ในสภาพแวดล้อมทดสอบ ภาพ Desktop และ Mobile ตรวจผลจริงจาก HTML ที่หน้าแสดง

## Checkpoints

1. `33bd0d3` ตรวจคะแนนและ Dependency ในหน้าบันทึก
2. `544821a` อนุมัติและส่งทีมภายใน Transaction เดียว
3. `640ca30` ตรวจความพร้อมก่อนเผยแพร่และเริ่มแข่ง
4. สายการแข่งขันพร้อมคะแนนจริง ชุดทดสอบปลายทาง และเอกสารนี้

## ข้อจำกัด

ไม่รองรับ Double Elimination, HEATS Advancement, PLACEMENT, SET/ROUND/TIME Advancement, แต้มแยกสำหรับยิงจุดโทษ, การส่งทีมข้าม Stage, การคัดทีมจากตารางอันดับ และการย้อนสายหลังอนุมัติ การยืนยันผลและการส่งทีมผ่านผลคะแนนเป็นเส้นทางเปลี่ยนสถานะแมตช์ของ Phase นี้ ไม่มีคำสั่งเริ่มแมตช์ LIVE ใหม่

หน้าตารางอันดับเป็นงานนอก Phase นี้ Calculator และลิงก์เดิมยังอยู่ ส่วน endpoint `public/tournament-standings.php` เดิมเป็นไฟล์ว่าง จึงยังยืนยันตารางอันดับผ่าน HTTP ไม่ได้
