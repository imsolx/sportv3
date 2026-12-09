# SPORT V3 System Admin Workspace

## สถานะและ Preflight

GitHub `main`, Local HEAD และ `origin/main` ตรงกันที่ `36d672f60184447270df0f175ed69c1472d8f309` ก่อนเริ่มงาน ตรวจพบงานยืนยันขนาดภาพแบนเนอร์ งาน Standings และไฟล์ patch ใน working tree จึงเก็บงานเหล่านั้นไว้แล้วเชื่อม CMS กับ workspace ผ่าน Controller และ Layout เท่านั้น งานนี้อยู่ใน Local Working Tree [GitHub checkpoint](https://github.com/imsolx/sportv3/commit/36d672f60184447270df0f175ed69c1472d8f309)

ตรวจ Source Code Guide, Dashboard ของ Operation Admin, Header, Sidebar, Navigation Service, ตัวควบคุม Drawer และ Design Tokens ใน `src/input.css` ก่อนเลือกใช้โครงเดิม

### ฐานข้อมูลจริง

ตรวจ MariaDB `10.4.32` แบบ read-only รวมถึง `SHOW CREATE TABLE` สำหรับ `users`, `tournaments`, `sports`, `cms_banners` และ `audit_logs` ฐานมี Migration 015 และสิทธิ์ระดับระบบ `system.audit.read`, `system.cms.manage`, `system.settings.manage` และ `system.users.manage` สำหรับ `SYSTEM_ADMIN` อยู่แล้ว งานนี้ใช้ Schema เดิม

| รายการ | เงื่อนไข | ผลที่ตรวจบนฐานจริง |
| --- | --- | ---: |
| ผู้ใช้งาน | ทุกบัญชีใน `users` | 36 |
| ทัวร์นาเมนต์ | `deleted_at IS NULL` | 28 |
| ประเภทกีฬา | `is_active = 1` | 19 |
| แบนเนอร์ | สถานะและช่วงเวลาเผยแพร่ รวมถึงชนิดภาพตาม `PublicPublicationPolicy` | 1 |
| กิจกรรมล่าสุด | รายการระดับระบบ `tournament_id IS NULL` เรียงเวลาและ Audit ID ล่าสุด สูงสุด 8 รายการ | 6 |

## Architecture และสิทธิ์

1. Login ใช้ Auth เดิมและส่งบัญชี SYSTEM ไป `system-dashboard.php` Endpoint ภาพรวมเปิดเฉพาะบัญชี SYSTEM ที่ Active และมีสิทธิ์ระดับระบบอย่างน้อยหนึ่งรายการ การคัดกรองมาจาก `users`, `system_user_roles` และ `role_permissions` ทุกคำขอ
2. `SystemDashboardRepository` อ่านตัวเลขจากฐานจริง `system.audit.read` ควบคุมทั้ง query กิจกรรมและเมนูประวัติ ข้อมูลในมุมมองกิจกรรมใช้ชื่อผู้ดำเนินการ, action และวันเวลาไทย
3. `SystemNavigation` กรอง Sidebar และทางลัดด้วยสิทธิ์ชุดเดียวกัน CMS และ Preview ยังตรวจ `system.cms.manage` ของตัวเอง POST ของ CMS และ Logout ใช้ CSRF เดิม
4. `app/Views/layouts/system.php` ประกอบ System Header และ System Sidebar เข้ากับ Dashboard Shell ของ Operation Admin CSS ใช้ Prompt และ Tailwind Tokens เดิม ไอคอน Font Awesome Free 7.3.1 โหลดจากไฟล์ในโปรเจกต์เฉพาะ System Workspace [Font Awesome Free](https://cdnjs.com/libraries/font-awesome) · [License](../public/assets/fonts/fontawesome/LICENSE.txt)

## การใช้งาน

- [ภาพรวมระบบ](http://localhost/sport_v3/public/system-dashboard.php) แสดงตัวเลขสรุป กิจกรรมตามสิทธิ์ และทางลัดตามโมดูลที่เปิด
- เลือก **จัดการเว็บไซต์** ใน Sidebar หรือ **จัดการแบนเนอร์** ในทางลัดเพื่อเปิด [CMS Banner Management](http://localhost/sport_v3/public/system-banners.php)
- Sidebar บนเดสก์ท็อปย่อและขยายได้ โดยเก็บค่าของ System Workspace แยกจากหน้าทัวร์นาเมนต์ บนมือถือใช้ Drawer ที่จำกัดโฟกัสภายในและคืนโฟกัสให้ปุ่มเมนูเมื่อกด Esc เมนูหน้าปัจจุบันมี `aria-current`
- **จัดการผู้ใช้งาน**, **จัดการข้อมูลพื้นฐาน**, **ประวัติการดำเนินงาน** และ **ตั้งค่าระบบ** เป็นรายการ Disabled ตามสิทธิ์และความพร้อมใช้งาน ข้อมูลบัญชีและ Logout อยู่ในเมนูบัญชีบน Header

### Screenshots

ภาพจาก Chrome ด้วยข้อมูลสังเคราะห์ใน fixture

| Desktop 1440 × 900 | Mobile Drawer 390 × 844 |
| --- | --- |
| [ภาพรวมและ Sidebar](screenshots/system-workspace-desktop.png) | [Drawer และสถานะเมนู](screenshots/system-workspace-mobile.png) |

## ไฟล์ที่เกี่ยวข้อง

| ส่วน | ไฟล์ |
| --- | --- |
| Authorization | `app/Middleware/PermissionMiddleware.php`, `app/Repositories/PermissionRepository.php` |
| Dashboard และ Navigation | `public/system-dashboard.php`, `app/Repositories/SystemDashboardRepository.php`, `app/Services/SystemNavigation.php`, `app/Views/system/dashboard.php` |
| Workspace Shell | `app/Views/layouts/system.php`, `app/Views/layouts/dashboard.php`, `app/Views/components/system-header.php`, `app/Views/components/system-sidebar.php`, `public/assets/js/dashboard.js` |
| CMS Integration | `app/Controllers/CmsBannerController.php`, `app/Views/system/banners.php` |
| Styles และ Font Awesome | `public/assets/css/system-icons.css`, `public/assets/css/styles.css`, `public/assets/fonts/fontawesome/fa-solid-900.woff2`, `public/assets/fonts/fontawesome/LICENSE.txt` |
| Automated QA และหลักฐาน | `tests/system-workspace-browser-test.cjs`, เอกสารฉบับนี้ และภาพใน `docs/screenshots/` |

## ผลทดสอบ

| การตรวจ | ผล |
| --- | --- |
| Login และ HTTP | **PASS** System Admin login ไป Dashboard และได้ HTTP 200 ผู้ใช้ Guest ได้ 302 ไปหน้า Login และบัญชี Tournament ได้ 403 สำหรับ Dashboard, CMS และ Preview |
| Permission-based Navigation | **PASS** ถอนสิทธิ์ CMS แล้ว Sidebar และทางลัดหาย พร้อมปฏิเสธ URL โดยตรง ถอนสิทธิ์ Audit แล้วกิจกรรมและเมนูประวัติหาย และถอนสิทธิ์ระบบทั้งหมดแล้ว Dashboard ตอบ 403 |
| Dashboard Data | **PASS** ตรวจจำนวนบัญชี การตัดทัวร์นาเมนต์ soft-delete การกรองชนิดกีฬาที่ปิด การนับแบนเนอร์ที่เผยแพร่ และขอบเขต Audit Log บน fixture ตรวจ query บน MariaDB จริงแบบ read-only แล้ว |
| Desktop และ Mobile | **PASS** Chrome 1440 × 900 และ 390 × 844 ตรวจไอคอนจากไฟล์ local, active menu, ค่าการย่อ Sidebar หลัง reload, Drawer focus trap, Escape, คืน focus, ความกว้างมือถือและการเข้าหน้า CMS |
| CMS Banner Regression | **PASS** HTTP และ Chrome ครอบคลุมการเพิ่ม, แก้ไข, ยืนยันภาพขนาดอื่น, Preview, เผยแพร่, Permission Guard และการแสดงผล Carousel ใช้ชุดทดสอบเดิม |
| Public Website Regression | **PASS** Layout 9/9, Navigation 14/14, หน้าแรกและ Carousel ยังทำงาน และ Header สาธารณะไม่มีลิงก์ Admin/Login |
| Static Checks | **PASS** PHP Lint, JavaScript Syntax, `npm run build:css` และ `git -c core.whitespace=cr-at-eol diff --check` |
| Local Apache | **PASS** หน้าแรก 200 และ Guest เปิด Dashboard ได้ 302 ไปหน้า Login การ login และตรวจ UI ของ System Admin ใช้บัญชีสังเคราะห์บน fixture |

### การรันซ้ำ

ใช้ `tests/cms-banner-fixture.php` สร้าง schema สังเคราะห์บน MariaDB และสำเนาแอปใน Temp ตามขั้นตอนใน [CMS Banner Management](CMS_BANNER_MANAGEMENT_COMPLETION.md#รันทดสอบซ้ำ) จากนั้นใช้ fixture และ URL เดียวกันรันตามลำดับ

```powershell
$env:SPORTV3_PHP_PATH = 'C:/xampp/php/php.exe'
& $env:SPORTV3_PHP_PATH tests/cms-banner-http-test.php
node tests/system-workspace-browser-test.cjs
node tests/cms-banner-browser-test.cjs
```

Playwright ใช้ Chrome ที่ติดตั้งในเครื่อง ระบุ `SPORTV3_PLAYWRIGHT_MODULE` และ `SPORTV3_CHROME_PATH` เมื่อ dependency อยู่ภายนอกโปรเจกต์ ชุดทดสอบ Workspace ใช้แถวที่ CMS HTTP suite สร้างใน fixture และเขียนภาพลง Temp

## Known Issues

- เมนู Disabled ยังรอโมดูลจริง ส่วนประวัติที่เปิดใช้งานตอนนี้คือรายการล่าสุดบน Dashboard
- การทดสอบ CMS ที่สร้าง file symlink ผ่าน PHP ถูกข้ามเพราะสิทธิ์ของ Windows ในเครื่องทดสอบ Path traversal ยังได้รับการทดสอบผ่าน suite เดิม
