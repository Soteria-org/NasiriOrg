# Manifest Fellowship Registration & Attendance System
## Complete System Documentation — Handoff Reference

**Purpose of this document:** This is a full technical and functional record of the system as it exists today, written so that another AI assistant (or developer) can pick up the project with zero prior context. It covers what was built, why specific decisions were made, what problems were fixed along the way, and — critically — the next set of updates that still need to be built. Read this in full before touching any code.

**Current hosting:** The system has been migrated off local XAMPP and is now live on **InfinityFree** (free PHP + MySQL hosting with free SSL). It runs over HTTPS, which removes the earlier camera-permission restrictions that existed on plain HTTP. A local XAMPP copy still exists as a backup/development environment.

**Stack:** PHP (procedural, PHP 5.6-compatible syntax — no `match()`, no arrow functions, no short array destructuring shortcuts assumed), MySQL, vanilla JavaScript, no frontend framework. No Composer, no package manager — every file is self-contained and dependency-free except two CDN-loaded libraries (`qrcode.js` for generating QR images, `jsQR`/native `BarcodeDetector` for scanning them).

---

## 1. Who This System Is For

Manifest Fellowship is a university Christian fellowship meeting every **Monday** (not Sunday — this was corrected early on and must stay correct everywhere: labels, session logic, reports). Weekly attendance is roughly 50–60 people. The system is operated by a small registration team on their phones, with one laptop running the admin functions, during a live, sometimes chaotic, check-in window before the session starts.

The person building this (the primary user in this conversation) is a student learning Laravel at university, building this PHP system first as a working prototype, with a long-term plan to migrate to Laravel/Next.js and a proper cloud database. This MD file is the bridge document for that migration or for continued PHP development — whichever path is taken next.

---

## 2. Evolution Summary (v4 → v7b)

This system was not built in one pass. Understanding the evolution matters because several early design choices were deliberately reversed.

| Version | What changed |
|---|---|
| v4 | Original working prototype. Members, attendance, basic admin panel, password stored in a settings table (not hardcoded), CSV exports. |
| v5 | Added QR token column, souls_won table, first attempt at QR check-in and celebration animation. |
| v6 | Added `sessions` table (Option B: admin explicitly opens/closes each Monday), `AttendanceMode` column (in-person vs online), online check-in via Google Meet link, full session history on member profiles. |
| v7 | Fixed Excel report reliability by abandoning a hand-built XLSX writer entirely and switching to plain CSV bundled in a ZIP — this was a deliberate downgrade from "impressive" to "reliable," because XLSX built by hand corrupted on desktop Excel even though it opened fine on mobile. **Do not reintroduce a hand-rolled XLSX writer.** If real `.xlsx` is wanted later, use a proper library (PhpSpreadsheet) rather than hand-writing the XML. |
| v7b | Multiple rounds of scanner fixes (see Section 7 — this was the hardest part of the whole build). Souls Won member-recognition search. Celebration animation moved from a page redirect to an in-place overlay (no URL change). Admin reports simplified to a single "download everything as ZIP" button, removing redundant individual export buttons that confused more than they helped. |

**Key lesson carried forward:** every time a "clever" technical solution (hand-built XLSX, CDN-dependent camera libraries, `requestAnimationFrame`-based scan loops) was replaced with a simpler, more boring, more reliable one, the system got better. Bias toward boring and reliable, not impressive and fragile.

---

## 3. Database Schema (Current State)

