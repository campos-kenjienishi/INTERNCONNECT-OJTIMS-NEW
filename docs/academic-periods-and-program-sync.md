# Academic periods and official program synchronization

## Ownership

- PUPTAS supplies the official program catalogue stored in `courses`.
- GuiSIS supplies student profile details and a student's program value, which must resolve to that official catalogue.
- InternConnect owns academic years and semesters. The existing student sync button now applies the single open default period from Maintenance as well as fetching personal/program data from GuiSIS. Class assignments are not transferred.

## Deployment and coordinator setup

1. Back up the database and deploy the related code together.
2. Run `php artisan migrate --force`. This adds `academic_periods`, `guisis_program_mappings`, nullable `students.academic_period_id` / `students.semester` columns, and `academic_year_rollovers` for pre-unlink snapshots. Existing student values are not backfilled, guessed, or overwritten by migration. A database already using academic settings only needs the new `2026_12_19_000001_create_academic_year_rollovers_table.php` migration.
3. In coordinator **Maintenance → School Year & Semester**, edit the year/semester and select **Save Settings**. There is one form, no configured-period list, and no open/default checkboxes. Saving automatically makes that combination the default used by onboarding and profile sync.
4. Onboarding prefills the saved settings. Students can change the starting year and semester before registration if the coordinator's settings are outdated. The ending year is automatically consecutive. If nothing is configured, these required fields start empty and the student can still enter valid values; this does not create or change Maintenance settings.
5. Clear cached views/configuration through your normal deployment process and verify the coordinator and student pages in staging.

For phpMyAdmin deployments without SSH, back up the website database, select it, and import `database/manual/2026_12_19_academic_settings.sql` instead of running these two migrations through Artisan. The script handles already-present expected tables/columns, registers the corresponding migration records, and ends with verification queries. Stop on any SQL error; DDL is not transactionally reversible. It does not set a default, archive a class, detach an MOA link, or overwrite existing student information. The unused mapping table is included solely to match the earlier migration already applied locally.

Period end years are consecutive automatically. Students' explicit onboarding choices are saved, not overwritten by the suggested defaults. Validation requires a starting year between 2000 and 2200, its consecutive ending year, and an allowed semester. A matching period ID is linked if one already exists; otherwise the link is null while the chosen year/semester snapshot is still saved. Students cannot change coordinator settings or force a period ID by submitting a forged ID.

Maintenance saves/reuses the selected period internally and retains previous rows solely to preserve existing references; historical rows are not displayed as an editable list. Saving settings does not mass-update student records. A later explicit profile sync applies the coordinator's currently saved default, including to students who chose a different period during onboarding, without transferring their classes. Previous and new period labels are audited. Missing/invalid defaults during sync retain existing academic values with a skipped-field explanation. GuiSIS year/semester values are never used.

## Confirmed school-year rollover

Moving from an existing default to a later school year runs a server-side impact preview before any settings or records change. Semester-only changes, backwards changes, repeated saves, and initial setup do not roll over records. The coordinator must review the counts, check confirmation, and submit the server-issued preview token. The preview expires after ten minutes; changed settings, affected records, target values, or actor require a new review. Client-submitted IDs/counts are not trusted.

If the current year was already saved (including initial setup), use **Review Previous-Year Records** in Maintenance. This explicitly previews cleanup against the saved year without moving it again. Confirmation follows the same token, expiry, history, and transaction safeguards. Regular same-year saves still never run cleanup. Records in the saved year are not previous-year records, even if they belong to another semester.

After confirmation, one transaction saves the new default, archives eligible classes, detaches eligible active MOA pivot links, records the original associations in `academic_year_rollovers.snapshot`, and writes the audit entry. Failed saves or audits roll back all of these operations. No rollover can unlink records before the history migration exists.

- Classes are archived using `classes.archived_at` only when they have a valid consecutive school year earlier than the target and no currently assigned students whose OJT is ongoing or unconfirmed. Already-archived classes are untouched. Existing rosters/enrollment records and student class IDs remain as history; there is no automatic class transfer. Professor selection cannot auto-assign a student to an archived class.
- MOA links are removed only for coordinator-confirmed OJT-completed students with a valid saved OJT period earlier than the target. This uses `ojt_period_start/end`, not the current profile period that GuiSIS sync may update. Ongoing and current/future-period links remain, even on shared MOAs. Links to a MOA explicitly tagged with the target or a future school year also remain. Missing/inconsistent OJT years and malformed nonempty MOA years are skipped and counted in the preview. If the lifecycle migration is missing, all otherwise eligible class archives and MOA-link removals remain protected.
- Unlinking removes only `company_student` associations after recording their IDs, student/company IDs, original timestamps, and year context in the snapshot. Company records, uploader authorship, renewal history, uploaded files, and submitted `file_requirements` are not deleted. Shared MOAs survive; an MOA also survives when its last prior-year student is detached. The active student-name display is refreshed while preserving other linked/manual names.
- A former student uploader must still be actively linked to edit a MOA. Historical uploader attribution alone does not authorize editing a shared MOA after unlinking. Existing authorized historical viewing is not removed.

