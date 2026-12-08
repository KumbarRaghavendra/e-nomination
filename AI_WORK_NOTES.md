# AI Project Instructions and Change Log

This file is the ongoing handoff for AI assistants making changes in this project. Read it before editing, preserve the user's existing work, and append a dated note after each completed change so the next assistant can continue without guessing.

## Working rules

- The user prefers friendly, pragmatic, honest communication in English. Do not claim something was tested or visually confirmed unless it actually was.
- Make incremental changes in the requested scope. Preserve existing user edits and behavior; inspect current files before replacing markup or styles.
- For UI changes, follow the user's latest design direction. Keep the result simple, responsive on laptop and mobile, and avoid adding unrequested explanatory panels or controls.
- Do not modify the shared `assets/css/styles.css` for page-specific styling unless the user explicitly asks. Put page-specific styles in a dedicated CSS file and include it on that page.
- Keep existing backend behavior intact unless backend work is explicitly requested. Clearly label placeholder links/buttons and nonfunctional parts.
- Do not run builds/tests unless asked. A focused source inspection is fine; report that browser appearance remains unverified unless a browser preview was actually performed.
- After each completed task, append a dated entry under `## Change log` with files changed, what changed, any unimplemented behavior/limitations, and what remains to verify. Keep older entries; do not rewrite history.

## Project context

- This is a PHP/MySQL election nomination application.
- Election administrator release page: `admin/elections.php`.
- Shared stylesheet: `assets/css/styles.css` (keep it unchanged for page-specific UI work).
- Election page-specific stylesheet: `assets/css/admin-elections.css`.
- Manual election creation, validation, persistence, and release logic already live in `admin/elections.php`; study that existing flow before future bulk release implementation.
- Bulk election upload now has an `.xlsx` template, admin-only validation and release endpoints, row validation, per-row insertion, and an Excel failure report. Check the latest change-log entry for verified scope and limitations.

## Current bulk election upload UI

- The bulk upload panel is at the top of `admin/elections.php`, before the manual election notification form.
- Current controls: heading and short description, generated `.xlsx` template link, native `.xlsx` file input, file size/row limit hint, validation summary/table, failed-row report action, and explicit release action.
- The native file input renders the browser's own file-picker button. Do not add a second custom “Choose file” label/button unless the user asks for it; previous duplicate-button confusion came from mixing a custom label with the native picker.
- The Excel template and upload/release actions are connected to `admin/elections_bulk.php`.
- Page-specific responsive spacing and input styling belong in `assets/css/admin-elections.css`, linked from `admin/elections.php` with a version query to reduce stale caching.
- User asked that the shared `assets/css/styles.css` be restored to its original state; it was restored from the current Git `HEAD` during the latest change and must remain untouched for this feature.

## Planned backend implementation (step by step)

Implementation status (2026-12-06): Template, secure `.xlsx` parsing, row validation, results/report, and explicit release are implemented. Manual validation/release was not refactored; the bulk helper contains matching rules independently. Do not call the rules centralized.

1. **Centralize rules (future cleanup).** Manual release remains in `admin/elections.php`; bulk validation/insertion is in `includes/bulk_elections.php`. Keep both aligned on business-rule changes until a shared refactor is safe.
2. **Template.** A dynamic `.xlsx` template is generated from configured position codes.
3. **Secure parsing.** Admin-only, CSRF-protected endpoint; upload status/MIME/extension checks; 5 MB and 200-row limits; OpenSpout `.xlsx` parsing; random batch IDs bound to authenticated admin session; one-hour expiry and at most five batches per session.
4. **Validation.** Row checks do not write elections. The endpoint checks existing and same-file duplicates and returns each result with its spreadsheet row number.
5. **Results/report.** UI renders counts and row outcomes; failed rows can be downloaded as `.xlsx` with original values and error reasons.
6. **Explicit release.** Admin confirmation precedes release; eligible rows are revalidated; each election and reservation insert has its own transaction.
7. **Verification.** Syntax checks are recorded in the change log; database/browser integration remains unverified.

