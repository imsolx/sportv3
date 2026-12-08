# คู่มือโครงสร้างโค้ด Sport V3

> สำหรับศึกษาโครงสร้างระบบ ค้นหาไฟล์ และแก้ไขโค้ดด้วยตนเองใน VS Code

## 1. ข้อมูลโปรเจกต์

| รายการ | รายละเอียด |
|---|---|
| ชื่อระบบ | Sport V3 |
| Project Path | `C:\xampp\htdocs\sport_v3` |
| Backend | PHP / PDO |
| Frontend | PHP View, HTML, Tailwind CSS v4, Vanilla JavaScript |
| Database | MariaDB / `sportv3` |
| Environment | XAMPP |
| Local URL | `http://localhost/sport_v3/public/` |
| Repository | [imsolx/sportv3](https://github.com/imsolx/sportv3) |
| Commit อ้างอิง | [`d97eaefb`](https://github.com/imsolx/sportv3/commit/d97eaefb5fc508ed871de262ea000479f65dac2e) |

ระบบใช้แนวทาง Layered Architecture ร่วมกับ MVC โดยแยกส่วนแสดงผล ส่วนควบคุมคำขอ กฎการทำงาน และการเข้าถึงฐานข้อมูลออกจากกัน บางโมดูลมี Controller แยกโดยเฉพาะ ขณะที่บางโมดูลใช้ PHP Endpoint ทำหน้าที่ควบคุมคำขอโดยตรง

---

## 2. โครงสร้างโฟลเดอร์หลัก

```text
sport_v3/
├── app/
│   ├── Controllers/       # ควบคุม HTTP Request และ Response
│   ├── Core/              # Database และ Session
│   ├── Middleware/        # ตัวกลางตรวจสอบคำขอ
│   ├── Presenters/        # เตรียมข้อมูลสำหรับแสดงผล
│   ├── Repositories/      # SQL และการเข้าถึงฐานข้อมูล
│   ├── Services/          # Business Logic และ Validation
│   ├── Support/           # ฟังก์ชันช่วยเหลือ
│   ├── Views/             # HTML/PHP สำหรับแสดงผล
│   │   ├── auth/
│   │   ├── components/
│   │   ├── layouts/
│   │   ├── setup/
│   │   ├── system/
│   │   └── tournaments/
│   ├── bootstrap.php
│   └── bootstrap-*.php
├── config/                # การตั้งค่าระบบ
├── database/
│   ├── migrations/        # การเปลี่ยนแปลง Schema
│   ├── seeds/             # ข้อมูลตั้งต้น
│   └── sportv3-structure.sql
├── public/                # HTTP Endpoint / Web root ที่ตั้งใจใช้
│   ├── assets/
│   │   ├── css/           # CSS ที่ผ่านการ Build
│   │   ├── js/            # JavaScript
│   │   └── fonts/         # ฟอนต์
│   └── *.php
├── resources/             # ทรัพยากรเพิ่มเติม
├── src/                   # CSS ต้นฉบับ
│   ├── input.css
│   └── prompt.css
├── scripts/               # เครื่องมือช่วยงานผ่าน CLI
├── tests/                 # Automated Tests
└── package.json           # คำสั่ง npm และ Dependencies
```

> โครงสร้างนี้แสดงหน้าที่หลักของโฟลเดอร์ ไม่ได้หมายความว่าทุกโฟลเดอร์มีไฟล์ใช้งานในทุกโมดูล

## 3. ต้องการแก้อะไร ให้เปิดไฟล์หรือโฟลเดอร์ไหน

| สิ่งที่ต้องการแก้ | ตำแหน่ง | หน้าที่ |
|---|---|---|
| ข้อความ ปุ่ม ตาราง ฟอร์ม | `app/Views/` | HTML และ Tailwind Classes |
| หน้าตาของ Sidebar | `app/Views/components/dashboard-sidebar.php` | โครงสร้างเมนูด้านซ้าย |
| รายการเมนู Sidebar | `config/navigation.php` | กำหนดเมนูและเงื่อนไขการนำทางร่วมกับ Navigation Service |
| Header | `app/Views/components/dashboard-header.php` | แถบด้านบนในพื้นที่โครงการ |
| Popup | `app/Views/components/dialog.php` | Shared Dialog |
| Popup ยืนยัน | `app/Views/components/confirm-dialog.php` | Shared Confirmation |
| การเปิด/ปิด Popup | `public/assets/js/dialog.js` | พฤติกรรม Dialog |
| Checkbox, การค้นหา, การโต้ตอบ | `public/assets/js/` | Frontend behavior |
| สี ฟอนต์ ขนาด และธีมกลาง | `src/input.css`, `src/prompt.css` | CSS ต้นฉบับ |
| โครงสร้างหน้าเว็บ | `app/Views/layouts/` | Layout กลาง |
| การรับ GET/POST | `public/`, `app/Controllers/` | ควบคุมคำขอและการตอบกลับ |
| เงื่อนไขการทำงาน | `app/Services/` | Business Logic |
| ตรวจสอบสิทธิ์ | `app/Services/`, `app/Repositories/PermissionRepository.php` และ Guard ที่เกี่ยวข้อง | Authorization / Scope |
| อ่าน เพิ่ม แก้ไขข้อมูล | `app/Repositories/` | SQL, Transaction และการเข้าถึงข้อมูล |
| เพิ่มตารางหรือคอลัมน์ | `database/migrations/` | Database Migration |
| ตั้งค่าการเชื่อมฐานข้อมูล | `config/database.php` | PDO Connection |
| การทดสอบ | `tests/`, `scripts/` | Test และ CLI Utilities |

**หลักจำง่าย:** View = หน้าตา, JavaScript = การโต้ตอบ, Service = กฎ, Repository = ฐานข้อมูล

---

## 4. หน้าที่ของแต่ละ Layer

### 4.1 Endpoint — `public/`

ไฟล์ที่ Browser เรียกผ่าน URL เช่น `public/tournament-teams.php` มีหน้าที่รับ Request โหลดระบบพื้นฐาน เรียก Service หรือ Controller และประกอบ View เพื่อส่ง Response

### 4.2 Controller — `app/Controllers/`

จัดการ HTTP Request, Action, CSRF, ข้อผิดพลาด, Redirect และข้อมูลที่ส่งไป View ตัวอย่าง `TournamentStaffController.php` ไม่ใช่ทุกโมดูลที่มี Controller แยก เช่น Team Management ใช้ Endpoint โดยตรง

### 4.3 Service — `app/Services/`

ตรวจสอบข้อมูลและกฎทางธุรกิจ เช่น ผู้ใช้มีสิทธิ์หรือไม่ ทีมพร้อมแข่งขันหรือไม่ จำนวนรายการถูกต้องหรือไม่ แล้วเรียก Repository ตัวอย่าง `TournamentTeamService.php`

### 4.4 Repository — `app/Repositories/`

ติดต่อฐานข้อมูลด้วย PDO และ Prepared Statements รวมถึงตรวจสอบเงื่อนไขสำคัญใน Transaction เช่น ป้องกันทีมซ้ำ ตัวอย่าง `TournamentTeamRepository.php`

### 4.5 View — `app/Views/`

แสดงข้อมูลที่ได้รับด้วย PHP/HTML และ Tailwind CSS ใช้สำหรับจัดตำแหน่งปุ่ม ตาราง ข้อความ และฟอร์ม ไม่ควรเขียน SQL หรือใช้ View เป็นจุดตรวจสอบสิทธิ์เพียงจุดเดียว

### 4.6 Core / Support / Bootstrap

| ไฟล์ | หน้าที่ |
|---|---|
| `app/Core/Database.php` | สร้างและจัดการ PDO Connection กลาง โดยตั้งเวลา session ฐานข้อมูลเป็น UTC |
| `app/Core/Session.php` | จัดการ Session |
| `app/Support/helpers.php` | ฟังก์ชันช่วย เช่น `e()`, `csrf_token()`, `csrf_valid()` |
| `app/bootstrap.php` | กำหนด `BASE_PATH`, Autoload, Helper และเริ่ม Session |
| `app/bootstrap-auth.php` | ประกอบ AuthService กับ AuthRepository |
| `app/bootstrap-tournament-staff.php` | ประกอบ Dependency สำหรับ Staff Management |

---

## 5. เจาะลึก Views

### 5.1 Layouts — `app/Views/layouts/`

| ไฟล์ | หน้าที่ |
|---|---|
| `dashboard.php` | โครงสร้างหน้าจัดการโครงการ |
| `workspace.php` | พื้นที่ทำงานและรายการโครงการ |
| `guest.php` | หน้าสำหรับผู้ที่ยังไม่เข้าสู่ระบบ |

### 5.2 Components — `app/Views/components/`

| ไฟล์ | หน้าที่ |
|---|---|
| `dashboard-header.php` | Header ของ Dashboard |
| `dashboard-sidebar.php` | Sidebar ของ Dashboard |
| `workspace-header.php` | Header ของ Workspace |
| `dialog.php` | Popup กลาง |
| `confirm-dialog.php` | Popup ยืนยัน |
| `form-input.php` | องค์ประกอบฟอร์ม |
| `tournament-card.php` | การ์ดทัวร์นาเมนท์ |
| `image-upload.php` | องค์ประกอบอัปโหลดรูปภาพ |
| `scroll-indicator-script.php` | ส่วนเชื่อมพฤติกรรมแสดงการเลื่อน |

> การแก้ Shared Component อาจส่งผลต่อทุกหน้าที่เรียกใช้ Component นั้น ควรตรวจสอบผลกระทบก่อนแก้

### 5.3 Tournament Views — `app/Views/tournaments/`

| ไฟล์ | หน้าจอ |
|---|---|
| `index.php` | รายการโครงการ |
| `dashboard.php` | ภาพรวมโครงการ |
| `create.php` | สร้างโครงการ |
| `management.php` | จัดการทัวร์นาเมนท์ |
| `branding.php` | จัดการโลโก้และภาพปก |
| `staff.php` | จัดการทีมงาน |
| `sports.php` | จัดการกีฬา |
| `sport-picker.php` | ส่วนเลือกกีฬา |
| `sport-settings.php` | ตั้งค่ากีฬาและกติกา |
| `teams.php` | จัดการทีมแข่งขันและ Tabs |
| `team-matrix.php` | ตารางจัดทีมเข้ากีฬา |
| `competitions.php` | จัดการการแข่งขัน |
| `competition-wizard.php` | Wizard สร้างการแข่งขัน |
| `status.php` | จัดการสถานะโครงการ |

### 5.4 การประกอบหน้าจัดการทีมแข่งขัน

```text
public/tournament-teams.php
│
├── app/Views/components/dashboard-header.php
├── app/Views/components/dashboard-sidebar.php
├── app/Views/tournaments/teams.php
│   └── app/Views/tournaments/team-matrix.php
└── app/Views/layouts/dashboard.php
    └── ประกอบเนื้อหาและองค์ประกอบที่เตรียมไว้เป็นหน้าเว็บ
```

ภาพรวมหน้าจอ:

```text
+------------------------------------------------------+
| dashboard-header.php                                 |
+--------------------+---------------------------------+
|                    | teams.php                       |
| dashboard-         | รายชื่อทีม | จัดทีม | ทีมที่เข้าร่วม |
| sidebar.php        | +-----------------------------+ |
|                    | | team-matrix.php             | |
|                    | | ทีมหลัก   ฟุตบอล             | |
|                    | | ทีม A     [ ]                | |
|                    | +-----------------------------+ |
+--------------------+---------------------------------+
           ทั้งหมดอยู่ใน layouts/dashboard.php
```

---

## 6. ตารางอ้างอิงไฟล์แต่ละโมดูล

ชื่อในคอลัมน์ View อยู่ใต้ `app/Views/tournaments/` ส่วน Service และ Repository อยู่ใต้ `app/Services/` และ `app/Repositories/` ตามลำดับ

| โมดูล | Endpoint ใน `public/` | View | Service | Repository |
|---|---|---|---|---|
| ทัวร์นาเมนท์ | `tournament-management.php` | `management.php` | `TournamentManagementService.php` | `TournamentManagementRepository.php` |
| ทีมงาน | `tournament-staff.php` | `staff.php` | `TournamentStaffService.php` | `TournamentStaffRepository.php` |
| กีฬา | `tournament-sports.php` | `sports.php` | `TournamentSportService.php` | `TournamentSportRepository.php` |
| ทีมแข่งขัน | `tournament-teams.php` | `teams.php`, `team-matrix.php` | `TournamentTeamService.php` | `TournamentTeamRepository.php` |
| การแข่งขัน | `tournament-competitions.php` | `competitions.php`, `competition-wizard.php` | `TournamentCompetitionService.php` | `TournamentCompetitionRepository.php` |
| สถานะโครงการ | `tournament-status.php` | `status.php` | `TournamentStatusService.php` | `TournamentStatusRepository.php` |

ไฟล์เหล่านี้เป็นจุดเริ่มต้นในการไล่โค้ด ไม่ใช่รายการ Dependency ทั้งหมดของแต่ละโมดูล

---

## 7. การเชื่อมต่อ Frontend → Backend → Database

### ตัวอย่าง: กดบันทึกการจัดทีม

```mermaid
flowchart TD
    A[team-matrix.php: เลือก Checkbox] --> B[team-matrix.js: รวบรวมรายการที่เลือก]
    B -->|HTTP POST| C[public/tournament-teams.php]
    C -->|ตรวจ Session และ CSRF| D[TournamentTeamService.php]
    D -->|ตรวจข้อมูลและสิทธิ์| E[TournamentTeamRepository.php]
    E -->|Prepared Statements / Transaction| F[(MariaDB: team_sport_entries)]
    F --> E
    E --> D
    D --> C
    C -->|Redirect / GET| G[แสดงข้อมูลล่าสุดใน View]
```

ลำดับการทำงาน:

1. ผู้ใช้เลือก Checkbox ใน `team-matrix.php`
2. `team-matrix.js` อ่านรายการที่เลือกและจัดข้อมูลเป็น JSON
3. ฟอร์มส่ง `entries_json` และ `entry_count` ผ่าน POST ไปยัง `tournament-teams.php`
4. Endpoint ตรวจสอบ Session, CSRF และเรียก Service
5. `TournamentTeamService::executeBulkEntries()` ตรวจสอบรูปแบบข้อมูลและรายการซ้ำใน Batch
6. `TournamentTeamRepository::addEntriesBatch()` ตรวจสอบเงื่อนไขและบันทึกใน Transaction
7. ข้อมูลถูกบันทึกในตาราง `team_sport_entries`
8. Redirect กลับหน้าเว็บและอ่านข้อมูลล่าสุด

### ตัวอย่าง: เปิดหน้าจัดการทีมงาน

```text
public/tournament-staff.php
    ↓
app/bootstrap-tournament-staff.php
    ↓
app/Controllers/TournamentStaffController.php
    ↓
app/Services/TournamentStaffService.php
    ↓
app/Repositories/TournamentStaffRepository.php
    ↓
MariaDB (users, tournament_staff, roles ฯลฯ)
    ↓
Controller เตรียมข้อมูล → staff.php → Dashboard Layout
```

> Bootstrap ใช้ประกอบ Service และ Repository ให้พร้อมก่อน Controller ทำงาน ไม่ใช่ชั้นที่ประมวลผล Business Logic เอง

---

## 8. CSS และ Tailwind เชื่อมกันอย่างไร

```mermaid
flowchart TD
    A[src/input.css: Design Tokens และ CSS กลาง] --> C[Tailwind Compiler]
    B[PHP Views และ JavaScript: Utility Classes] --> C
    C -->|npm run build| D[public/assets/css/styles.css]
    D --> E[Browser]
```

| ไฟล์ | วิธีใช้งาน |
|---|---|
| `src/input.css` | แก้ธีมกลาง, สี, Typography, Design Tokens |
| `src/prompt.css` | การกำหนดฟอนต์ Prompt |
| `app/Views/**/*.php` | แก้ Tailwind Classes ขององค์ประกอบเฉพาะหน้า |
| `public/assets/css/styles.css` | ไฟล์ผลลัพธ์ที่ Browser โหลด ไม่ควรแก้โดยตรง |
| `package.json` | คำสั่ง Build และ Watch |

เปิด Terminal ใน VS Code:

```powershell
cd C:\xampp\htdocs\sport_v3
npm run dev
```

คำสั่งนี้เปิด Watch Mode ของ Tailwind ให้ Build CSS เมื่อไฟล์ที่เกี่ยวข้องเปลี่ยนแปลง หยุดด้วย `Ctrl + C`

หากต้องการ Build เพียงครั้งเดียว:

```powershell
npm run build
```

หลัง Build หากหน้าจอยังแสดง CSS เก่า ให้กด `Ctrl + F5`

**อย่าแก้ `public/assets/css/styles.css` โดยตรง** เพราะการ Build ครั้งต่อไปจะเขียนทับการแก้ไข

---

## 9. ตัวอย่างจริง: แก้หัวตารางจัดทีมเข้ากีฬา

โจทย์: ต้องการจัดตำแหน่งคำว่า **ฟุตบอล**, **2 ทีม** และ **เลือกทั้งหมด** ให้ดูเป็นระเบียบ โดยไม่เปลี่ยนระบบจัดทีม

### 9.1 ไฟล์ที่ต้องเปิด

```text
C:\xampp\htdocs\sport_v3\app\Views\tournaments\team-matrix.php
```

กด `Ctrl + F` แล้วค้นหา:

```html
<thead
```

หรือ:

```html
data-column-select
```

อ้างอิง GitHub commit `d97eaefb` ส่วนหัวตารางอยู่ประมาณบรรทัด 139–230 (ตำแหน่งอาจเปลี่ยนบน Local)

### 9.2 แยกประเภทการแก้ไข

| สิ่งที่จะเปลี่ยน | ไฟล์ |
|---|---|
| ตำแหน่งชื่อฟุตบอล | `app/Views/tournaments/team-matrix.php` |
| ตำแหน่งจำนวนทีม | `app/Views/tournaments/team-matrix.php` |
| ตำแหน่ง Checkbox เลือกทั้งหมด | `app/Views/tournaments/team-matrix.php` |
| ระยะห่าง ขนาด สี | Tailwind Classes ใน `team-matrix.php` |
| พฤติกรรมเลือกทั้งหมด | `public/assets/js/team-matrix.js` |
| วิธีนับจำนวนทีม | ตรวจ `team-matrix.php` และ `TournamentTeamRepository.php` |
| เงื่อนไขเพิ่มทีม | `TournamentTeamService.php`, `TournamentTeamRepository.php` |

### 9.3 Attribute ที่ต้องรักษา

```php
data-column-select="<?= e($sid) ?>"
```

```html
data-matrix-cell
```

รวมถึง `data-team`, `data-event`, `data-matrix-row`, ชื่อฟิลด์ฟอร์ม และ CSRF Token ที่ JavaScript/Backend ใช้เชื่อมต่อกัน

JavaScript เดิมค้นหาองค์ประกอบผ่าน Selector เช่น:

```javascript
const cells = [...form.querySelectorAll("[data-matrix-cell]")];
const columns = [...form.querySelectorAll("[data-column-select]")];
```

จึงสามารถเปลี่ยน Class และตำแหน่งองค์ประกอบได้ แต่ไม่ควรเปลี่ยน Attribute ที่ระบบพึ่งพาโดยไม่ตรวจ JavaScript ด้วย

### 9.4 แนวทางออกแบบ Header แบบกระชับ

```text
+-------------------------+-------------------------+
| ทีมหลัก                  |      [ ] ฟุตบอล        |
|                         |          2 ทีม          |
+-------------------------+-------------------------+
| ewrere                  | ข้อมูลเดิม 6 รายการ     |
| วิศวกรรมคอมพิวเตอร์       | เข้าร่วมแล้ว            |
+-------------------------+-------------------------+
```

- ใช้ชื่อกีฬาเป็นข้อความหลัก และจำนวนทีมเป็นข้อความรอง
- ใช้ Checkbox ในหัวคอลัมน์แทนข้อความยาว โดยมี `aria-label` และ Tooltip ที่อธิบายว่าเลือกทีมทั้งหมดที่ยังเพิ่มได้
- รักษาเงื่อนไข Disabled เมื่อไม่มีทีมที่สามารถเพิ่มได้
- ไม่เปลี่ยนสถานะหรือปกปิดปัญหาข้อมูลซ้ำเพียงเพื่อปรับ UI

ไม่จำเป็นต้องแก้ Backend หรือ JavaScript หากเปลี่ยนเฉพาะการจัดวางและรักษา Attribute เดิมครบถ้วน

---

## 10. วิธีไล่หาโค้ดด้วย VS Code

| คีย์ลัด | ใช้ทำอะไร |
|---|---|
| `Ctrl + P` | ค้นหาไฟล์จากชื่อ |
| `Ctrl + F` | ค้นหาข้อความในไฟล์ปัจจุบัน |
| `Ctrl + Shift + F` | ค้นหาข้อความทั่วโปรเจกต์ |
| `F12` | ไปยัง Definition เมื่อ Language Extension รองรับ |
| `Shift + F12` | ค้นหา References เมื่อ Language Extension รองรับ |
| `Ctrl + Shift + I` ใน Browser | เปิด Developer Tools (Chrome/Edge) |

ตัวอย่างขั้นตอนเมื่อไม่รู้ว่าปุ่มอยู่ไฟล์ไหน:

1. ค้นหาข้อความบนปุ่มด้วย `Ctrl + Shift + F`
2. เปิดไฟล์ View ที่ตรงกับหน้าจอ
3. ตรวจ `action`, `name`, `data-*` และ JavaScript ที่เกี่ยวข้อง
4. ไล่ไปยัง Endpoint, Controller หรือ Service จากชื่อ Action
5. ตรวจ Repository และตารางฐานข้อมูลเมื่อจำเป็น

---

## 11. วิธีตรวจสอบหลังแก้โค้ด

```powershell
cd C:\xampp\htdocs\sport_v3

# ตรวจ PHP เฉพาะไฟล์ที่แก้
C:\xampp\php\php.exe -l app/Views/tournaments/team-matrix.php

# ตรวจ JavaScript เฉพาะเมื่อแก้ไฟล์นี้
node --check public/assets/js/team-matrix.js

# Build CSS
npm run build

# ตรวจไฟล์ที่เปลี่ยน
git status --short
git diff --check
git diff -- app/Views/tournaments/team-matrix.php
```

จากนั้นเปิดหน้าเดิมและทดลองใช้งานจริง การผ่าน Syntax Check ไม่ได้หมายความว่าระบบผ่าน Functional Test แล้ว และ `git diff` ปกติไม่แสดงเนื้อหาของไฟล์ใหม่ที่ยัง Untracked

### Checklist ก่อนแก้ไข

- [ ] ระบุไฟล์และโมดูลที่จะเปลี่ยน
- [ ] ตรวจว่าเป็น Shared Component หรือ View เฉพาะหน้า
- [ ] รักษา CSRF, Authorization, Scope และ Attribute ที่ใช้เชื่อม JavaScript
- [ ] ไม่แก้ไฟล์ CSS ที่ผ่านการ Build โดยตรง
- [ ] ตรวจผลกระทบต่อฐานข้อมูลก่อนเปลี่ยน SQL
- [ ] ตรวจ Syntax, Build และทดลองใช้งานจริง

---

## 12. หมายเหตุเกี่ยวกับ Staff Invitation Demo

ไฟล์ที่จัดเตรียมแยกสำหรับ Demo ก่อนหน้านี้:

```text
config/staff-invitation-demo.php
app/Services/StaffInvitationService.php
public/staff-invitations.php
public/accept-invitation.php
```

`staff.php` เชื่อมไปยังหน้าสร้างคำเชิญ และหน้าตอบรับคำเชิญใช้ระบบ Login เดิมร่วมกับฐานข้อมูล `invitations`, `users` และ `tournament_staff` ตามแนวทาง Demo

ไฟล์เหล่านี้อาจมีบน Local แต่ยังไม่ปรากฏใน Commit อ้างอิง จึงควรตรวจไฟล์จริงก่อนแก้ไข ไม่ควรสรุปว่า GitHub และ Local เหมือนกันทั้งหมด

---

## 13. สรุปตำแหน่งที่ควรจำ

```text
แก้หน้าตา          → app/Views/
แก้ธีมกลาง         → src/input.css
แก้การโต้ตอบ       → public/assets/js/
แก้เมนู            → config/navigation.php
แก้การรับคำขอ      → public/ หรือ app/Controllers/
แก้กฎการทำงาน      → app/Services/
แก้ SQL            → app/Repositories/
แก้โครงสร้าง DB    → database/migrations/
```

**สำหรับหัวตารางฟุตบอลที่กำลังแก้:** เริ่มจาก `app/Views/tournaments/team-matrix.php` แล้ว Build CSS ใหม่เมื่อเพิ่มหรือเปลี่ยน Tailwind Classes

> ขอบเขตเอกสาร: คู่มือนี้เรียบเรียงจากคำอธิบายโครงสร้างโปรเจกต์และการตรวจ GitHub ในบทสนทนาก่อนหน้า ไม่ได้แก้ Source Code หรือฐานข้อมูล และไม่ได้ตรวจสอบไฟล์ Local บนเครื่องผู้ใช้โดยตรง