Rollover does not reset requirement approval statuses, grades, evaluations, completion certificates, or OJT information. It does not retroactively clean orphaned or unidentified records. Existing professor unarchive controls remain available. Detached MOA associations are retained as an administrative recovery snapshot; changing the default backwards does not automatically restore them. Treat the snapshots as restricted academic history and follow the institution's retention/access policy.

## Program mapping

The smart resolver supports official names/codes, confirmed aliases, and equivalent wording/formatting: whitespace/case, punctuation, Unicode dashes/apostrophes, word order, and optional connector words such as "of", "in", and "major". English and Mathematics remain separate. `BSPSYCH` resolves to official `BSPSY`; the alternate GuiSIS education names resolve to their respective official programs. Per the team's confirmed correspondence between the 11 programs, GuiSIS `DOMT` / `Diploma in Office Management Technology` resolves automatically to PUPTAS `DOMT-LOM`. The saved value always uses the official PUPTAS name. Conflicting or multiple candidates remain ambiguous; unmatched free text is never saved as an official program.

There is no Smart Program Sync panel or manual mapping setup in Maintenance. Matching runs automatically during onboarding and student synchronization; official programs continue to be managed through the existing PUPTAS synchronization. Legacy `guisis_program_mappings` rows are ignored and their write endpoints have been removed. That unused table is retained for compatibility with the migration already applied locally; this change does not delete database records. Matching uses explicit codes and confirmed aliases, never array positions or programme counts alone.

Onboarding prefills only a resolved official program; otherwise the required selector stays empty. Validation rejects programs outside `courses`. Coordinator bulk sync uses this same resolver when filling empty programs and no longer inserts raw unmatched GuiSIS names; it does not mass-replace existing programs.

## Student sync

Student-initiated sync fetches the fresh student-number endpoint; it no longer falls back to a cached pool or name-only match. A returned student number must match, and a provided IdP UUID must match the local identity. Student identifiers are not rewritten. No matching fresh record means no changes and a retry/contact notice.

An existing incorrect program can be corrected to a resolved official program when no class is assigned. If a class is assigned, a differing program is retained and flagged for coordinator review. Valid GuiSIS year/section changes update the student's current profile even if a class is assigned. Sync keeps class IDs, enrollments, and class history unchanged and displays a class-assignment reminder when year/section changes. Students must check the Class page or ask the coordinator to arrange the correct class; there is no automatic transfer. Missing or malformed GuiSIS year/section values are skipped with an explanation rather than silently reported as unchanged.

Personal details are processed before one database transaction reads/locks the open default academic period and saves user/student changes and the audit record. Failed saves/audits roll back both personal and academic changes. An unavailable or mismatched GuiSIS identity stops the combined sync without applying a partial period update. The popup reports actual **Updated**, **Unchanged**, and **Skipped** values, including zero updates, and identifies each checked field's source as GuiSIS or InternConnect Maintenance. It no longer counts all populated fields as newly synchronized. Unresolved/class-conflicting programs and academic fields without a valid open default are explained as skipped. User-supplied text is escaped before display.

## Verification

### OJT lifecycle and account activity

Apply `2026_12_20_000001_add_student_ojt_lifecycle.php` before enabling completion review. It defaults existing students to **OJT Ongoing** and snapshots their currently recorded school year/semester as the OJT cohort. It does not infer completion from age, login activity, or an existing COC. Invalid years remain unknown and require review. This snapshot cannot reconstruct an older cohort if the profile was already changed before deployment; verify existing cohort values before finalizing completion.

New onboarding records save the chosen OJT cohort separately. Personal and coordinator profile sync continue updating the current academic period but do not overwrite the OJT cohort or completion state. Existing account approval and recent-activity tracking are unchanged; login activity never resets OJT completion or grants new account permissions.

In **Maintenance → Review OJT Completion**, the coordinator reviews 20 students per page. Only ongoing students from a prior saved OJT period are eligible. The latest non-superseded COC must be fully coordinator-approved for the same student account; submitted requirements must have no pending/rejected/unclassified records; the latest non-cancelled supervisor evaluation must be submitted and released by the professor. Missing records remain ongoing. The coordinator must also verify all institutional OJT obligations, including requirements the application cannot infer from missing submissions, and explicitly select and confirm students. No students are completed simply by saving new academic settings.