```sql
-- Members: the core people table
CREATE TABLE members (
    MemberID     INT AUTO_INCREMENT PRIMARY KEY,
    qr_token     VARCHAR(64)  DEFAULT NULL UNIQUE,   -- permanent, never expires
    FullName     VARCHAR(100) NOT NULL,
    Contact      VARCHAR(20)  NOT NULL,               -- UNIQUE constraint
    Campus       VARCHAR(100) DEFAULT '',              -- currently free text — CHANGING (see Section 9)
    Residence    VARCHAR(100) DEFAULT '',
    Course       VARCHAR(100) DEFAULT '',
    AcademicYear VARCHAR(20)  DEFAULT '',              -- currently free text "1st Year".."Graduated" — CHANGING (see Section 9)
    Status       VARCHAR(20)  NOT NULL DEFAULT 'Regular', -- 'First Timer' | 'Regular' | 'Alumni'
    Consent      TINYINT(1)   NOT NULL DEFAULT 0,
    RegisteredOn TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_contact (Contact)
);

-- Sessions: one row per Monday the fellowship officially met (Option B — admin opens/closes manually)
CREATE TABLE sessions (
    SessionID   INT AUTO_INCREMENT PRIMARY KEY,
    SessionDate DATE        NOT NULL UNIQUE,
    Title       VARCHAR(100) DEFAULT '',
    OpenedAt    TIMESTAMP   DEFAULT CURRENT_TIMESTAMP,
    ClosedAt    TIMESTAMP   NULL DEFAULT NULL,
    IsOpen      TINYINT(1)  NOT NULL DEFAULT 1,
    OnlineToken VARCHAR(64) DEFAULT NULL UNIQUE       -- unique link for Google Meet check-in, expires when session closes
);

-- Attendance: one row per member per session
CREATE TABLE attendance (
    AttendanceID    INT AUTO_INCREMENT PRIMARY KEY,
    MemberID        INT         NOT NULL,
    SessionDate     DATE        NOT NULL,
    AttendanceMode  VARCHAR(10) NOT NULL DEFAULT 'in-person', -- 'in-person' | 'online'
    CheckInTime     TIMESTAMP   DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (MemberID) REFERENCES members(MemberID) ON DELETE CASCADE,
    UNIQUE KEY unique_checkin (MemberID, SessionDate)
);

-- Souls won: separate from members — a spiritual decision is not automatically a registration
CREATE TABLE souls_won (
    SoulID       INT AUTO_INCREMENT PRIMARY KEY,
    FullName     VARCHAR(100) NOT NULL,
    Contact      VARCHAR(20)  DEFAULT '',
    Campus       VARCHAR(100) DEFAULT '',
    SessionDate  DATE         NOT NULL,
    LeadBy       VARCHAR(100) DEFAULT '',
    Notes        TEXT,
    RegisteredOn TIMESTAMP    DEFAULT CURRENT_TIMESTAMP
);

-- Settings: key-value store, currently only holds the bcrypt admin password hash
CREATE TABLE settings (
    SettingID    INT AUTO_INCREMENT PRIMARY KEY,
    SettingKey   VARCHAR(50)  NOT NULL UNIQUE,
    SettingValue TEXT         NOT NULL,
    UpdatedOn    TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);
```

`alter_v6.sql` is the safe migration script — it uses `IF NOT EXISTS` guards and back-fills `sessions` from historical `attendance` dates, generates missing QR tokens, and is safe to re-run. `setup.sql` is fresh-install only.

---

## 4. File Map and What Each File Does

```
config.php          Central config. DB connection (PDO). On EVERY page load, silently
                     scans for members missing a qr_token and generates one — this is
                     how existing members got QR codes without any manual migration step.
                     Also holds all shared helper functions: e(), statusBadge(), avClass(),
                     avLetter(), generateToken(), getSetting(), setSetting(), getOpenSession(),
                     getTodaySession(), baseURL(), modeBadge(), sharedCSS().

index.php            Main check-in screen. Live search (name/phone), registration button,
                     session status banner, live counters (Today/First Timers/Alumni/Online).
                     Celebration animation fires as an in-page overlay — NOT a redirect —
                     with confetti, member name, session count, upgrade badge if a First
                     Timer just became Regular on their 2nd visit.

search.php           AJAX endpoint. Returns JSON of matching members, already-checked-in
                     members sorted to the bottom of results.

checkin.php          AJAX endpoint. Records attendance (mode='in-person'), auto-upgrades
                     First Timer → Regular on 2nd visit, returns JSON with session count.

register.php         Handles new member form submission. Generates QR token immediately,
                     inserts member + first attendance row in one transaction, redirects
                     to qr_new.php so the new member's QR is shown right away.

qr_new.php           Post-registration screen. Shows the brand-new QR code with confetti.
                     Member screenshots it here — this is their permanent check-in code
                     for every future Monday.

qr_view.php          Admin-only. Shows any existing member's QR code on demand (for members
                     who registered before the QR system existed, or who lost their
                     screenshot). Includes explicit instructions about the "tap the banner"
                     step that phone cameras require when scanning a QR that opens a URL.

scanner.php          The in-built camera scanner. THIS WAS THE HARDEST PART OF THE BUILD.
                     See Section 7 for the full story — do not casually rewrite this file
                     without reading that section first.

online_checkin.php   Public page for Google Meet attendees. Validates the session's
                     OnlineToken (must match today's date AND session must be open).
                     Existing members only — searches by name/phone, one tap to check in
                     as 'online'. New-member self-registration via this page was discussed
                     but NEVER implemented — currently unregistered online attendees are
                     told to register in person. This is still an open decision (Section 10).

attendance.php       Attendance log with date picker. First Timers shown in their own
                     section at the top. Mode badges (in-person/online) throughout.

souls.php            Souls Won screen. Has a member-search box that pre-fills the form if
                     the person giving their life to Christ is already a registered member,
                     and shows a personalised confirmation message referencing their actual
                     attendance history. Email field attempts to send a salvation-record
                     email via PHP mail() — this requires SMTP to be configured in php.ini
                     and currently does NOT work reliably on shared/free hosting. The soul
                     is always saved in the database regardless of whether the email sends.

member.php           Full member profile (admin only). Shows attendance rate as a percentage
                     bar, and a session-by-session history that is filtered to MONDAYS ONLY
                     (`WHERE DAYOFWEEK(SessionDate) = 2`) so that any accidentally-created
                     non-Monday session never shows up as a "missed" Monday in someone's record.

edit.php             Admin edit form for any member's details.

admin.php            Password-gated admin panel. First visit creates the bcrypt password
                     (stored in `settings`, never hardcoded). Session open/close controls,
                     online check-in link generator + copy button, session history list,
                     member search, change-password form, single "Download All Reports (ZIP)"
                     button (see Section 6 for why this was simplified from multiple buttons).

report.php           Generates a ZIP of 8 CSV files covering: Summary, By Academic Year,
                     By Campus, Alumni (first-time vs returning), First Timers pastoral list,
                     All Attendees, Souls Won, Full Member Database. Every CSV route calls
                     `ob_end_clean()` before sending headers — this was a real, repeatedly-hit
                     bug (see Section 8, Bug #2).

setup.html           Human-readable setup/deployment guide, opened directly in a browser.
                     Not a PHP file — pure static HTML with inline instructions for
                     deploying to XAMPP, running the SQL scripts, firewall configuration,
                     and camera/scanner device compatibility notes.

setup.sql            Fresh-install schema.
alter_v6.sql         Safe migration script for existing installations.
```

