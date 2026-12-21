# Evaluation submission policy

Evaluation status, CSV export, and print reports default to the professor's
non-archived classes. Archived class history remains stored and authorized history
views are not deleted by this filter.

Once a student's account has a recorded evaluation, the application blocks new
invitations, resending other invitations, and submission through any other
outstanding invitation for that student. The student page replaces the send form
with an explanation and retains evaluation history and professor release controls.
This rule checks all of that student's requests, not just the newest request or
the active template version. It does not reset when Maintenance advances periods.

Send, resend, and supervisor submission serialize against the same student user
row within a database transaction. Submission also keeps its existing single-use
invitation checks. A second invitation cannot replace the original score.

Monitoring, class lists, exports, and print views prefer the earliest recorded
evaluation over later pending requests or historical duplicate scores. Existing
duplicate records are retained, not deleted or rewritten. Students without a
recorded evaluation can still send their first invitation normally.

These changes require no database migration or manual correction query.
