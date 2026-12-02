# Online Election Nomination — Project Handoff

This guide describes the application as it exists in this workspace and is intended to give a future developer or AI coding assistant enough context to continue development safely.

## 1. Project at a glance

This is a server-rendered PHP and MySQL/MariaDB web application for local-election nomination workflows. It supports:

- Candidate registration, login, dashboards, and nomination submission.
- Independent and recognized-party nomination paths.
- Election/area notifications, candidate verification, supporting documents, and nomination tracking.
- Party-admin review and ticket selection.
- Election-admin election setup, nomination monitoring, and village/position serial-number release.
- Police-station accounts, mandal-routed No Objection Certificate (NOC) review requests, and officer approval or rejection.

The application is a demo/prototype, not a fully integrated government identity or criminal-record service. `dummy_aadhaar_records` and `panchayat_dues` are local application tables. Police decisions are made by officers through the station review workflow; there is no external police API or email/SMS notification integration.

## 2. Runtime and local setup

- **Web root:** `C:\xampp\htdocs\onlineNomination`
- **Local URL:** `http://localhost/onlineNomination/`
- **Runtime observed in the development environment:** PHP 8.0.30, MySQL/MariaDB through PDO MySQL, XAMPP/Apache.
- **Database configuration:** [config/database.php](./config/database.php)
- **Default database name:** `online_nomination_demo`
- The database config reads `DB_HOST`, `DB_NAME`, `DB_USER`, and `DB_PASSWORD` environment variables. Defaults are `127.0.0.1`, `online_nomination_demo`, `root`, and an empty password.
- PHP dependencies are declared in `composer.json`; run `composer install` after cloning. The shared layout loads Bootstrap 5.3.3 from jsDelivr and the local CSS/JS assets.
- Database and SMTP credentials are loaded from the root `.env` file through `vlucas/phpdotenv`. Configure `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`, and the `SMTP_*` variables before enabling password-reset email. `.env` is ignored by Git; `.env.example` is the safe template.

For a fresh local database:

1. Import [database/schema.sql](./database/schema.sql).
2. Import [database/sample_data.sql](./database/sample_data.sql) if demo data is wanted.
3. Apply [20261201_add_holagunda_mptc.sql](./database/migrations/20261201_add_holagunda_mptc.sql), [20261201_add_holagunda_zptc.sql](./database/migrations/20261201_add_holagunda_zptc.sql), [20261201_add_holagunda_gram_panchayat.sql](./database/migrations/20261201_add_holagunda_gram_panchayat.sql), [20261201_add_holagunda_village_wards.sql](./database/migrations/20261201_add_holagunda_village_wards.sql), and [20261201_add_holagunda_villages.sql](./database/migrations/20261201_add_holagunda_villages.sql) to add Kurnool's Holagunda mandal, ZPTC/MPTC constituencies, Gram Panchayat, its village wards 1–16, and the remaining village names without assumed ward numbers. Then apply [20261118_replace_tirupati_zptc_mptc.sql](./database/migrations/20261118_replace_tirupati_zptc_mptc.sql) to load Tirupati ZPTC/MPTC areas, followed by [20261119_set_zptc_serial_ids.sql](./database/migrations/20261119_set_zptc_serial_ids.sql) and [20261119_set_mptc_serial_ids.sql](./database/migrations/20261119_set_mptc_serial_ids.sql) to align constituency IDs with workbook serial numbers.
4. For databases that already have the taluk schema, apply [20261119_remove_taluks.sql](./database/migrations/20261119_remove_taluks.sql) to remove it.
5. Apply [20261119_remove_sample_mandals.sql](./database/migrations/20261119_remove_sample_mandals.sql) to remove seeded District A data and make Tirupati district ID 1.
6. Apply [20261119_add_cherlopalle_village_wards.sql](./database/migrations/20261119_add_cherlopalle_village_wards.sql) to add Cherlopalle's 20 wards under Tirupati Rural, then [20261119_add_damalcheruvu_village_wards.sql](./database/migrations/20261119_add_damalcheruvu_village_wards.sql) to add Damalcheruvu's 20 wards under Pakala.
7. Apply [20261119_replace_dummy_aadhaar_records.sql](./database/migrations/20261119_replace_dummy_aadhaar_records.sql) to replace the demo identity records with the supplied five records.
8. Apply [20261119_add_mandal_police_station_accounts.sql](./database/migrations/20261119_add_mandal_police_station_accounts.sql), followed by [20261119_add_remaining_mandal_police_station_accounts.sql](./database/migrations/20261119_add_remaining_mandal_police_station_accounts.sql), to create one station account for each Tirupati mandal.
9. Apply [20261119_renumber_police_station_ids.sql](./database/migrations/20261119_renumber_police_station_ids.sql) if station IDs need to start at 1.
10. Apply [20261119_route_police_by_mandal.sql](./database/migrations/20261119_route_police_by_mandal.sql) to enforce one police station account per mandal.
11. Open `/onlineNomination/`.