---

## 5. Full Data Flow (End to End)

```
NEW MEMBER, IN PERSON
──────────────────────────────────────────────────────────────
Team member searches name/phone on index.php → no match found
  → taps "Register New Member" → fills form → submits
  → register.php validates (name length, phone length, duplicate
    phone check) → generates QR token → INSERT member + INSERT
    attendance in a single transaction → redirect to qr_new.php
  → new member sees their QR immediately, screenshots it
  → they are simultaneously: registered, checked in for today,
    and QR-ready for every future Monday, all in one flow.

RETURNING MEMBER, IN PERSON, HAS QR
──────────────────────────────────────────────────────────────
Member shows QR on their phone screen → team member scans it
  with scanner.php (see Section 7) OR uses their phone's native
  camera app and taps the resulting banner → qr_checkin.php or
  scanner.php's AJAX call looks up qr_token → checks for existing
  attendance today → if none, INSERTs attendance, checks for
  First-Timer-to-Regular upgrade → returns success JSON →
  celebration overlay fires in place, no redirect.

RETURNING MEMBER, IN PERSON, NO QR (or forgot it)
──────────────────────────────────────────────────────────────
Team member searches name/phone → taps the result card →
  checkin.php AJAX call → same attendance INSERT logic as above
  → celebration overlay.

ONLINE ATTENDEE (GOOGLE MEET)
──────────────────────────────────────────────────────────────
Admin opens today's session in admin.php → system generates a
  unique OnlineToken → admin copies the link → pastes it into
  the Google Meet chat → attendee taps the link → lands on
  online_checkin.php → token is validated against today's date
  and the session's IsOpen flag → attendee searches their own
  name/phone → taps it → attendance INSERT with mode='online'.
  Link stops working the moment admin closes the session.

SOULS WON
──────────────────────────────────────────────────────────────
Team member on souls.php searches the person's name first
  (optional) → if found and already a registered member, their
  details pre-fill and a tag shows "checked in today" if
  applicable → form submitted → INSERT into souls_won (a
  completely separate table from members — a salvation decision
  does not automatically create or modify a member record) →
  personalised confirmation message shown → optional email
  attempted via PHP mail().

END OF SESSION / REPORTING
──────────────────────────────────────────────────────────────
Admin closes the session → picks a date in the reports section
  → downloads a single ZIP containing 8 CSVs → shares the First
  Timers CSV with the pastoral team for follow-up.
```

**Important — there is currently NO review/approval step anywhere in this flow.** Every check-in, every new registration, every souls-won entry is written directly and immediately to the live database the instant it is submitted. There is no draft state, no pending queue, no admin sign-off before data becomes "official." This has been fine at the current scale (one small trusted team, low volume, low stakes per entry) but **this will need to change if the system grows to multiple departments with less-trusted data entry** — see Section 10 for the recommended design.

---

## 6. Design Decisions Worth Preserving

**Sessions are Option B (admin-declared), not auto-detected.** Early on there were two choices: auto-create a session record for any date that has at least one check-in, or require the admin to explicitly open/close a session. Option B was chosen deliberately because it lets `member.php` show true "missed" Mondays (a declared session with zero attendance for that member) rather than only ever showing dates where someone happened to check in.

**Monday filtering must be explicit everywhere, not assumed.** Early bugs showed non-Monday sessions (accidentally created, or from a special event) counting as a "missed regular session" in someone's attendance rate. The fix — `WHERE DAYOFWEEK(SessionDate) = 2` — must be applied in any new query that calculates attendance rate or displays session history. Do not assume every row in `sessions` is a Monday.