**Important rule:** Bulk release must preserve the existing manual rules, including scope uniqueness, deadline-in-future, district/mandal/village relationships, reservation compatibility, and MPTC seat-to-mandal membership. The schema has `elections`, `election_reservations`, and `election_area_reservations`; do not assume every manual election inserts `election_mandals`.

## Change log

### 2026-12-05 — Bulk election UI and style isolation

- Added a compact bulk election upload panel in `admin/elections.php` while preserving the existing manual release form.
- Moved page-specific styles to `assets/css/admin-elections.css`; linked it from the page with `?v=1`.
- Restored `assets/css/styles.css` to `HEAD` after the user requested that it remain original.
- Current panel has the native file input and helper text beneath it; avoid reintroducing a duplicate custom picker.
- Backend upload, Excel template/report, and actual validation/release are outstanding. Browser rendering has not been verified.

### 2026-12-05 — Backend plan recorded

- Reviewed the manual release validation/insertion flow, election schema, CSRF/admin guards, and Composer dependencies.
- Recorded the staged backend plan above: centralize rules first, then template, secure parsing, validation-only, report UI, and explicit release with revalidation.
- OpenSpout is the chosen Excel reader/writer (`openspout/openspout`); it supports `.xlsx`. Legacy `.xls` is deliberately rejected and the UI says `.xlsx` only.
- No backend behavior was changed in this planning step.

### 2026-12-06 — Bulk election backend implemented

- Added `openspout/openspout` `^4.27`; raised the Composer PHP platform requirement to `>=8.2` to match this dependency. `composer.lock` was refreshed. Run `composer install` in deployment environments.
- Added `includes/bulk_elections.php` for dynamic template headers, secure temporary workbook generation, `.xlsx` reading, row validation, and per-election transactional insertion.
- Added `admin/elections_bulk.php`: requires an admin session; validates CSRF, upload status, `.xlsx` MIME/extension, 5 MB limit and 200-row maximum; validates exact header order; detects database and within-file duplicates; keeps parsed batch data in the authenticated admin session for one hour; revalidates at release time; and emits a failed-row `.xlsx` report.
- Updated `admin/elections.php` to link the generated template and expose the minimal validation summary/results controls; added `assets/js/admin-elections-bulk.js` to call the endpoint, render result rows, confirm release, and download the report.
- Added result presentation styles in `assets/css/admin-elections.css`. `assets/css/styles.css` remains restored to its original Git `HEAD` state; do not modify it for this feature.
- Template has nine grouped columns matching the manual form's nine conceptual fields: `election_name`, `election_year`, `nomination_deadline` (`YYYY-MM-DD HH:MM`), `target_district`, `target_mandal`, `target_village`, `position_reservations`, `mptc_reservations`, `notification_message`. Ordinary position reservations use `POSITION_CODE=CATEGORY; POSITION_CODE=CATEGORY`; MPTC reservations use `Seat name=Category; Seat name=Category`. The workbook has an Instructions sheet.
- Validation has no database writes. Release inserts each valid row in its own transaction, so a row failure does not undo other releases. Invalid rows and rows that fail revalidation/insertion appear in the downloadable report with original values and reasons.
- Preserved the manual handler rather than refactoring its large block; bulk validation/insertion implements matching rules independently. Future rule changes must update both paths or centralize them carefully.
- Verification completed: PHP syntax checks passed for the changed PHP files; `composer validate --no-check-publish` passed. No database-backed or browser end-to-end run was performed.
- Composer audit reports eight advisories on the pre-existing `phpmailer/phpmailer` dependency (affected versions below 7.4.0); this feature did not change PHPMailer. Review/update that dependency as a separate maintenance task.
- Remaining verification: run through a real `.xlsx` workbook against the project database, inspect template and failed report in Excel/LibreOffice, test duplicate/invalid/partial-release cases, and visually check laptop/mobile browser rendering. Confirm the hosting PHP runtime is 8.2+ and has ZIP/XMLReader extensions enabled.

### 2026-12-06 — Validation parity and rollback tests

