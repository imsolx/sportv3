# SPORT V3 CMS Banner Management

## สถานะส่งมอบ

ติดตั้ง Migration 015 ในฐาน `sportv3` แล้วเมื่อวันที่ 10 ธันวาคม 2026 หลังได้รับอนุมัติ สำรองฐานและ Private Storage พร้อมทดสอบกู้คืนในฐานแยกก่อนติดตั้ง การทดสอบเพิ่มและเผยแพร่แบนเนอร์ใช้ fixture สังเคราะห์ ฐานจริงมีแบนเนอร์ 0 รายการหลังติดตั้ง

- Local branch คือ `main` และ HEAD คือ `db7ce24e8107ceb120b74879a30cece689174c68`
- GitHub `main` อยู่ที่ SHA เดียวกัน GitHub Compare ยืนยันว่า identical และ Local `origin/main` ต่างจาก HEAD 0/0 commits การเรียก `git ls-remote` โดยตรงติดข้อจำกัดการเชื่อมต่อของ shell จึงยืนยันผ่าน GitHub connector [GitHub Compare](https://github.com/imsolx/sportv3/compare/db7ce24e8107ceb120b74879a30cece689174c68...main)
- Working tree มี Carousel, public layout และ compiled CSS ที่กำลังพัฒนาอยู่ก่อนแล้ว จึงต่อยอด Carousel และตรวจ CSS build ร่วมกับงานเดิม การแก้ไขเดิมใน `public/tournament-standings.php` และไฟล์ patch สองไฟล์ยังอยู่ใน working tree

## Database preflight

ตรวจ MariaDB `10.4.32` และฐาน `sportv3` ที่ใช้ `utf8mb4_unicode_ci` ทบทวน Structure SQL, Migration 001–014 ตามลำดับ, SQL seed ของชนิดกีฬา และ PHP seed สำหรับ fixture ทัวร์นาเมนท์ ตรวจชื่อคอลัมน์, default, FK, constraint และ index จาก `SHOW CREATE TABLE` ของตารางที่ระบุทั้ง 15 ตาราง

| รายการ | ผล |
| --- | --- |
| CMS | `cms_banners`, `cms_pages` และ `cms_navigation` มีอยู่จริง โครงสร้างตรงกับ dump เมื่อเทียบโดยไม่นับค่าตัวนับ AUTO_INCREMENT และลำดับประกาศคอลัมน์ ฐานจริงมีแบนเนอร์ 0 รายการ |
| Banner และ Media | `cms_banners.asset_id` อ้างอิง `media_assets.asset_id` มี CHECK สำหรับ active และช่วงเวลา `is_active` เดิมมี default เป็น 1 และมี Alt Text ที่ระดับ asset เท่านั้น Asset ยังถูกอ้างอิงได้จากข่าว กีฬา ทีม และโลโก้หรือภาพปกทัวร์นาเมนท์ |
| RBAC | `permissions` และ `role_permissions` ใช้ code กับ scope เป็นคีย์ พบ `system.cms.manage` ใน scope `SYSTEM` ผูกกับ `SYSTEM_ADMIN` เท่านั้น ใช้สิทธิ์นี้ต่อได้โดยไม่เพิ่ม permission หรือ role mapping |
| Audit | `audit_logs` รองรับ actor, before/after JSON และ tournament ที่เป็น NULL ตรวจพบ trigger ห้าม UPDATE/DELETE ของ audit rows |
| Views | พบ `v_public_pr_posts` และ standings views ทั้งสี่รายการ Public website repository ใช้ `PublicPublicationPolicy` กรองทัวร์นาเมนท์ที่ soft-delete เพิ่มจากเงื่อนไขของ view |
| ความต่างของ dump นอกขอบเขต | ฐานจริงมีตาราง `notifications` จาก 010 และ `match_results.corrected_by_staff_id` จาก 011/012 ซึ่ง dump ที่ติดตามใน Git ยังขาด พบ `tournaments.deleted_at` ทั้งในฐานจริงและ dump และพบชื่อกีฬาไทยที่แก้ไขแล้วจากตัวอย่างฟุตบอล ฟุตซอล และวอลเลย์บอล |

Migration ใหม่ [015_add_cms_banner_metadata.sql](../database/migrations/015_add_cms_banner_metadata.sql) เพิ่ม `alt_text` สำหรับคำอธิบายรายแบนเนอร์และ `revision` สำหรับตรวจฟอร์มเก่า พร้อมตั้ง default ของ `is_active` เป็น 0 สำหรับแถวใหม่ ค่า active ของแถวเดิมคงเดิม และหน้าแรกอ่าน Alt Text จาก asset ได้สำหรับแถวเดิม การรัน Migration ซ้ำสองครั้งบน fixture ผ่าน

## Architecture และ workflow

Endpoint จัดการและ Preview ใช้ `bootstrap-cms-banners.php` ประกอบ Controller, Service, Repository และ PDO เดิมผ่าน dependency injection หน้า System Dashboard ใช้ System Layout ร่วมกับ CMS โดยไม่ต้องมี Tournament ID

1. Controller ตรวจ method และใช้ `PermissionMiddleware` ตรวจ Session และสิทธิ์จากฐานข้อมูล ทุก POST ตรวจ CSRF ก่อนส่งข้อมูลเข้า Service
2. Service ตรวจหัวข้อ, Alt Text, HTTPS หรือหน้าสาธารณะที่อนุญาต, ลำดับ และช่วงเวลา เวลาในฟอร์มใช้ Asia/Bangkok และแปลงเป็น UTC ก่อนบันทึก
3. Create เพิ่มภาพและแบนเนอร์สถานะ `INACTIVE` ภายใน transaction เดียวกัน การแก้ไขหรือสลับสถานะล็อกแถวแล้วเทียบ revision ฟอร์มเก่าได้รับ HTTP 409
4. การเปลี่ยนแปลงที่บันทึกสำเร็จเขียน Audit Log พร้อมผู้ดำเนินการและข้อมูลก่อน/หลังภายใน transaction เดียวกัน ใช้ action `system.cms.banner.create`, `system.cms.banner.edit` และ `system.cms.banner.visibility`
5. หน้าแรกใช้เงื่อนไขเผยแพร่เดียวกับ Public Media Endpoint เรียง `sort_order`, `banner_id` และแสดงสูงสุดแปดรายการ เวลาเริ่มรวมตามขอบเขตและเวลาสิ้นสุดตัดออกทันทีเมื่อถึงเวลา สไลด์คงกรอบ 16:9 และครอปจากกึ่งกลางให้เต็มกรอบ ภาพหลักมีขนาดสูงสุดประมาณ 768 × 432 พิกเซลบนเดสก์ท็อป และลดลงตามพื้นที่บนหน้าจอที่แคบหรือเตี้ย ภาพตัวอย่างใน CMS ใช้การจัดภาพแบบเดียวกัน

### Security controls

- RBAC ตรวจสถานะบัญชีและสิทธิ์ระดับ SYSTEM ผ่านโค้ดเดิมในทุกคำขอจัดการและ Preview การถอนสิทธิ์และระงับบัญชีมีผลกับคำขอถัดไป
- Upload ใช้ HTTP upload validation, Fileinfo, GD decode/encode และขนาดไฟล์จริง รองรับ JPG, PNG และ WebP ขนาดไม่เกิน 5 MB จำกัด 4,096 พิกเซลต่อด้านและ 12 ล้านพิกเซลต่อภาพ ขนาดแนะนำคือ 1920 × 1080 พิกเซล ภาพขนาดอื่นใช้ได้เมื่อผู้ดูแลยืนยันก่อนบันทึก
- จัดเก็บใน Private Storage ด้วยชื่อสุ่ม `cms/banner-<32 hex>.<ext>` และ exclusive file creation ตรวจ real path ก่อนเปิดภาพ และตรวจ storage directory ก่อนเขียนหรือล้างไฟล์
- Public endpoint ใช้ Banner ID ที่สัมพันธ์กับแถวที่เผยแพร่แล้ว Admin Preview เป็นเส้นทางแยกและใช้ Permission Guard ทั้งสองเส้นทางส่งภาพแบบ no-store และ nosniff
- URL ใช้ตัวตรวจเดียวกันตอนบันทึกและตอน render รองรับลิงก์ HTTPS ภายนอกและ route ภายในจาก public navigation ที่เปิดใช้งานแล้ว ปฏิเสธ URL scheme ที่ไม่รองรับ, credentials ใน URL, ลิงก์แบบ protocol-relative, URL absolute ของ host ปัจจุบัน และเส้นทางไปยัง endpoint หลังบ้าน
- เมื่อ DB เขียนไม่สำเร็จ ระบบล้างเฉพาะรูปใหม่หลังยืนยัน rollback รูปเดิมและ media row เดิมถูกเก็บไว้เพื่อรักษาประวัติและรองรับการอ้างอิงจากตารางอื่น

## ไฟล์ใหม่

| ส่วน | ไฟล์ |
| --- | --- |
| HTTP และ bootstrap | `public/system-banners.php`, `public/system-banner-preview.php`, `app/bootstrap-cms-banners.php`, `app/Controllers/CmsBannerController.php` |
| Service และ repository | `app/Services/CmsBannerService.php`, `app/Services/BannerTargetUrl.php`, `app/Repositories/CmsBannerRepository.php` |
| Admin UI | `app/Views/layouts/system.php`, `app/Views/system/banners.php`, `public/assets/js/system-banners.js` |
| Database | `database/migrations/015_add_cms_banner_metadata.sql` |
| Automated tests | `tests/cms-banner-fixture.php`, `tests/cms-banner-http-test.php`, `tests/cms-banner-browser-test.cjs` |
| Handover | `docs/CMS_BANNER_MANAGEMENT_COMPLETION.md` |

## ไฟล์ที่แก้ไข

- `app/Services/MediaUploadService.php` และ `app/Services/PublicMediaService.php` เพิ่มการรองรับรูป CMS และตรวจ storage path
- `app/Repositories/PublicWebsiteRepository.php` อ่าน Alt Text ของแบนเนอร์และรองรับค่าเดิมจาก asset
- `public/system-dashboard.php` และ `app/Views/system/dashboard.php` เชื่อมหน้า CMS ตามสิทธิ์ และใช้ System Layout
- `app/Views/components/public-featured.php` และ `public/assets/js/public-home.js` ต่อยอด Carousel ที่เดิมยัง untracked ใช้ URL validation ร่วมกัน แสดง Alt Text และปุ่มควบคุมที่อ่านได้แม้โหลด icon font ไม่สำเร็จ
- `app/Views/layouts/public.php` และ `public/assets/css/public-layout.css` ปรับ whitespace และขนาดตัวควบคุมบน public layout เดิม `public/assets/css/styles.css` อัปเดตจาก CSS build
- `app/Services/PublicWebsiteService.php` และ `app/Views/public/home.php` มีการเรียกแปดแบนเนอร์และเชื่อม Carousel ตั้งแต่ก่อนเริ่มงานแล้ว

## ผลทดสอบ

| ชุด | ผลจริง |
| --- | --- |
| Database และ Migration | **PASS** สร้าง fixture เฉพาะ schema และข้อมูลสังเคราะห์ ใช้ Migration ซ้ำสองครั้งและตรวจ default = 0 |
| HTTP authorization | **PASS** System Admin, Guest, Tournament Admin, สิทธิ์ถูกถอน, บัญชีถูกระงับ, method guard, CSRF และ GET ไม่แก้ข้อมูล |
| HTTP media | **PASS** JPG/PNG/WebP, เกิน 5 MB, MIME ปลอม, ภาพเสีย, การยืนยันภาพขนาดต่างจากที่แนะนำ, path traversal, Admin Preview, Public Media publication gate และการปฏิเสธ Asset ID แบบทั่วไป |
| Storage links | **PASS** ทดสอบ Windows directory junction ไปยังไฟล์ภาพ และยืนยันว่า reader ปฏิเสธ **SKIP** การสร้าง file symlink ผ่าน PHP ติดสิทธิ์ของเครื่อง |
| Lifecycle | **PASS** เพิ่ม แก้ เปลี่ยนภาพ ลำดับ เปิดและปิด ตั้งเวลาและหมดเวลา เก็บ UTC, Audit Log, rollback หลังบังคับให้ insert audit ล้มเหลว และการแก้ไขพร้อมกันที่ได้รับ HTTP 409 หลัง writer แรก commit |
| Public integration | **PASS** HTTP ทดสอบ 0/1/2/3 และเพดาน 8 รายการ รวมทั้ง Alt Text และตรวจ Target URL ซ้ำตอน render |
| Chrome / Playwright | **PASS** ทดสอบ Chrome headless ที่ 1440×900 และ 390×844 ตรวจหน้าและการโต้ตอบ เพิ่มแบนเนอร์ผ่าน dialog, preview, ESC และการคืน focus, Edit, Confirm และ Publish ทดสอบ Carousel 0/1/2/3, 5 วินาที, arrows, dots, pause/play, hover/focus, reduced motion, image fallback, no JS และ mobile overflow ใช้ Playwright ที่มีอยู่แล้วในเครื่องเมื่อไม่มีสกิล Browser สำหรับ Playwright runtime ใน session นี้ |
| Regression | **PASS** HTTP login, RBAC, Tournament Management, อัปโหลดและส่งภาพ tournament logo/cover, soft delete และชื่อกีฬาภาษาไทย Smoke tests ของ public layout 9/9 และ public navigation 14/14 |
| Static checks | **PASS** PHP Lint, JavaScript syntax, `npm run build:css` และ `git -c core.whitespace=cr-at-eol diff --check` **FAIL** `git diff --check` แบบ default รายงาน CRLF ในไฟล์ที่เก็บ CRLF ใน Git เป็น trailing whitespace |
| Backup และ restore | **PASS** กู้คืนข้อมูลใน schema แยกและเทียบจำนวนแถวครบ 41 ตาราง พร้อม 5 views, 49 triggers และ 2 procedures ตรวจ SHA-256 ของไฟล์ Private Storage ครบ 18 ไฟล์ และทดสอบ Migration 015 บน schema ที่กู้คืน |
| ฐานจริงหลังติดตั้ง | **PASS** พบ `alt_text` และ `revision` ตาม Migration 015 ค่าเริ่มต้น `is_active = 0` ตรวจ permission และ query สำหรับรายการ, Preview และหน้าแรกด้วย transaction แบบ read-only |
| Local Apache | **PASS** หน้าแรก HTTP 200 พร้อม empty state, Guest ที่เปิดหน้าจัดการและ Preview ถูกส่งไปหน้า Login และรูปแบนเนอร์ที่ไม่มีอยู่ตอบ HTTP 404 **SKIP** การลงชื่อเข้าใช้และอัปโหลดบนฐานจริง ขั้นตอนนี้ทดสอบด้วยบัญชีสังเคราะห์ใน fixture |

### รันทดสอบซ้ำ

ใช้ PowerShell จาก root ของโปรเจกต์ Fixture สร้างฐานชื่อ `sportv3_cms_fixture_*` และ deployment ใน Temp ให้รัน HTTP suite บน fixture ใหม่ก่อน browser suite

```powershell
$env:SPORTV3_CMS_TEST_CREATE = '1'
$env:SPORTV3_CMS_FIXTURE = & C:/xampp/php/php.exe tests/cms-banner-fixture.php
$env:SPORTV3_CMS_URL = 'http://127.0.0.1:8794'
$fixture = $env:SPORTV3_CMS_FIXTURE
& C:/xampp/php/php.exe -d "session.save_path=$fixture/sessions" -d "upload_tmp_dir=$fixture/uploads" -d upload_max_filesize=6M -d post_max_size=8M -S 127.0.0.1:8794 -t "$fixture/public"
```

ใช้ค่า fixture และ URL เดิมใน shell ที่สอง แล้วรัน `C:/xampp/php/php.exe tests/cms-banner-http-test.php` และ `node tests/cms-banner-browser-test.cjs` ตั้ง `SPORTV3_PLAYWRIGHT_MODULE` และ `SPORTV3_CHROME_PATH` เมื่อใช้ Playwright และ Chrome ที่ติดตั้งไว้นอกโปรเจกต์ ตัวทดสอบบันทึกภาพหน้าจอ desktop, mobile และ dialog ใน Temp ของ fixture

หลังจบการทดสอบปิด PHP development servers แล้ว เก็บ schema สังเคราะห์และ Temp ของ fixture ไว้สำหรับตรวจผลย้อนหลัง

## วิธีใช้บน Local Apache

1. เข้าระบบด้วย System Admin แล้วเปิด [จัดการแบนเนอร์](http://localhost/sport_v3/public/system-banners.php) จาก System Dashboard ได้เช่นกัน
2. เลือก **เพิ่มแบนเนอร์** กรอกหัวข้อและคำอธิบายภาพ เลือกภาพและตรวจตัวอย่างก่อนบันทึก ขนาดแนะนำคือ 1920 × 1080 พิกเซล หากใช้ภาพขนาดอื่น ให้ยืนยันในกล่องข้อความ กำหนด URL, ลำดับ และช่วงเวลาได้ตามต้องการ
3. เปิดเมนู **⋯** เลือก **เปิดเผยแพร่** และยืนยัน สถานะจะเป็น **เผยแพร่แล้ว**, **ตั้งเวลา** หรือ **หมดเวลา** ตามช่วงที่บันทึก
4. เปิด [หน้าแรกสาธารณะ](http://localhost/sport_v3/public/index.php) ในหน้าต่างที่ยังไม่ได้เข้าสู่ระบบและตรวจภาพ ลำดับ และลิงก์

## Backup และ rollback

Backup เก็บในโฟลเดอร์ `sportv3-cms015-backup-*` ภายใต้ Temp ของผู้ใช้ นอก web root โดยจำกัดสิทธิ์ของไดเรกทอรี ภายในมี `sportv3.sql`, SHA-256, สำเนา Private Storage พร้อม manifest และ snapshot ของ working tree ก่อนเปลี่ยน schema

1. ตรวจ SHA-256 ของ dump แล้วกู้คืนไปที่ `sportv3_cms_restore_a0a802c8` จำนวนแถวและ database objects ตรงกับฐานจริง ก่อนทดสอบ Migration บนสำเนาที่กู้คืน
2. ใช้ Migration 015 กับฐานจริงหลังการทดสอบ สำเนา SQL ยังคงเก็บ schema ก่อน Migration และตรวจ `alt_text`, default `revision = 1`, default `is_active = 0` และ RBAC บนฐานจริงแล้ว
3. หากต้องย้อนการใช้งาน CMS ให้ย้อนเฉพาะ source changes ของ CMS โดยรักษาการแก้ไขอื่นใน working tree โค้ดก่อน CMS รองรับคอลัมน์ที่เพิ่มไว้ เก็บแถวและไฟล์ที่สร้างระหว่างใช้งานไว้
4. หากต้องคืน schema เดิมแบบครบถ้วน ให้สำรองฐานและ Private Storage ปัจจุบันก่อน แล้วกู้คืน dump ก่อน Migration ไปยัง schema แยกเพื่อเทียบข้อมูลที่เกิดหลัง backup ก่อนสลับใช้งาน `ALTER TABLE` ของ MariaDB มี implicit commit

## Known issues และงานที่รอ

- ฐานจริงพร้อมรับแบนเนอร์รายการแรก ขั้นตอนอัปโหลดและเผยแพร่ผ่านบัญชี System Admin ยืนยันบน fixture แล้ว
- การเก็บไฟล์เก่าเป็นไปตามข้อกำหนดการรักษาประวัติ การเก็บกวาด asset ที่ไม่มีการอ้างอิงและการลบแบนเนอร์ถาวรอยู่นอกขอบเขต
- ความแตกต่างของ dump สำหรับ notifications และผลการแข่งขันบันทึกไว้เพื่อส่งต่อ งานข่าว, Hall of Fame, ลงทะเบียนนักกีฬา, Knockout และ Standings อยู่นอกขอบเขต

## Git diff --stat

ผลรวมของ tracked working tree ณ เวลาส่งมอบ รวมการเปลี่ยนแปลงที่มีอยู่ก่อนเริ่ม CMS ไฟล์ untracked แสดงในรายการไฟล์ข้างต้น

```text
 app/Repositories/PublicWebsiteRepository.php |   8 +-
 app/Services/MediaUploadService.php          | 101 ++++-
 app/Services/PublicMediaService.php          |   1 +
 app/Services/PublicWebsiteService.php        |   2 +-
 app/Views/layouts/public.php                 |  15 +-
 app/Views/public/home.php                    |  64 +--
 app/Views/system/dashboard.php               |  31 +-
 public/assets/css/public-layout.css          | 582 ++++++++++++++++++++++++---
 public/assets/css/styles.css                 |   2 +-
 public/system-dashboard.php                  |   7 +-
 public/tournament-standings.php              | 159 ++++++++
 11 files changed, 796 insertions(+), 176 deletions(-)
```
