# Student setup guide

Bud offers a **one-time, skippable welcome** on a new student's first dashboard visit after signing in. Choosing **Skip tutorial**, closing it, or completing it prevents future automatic welcomes. Students can manually open **+ Tools → Student Tutorial** to start, resume, or replay the guide. There is no separate floating tutorial button. On student pages outside the guided flow, this menu entry opens the dashboard and explicitly requests the guide.

Bud uses the existing waving, pointing and celebration mascot images and friendly, reviewed instructions. This is a scripted walkthrough, not a Gemini-generated conversation; no student form contents are sent to Bud AI. Normal Ask Bud chat remains separate.

## Deployment

Run `php artisan migrate --force` using the normal deployment process before testing first-login behavior. The migration adds nullable `users.student_setup_guide_seen_at` and marks students with recorded previous logins as already welcomed. Existing accounts without historical login timestamps cannot be reliably distinguished from never-used accounts and may receive a single invitation.

Only an authenticated student's own account can claim the welcome through POST `/student/setup-guide/welcome`. The null-to-timestamp update is atomic so multiple tabs cannot independently claim the same automatic welcome. No new external API credentials or tour library is needed.

## Workflow

1. **OJT Information:** highlights the real form. Students without a company can choose **Skip for now** to continue the guide and browse MOAs without entering placeholder data. A recap reminder asks them to return before starting OJT. Normal **Next** still needs saved company name/address and acknowledgement; new edits disable normal continuation until saved. A prefilled record can be reviewed instead. Completing this step normally clears its tutorial reminder.
2. **Class:** highlights the class panel. Students register without choosing a professor, then select their confirmed professor here once assignments are announced. Verify any automatically joined class, including program, section and school year, or join the appropriate class. **Next** requires a joined class and acknowledgement; **Skip for now** allows early registrants to continue the tutorial when the semester/professor assignment is not ready. This records only a tutorial deferral, never a class assignment or confirmation. Bud explains why the Class page matters (professor access, class announcements and files), and the final guide screen reminds the student to return and choose their professor/join the correct class. Completing the class step normally later clears that reminder.
3. **Notarized MOA:** highlights **Add/Browse MOA** and then its real dialog. Students can browse available company MOAs and use **View MOA** to check the document, workplace address, and available contact details before applying. **Use This MOA** is for a confirmed OJT company; confirming selection locks it to the account. Students can instead upload a new notarized MOA. Existing linked files are recognized as submissions, not approvals. Normal continuation requires a linked file; **Skip for now** defers this guide step and leaves a reminder at the end. Skipping never waives an actual system requirement.
4. **Requirements:** explanation only; nothing is uploaded by the guide. Existing category prerequisites and validation remain authoritative.
5. **Evaluation:** explains the supervisor request and professor release. Sending requests is deliberately blocked during this explanation.
6. **Completion Certificate:** explains end-of-training submission, optional professor endorsement, required coordinator validation and correction/resubmission. No upload is required during the explanation.
7. **Finish:** records only that the walkthrough was completed, not that OJT/documents were completed or approved.

## Interaction and accessibility

Four dimmed panels leave a highlighted opening around the active section. Only that section and the guide controls can be activated. Explanation steps also block the highlighted section from performing actions. Keyboard focus is restricted to the permitted controls; Escape pauses the guide. Back, pause/resume, minimize/expand and replay are available. On small screens, focusing a form field minimizes the instructions to make room for the keyboard.

Terms, password-setup, confirmation and other application dialogs take priority: the guide suspends its overlay and interaction restrictions until they close. The MOA upload dialog itself remains highlighted during the MOA step. Existing forms, validation, class join/leave confirmation and upload logic are not replaced or bypassed.

## Persistence and limitations

Welcome dismissal is stored on the server, so clearing browser storage or signing in on another device does not automatically show it again. The claim occurs only after terms/password dialogs are out of the way. If the claim request fails, the automatic invitation is suppressed; the manual Plus-tools entry remains available.

Step progress uses `internconnect.student-setup.v1.<userId>` in localStorage, with sessionStorage fallback. It survives page navigation/reloads on the same browser and is isolated by student ID. It is not synchronized across devices. A separate per-tab sessionStorage marker is bound to a fresh login nonce, so an interrupted active tutorial does not pop up on the next login; the student must choose it again from Plus tools. During an explicitly started walkthrough, page-to-page continuation still works automatically. Only step/status/OJT-, class-, and MOA-deferral metadata is stored, never form contents. Existing progress without new deferral fields is retained with those flags defaulting to false. Corrupt/old progress is safely reset. If storage is unavailable, a warning explains that changing pages may lose progress; the underlying system remains usable by pausing the guide.

## OJT information reminder after selecting an MOA

The student dashboard and Notarized MOA page show an inline, non-blocking reminder when the student has an uploaded or linked MOA file but has no saved company name or workplace address in OJT Information. Browsing available companies without selecting one does not trigger it. The reminder is based on current server records, not tutorial completion or browser storage, so it also helps students who skipped the whole guide. It disappears after the saved company name/address are present or the MOA is no longer associated with the student. Legacy unlinked uploads use the existing uploader-name fallback; a company linked only to someone else does not count. The reminder links to the existing OJT Information form and never redirects, blocks other pages, marks OJT started/completed, or creates/changes records. No new migration is needed for this reminder.

The guide is client-side assistance, not a security/approval control. Missing page targets do not silently count as completed. Students can pause to resolve prerequisites. Existing student accounts can also use the guide; no historical submissions are modified.

## Checks

- `php artisan test tests/Feature/StudentSetupGuideTest.php`
- `php artisan test tests/Feature/StudentSetupWelcomeTest.php`
- `node --test tests/Browser/student-setup-guide.test.cjs`
- Browser interaction checks should cover actual save/reload, class confirmation, optional MOA upload/skip, resume/replay, keyboard exit, blocked off-target actions, mobile layout and application-dialog priority.

Synthetic screenshot fixtures demonstrate UI behavior only, not live student submission evidence.