- Changed the template from one column per ordinary position to one grouped `position_reservations` field plus `mptc_reservations`, matching the manual form's nine conceptual fields. Added a workbook Instructions sheet describing date, area, reservation, and category formats.
- Added parsing of semicolon-separated position reservation pairs, duplicate position and MPTC seat detection, and missing target-village length validation. Moved database duplicate-row validation into the shared bulk helper.
- Enabled empty-row preservation so reported Excel row numbers remain accurate when a spreadsheet has blank rows. Extra non-empty cells beyond template columns now produce a row validation error.
- Added `tests/bulk_elections_smoke.php` and `tests/bulk_elections_validation_smoke.php`.
- Verification completed: PHP lint passed for changed PHP and test files; workbook/template round-trip smoke check passed; live-database validation smoke checks passed for valid rows, field limits, malformed/past deadlines, target relationships, reservation categories, duplicate positions/seats, existing duplicates, and transactionally rolled-back ordinary/MPTC insertions. No election rows were left in the database. Composer validation passed.
- Still not exercised: the authenticated browser endpoint end to end, actual download behavior in a browser/Excel, and laptop/mobile visual rendering. Keep this limitation explicit.

### 2026-12-06 — Duplicate upload sample workbook

- Added `bulk_election_duplicate_test.xlsx` in the project root for admin upload testing. It contains three rows that all match an existing election by name, year, and target area; the workbook was checked through the bulk parser/duplicate validator.
- The workbook uses a future deadline so the duplicate rule is the reason each row fails. It includes no valid rows, so the validation response should not offer a release action.
- No database writes were performed while generating or checking the workbook.

### 2026-12-06 — Mixed validation upload workbook

- Added `bulk_election_mixed_validation_test.xlsx` in the project root with one valid row and six invalid rows, generated using the current nine-column template and configured positions.
- Invalid cases cover an out-of-range year, past deadline, missing district for a mandal, invalid reservation category, repeated MPTC seat, and an election already present in the database.
- Parsed the workbook and ran each row through bulk validation: 1 valid, 6 invalid. No database writes were performed.
- To test validation/reporting only, do not click **Release valid elections** for the one valid sample row; doing so will create a live election.

### 2026-12-06 — Test election cleanup

- After the user confirmed the release check, deactivated only the election identified by the mixed workbook's `TEST ONLY - valid sample` name and year.
- Verified no active row remains for that exact name/year. The election record was preserved as inactive; no other records were changed.

### 2026-12-06 — PHP 8.0/8.1 runtime compatibility restored

- Changed the Composer PHP constraint to `>=8.0 <8.2` and downgraded OpenSpout from 4.27 to 3.7.4, whose declared PHP support includes 8.0 and 8.1.
- Migrated bulk workbook reading/writing and the round-trip smoke test to OpenSpout 3 APIs. Replaced PHP 8.1-only `never` return types with `void`, and rewound OpenSpout 3 sheet iterators before reading their current sheet.
- Updated `PROJECT_GUIDE.md` to document PHP 8.0/8.1 support.
- Verification completed on PHP 8.0.30: Composer platform requirements and manifest validation passed; affected PHP files linted; workbook round-trip smoke checks passed; Apache login POST reached the database and correctly rejected a nonexistent test account without a Composer platform error.
- PHP 8.2+ is intentionally outside the declared Composer platform range while OpenSpout 3.7.4 is used. Reassess the dependency and platform range together when upgrading the runtime.

### 2026-12-06 — Bulk Excel deadline seconds format

- Updated bulk Excel deadline parsing and generated template instructions to require `YYYY-MM-DD HH:MM:SS` for text values. Excel date serials are read as date objects and normalized with seconds regardless of their displayed cell format; minute-only text values are rejected.
- Updated the workbook round-trip and validation smoke tests to verify seconds are preserved and required.
- Updated both tracked bulk-upload sample workbooks so their deadline values include seconds.
- Confirmed the user-provided workbook's deadline cell is an Excel date serial displayed as `YYYY/MM/DD HH:MM`; parsing now normalizes it to `YYYY-MM-DD HH:MM:SS`.
- Verification completed on PHP 8.0.30: workbook smoke and database-backed validation smoke passed; no election rows were left behind; changed PHP files linted successfully.

