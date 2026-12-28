# Sanjivani Placement Portal (TPMS)

![PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)
![Laravel 12](https://img.shields.io/badge/Laravel-12-FF2D20?logo=laravel&logoColor=white)
![PostgreSQL](https://img.shields.io/badge/PostgreSQL-database-4169E1?logo=postgresql&logoColor=white)
![Tailwind CSS 4](https://img.shields.io/badge/Tailwind-4-06B6D4?logo=tailwindcss&logoColor=white)

A Training & Placement Management System for Sanjivani University. It takes a student from roster import and registration, through department-level verification of academic records, to eligibility-checked drive applications, recruitment rounds, and TPO-verified placement records.

Built with **Laravel 12**, **PostgreSQL**, Blade views, and a private document store. The same controllers serve a session-based web portal and a token-based JSON API (`/api/*`, Laravel Sanctum).

## Contents

- [What it does](#what-it-does)
- [Roles](#roles)
- [Tech stack](#tech-stack)
- [Getting started](#getting-started)
- [Configuration](#configuration)
- [Seeded accounts](#seeded-accounts)
- [Artisan commands and scheduler](#artisan-commands-and-scheduler)
- [Project layout](#project-layout)
- [Routes and API](#routes-and-api)
  - [Placement policy](#placement-policy)
  - [Interview scheduling](#interview-scheduling)
- [Data model and guarantees](#data-model-and-guarantees)
- [Document storage](#document-storage)
- [Testing](#testing)
- [Known limitations and roadmap](#known-limitations-and-roadmap)

## What it does

**Student information, with verification**
- Students register only if their university ID is in the imported master list and still unclaimed. Programme, department, division, admission type, and semester come from the roster, never from the form.
- Students maintain a profile, academic records (10th, 12th, Diploma, Semester N), experiences (internships and jobs), and documents (resume, marksheets, certificates).
- Records move through a review lifecycle: `DRAFT → PENDING → VERIFIED` or `REJECTED`. A verified record that is edited creates a new row, and the old one becomes `SUPERSEDED` only after approval. Verified records from past terms are locked until a coordinator unlocks them, and the reason is audited.
- Coordinators can reject with a coded reason (`DATA_MISMATCH`, `UNREADABLE`, `WRONG_DOCUMENT`, `INCOMPLETE`, `INVALID_OR_EXPIRED`, `OTHER`) and can ask a student to re-upload a document.
- Regular and lateral-entry students are both supported (lateral: Diploma required, semesters start at 3, 12th optional).

**Placement drives and recruitment**
- The TPO manages companies and drives (`DRAFT → PUBLISHED → CLOSED` or `CANCELLED`) with eligibility criteria: graduation year, target departments (all of their divisions), and academic thresholds.
- An **eligibility engine** evaluates student × drive using **verified academic values only**, returns a reason for every failed or unverified criterion, and is re-evaluated when a student views a drive and again when they apply. Already-placed students are excluded unless the drive explicitly accepts them.
- Eligible students are notified through a queued job. Students apply (rate-limited) and can withdraw. Applying requires a verified sign-in email, confirmed identity and date of birth, all required academic records verified, and an approved primary resume.
- Students can use **Ready to apply** on the drive list to find open opportunities they can submit now. Each drive shows any unmet thresholds, pending reviews and profile actions with links to the appropriate sections.
- Applications move through stages: `APPLIED → SHORTLISTED → APTITUDE → TECHNICAL → HR → SELECTED → OFFER_RECEIVED → PLACED`, plus `REJECTED` and `WITHDRAWN`. The TPO can change stages one at a time or in bulk for a drive.
- The TPO can preview and schedule interviews. Students see their next interview on the dashboard and the full upcoming schedule in **My applications**.
- The TPO can set a university-wide offer limit, designate dream companies and test a proposed CTC increase before applying a rule.
- Offers become official placements (`OFFERED → PLACED` or `DECLINED`) once the TPO verifies them.
- Drives past their application deadline are closed automatically by an hourly scheduled command.

**Reporting**
- TPO: university-wide dashboard, department, division, and company reports, and CSV exports of students and placements.
- Coordinators: a dashboard, division summary, and CSV exports limited to their own department.

## Roles

| Role | Scope |
|---|---|
| `student` | Own profile, records, documents, notifications, drives, applications, placements |
| `tp_coordinator` | Verification queue, students, drives, applications, and placements for **their own department only** (other departments return 404) |
| `tpo` | University-wide, read access to students; manages companies, drives, applications, placements, reports; imports the master list |
| `system_admin` | Manages programmes, departments, divisions and coordinator accounts, and can import the master list. **Gets no student academic or placement data.** |
| `recruiter` | Job submissions, shortlist recommendations and applicant cards for their own company. Phone, personal email and the resume appear only from `SHORTLISTED` onward (`tpms.recruiter.contact_visible_stages` / `resume_visible_stages`) |
| `hod` | Read-only dashboard for the assigned department |
| `trainer` | Sessions, attendance and private feedback for assigned training batches |

## Hiring, training and career workflows

For companies that only need applicants, use [Share with company](docs/company-sharing.md) from the drive page. HR can verify a mailbox and download the list without creating an account.

Apply pending migrations, including the drive share tables, with `php artisan migrate` after installing locked dependencies and building the assets. Check that every unclaimed roster entry has an institutional email before opening registration. Configure mail, the scheduler and upload scanning as documented below.

Provision staff in a trusted console. The password prompt is hidden. Use an existing department ID for a department head.

```sh
php artisan tpms:staff trainer trainer@example.edu "Training Faculty"
php artisan tpms:staff hod head@example.edu "Department Head" --department=1
```

- **Jobs & shortlists** lets a recruiter submit a proposal and recommend applicants from their own company. In **Hiring review**, the TPO can return proposals with feedback or approve one into a draft. Set target departments and eligibility before publication. Approve a recommendation to change the official stage and release the approved resume. A recommendation alone never unlocks personal information.
- **Hiring review** supports ordered custom rounds and internal scorecards. Use **Applications** to change official stages. A score never rejects a candidate automatically.
- **Training** lets the TPO enrol a department or division by graduation year. The assigned trainer and TPO can schedule workshops, mock interviews and assessments. Attendance opens at the start time. Save each page separately. Students see only their own records. The mean excludes missing scores and the attendance denominator counts marked sessions.
- **Offers & outcomes** lets students respond to current offers. Acceptance leaves the placement awaiting TPO verification. Changing terms before verification clears the acceptance. A decline closes the offer and rejects its linked application. TPOs can still process externally confirmed decisions.
- Students log internship progress against existing experience records. TPOs can review progress and export self-reported destinations by graduation year under **Career outcomes**. The survey is independent of verified placement statistics. **Company follow-ups** records staff interactions and due dates.
- **Head of department** sign-in opens a department-scoped summary with a graduation-year filter.

Use a dedicated empty, migrated PostgreSQL test database for the optional benchmark. Set `TPMS_BENCH_SIZE` to an even number from 400 through 20000 (default 2000), then run `vendor/bin/phpunit tests/Performance/PlacementWorkloadsTest.php`. Mail delivery is faked.

## Tech stack

| Layer | Technology |
|---|---|
| Backend | PHP ^8.2, Laravel ^12.0 |
| Auth | Laravel session auth for the web portal, Laravel Sanctum ^4.3 (token or stateful session) for `/api` |
| Database | PostgreSQL (the migrations rely on CHECK constraints, triggers, partial unique indexes, and `jsonb`) |
| Frontend | Blade templates, Tailwind CSS 4 via Vite 6, and plain JavaScript helpers in `public/js` |
| Queue, cache, session | Database drivers by default |
| File storage | Private Laravel disk (local by default, S3-compatible optional) |
| Tests | PHPUnit ^11.5 |

## Getting started

### Prerequisites

PHP 8.2+ (with `pdo_pgsql` and `fileinfo`), Composer, Node.js and npm, and a running PostgreSQL server.

The interview migration enables the PostgreSQL `btree_gist` extension. If the migration account cannot install extensions, have a database administrator run `CREATE EXTENSION IF NOT EXISTS btree_gist` in the target database first. For an existing installation, run `php artisan migrate` before serving the updated portal.

### Install

```bash
git clone https://github.com/rishihake-21/sanjivani-placement-portal.git
cd sanjivani-placement-portal

composer install
npm install

cp .env.example .env
php artisan key:generate
```

Edit `.env` (see [Configuration](#configuration)). `.env.example` defaults to SQLite, so you must switch it to PostgreSQL before migrating. Then:

```bash
createdb tpms                                   # or create the database however you prefer

php artisan migrate
TPMS_SEED_PASSWORD='choose-a-strong-one' php artisan db:seed
```

### Run

```bash
composer dev
```

This runs the PHP server, a queue listener, the log tailer (Pail), and the Vite dev server together. Open <http://localhost:8000>.

Prefer to run pieces yourself:

```bash
php artisan serve
php artisan queue:work          # sends student placement emails and publishes notices
php artisan schedule:work       # runs reminders and closes expired drives
npm run dev                     # or: npm run build
```

### Import the student roster

Registration is closed until a roster is loaded:

```bash
php artisan tpms:import-master-list roster.csv --batch=2026-odd
```

CSV header:

```
university_id,full_name,institutional_email,program_code,department_code,division_code,admission_type,admission_year,graduation_year,current_semester
```

Older files that use `branch_code` instead of `program_code` and `division_code` are still accepted.

Every row needs an `institutional_email`. Registration only succeeds with that exact address, which is what stops someone who knows a university ID from claiming another student's account. Roster entries imported before this rule without an email cannot be claimed until the file is re-imported with one.

The import is all-or-nothing: if any row fails validation, nothing is imported. The TPO and system admin can also upload the CSV through `POST /api/master-list/import`.

## Configuration

Key `.env` settings:

```dotenv
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=tpms
DB_USERNAME=tpms
DB_PASSWORD=

# Uploaded documents
TPMS_DOCUMENT_DISK=tpms_local       # must be a private disk
TPMS_DOCUMENT_MAX_KB=5120
TPMS_SCAN_UPLOADS=true
TPMS_CLAMAV_BINARY=clamscan

TPMS_INTERVIEW_REMINDER_MINUTES=60
TPMS_VERIFICATION_PRIORITY_HOURS=72

# Required by `php artisan db:seed` (it refuses to run without it)
TPMS_SEED_PASSWORD=

QUEUE_CONNECTION=database
MAIL_MAILER=log                     # switch to a real mailer in production
```

Document rules live in `config/tpms.php`: PDF, JPEG, and PNG only, checked against the **file content** (not the client-supplied name or header), 5 MB by default. Views of someone else's document by `tp_coordinator`, `tpo`, or `hod` are written to the audit log.

### Upload scanning

Install [ClamAV](https://docs.clamav.net/manual/Usage/Scanning.html) on each web server and keep its signature database current with FreshClam. Set `TPMS_CLAMAV_BINARY` to the executable path if `clamscan` is outside the PHP process's PATH. Check that the web service account can read PHP upload temporary files and run the scanner.

All document uploads, including academic proofs, photos, and certificates, are scanned before storage. Uploaded roster CSVs are scanned before import. Detection returns a validation error (422). A scanner error or a 30-second timeout blocks the upload (503). Scanning is mandatory outside local and testing environments. Local development defaults to skipping scans until you set `TPMS_SCAN_UPLOADS=true`. Existing stored files are outside the upload check.

### Security headers

`App\Http\Middleware\SecurityHeaders` runs on every response. It sends `X-Content-Type-Options`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy` and `Permissions-Policy`. Over HTTPS it also sends HSTS for one year. It sets a Content-Security-Policy that allows scripts only from the app's own origin or with the per-request nonce. Any new inline `<script>` needs `nonce="{{ Vite::cspNonce() }}"`. Inline event attributes such as `onclick="..."` are blocked, so bind events with `addEventListener` instead. Responses that set their own policy keep it; for example, document previews keep `sandbox`. Behind a TLS-terminating proxy, configure trusted proxies so `$request->isSecure()` is true.

For production, set `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true` and `TPMS_SCAN_UPLOADS=true`.

## Seeded accounts

`php artisan db:seed` creates 6 programmes, 14 departments with their divisions, demo students, companies and drives, then:

| Account | Email |
|---|---|
| System admin | `admin@tpms.local` |
| TPO | `tpo@tpms.local` |
| Coordinator, one per department | `<programme>-<department>.coordinator@tpms.local`, e.g. `btech-cse.coordinator@tpms.local` |
| Recruiter, one per company | `<first-word-of-company>.recruiter@tpms.local` |
| Demo students | e.g. `arjun.sharma@sanjivani.edu.in` |

All seeded accounts use `TPMS_SEED_PASSWORD`. The seed data is for local development only.

## Artisan commands and scheduler

| Command | Purpose |
|---|---|
| `php artisan tpms:import-master-list {file} {--batch=}` | Import or refresh the student roster from CSV (all-or-nothing) |
| `php artisan tpms:reminders` | Check drive and interview reminders every five minutes, or run once manually |
| `php artisan tpms:close-expired-drives` | Close published drives whose application deadline has passed |

`tpms:close-expired-drives` runs **hourly** (registered in `TpoServiceProvider`, no overlap). In production, add the standard Laravel scheduler cron entry:

```
* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
```

## Project layout

```
app/
  Console/Commands/       master-list import, close expired drives
  Enums/                  Role, ApplicationStage, DriveStatus, PlacementStatus, DocumentStatus, ...
  Http/
    Controllers/
      Student/ Coordinator/ Tpo/ Admin/   API controllers per role
      Web/                                page controllers that render the Blade views
    Middleware/EnsureRole.php             `role:` route middleware
    Requests/ Resources/                  validation and JSON shaping
  Jobs/NotifyEligibleStudents.php
  Models/ Policies/ Notifications/
  Services/               EligibilityEngine, ApplicationService, DriveService, PlacementService,
                          VerificationService, DocumentService, RegistrationService, MasterListImporter, ...
  Support/                stage transition rules, CSV-injection-safe export helper, presenters
config/tpms.php           document storage and audit settings
database/
  migrations/ seeders/ factories/
docs/schema.dbml          schema diagram source (paste into dbdiagram.io)
resources/views/          layouts, components, and student / coordinator / tpo / auth pages
routes/                   web.php, api.php, tpo.php, coordinator.php, recruiter.php, recruiter-web.php
tests/                    Feature tests for each module
```

## Routes and API

The student portal and JSON API use the same drive visibility and readiness checks.

### Student dashboard

Open `/student/dashboard` after signing in as a student. The **Eligible** list contains drives that pass the live application checks. **Shortlisted** counts active recruitment stages, including aptitude, technical and HR rounds. The calendar opens on the next interview in the configured campus timezone. **Ctrl K** or **Command K** opens page shortcuts and drive search.

Bookmarks belong to the signed-in student and appear only while the drive is published and targeted to that student. Saving a drive does not submit an application. Students still review eligibility and consent on the application page.

Run `php artisan migrate` on an existing installation to create the saved drives table and apply pending migrations. Ship `public/student-ui/` with the application. The dashboard uses local Inter and Lora fonts with their licenses, the [university wordmark](https://sanjivani.edu.in/web-assets/img/college-logo.png), and campus artwork from the [January 2026 Sanjivani Times cover](https://sanjivani.edu.in/uploads/copy-1793686663-ISSUE-2---VOL-1---Newsletter-JAN-26.pdf). The company initials come from placement records.

### Endpoints

- **Web (session + CSRF):** pages live under `/student`, `/coordinator`, `/tpo`, and `/admin`. Student profile writes use routes such as `POST /student/x/academic-records`. Drive applications use the authenticated API.
- **API (`/api`, Sanctum):**

| Area | Highlights |
|---|---|
| Auth | `POST /api/auth/register`, `/login`, `/logout` (throttled), `GET /api/me` |
| Student | profile, `academic-records`, `experiences`, `documents`, `notifications`, `drives`, `drives/{id}/apply`, `applications`, `applications/{id}/withdraw`, `placements`, `reupload-requests` |
| Coordinator | `students`, `verification-queue`, approve, reject, and unlock for academic records, approve and reject for experiences and documents, `drives`, `applications`, `placements`, `reupload-requests`, dashboard and CSV reports |
| TPO | `students`, `companies`, `drives` (create, update, publish, close, cancel), `drives/{id}/eligible-students`, `applications` (stage, offer, bulk-stage), `placements` (create, verify, decline), dashboard and reports |
| Admin | `structure`, `programs`, `departments`, `divisions`, `coordinators` (create, update, deactivate, reactivate), `POST /api/master-list/import` (TPO or admin) |
| Files | `GET /api/documents/{uuid}/download` |

Reject requests take `{"reason_code": "...", "reason": "required for OTHER"}`. Run `php artisan route:list` for the full list.

### Student email verification and updates

Student registration sends a [signed verification link](https://laravel.com/docs/12.x/verification). Students can sign in and prepare their profile while verification is pending. Verification is required for the application review page and submission. Existing students with unverified addresses can resend the link from the student portal. API clients can read `user.email_verified` from `GET /api/me` and request a new link with `POST /api/email/verification-notification`. Open the link while signed in to the corresponding student account. Changing the sign-in email clears its verification.

Set `APP_URL` to the public HTTPS portal URL, configure a working mail transport and sender, and keep the queue worker and scheduler running. The local log mailer records messages in the application log. Active students with verified addresses receive email for new drives, interview bookings, changes and cancellations, individual and bulk recruitment stage updates, and rejected submissions. Rejection details stay in the portal.

The scheduler checks open drives in the final 24 hours and upcoming interviews within `TPMS_INTERVIEW_REMINDER_MINUTES` (default 60). Drive reminders use the current eligibility rules and exclude existing applications, locked profiles and opted-out students. Each deadline or interview version gets one in-app reminder per student. The mail worker rechecks time-sensitive reminders before sending.

The coordinator queue prioritises pending primary resumes and academic records blocking applications to relevant drives closing within `TPMS_VERIFICATION_PRIORITY_HOURS` (default 72). The earliest deadline wins. Ties and other submissions follow oldest-first order. Priority is applied before each 100-item limit.

### Password reset

Use **Forgot Password** on the login page to request a reset link for an active account. Links expire after 60 minutes by default. A successful reset revokes existing API tokens and database sessions. With `MAIL_MAILER=log`, Laravel writes reset emails to the local log. Configure a mail transport for delivery to inboxes.

### Student drive readiness

The web filter `/student/drives?ready=1` shows only drives with `can_apply=true`. Both `GET /api/student/drives` and `GET /api/student/drives/{id}` return `can_apply` and a `readiness` object. The API list retains its default scope of eligible drives and existing applications before the deadline. Use `?scope=all` to include unmet criteria for targeted drives.

| Field | Meaning |
|---|---|
| `eligibility.status` | Whether the student meets the drive criteria based on verified records and placement rules |
| `readiness.status` | `READY`, `ACTION_REQUIRED`, `PENDING`, `NOT_ELIGIBLE`, `LOCKED`, `UNAVAILABLE` or `APPLIED` |
| `readiness.profile_blockers` | Required profile sections with their status and the next action or pending review |
| `readiness.reason` | An explanation for a locked profile or unavailable drive, otherwise null |

`APPLIED` means an application already exists. Read `my_application_stage` on the list or `my_application.stage` on the detail endpoint for the current stage, including withdrawal. Readiness is a preview. The server checks again on submission.

`POST /api/student/drives/{id}/apply` requires all three declarations in the request body. Send them only after the student confirms each statement on the review page.

```json
{"declarations":{"eligibility":true,"accuracy":true,"sharing":true}}
```

Missing or declined declarations return HTTP 422 for an otherwise eligible application. The application snapshot records the accepted declarations, their version, the company and the time of acceptance.

### Placement policy

Run `php artisan migrate` before serving the update. The initial setting preserves the existing drive rules. Open **TPO → Placements → Placement policy** to change the rule for all graduation batches. **Test a second offer** evaluates the proposed settings against sample CTC values without saving anything or reading student records.

| Mode | Effect |
|---|---|
| `DRIVE_ONLY` (default) | No campus-wide cap. Each drive controls whether students with verified placements can apply. |
| `ONE_OFFER` | One active offer blocks further applications and offers. |
| `SECOND_OFFER` | A second offer requires a minimum CTC increase or an employer on the dream company list. A third active offer is blocked. |

An active offer is an `OFFERED` or `PLACED` record, including off-campus entries. Declining a pending offer releases that slot. A drive that excludes placed students remains closed to them even if an exception would otherwise apply. Department, academic and profile checks remain in force. Changes preserve existing applications and placement history. Pending offers are checked under the current policy at verification.

- The planner uses the lower end of a drive's CTC range. With a 50% rule, 6.01 LPA requires at least 9.02 LPA. The threshold rounds up to the next 0.01 LPA. The increase requires a positive existing CTC and a known proposed CTC. Dream companies can qualify independently of the package.
- TPMS compares offers in the order they were recorded. When creating an offer, changing either pending CTC or verifying an offer, TPMS checks the actual packages. A student row lock serializes these writes with final application submissions. A rejected change rolls back before any stage changes, audit entries or notices.
- Student drive details explain the result. The same check powers the ready-to-apply filter, eligibility lists, summaries and publication notices. The application snapshot records the university rule version when a limit is active.

| TPO endpoint | Purpose |
|---|---|
| `GET /api/tpo/placement-policy` | Read the saved settings and `version`. |
| `PUT /api/tpo/placement-policy` | Replace settings using the current `version` and `mode`. For `SECOND_OFFER`, supply `min_increase_percent` (whole number from 1 to 1000), `dream_company_ids` (distinct active companies), or both. Stale versions return 409. Changes are audited. |
| `POST /api/tpo/placement-policy/preview` | Send the proposed settings, `company_id`, `current_ctc` and `proposed_ctc` in LPA. Returns `allowed` and `message` for a hypothetical second offer on a drive that accepts placed students. |

### Interview scheduling

Open **TPO → Drives → Interview schedule** on a published or closed drive. Choose a round, the first start time, a duration of 5–240 minutes and a room or HTTPS meeting link. Select up to 50 candidates in interview order. The planner assigns consecutive slots and checks for conflicts at preview and again on confirmation. Previewing sends no notices and reserves no time.

- A shortlisted applicant can be scheduled for aptitude, technical or HR. Once a round is reached, the current and subsequent rounds remain available. Booking an interview leaves the application stage unchanged.
- Each application can have one upcoming booking per round. A student or venue cannot have overlapping slots across drives. Adjacent slots are allowed. Venue matching ignores capitalization and extra spaces. Use one consistent name for each room because aliases are treated as different venues.
- A confirmed batch, its audit entries and its in-app notices are saved together. The TPO can reschedule or cancel future bookings. A withdrawal, rejection, drive cancellation or stage change releases slots that no longer apply. Students receive updates in the portal, including cancellation reasons.
- Enter `starts_at` as `YYYY-MM-DDTHH:mm` in `TPMS_TIMEZONE` (default `Asia/Kolkata`). API responses include UTC times, the campus time zone and a local display label.

| Endpoint | Purpose |
|---|---|
| `GET /api/tpo/drives/{driveId}/interviews` | List upcoming and in-progress interviews with their current versions |
| `POST /api/tpo/drives/{driveId}/interviews/preview` | Check ordered `application_ids`, `round` (`APTITUDE`, `TECHNICAL` or `HR`), `starts_at`, `duration_minutes` and `venue` |
| `POST /api/tpo/drives/{driveId}/interviews` | Confirm the same payload as a single batch |
| `PATCH /api/tpo/interviews/{id}` | Supply the current `version`, `starts_at`, `duration_minutes` and `venue` |
| `POST /api/tpo/interviews/{id}/cancel` | Supply the current `version` and a `reason` visible to the student |
| `GET /api/student/interviews` | List only the signed-in student's upcoming and in-progress interviews |

## Data model and guarantees

Main tables: `programs`, `departments`, `divisions`, `branches` (legacy), `recruiters`, `users`, `student_master_list`, `students`, `academic_records`, `experiences`, `documents`, `coordinators`, `companies`, `placement_drives`, `drive_eligibility`, `drive_departments`, `drive_branches` (legacy), `applications`, `application_status_history`, `interviews`, `placements`, `placement_policies`, `reupload_requests`, `audit_logs`, and `notifications`.

Rules are enforced in the database, not only in PHP validation:

- CHECK constraints for levels, ranges, and statuses
- One `VERIFIED` academic row per (student, level, semester), and one open row per key
- PostgreSQL exclusion constraints prevent concurrent bookings for the same student or venue during overlapping time ranges
- One primary resume per student
- A record can only reference a document belonging to the same student (composite foreign key)
- A coordinator must have a department
- Lateral students cannot be below semester 3
- A `VERIFIED` or `PENDING` row must have its document
- `audit_logs` is append-only (a trigger blocks UPDATE and DELETE)

Eligibility and reports read **only** `VERIFIED` academic data (through `VerifiedAcademicProfileService`). An experience without a certificate is stored as `SELF_DECLARED` and must be shown as unverified.

## Document storage

```
upload ─► DocumentService
           ├─ verifies real content type (finfo), extension, and size; renames to a UUID
           ├─ bytes    ─► private disk : students/{student_id}/{type}/{uuid}.{ext}
           └─ metadata ─► documents table: status, version, sha256, reviewer, reason
download ─► GET .../documents/{uuid}/download ─► DocumentPolicy ─► streamed response (never a public URL)
```

- A re-upload creates a new `documents` row (`version + 1`) and marks the old one `SUPERSEDED`. Files are never deleted.
- If the database write fails after the file is stored, the orphaned file is removed.
- Back up the database and the storage location together. A row without its file is a broken record.

Other security choices: policies limit access to the owner, same-department coordinators, or the TPO; guessing another student's record id returns 404; identity and admission columns are never mass-assignable; registration errors are intentionally generic; registration requires a password of 10+ characters with mixed case and a number; the API login and register endpoints are throttled (6 per minute) and so is applying to a drive (20 per minute).

## Testing

```bash
php artisan test
```

Feature tests cover the student, coordinator, TPO, recruiter, admin and portal-shell modules, using a faked private storage disk. The tests use `RefreshDatabase`, which **wipes the database**, and `phpunit.xml` does not pin a database connection, so they run against whatever `DB_*` settings your environment provides. Point them at a **dedicated PostgreSQL test database** (for example by setting `DB_DATABASE=tpms_test` in the environment), never your development data.

## Upgrading an existing database to the programme hierarchy

The migration `2026_10_20_000001_add_program_department_division_hierarchy` **cannot be rolled back**. Take a backup, restore it into a staging database and run `php artisan migrate` there first. What it does:

- puts every existing department under **B.Tech** and promotes the `CSE-AIML` branch (with its students) to its own **AIML** department, which then needs its own coordinator
- puts every existing student and roster entry into an `Unassigned (migrated records)` division; re-import the roster with `division_code` to assign real divisions
- retargets existing drives from branches to whole departments, so a drive that listed only some branches of a department now covers all of its students

## Known limitations and roadmap

- **S3 / MinIO disk is not configured.** `config/tpms.php` mentions `tpms_s3`, but only `tpms_local` is defined in `config/filesystems.php`. Add the disk (and `composer require league/flysystem-aws-s3-v3`) before setting `TPMS_DOCUMENT_DISK=tpms_s3`.
- CGPA is the printed CGPA of the latest verified semester, or else the mean of SGPAs. Credit-weighted CGPA needs subject credits.
- Corrections to locked records are handled by a coordinator unlock rather than a separate request workflow.
- Training membership uses a snapshot at batch creation. A student who registers later is not automatically enrolled.
- Legacy `branches` / `branch_id` are still kept for old roster files and API clients. A legacy `branch_code` import preserves the current division when the department stays the same. A transfer uses the new department’s default division.
- In System Admin, choose **Add programme** and select 1 to 12 semesters. The API defaults to 8 when omitted. Editing the duration leaves students in their existing semesters.
- Use **Advance semester** to review a programme or one active department. Each confirmation advances one graduation year and current semester by one step, up to the programme limit. When advancing multiple groups for the same year, start with the highest semester so students do not join another group awaiting advancement.
- Advancement updates linked profiles and unclaimed roster entries together. Locked profiles and inconsistent records are excluded. Review any mismatches in the master list. Future CSV imports can reset semesters, so use an up-to-date roster. No automatic promotion or graduation runs.