The root `schema.sql` is the current full schema. For a database created from an older schema, apply the schema migrations in chronological order. The police feature was introduced by [20261118_add_police_station_reviews.sql](./database/migrations/20261118_add_police_station_reviews.sql), then the historical [20261119_add_area_based_police_routing.sql](./database/migrations/20261119_add_area_based_police_routing.sql) added legacy area fields; [20261120_drop_legacy_police_records.sql](./database/migrations/20261120_drop_legacy_police_records.sql) removes an unused legacy table. [20261119_route_police_by_mandal.sql](./database/migrations/20261119_route_police_by_mandal.sql) restores one-station-per-mandal uniqueness for the current routing behavior. The one-time [20261118_replace_tirupati_zptc_mptc.sql](./database/migrations/20261118_replace_tirupati_zptc_mptc.sql) data migration replaces all existing ZPTC/MPTC rows with the Tirupati workbook data and clears existing ZPTC/MPTC nomination `constituency_id` references to avoid assigning old IDs new meanings. [20261119_set_zptc_serial_ids.sql](./database/migrations/20261119_set_zptc_serial_ids.sql) replaces only the ZPTC rows with the serial-number IDs shown in the workbook, and [20261119_set_mptc_serial_ids.sql](./database/migrations/20261119_set_mptc_serial_ids.sql) renumbers MPTC rows to match their workbook serials. [20261119_remove_taluks.sql](./database/migrations/20261119_remove_taluks.sql) removes the legacy taluk table and mandal column from existing databases. [20261119_remove_sample_mandals.sql](./database/migrations/20261119_remove_sample_mandals.sql) removes sample District A nominations and mandals, then assigns Tirupati district ID 1. Later upgrades include [20261130_add_district_wise_party_admins.sql](./database/migrations/20261130_add_district_wise_party_admins.sql) and [20261130_add_password_reset_otps.sql](./database/migrations/20261130_add_password_reset_otps.sql).

The [20261201_add_nomination_drafts.sql](./database/migrations/20261201_add_nomination_drafts.sql) migration makes nomination details optional until the candidate submits; apply it to existing databases to enable partial draft saves. Apply [20261201_add_area_reservations.sql](./database/migrations/20261201_add_area_reservations.sql) to add district/mandal/village-targeted election releases, per-position reservations, and support repeated election names/years in separate areas. The migrations are plain SQL scripts and are not run automatically by the app. A partially applied migration may need inspection before re-running, because ordinary `ALTER TABLE ... ADD COLUMN` statements are not idempotent.

## 3. Application layout

The root directories are the actively maintained application:

| Path | Responsibility |
|---|---|
| [index.php](./index.php) | Includes the public portal homepage. |
| [public/](./public/) | Candidate-facing registration, login, nomination, tracking, final list, and document delivery. |
| [party/](./party/) | Party-admin login, dashboard, nomination queue, and ticket selection. |
| [admin/](./admin/) | Election-admin login, election setup, nominations, police station setup, and serial numbers. |
| [police/](./police/) | Police-station login, assigned request queue, review detail, and officer decisions. |
| [api/area_options.php](./api/area_options.php) | JSON options for dependent nomination form selectors (mandals, constituencies, villages, etc.). |
| [includes/functions.php](./includes/functions.php) | Shared PDO, URL, session, authorization, CSRF, status, verification, and document helpers. |
| [includes/header.php](./includes/header.php) / [includes/footer.php](./includes/footer.php) | Shared server-rendered layout and navigation. |
| [assets/css/styles.css](./assets/css/styles.css) | Shared styles and the AP Police portal styling. |
| [assets/js/app.js](./assets/js/app.js) | Dynamic nomination-form area/mandal option loading. |
| [config/database.php](./config/database.php) | PDO MySQL connection setup. |
| [database/](./database/) | Full schema, sample data, and SQL migrations. |
| [storage/nomination_documents/](./storage/nomination_documents/) | Private uploaded nomination document files. |
| [assets/img/ap-police-emblems.png](./assets/img/ap-police-emblems.png) | User-provided Andhra Pradesh and AP Police emblems. |

