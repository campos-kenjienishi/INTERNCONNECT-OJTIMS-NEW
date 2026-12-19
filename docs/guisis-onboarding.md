# Mandatory GuiSIS IIR for new student onboarding

New students entering the IdP onboarding flow must have a GuiSIS IIR/student profile before InternConnect creates their account. Existing accounts and their login flows are unchanged.

Both GET `/onboarding` and POST `/onboarding/{email}` request the documented `GET /integrations/students/idp/{idpUuid}` endpoint afresh, using the existing M2M credentials. This avoids the general student-list cache and name-only matching. If the returned UUID is present, it must match. The submitted student number must match the verified record, and the route email must match the IdP onboarding session.

## Verification scope

Per the requested GuiSIS flow, the IIR is represented by the student's profile. A successful profile response containing a student number allows onboarding. This is a **profile-presence requirement**, not an independent verification that every IIR field is filled or university-approved. The supplied API reference does not document a separate completion flag. If GuiSIS exposes one later, extend the verifier accordingly.

1. A new student signs in to InternConnect using IdP.
2. If no GuiSIS profile exists, InternConnect displays “No IIR detected.”
3. The student selects **Open GuiSIS**, signs in or creates an account there, then completes/submits the IIR.
4. The student returns to InternConnect and selects **Check Again**.
5. Once the profile exists, onboarding continues with prefilled details and a verified, read-only student number.

Professor selection is not part of onboarding. Registration does not require a populated professor or schedule list, and new student profiles start with no adviser or class assignment. Any professor value submitted in an old or modified onboarding form is ignored. Students choose their confirmed OJT professor later through **Class → Save Professor**, then review/join the appropriate class using the existing class workflow. They can keep their account while waiting for next semester's assignments. Existing students' assignments are unchanged; no migration is required.

`GUISIS_WEBSITE_URL` defaults to `https://www.guisis.dllbsit2027.com/`. Override it if the official website changes, then refresh Laravel's cached configuration using the deployment procedure.

## Blocking states

- HTTP 404 from the authenticated profile lookup: “No IIR detected,” instructions to complete the IIR in GuiSIS.
- Successful profile missing its student number: incomplete-record guidance.
- API/authentication failure, timeout, invalid response or mismatched UUID: temporary-unavailability notice, never manual registration.

All blocking states provide Open GuiSIS, Check Again and Sign Out. Sign Out clears the local onboarding session. No account or demographic record is created while blocked. Retry and final submission both check afresh, so newly created GuiSIS profiles do not wait for the student-list cache to expire.

Legacy GET `/registration` and POST `/register-user` now redirect to IdP sign-in, or to onboarding when an IdP onboarding session already exists. They cannot independently create local student accounts and bypass the requirement. Existing-account local and IdP sign-in are unchanged. Administrative imports/synchronization are outside this self-registration gate.

## Student account information

Student Account Information is read-only for all students. The page identifies GuiSIS as the information source, links to GuiSIS for corrections, and retains the existing server-side GuiSIS synchronization action. Direct requests to the student profile-edit endpoint return HTTP 403, including attempts to change another student's record. The password modal remains independent of the disabled profile fields; students can change only their own local password after current-password verification. OJT placement/company details and class workflows are separate and remain unchanged.

Programs from GuiSIS are smart-matched to InternConnect's official PUPTAS-backed list using official codes, confirmed aliases, and equivalent wording/formatting without guessing between majors. A student sync can correct a populated program when it has an unambiguous official match and no class is assigned; unresolved and class-conflicting values are retained and explained. The same sync applies the coordinator's single open default academic year/semester from InternConnect Maintenance, not GuiSIS, without transferring class assignments. See [academic-periods-and-program-sync.md](academic-periods-and-program-sync.md) for deployment, mappings, and history safeguards.

`php artisan test tests/Feature/StudentProfileReadOnlyTest.php`

## Onboarding validation

Onboarding has three steps: personal information, academic information, and **Review & Confirm**. The review shows every onboarding field and highlights the full program/major. Students can return to edit academic details without losing their choices; returning to review refreshes the summary and clears confirmation. They must check the accuracy checkbox before the browser submits registration, and the server also requires accepted confirmation. Enter on earlier steps opens review rather than creating the account. Review navigation is a client-side safeguard, not a replacement for server-side identity and field validation.

The program selector starts with an empty placeholder unless GuiSIS matches an official program or a previous submission supplied a selection. It no longer silently selects the first program when the GuiSIS value is missing or unmatched. Personal information remains read-only, and professor/class selection remains deferred.

The review is split into two shorter pages: personal details and student number first, then academic details and final confirmation. Only the second review page has the registration button. Enter on the first review page advances to the second without submitting. Switching review pages clears the accuracy checkbox.

All student-entered academic fields have a required asterisk. The server requires student number, program, an allowed semester, academic-year start/end, year and section, and accepted review confirmation before account creation. Middle name is explicitly optional for students without one; IdP personal details remain read-only, and professor/class selection is still deferred.

School year and semester are suggested from **Maintenance → School Year & Semester**, but both remain editable in onboarding. Students can correct an outdated suggestion or enter their own valid values when the coordinator has not saved settings yet. Their explicit choices survive review and validation retries and are saved to their own profile without changing Maintenance defaults. Later profile sync still applies the coordinator's current settings as described in the academic-period guide.

`php artisan test tests/Feature/OnboardingIirTest.php`

`node --test tests/Browser/onboarding-review.test.cjs`

Automated tests use synthetic API responses and isolated SQLite databases, not live student accounts. Verify the real profile response shape and missing-record-to-Check-Again flow in staging before release.