Confirmation revalidates the period, students, and eligibility under a transaction and writes an audit entry for each completion. Any failed eligibility check or audit rolls back the entire selected batch. It changes only OJT lifecycle fields, not account approval, class membership, files, or MOA associations. Future rollover cleanup separately protects ongoing students and shared classes.

The coordinator Students page defaults to ongoing OJT and offers **Completed** and **All OJT Records** filters. Recent account activity is displayed separately. Completed students retain their pre-existing account access and can still view/download records; signing in does not return them to the ongoing list.

### One-time legacy student classification

The first full start-to-end workflow cohort is **2026–2027 / 2nd Sem**, configured in `config/ojt.php`. This is a fixed adoption cutoff, not the moving default academic period in Maintenance. Later semester/year changes must not reclassify new-workflow students as legacy.

Use **Maintenance → Review Legacy Students** for older users who predate the COC workflow. Only ongoing records whose saved OJT period is strictly earlier than the fixed cutoff are eligible. Current/future and unknown cohorts are not changed. The coordinator explicitly selects verified old, no-longer-ongoing records, supplies a review note, and confirms. A COC upload is not required because **Legacy Inactive** is a historical classification, not proof of OJT completion.

The operation revalidates every selected student under a transaction, logs the actor/reason/cohort/status change, and rolls back all selections if any are ineligible or an audit fails. Account approval, UUIDs, login/activity fields, completion metadata, MOA links, class membership, and documents stay unchanged. Login or profile sync never resets this classification. Legacy records are available through **Legacy Inactive** or **All OJT Records**, but excluded from the default ongoing list. Automatic rollover cleanup still preserves their links/classes because they were not marked completed.

This option needs no additional schema migration after the OJT lifecycle migration. It does not change production records until the coordinator submits the review. Existing records whose OJT snapshot was already overwritten before migration must be verified separately rather than inferred from login dates or student-number prefixes.

### Coordinator GuiSIS sync

The coordinator Students page no longer offers the separate IDP UUID sync action. **Sync GuiSIS** calls the same `StudentGuidanceSync` service as the student's Account Information page. It uses fresh student-number lookups and the same UUID identity check, official-program resolver, year/section handling, demographic endpoints, Maintenance defaults, and per-student transaction/audit behavior. It never falls back to names/emails, overwrites student numbers/UUIDs, creates missing student profiles, or transfers class membership.

The coordinator UI sends sequential batches of two student accounts, keeping the initial upper user-ID bound fixed. New registrations after the run starts are left for the next run. Progress and final totals distinguish updated, unchanged, failed, and skipped fields. Up to 50 review notes are displayed. The browser does not auto-retry failed requests. An interrupted run may already have committed earlier students; each student's failed save is rolled back independently. Review the list before retrying. Refresh occurs only after the final confirmation.

Focused checks: `php artisan test tests/Feature/StudentProfileReadOnlyTest.php` and `node --test tests/Frontend/coordinator-guisis-sync.test.cjs tests/Frontend/process-feedback.test.cjs`.

Coordinator and professor Student OJT reports default to the open default school year and semester in Maintenance. Defaults filter records, not just labels; explicit report choices override them. Professor reports retain class ownership restrictions. Semester aliases are normalized. Older coordinator student records may use their matching class period when the student semester is missing. No configured period means no implicit period restriction.

MOA reports are not restricted by school year or semester: agreements can remain valid across periods. Both portals use Program and Status, ordered active, expiring soon, expired, then unknown. Status comes from agreement validity dates, not school-year labels. Print metadata reflects generated filters rather than unsaved dropdown changes.

`php artisan test tests/Feature/AcademicYearRolloverTest.php tests/Feature/AcademicSettingsTest.php tests/Feature/OnboardingIirTest.php tests/Feature/StudentProfileReadOnlyTest.php tests/Feature/StudentProfessorSelectionTest.php tests/Feature/MoaRenewalTest.php`

`node --test tests/Browser/onboarding-review.test.cjs`

These tests use synthetic responses and in-memory SQLite. They do not create or alter live student records. Staging checks should include rollover preview/cancel/confirm, stale confirmations, shared and last-student MOAs, unknown-year skips, saving an updated default, overriding it in onboarding, entering a valid year/semester with no configured default, previewing both review pages, a no-change sync, and a program mismatch for an already-enrolled student.