**QR tokens are permanent by design, generated silently, never require a manual migration step.** The auto-generation logic lives in `config.php` and runs on every page load, checking for any member with a NULL/empty `qr_token`. This was a deliberate choice so that rolling out the QR feature to an existing member base required zero admin action — no bulk-import script, no "click here to migrate" button. New features that touch existing data should follow this same pattern where possible: self-healing on page load rather than a one-time manual migration.

**CSV, not hand-built XLSX.** Documented in Section 2. If a real `.xlsx` output is wanted in the future, use PhpSpreadsheet (a real library) — never hand-write the OOXML.

**One ZIP button, not several export buttons.** The admin reports section originally had a "Generate Full Excel Report" button, plus separate "Quick CSV Export" buttons for All Members, First Timers, Attendance, and Souls Won — four different buttons doing overlapping things. This was explicitly flagged as cluttered and consolidated into one "Download All Reports (ZIP)" button plus a date picker. Resist the urge to re-add granular export buttons unless a specific workflow need is proven.

**Celebration is in-page, never a redirect.** Early versions redirected to `index.php?celebrate=1&name=...` after a successful check-in, which changed the URL and could double-fire if the page was refreshed. The current version fires the celebration overlay via JavaScript directly from the AJAX response with no page navigation at all.

---

## 7. The Scanner Saga — Read This Before Touching scanner.php

This was, by a wide margin, the most difficult part of the entire build, and it went through many failed iterations. Documenting the failures is as important as documenting the final solution, because the failures explain WHY the final solution looks the way it does.

**Attempt 1 — jsQR from CDN, `requestAnimationFrame` scan loop.** Failed because the network this system runs on has no internet access to `cdnjs.cloudflare.com` during a live Monday session (the laptop hotspot serves phones but often has no upstream internet). The library silently failed to load and the scanner did nothing.

**Attempt 2 — `BarcodeDetector` native browser API as primary, jsQR as fallback.** This is the browser-native, no-library, no-internet-required QR decoder available in Chrome (desktop and Android). The bug here was a **race condition**: `BarcodeDetector.getSupportedFormats()` returns a Promise, but the scan loop was started before that Promise resolved, so `detector` was still `undefined` when the first several seconds of frames were being processed, and the code silently fell through to the (also broken, CDN-blocked) jsQR path. Net result: camera visibly showed a live picture, but nothing ever got decoded, with no visible error.

**Attempt 3 — desktop camera showed pure black.** Root cause: `video.srcObject` was being set while the containing element still had `display:none`. Some browsers will accept the stream but never paint a frame if the element wasn't visible in the layout at the moment the stream was attached. Fix: show the container, force a synchronous layout reflow (`void element.getBoundingClientRect()`), THEN attach `srcObject`, THEN call `.play()`.

**Attempt 4 — mobile Android said "Camera API not available."** This is not a bug, it is a real, unchangeable browser security rule: **Chrome on Android refuses to expose `navigator.mediaDevices.getUserMedia` on any page loaded over plain HTTP from a non-localhost address** (i.e. `http://192.168.x.x/...`). No amount of JavaScript can work around this. This was the actual reason the system was eventually migrated to HTTPS on InfinityFree — once the site is served over HTTPS, this restriction disappears entirely for every device.

**The interim fix, used before HTTPS migration, kept for reference:** on any page load that is not a secure context (`window.isSecureContext === false`), the scanner falls back to `<input type="file" accept="image/*" capture="environment">`, which opens the native camera app and lets the user take a still photo. That photo is then decoded (BarcodeDetector or jsQR against the resulting canvas). This works on HTTP because it never calls `getUserMedia` — it's a completely different, more primitive browser API that has no HTTPS requirement. It is one extra tap slower than continuous live scanning but works everywhere unconditionally.

**Final working architecture, now that HTTPS is live via InfinityFree:**
1. On page load, `await` full BarcodeDetector initialization before doing anything else with the camera. Do not start any scan loop until this Promise resolves (or is confirmed unavailable).
2. If `window.isSecureContext` is true (which it now always is, post-HTTPS-migration) AND `getUserMedia` exists → use continuous live video scanning via `setInterval(fn, 200)` — NOT `requestAnimationFrame` with manual tick-counting, which proved unreliable and prone to double-firing or starving.
3. Camera section is always made visible, and a layout reflow forced, BEFORE `srcObject` is attached.
4. BarcodeDetector is tried first each scan tick; jsQR (if it happened to load) is the fallback; if neither is available, the UI clearly says so ("No scanner available — use manual entry") rather than failing silently.
5. A full-screen result overlay (not a small status badge) fires on every scan outcome — success (green, confetti, name, session count, upgrade badge if applicable), already-checked-in (amber), not-found (red). Auto-dismisses after ~2.5–3.2 seconds, or tap-to-dismiss immediately, then resets to ready-to-scan state for the next person.
6. A manual token-entry text box is ALWAYS present below the camera regardless of which scan method is active, as a guaranteed fallback that works on literally any device with no dependencies.