`public copy/` and nested copies such as `public/admin/`, `public/config/`, and `public/includes/` are legacy/duplicate application files. The current root-level admin, party, police, and shared `includes/` folders contain the implementation described here. Check deployment routing before changing/removing duplicate copies; do not assume they are canonical.

`index.html` is a separate static entry page with links to the portal and login pages. The normal application entry point is `index.php`.

## 4. Roles and entry points

There are four session-based roles. Login handlers place a role-specific array in the PHP session; role guards are in [includes/functions.php](./includes/functions.php).

| Role | Entry point | Main pages |
|---|---|---|
| Candidate/nominator | `/public/register.php`, `/public/login.php` | `/public/dashboard.php`, `/public/new_nomination.php`, `/public/tracking.php`, `/public/final_list.php` |
| Party administrator | `/party/login.php` | `/party/dashboard.php`, `/party/nominations.php`, `/party/selection.php` |
| Election administrator | `/admin/login.php` | `/admin/dashboard.php`, `/admin/elections.php`, `/admin/nominations.php`, `/admin/police_stations.php`, `/admin/serial_numbers.php` |
| Police station officer | `/police/login.php` | `/police/dashboard.php`, `/police/review.php` |

Candidate registration stores a password hash and a candidate role. Caste category is selected during registration or set once on the candidate dashboard; nomination submissions must use the saved category.

The election administrator creates one police-station account per mandal. Station users are not self-registering. A disabled station cannot log in or receive new requests.

## 5. Nomination and verification workflow

### Candidate submits

1. The candidate selects an open election, district, mandal, position, and eligible position-specific area (such as a ZPTC/MPTC constituency, gram panchayat, or ward). Area-targeted notices are checked against the selected contest area; village-targeted notices apply to Gram Sarpanch/Ward Member areas, not the candidate's native village. The submission rechecks the full scope on the server.
2. They select independent or party nomination, provide candidate details and their `aadhaar_ref`, and upload the required documents.
3. Server-side validation checks election availability, geographic and position relationships, duplicate applications, profile caste-category consistency, and active party membership.
4. Candidate location fields on the nomination and identity-record location fields are used by their respective checks. The submitted district and mandal determine the police station that receives the No Objection Certificate review request.
5. Uploaded files are validated by MIME type/size and stored under `storage/nomination_documents/` with generated filenames. Their metadata is stored in `nomination_documents`.
6. In one database transaction, the nomination, a pending NOC review assigned to the station for the selected district and mandal, required document metadata, automatic verification results, and initial status history are saved.

### Automatic checks

`runVerification()` in [includes/functions.php](./includes/functions.php) checks:

- Candidate name and village against `dummy_aadhaar_records`.
- Panchayat dues against `panchayat_dues`.
- Police review is not an automated record lookup; the police result is set to `PENDING MANUAL REVIEW` until an assigned officer decides.

An identity mismatch or pending dues still rejects the nomination under the current application policy. Missing identity/dues records, or another incomplete automated check, place it under `UNDER_REVIEW`. If those automatic checks pass, the nomination waits in `POLICE_REVIEW`.

Independent nominations may receive an available symbol automatically before the police decision. If no symbol can be allocated, the nomination will need further review after police approval.

### Police station review

1. The submitted district and mandal are matched to an active `police_stations` account. Each mandal has at most one station.
2. No matching active station stops submission with an explicit configuration error; the system does not guess or route by an identity-record area value.
3. The created `police_reviews` row is assigned to that station. The officer's dashboard shows the request in that station's in-app queue.
4. An officer can inspect candidate information and supporting documents, then approve or reject with notes. Rejection requires a reason.
5. Police decisions are recorded transactionally and written to nomination status history. On approval, nominations with passing automatic checks advance:
   - Party nomination -> `WAITING_FOR_PARTY_SELECTION`.
   - Independent nomination with an assigned symbol -> `PUBLISHED`.
   - Independent nomination without an assigned symbol -> `UNDER_REVIEW`.
   Rejection sets an unfinished nomination to `REJECTED`.
