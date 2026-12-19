# Advisory MOA duplicate-name warning

New MOA uploads by students and coordinators check the entered company name before submitting the PDF. Matching ignores case, extra whitespace, punctuation, and equivalent legal abbreviations (Corp./Corporation, Inc./Incorporated, Co./Company, Ltd./Limited). It does not compare PDF contents, establish that two agreements are identical, or guess between different department names.

If a match exists, the user chooses **Go Back & Review** or **Upload Anyway**. Separate department agreements remain allowed. A failed check offers an explicit **Continue Upload** option; the advisory never replaces server-side file/security validation or authorization. Edits and renewals are not checked against themselves.

The authenticated, rate-limited POST endpoint `/moa/duplicate-check` receives only the company name. It returns a boolean, count, and match basis; no files, record IDs, student details, or other agreement metadata are returned. The check does not modify records, and the PDF is sent only through the normal upload flow after confirmation. Approval applies only to the checked name and file selection. Canceling retains the form and selected file.

Verification: `php artisan test tests/Feature/MoaDuplicateCheckTest.php` and `node --test tests/Frontend/moa-duplicate-check.test.cjs tests/Frontend/process-feedback.test.cjs`.