**If HTTPS via InfinityFree is confirmed stable, the file-capture fallback path can likely be simplified or removed for the continuous-scan case — but keep the manual entry fallback permanently. It costs nothing and has saved this project multiple times.**

---

## 8. Bugs That Were Found and Fixed (Do Not Reintroduce)

**Bug 1 — Firewall/network, not code.** "IP address took too long to respond" on mobile was Windows Firewall blocking inbound port 80. Fixed with `netsh advfirewall firewall add rule name="XAMPP" dir=in action=allow protocol=TCP localport=80 profile=any` — the `profile=any` is essential; without it the rule only applies to domain networks, not the hotspot's "public" network classification. Also required checking `httpd.conf` for `Listen 127.0.0.1:80` (wrong — blocks all non-local connections) vs `Listen 80` (correct). This entire category of problem is now moot since migrating to InfinityFree — no local firewall, no local IP, no hotspot dependency at all.

**Bug 2 — CSV downloads showing raw HTML instead of triggering a file download.** Root cause: `ob_start()` was called at the top of `report.php` (and `souls.php`) to buffer output, but the individual CSV-generating code paths never called `ob_end_clean()` before sending `Content-Type: text/csv` headers. Any stray output already sitting in the buffer (commonly a PHP notice leaking from `config.php`'s silent QR-token-generation loop) got prepended to the CSV content, which made the browser interpret the response as HTML. **Fix pattern to always follow: any route that outputs a file (CSV, ZIP, PDF, image) MUST call `ob_end_clean()` immediately before its first `header()` call, no exceptions.**

**Bug 3 — Souls Won member-search autofill silently returning nothing.** Same root cause as Bug 2 — stray buffered output corrupting what should have been a clean JSON response, so `JSON.parse` on the frontend failed silently. Same fix: `ob_end_clean()` before `header('Content-Type: application/json')`.

**Bug 4 — Inline `onclick="selectMember('...')"` handlers breaking on names containing an apostrophe or quote.** Fixed by switching to `data-*` attributes read via `element.getAttribute()` plus `addEventListener`, rather than building JavaScript function-call strings via string concatenation with untrusted name data inside them. **This pattern (data attributes + addEventListener, never inline onclick with interpolated user data) should be the standard going forward.**

**Bug 5 — Attendance rate showing as lower than reality, or non-Monday sessions appearing as "missed."** Covered in Section 6 — always filter session history queries to `DAYOFWEEK(SessionDate) = 2`.

**Bug 6 — Email via PHP `mail()` silently does nothing on shared/free hosting.** This is not really a "bug" so much as a hosting-environment limitation. `mail()` requires a properly configured MTA/SMTP relay, which XAMPP-on-Windows and most free PHP hosts (InfinityFree included) do not provide out of the box. **The correct long-term fix is a real SMTP provider (e.g. Resend, Mailgun, Brevo — all have usable free tiers) via PHPMailer or similar, not the bare `mail()` function.** This is flagged again in Section 10 as an open item.

---

## 9. New Requirements — Build Spec for the Next Phase

These are not yet built. This section is a specification, not a changelog. Read it carefully — several of these are genuinely tricky and need careful schema decisions, not quick patches.

### 9.1 Semester / Academic Term System with "End Semester" Rollover

**The problem being solved:** Right now `AcademicYear` is a free-text field ("1st Year", "2nd Year", etc.) set once at registration and never updated. People who joined as "1st Year" when the system launched are still permanently labelled "1st Year" in the database even though real time has passed and they have since progressed — this is now actively producing wrong data in reports.

**What is needed:** A formal concept of an academic term (semester) that the admin can explicitly close, triggering automatic, system-wide progression of every active member's year standing — analogous to how `sessions` already models a Monday that the admin explicitly opens and closes, but at a much larger time scale.

**Required schema changes:**

```sql
-- New table: one row per semester/term
CREATE TABLE terms (
    TermID         INT AUTO_INCREMENT PRIMARY KEY,
    TermLabel      VARCHAR(50) NOT NULL,         -- e.g. "2024/2025 — Semester 1"
    AcademicYearNum INT NOT NULL,                -- calendar academic year this term belongs to, e.g. 2024
    SemesterNum    TINYINT NOT NULL,             -- 1 or 2
    StartedAt      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    ClosedAt       TIMESTAMP NULL DEFAULT NULL,
    IsActive       TINYINT(1) NOT NULL DEFAULT 1
);

-- Members table gains structured numeric year/semester tracking
-- (AcademicYear free-text column can be kept temporarily for backward
-- compatibility / display, but should be derived FROM these, not
-- independently editable, once this system is live)
ALTER TABLE members ADD COLUMN CurrentYearNum     TINYINT DEFAULT 1;   -- 1,2,3,4
ALTER TABLE members ADD COLUMN CurrentSemesterNum TINYINT DEFAULT 1;   -- 1 or 2
ALTER TABLE members ADD COLUMN ProgramLengthYears TINYINT DEFAULT 3;   -- 3 for most MUBS programs, 4 for others — must be settable per member at registration
ALTER TABLE members ADD COLUMN LastPromotedTermID INT DEFAULT NULL;   -- prevents double-promotion if End Semester is pressed twice
```

**Progression logic (runs once, when admin presses "End Semester"):**

```
FOR EACH member WHERE Status IN ('Regular', 'First Timer')   -- never touch Alumni
                  AND LastPromotedTermID != (the term just closed)
                  AND ProgramLengthYears IS NOT NULL:

    IF member.CurrentSemesterNum == 1:
        member.CurrentSemesterNum = 2
        -- year does not change, still same academic year, moving to 2nd semester

    ELSE IF member.CurrentSemesterNum == 2:
        member.CurrentSemesterNum = 1
        member.CurrentYearNum = member.CurrentYearNum + 1

        IF member.CurrentYearNum > member.ProgramLengthYears:
            member.Status = 'Alumni'
            -- log this transition (see Section 9.1 "Audit" below)

    member.LastPromotedTermID = (the term just closed)
    -- update the display-friendly AcademicYear string from CurrentYearNum/CurrentSemesterNum
```

**Why `LastPromotedTermID` matters:** without it, pressing "End Semester" twice by accident (or a page refresh double-submitting the form) would silently promote everyone twice, skipping a year for the whole fellowship. This must be guarded both client-side (disable button after click, require confirmation) and server-side (the check above).

**Audit trail requirement:** every automatic status change to 'Alumni' via this mechanism, and every year/semester bump, should be logged somewhere retrievable — either a new lightweight `member_year_history` table (MemberID, FromYear, FromSemester, ToYear, ToSemester, TermID, ChangedAt) or, at minimum, a note appended somewhere visible on the member's profile. Do not make this silent — if the auto-graduation logic ever misfires, the fellowship needs to be able to see exactly when and why it happened and correct it.

**The one-time retroactive correction (must happen BEFORE the automated system goes live):** every currently-registered member's `CurrentYearNum`/`CurrentSemesterNum` needs to be manually set once to reflect their TRUE current standing, since the historical `AcademicYear` free-text field has been silently wrong for anyone who joined more than one semester ago. Recommend building a simple bulk-edit admin screen — a table of all members with editable year/semester dropdowns and a save-all button — specifically for this one-time correction. After that one-time fix, the automated "End Semester" progression takes over and this manual correction should never be needed again.

**Program length varies.** The user has explicitly noted "most programs here are three years" but also referenced someone in a longer program still having time left — meaning `ProgramLengthYears` must be a per-member field (default 3, settable to 4 or other values at registration or via edit), not a global constant.

### 9.2 Uniform Campus Selection (Dropdown + "Other")

**Current state:** `Campus` is free text, which means the same real-world campus ends up stored as slightly different strings ("Main Campus", "main campus", "Main", etc.), making the "By Campus" report sheet unreliable.

**Required change:**

```sql
CREATE TABLE campuses (
    CampusID   INT AUTO_INCREMENT PRIMARY KEY,
    CampusName VARCHAR(100) NOT NULL UNIQUE,
    IsActive   TINYINT(1) NOT NULL DEFAULT 1,
    AddedOn    TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
```

Seed this table with the specific list of campuses the user will provide. The registration form's Campus field becomes a `<select>` populated from this table, with a final option **"Other (please specify)"** that reveals a plain text input via JavaScript when selected. The submitted value (whether from the dropdown or the "Other" text box) continues to be stored in `members.Campus` as before — no need to change that column to a foreign key immediately, though that is the cleaner long-term design once the campus list has stabilised.

**Suggested addition beyond what was asked:** give the admin panel a small screen to view all distinct free-text "Other" values that have been entered, so that frequently-repeated ones can be promoted into the official dropdown list over time, rather than the "Other" bucket silently accumulating duplicate near-matches forever.

### 9.3 Simplified Alumni Registration Flow

**Requirement:** when the Status field on the registration form is set to "Alumni," the form should immediately reduce to only the fields that are actually needed: Full Name, Phone Number, and optionally Residence/Area. Course, Academic Year, and Campus are not meaningful for someone who has already graduated and should be hidden (not merely optional) when Alumni is selected.

**Implementation approach:** a JavaScript change-listener on the Status `<select>` that toggles the visibility (and the `required` attribute) of the Course/AcademicYear/Campus form groups. When Alumni is selected, those fields are hidden and their `required` attributes removed so the form can submit without them. `register.php` server-side validation must also be updated to not require Course/AcademicYear/Campus when the submitted Status is 'Alumni' — never rely on client-side hiding alone for validation.

**Interaction with 9.1:** an Alumni member should never be touched by the automatic semester-progression logic (already reflected in the `WHERE Status IN ('Regular', 'First Timer')` clause in Section 9.1's pseudocode).

### 9.4 Report Template Alignment

**Requirement:** the existing "First Timers" CSV sheet currently lists first-timers as a flat list. The fellowship's actual reporting template requires First Timers to be broken down and cross-tabulated by **year, campus, AND alumni status simultaneously**, not just as separate individual sheets.

**Recommended addition:** a new sheet/CSV specifically for this — a cross-tab matrix, e.g.:

```
First Timers Breakdown — [Session Date]

                1st Yr   2nd Yr   3rd Yr   4th Yr   Alumni   Total
Main Campus        4        2        1        0        1       8
City Campus        2        1        0        0        0       3
Other Campus       1        0        0        0        0       1
──────────────────────────────────────────────────────────────
Total               7        3        1        0        1      12
```

This should sit alongside (not replace) the existing detailed First Timers pastoral list (which has names and contact info for follow-up — the pastoral team needs both the summary matrix for leadership and the detailed list for actually calling people).

### 9.5 General Data Integrity Suggestions (beyond what was explicitly asked)

- **Make the "End Semester" action irreversible-but-safe.** Before running the progression logic, take a full snapshot of the `members` table's year/semester/status state into an archive table, labelled with the closing TermID. This gives a clean point-in-time historical record ("what was true at the end of Semester 1, 2024/2025") independent of whatever the live data looks like later, and gives you a way to manually undo a mistaken rollover by restoring from the snapshot.
- **Never let the automatic Alumni conversion downgrade someone who was already manually marked Alumni** — the `WHERE Status IN ('Regular', 'First Timer')` guard already handles this, but call it out explicitly in code comments since it's easy to accidentally loosen this filter later.
- **Add a confirmation step with a visible summary before "End Semester" executes** — e.g. "This will promote 142 members and graduate 8 members to Alumni. This cannot be easily undone. Continue?" — rather than a single unguarded button press.
- **Consider a "Preview" mode** that shows exactly what would change without committing it, before the admin commits to the real rollover. This is a meaningfully higher engineering effort but is the single highest-value safety feature for an action this consequential and this rare (once or twice a year).
- **Campus and Alumni-status data entered before this update ships should be reviewed once, manually, rather than assumed correct** — same principle as the academic-year retroactive fix in 9.1.

---

## 10. Still-Open Decisions (Not Yet Resolved, Needs a Decision Before Building)

1. **Online self-registration for Google Meet attendees who are not yet members.** Currently unregistered online attendees are told to register in person. Whether to add a lightweight self-registration form directly on `online_checkin.php` remains an explicit open question — the tradeoff is convenience vs. losing in-person verification and consent confirmation.
2. **Email delivery for the Souls Won salvation-record feature.** Currently non-functional in practice due to hosting limitations on `mail()`. Needs a real transactional email provider (Resend/Mailgun/Brevo) integrated via their HTTP API or SMTP, not the bare PHP `mail()` function.
3. **Password recovery if the admin forgets the password entirely.** Currently the only recovery path is manually deleting the password row from the `settings` table via phpMyAdmin. Fine for a single trusted admin; not fine if this system grows to multiple department heads each with their own login (see the much larger multi-department vision discussed separately, which this document does not cover in full — ask the user for that context if the conversation moves in that direction, as it represents a significantly larger system than what currently exists).
4. **No review/approval layer on any data entry**, as flagged in Section 5. Fine at current trust/scale; explicitly flagged as something that will need to change if this system expands beyond a single small trusted registration team.

---

## 11. What NOT To Do

- Do not reintroduce a hand-built XLSX writer. CSV-in-a-ZIP is the deliberate, hard-won, stable choice.
- Do not use `requestAnimationFrame` with manual tick-counting for the scanner's scan loop — use `setInterval`.
- Do not attach a MediaStream to a video element before that element is visible and laid out in the DOM.
- Do not build any inline `onclick="fn('...')"` handler that interpolates user-supplied data (names, notes) directly into a JavaScript string — use `data-*` attributes and `addEventListener`.
- Do not output anything (echo, warning, notice) before a file-download `header()` call without first calling `ob_end_clean()`.
- Do not assume every row in the `sessions` table is a Monday — always filter explicitly where attendance-rate accuracy matters.
- Do not let the semester-rollover logic touch members whose Status is already 'Alumni'.
- Do not ship the semester/term system without first running the one-time manual retroactive correction described in Section 9.1 — turning on automatic progression against currently-wrong data will compound the existing error, not fix it.

---

## 12. v8 Update — Academic Data Verification, Campus Dropdown, Trajectory Report

This section documents what actually shipped on top of everything above, replacing
the "bulk-admin-only correction" idea floated in Section 9.1 with a self-service,
never-blocking approach. It does **not** build the full semester-rollover /
auto-promotion engine from Section 9.1 — that remains future work, deliberately
scoped out here (see below).

**Campus is now a controlled list.** New `campuses` table, seeded with: MUBS, MUK,
Kyambogo, Butabika, ISBAT, KIU, Victoria University, MATABACUS, SLAU, IUEA,
Cavendish, Nakawa Vocational, City Campus, Clarke International, Metropolitan,
YMCA, Ernest Cook, UICT, Aga Khan. Every form that captures Campus (registration,
admin edit, the academic-verify prompt) now renders a `<select>` from this table
plus an "Other (please specify)" text fallback (`renderCampusField()` /
`resolveCampusPost()` in `config.php`). The submitted value — dropdown or
free-text — is still stored as plain text in `members.Campus`, same as before.

**`members.AcademicDataVerified`** (TINYINT, default 0) replaces the bulk-admin-only
correction plan. Existing members default to unverified. New registrations
(`register.php`) set it to `1` immediately, since Program, Program Length, and
Campus are now captured directly on the registration form (Academic Year dropdown
already existed; `CurrentYearNum` is derived from it, `CurrentSemesterNum`
defaults to 1).

For any unverified member, **after their attendance is successfully recorded**
(never before, never blocking check-in) across all four check-in surfaces —
`checkin.php` (index.php search-tap AJAX), `scanner.php` (camera + manual token
AJAX), `qr_checkin.php` (native-camera banner-tap full page), and
`online_checkin.php` (Google Meet self check-in full page) — a one-time modal
(`academicVerifyModalHTML()` in `config.php`, submitted via
`verify_academic_submit.php`) asks for Current Year, Semester, Program, Program
Length, and Campus. Submitting sets `AcademicDataVerified = 1` and the member is
never prompted again. A "Later" button skips with no request sent, leaving them
unverified for next time — per the never-block requirement.

**Admin stragglers list**: `admin.php` now shows a "Needs Academic Data
Verification" card (members where `AcademicDataVerified = 0`, oldest first).
Opening one via `edit.php` and saving marks it verified — an admin explicitly
reviewing and saving a record counts as verification, same principle as the
self-service prompt.

**Terms + trajectory reporting**: two new lightweight tables, `terms` (just a
unique label + timestamp) and `term_snapshots` (Campus × CurrentYearNum × count,
per term). `terms.php` (admin) lets you create/reuse a term and "(re)capture" a
snapshot, which deletes any prior rows for that term and re-aggregates current
`members` data by Campus and CurrentYearNum. `report_trajectory.php` (admin)
renders two dependency-free inline-SVG line charts — total members per campus
across terms, and total members per year across terms (with an "Unknown" bucket
for members whose `CurrentYearNum` isn't populated yet, which shrinks over time as
more members go through the verification prompt). No CDN charting library, per
the project's established "boring and reliable" bias.

**Deliberately not built in this pass** (still open, per Section 9.1): the
`ProgramLengthYears`/`LastPromotedTermID` auto-promotion engine, the "End
Semester" rollover action, the pre-rollover retroactive one-time correction, and
the Alumni auto-graduation logic. The `CurrentYearNum` / `CurrentSemesterNum` /
`ProgramLengthYears` columns added here are the same ones Section 9.1 specifies,
so that future work is additive, not another migration. `terms.php` here is
intentionally simpler than the full "sessions"-style open/close term concept —
it exists only to give the trajectory report labelled points in time to snapshot
against, with no promotion side effects.

**Files added**: `alter_v8.sql`, `terms.php`, `report_trajectory.php`,
`verify_academic_submit.php`. **Files changed**: `config.php` (campus/verification
helpers), `setup.sql` (fresh installs bake in v8 schema), `register.php`,
`index.php`, `checkin.php`, `scanner.php`, `qr_checkin.php`, `online_checkin.php`,
`edit.php`, `admin.php`, `setup.html`.

**Security note**: `config.php` as committed to source control now holds
placeholder DB credentials (with `getenv()` overrides), not the real InfinityFree
password — fill in the real values only in the copy actually deployed on the
server, never in what gets committed.

---

*End of handoff document. This reflects the system as of the v8 update (Section 12) — academic data verification, campus dropdown, and trajectory reporting — built on top of the InfinityFree/HTTPS migration. The full semester-rollover engine (Section 9.1's auto-promotion logic) remains the next open item.*