6. Candidates see the assigned station, district/mandal, decision, and any notes in nomination tracking.

The request is an **in-app queue item only**; the system does not create an official NOC document or send email, SMS, or external police-system notifications.

### Party selection and publication

The party administrator sees applications belonging to their party. Selection is available only in `WAITING_FOR_PARTY_SELECTION`. A party may choose one candidate for an election position/constituency; the chosen nomination is published and competing waiting candidates are marked `NOT_SELECTED`. A party rejection records a reason and sets `NOT_SELECTED`.

### Election final list

The election administrator can release serial numbers scoped by election, district, mandal, village, and position. The public final list shows nominations with a serial number and `APPROVED` or `PUBLISHED` status.

### Election notifications and reservations

Election administrators can release notifications for all areas or a single district/mandal/village path. The same election name and year can be released for different target paths. Reservations are configured per position as General, SC, ST, OBC, or one of those categories for Women. Submission requires an exact caste-category match; Women reservations additionally require the candidate's gender to be `Female`.

## 6. Important database tables

The canonical definition is [database/schema.sql](./database/schema.sql).

### Accounts and geography

- `users`, `user_roles`: candidate accounts and roles.
- `admin_users`: election-admin accounts.
- `party_admins`, `parties`: party administrator accounts and recognized parties.
- `districts` -> `mandals`: administrative geography.
- `police_stations`: station account and coverage. Includes `district_id`, `mandal_id` (the routing key, unique per station), legacy `area`, `station_name`, officer/login fields, and `is_active`. Usernames must be unique.

### Elections and positions

- `elections`, `election_mandals`: election metadata, notifications, deadlines, and legacy mandal targeting. Current area targeting is stored on `elections.target_district_id`, `target_mandal_id`, and `target_village_name`; the election name/year index is non-unique so releases can be repeated for different areas.
- `election_reservations`: one reservation category per election/position pair. Expired `ACTIVE` elections are marked `INACTIVE` when the election-admin page or candidate election/notification flows are accessed; a scheduled database event or cron job is needed for a transition while the app receives no requests.
- `positions`: ZPTC, MPTC, Gram Panchayat Sarpanch, and Gram Panchayat Ward Member position codes.
- `zptc_constituencies`, `mptc_constituencies`, `gram_panchayats`, `wards`: position-specific nomination areas.
- `villages`: village ward entries linked directly to their mandal by `mandal_id`; current entries include 20 wards each for Cherlopalle in Tirupati Rural and Damalcheruvu in Pakala.

### Nomination, checks, and review

- `nominations`: candidate submission, selected election/geography/position/party, candidate details, status, verification summary, reason, and optional serial number.
- `dummy_aadhaar_records`: mock identity data keyed by `aadhaar_ref`; its `area` field is not used for police routing.
- `panchayat_dues`: mock automated dues check.
- `verification_results`: result of automated identity/dues checks and the manual police-review state.
- `police_reviews`: one review row per nomination, with assigned station, `PENDING`/`APPROVED`/`REJECTED`, notes, reviewing officer, and timestamps.
- `nomination_status_history`: audit/history trail for status changes.
- `party_b_forms`: separate B-Form registry. Each nomination request has one unique B-Form number issued by its district party administrator. Candidate confirmation changes the request from `WAITING_FOR_B_FORM` to `PUBLISHED`.
- `nomination_documents`: uploaded document metadata; original files live in private storage.
- `independent_symbols`, `party_symbols`, `assigned_symbols`: symbol inventory and independent nomination allocations.

### Area fields and police routing

Do not conflate these:

1. The nomination form's `area_id` is a numeric key for the elected position's constituency/gram panchayat/ward. It is not police routing data.
2. `dummy_aadhaar_records.area` and `police_stations.area` are legacy strings and do not determine police routing. Routing uses the nomination's selected district and mandal.

The demo sample data uses placeholder identity-record areas `Area A` through `Area D`; they are not real jurisdiction mappings. The sample SQL does not provision station accounts.

The Tirupati constituency data migration loads 35 ZPTC mandals and 444 MPTC rows from the supplied workbook. Workbook MPTC locality names are blank, so entries use generated labels (`MPTC 1`, `MPTC 2`, etc.) from its seat-number column; these are placeholders, not verified official constituency names or locality coverage. Confirm them against the current official delimitation before production use.

