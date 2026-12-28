# Professor setup guide

Bud introduces the professor workspace in this order:

1. Create or review the active OJT class: program, class name, period, and schedule.
2. Review file categories and add genuine Basic / Other Requirements categories when needed.
3. Review and save the evaluation template before students request evaluations.
4. Explain enrollment requests, rosters, templates, announcements, and archiving.
5. Explain requirement progress, document review, and correction feedback.
6. Explain supervisor evaluations, request status, history, and releasing reviewed scores.
7. Explain professor certificate endorsement versus final coordinator validation.
8. Finish on the dashboard with reminders for skipped setup tasks and reports / analytics guidance.

## Behavior

- A professor gets one welcome on the first dashboard visit after this feature is deployed, including existing professor accounts. The POST welcome endpoint atomically claims `users.professor_setup_guide_seen_at`, scoped to the authenticated role-2 account. Other roles cannot claim it; payload account IDs are ignored.
- Skip tutorial or pause with the close button / Escape. Replay or resume from **+ Tools → Professor Tutorial**. Outside guided pages, that tool opens the dashboard with `setup-guide=1`.
- The three setup steps allow normal form interaction inside the spotlight and related setup modals. Normal continuation needs server-rendered saved-state markers and explicit review confirmation. Unsaved named form fields disable continuation. Reloading after a real save resumes the same step.
- **Skip for now** defers a setup task and leaves a recap reminder. Later steps are read-only explanations; no student approval, upload, score release, certificate decision, or destructive action is performed by the guide.
- Mandatory terms / password dialogs and unrelated application confirmations take priority. Mobile instructions can be minimized while entering fields. The shared student spotlight styling supports both guides without changing student behavior.
- Progress is browser-local metadata only under `internconnect.professor-setup.v1.<userId>`, with sessionStorage fallback. A per-login session nonce prevents an interrupted tutorial reopening automatically on a later login. Storage failure is explained; pausing restores normal page use.
- Existing permissions, validation, form submissions, and ownership rules remain authoritative. Guide completion proves neither setup completeness nor approval.
- The COC professor portal follows the existing coordinator-to-professor role inheritance. A coordinator using Professor View sees only certificates assigned to their linked professor profile, never the coordinator-wide list. Without a linked professor profile, the page shows an empty list so the explanation step remains available. Professor review actions still require an owned certificate; ordinary professors gain no coordinator access.
- Welcome and resume panels hide the contextual hint when there is no message, rather than rendering an empty yellow notice. Informational hints remain visible during actual guide steps.

## Deployment

Run the normal Laravel migration for `2026_12_28_000001_add_professor_setup_guide_seen_at_to_users.php`. Until it is applied, manual tutorial access remains available, but no automatic welcome is offered. No existing classes, categories, templates, or student records are modified by the migration. Rolling back removes only the welcome timestamp.

## Validation

- `node --test tests/Frontend/professor-setup-guide.test.cjs tests/Browser/professor-setup-guide.test.cjs tests/Browser/student-setup-guide.test.cjs`
- `php artisan test tests/Feature/ProfessorSetupGuideTest.php tests/Feature/StudentSetupGuideTest.php tests/Feature/StudentSetupWelcomeTest.php`