## 7. Statuses to know

Status values are strings rather than a database enum; formatting/badges are centralized in `formatStatus()` and `statusBadge()` in [includes/functions.php](./includes/functions.php).

- `SUBMITTED`: just created.
- `POLICE_REVIEW`: automatic checks passed; assigned police decision is pending.
- `UNDER_REVIEW`: automatic checks incomplete, or an approved independent nomination still needs a symbol.
- `REJECTED`: nomination rejected by automated eligibility checks or by the assigned police station.
- `WAITING_FOR_PARTY_SELECTION`: police-approved party nomination waiting for the party decision.
- `PUBLISHED`: published independent nomination after police review/symbol assignment, or a party-selected nomination.
- `NOT_SELECTED`: party nomination not chosen/rejected by its party.
- `APPROVED`: legacy/other approval status still recognized in some public queries.
- Other legacy values may exist in sample data or older database rows (`VERIFYING`, `VERIFICATION_FAILED`, `PARTY_SELECTED`, `SYMBOL_PENDING`); check consumers before removing them.

## 8. Shared implementation conventions

- Pages are PHP templates with inline request handling and HTML output; there is no framework/router layer.
- Include shared functions with `require_once __DIR__ . '/../includes/functions.php'` (relative depth varies).
- Use `db()` for the PDO connection. It enables exception mode, associative fetches, and native prepares.
- Use prepared statements for variable SQL values and escape displayed database values with `htmlspecialchars()`.
- Mutating forms should include `csrfField()` and call `verifyCsrf()`.
- Use `setFlash()` / `displayFlash()` for user-visible feedback and `redirect()` / `appUrl()` for base-path-aware links.
- Use a transaction for multi-table nomination/decision changes. Add history with `addStatusHistory()`.
- Nomination documents must continue to be served through `public/document.php`, which authorizes the requesting user, party, admin, or assigned active police station before streaming the private stored file.
- Avoid copying implementations into the nested legacy `public/` tree without first establishing that it is the active deployment target.

## 9. Current police configuration and operational caveats

- Add or update station accounts at `/admin/police_stations.php`.
- Add one station account for each mandal at `/admin/police_stations.php`; the database enforces a unique station assignment per mandal.
- Tirupati accounts seeded by [20261119_add_mandal_police_station_accounts.sql](./database/migrations/20261119_add_mandal_police_station_accounts.sql) and [20261119_add_remaining_mandal_police_station_accounts.sql](./database/migrations/20261119_add_remaining_mandal_police_station_accounts.sql) are already mapped to their mandals. Identity-record and station `area` values may remain blank.
- Submission requires one active station for the selected district and mandal. The station is rechecked and locked inside the nomination transaction before assigning the request.
- Station assignment is stored on `police_reviews`; previously submitted requests do not move automatically if station assignments change.

## 10. Useful files for common changes

| Change | Start reading here |
|---|---|
| Candidate application fields/validation | [public/new_nomination.php](./public/new_nomination.php) |
| Nomination status transitions / checks / shared helpers | [includes/functions.php](./includes/functions.php) |
| Candidate tracking | [public/tracking.php](./public/tracking.php) |
| Station account management | [admin/police_stations.php](./admin/police_stations.php) |
| Station sign-in and queue | [police/login.php](./police/login.php), [police/dashboard.php](./police/dashboard.php) |
| Police decision and nomination transition | [police/review.php](./police/review.php) |
| Candidate document authorization | [public/document.php](./public/document.php) |
| Party ticket selection | [party/selection.php](./party/selection.php) |
| Election notification setup | [admin/elections.php](./admin/elections.php) |
| Serial-number release | [admin/serial_numbers.php](./admin/serial_numbers.php) |
| Database changes | [database/schema.sql](./database/schema.sql), then a new dated migration |

## 11. Police-routing validation notes

- Police assignment uses selected district and mandal, not identity or station area values.
- A nomination creates a pending `police_reviews` row for the matched station in the same transaction as the nomination.
- The station lookup rejects a missing mapping, and the admin UI/database prevent duplicate station assignments for a mandal.
- Requests are visible in the station's in-app queue only; no external notification integration or official NOC document generation is included.
