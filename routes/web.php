<?php

use App\Http\Controllers\AccountInfo;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\OJTController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\EvaluationController;
use App\Http\Controllers\PassDocuController;
use App\Http\Controllers\MOAUploadController;
use App\Http\Controllers\CompletionCertificateController;
use App\Http\Controllers\ProfessorController;
use App\Http\Controllers\ForgotPassController;
use App\Http\Controllers\CoursePerSYController;
use App\Http\Controllers\MaintenanceController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\ChatbotController;
use App\Models\User;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

// ─── PUBLIC ROUTES (no auth required) ────────────────────────────────

Route::view('/', 'landing')->name('landing');
Route::get('/login-gateway', [AuthController::class, 'loginGateway'])->name('login.gateway');
Route::redirect('/login/gateway', '/login-gateway');

// IdP Authentication Routes
Route::get('/auth/login/external', [AuthController::class, 'showIdpTransition'])->name('login.external');
Route::get('/auth/redirect-to-idp', [AuthController::class, 'redirectToIdp'])->name('idp.redirect');
Route::get('/auth/callback', [AuthController::class, 'handleIdpCallback'])->name('idp.callback');

// IdP Onboarding
Route::get('/onboarding', [AuthController::class, 'showOnboarding'])->name('onboarding.show');
Route::post('/onboarding/sign-out', [AuthController::class, 'logout'])->name('onboarding.cancel');
Route::post('/onboarding/{email}', [AuthController::class, 'storeOnboarding'])->name('onboarding.store');

Route::get('/login', [AuthController::class,'login'])->name('login');
Route::get('/registration', [AuthController::class,'registration']);
Route::get('/check-email-availability', [AuthController::class, 'checkEmailAvailability'])->name('check-email-availability');
Route::post('/register-user', [AuthController::class,'registerUser'])->name('register-user');
Route::get('/fetch-professors/{semester}/{startYear}/{endYear}', [ProfessorController::class,'fetchProfessors'])->name('fetch.professors');
Route::post('/login-user',[AuthController::class,'loginUser'])->name('login-user')->middleware('throttle:login');
Route::get('/reset', [ForgotPassController::class,'resetP'])->middleware('throttle:password-reset');
Route::get('/forgot', [ForgotPassController::class,'forgotP']);
Route::post('/forgotPass', [ForgotPassController::class,'forgotPass'])->name('forgotPass')->middleware('throttle:password-recovery');
Route::post('/reset-password', [ForgotPassController::class, 'resetPass'])->name('password.reset')->middleware('throttle:password-reset');

Route::get('/terms', function () {
    return view('students.terms');
});

Route::get('/privacy', function () {
    return view('students.privacy');
});

Route::get('/evaluation/form/{token}', [EvaluationController::class, 'showSupervisorForm'])->name('evaluation.form.show');
Route::post('/evaluation/form/{token}/verification/send', [EvaluationController::class, 'sendSupervisorVerification'])->name('evaluation.verification.send')->middleware('throttle:10,10');
Route::post('/evaluation/form/{token}/verification/verify', [EvaluationController::class, 'verifySupervisorEmail'])->name('evaluation.verification.verify')->middleware('throttle:30,10');
Route::post('/evaluation/form/{token}/review', [EvaluationController::class, 'reviewSupervisorForm'])->name('evaluation.form.review');
Route::post('/evaluation/form/{token}', [EvaluationController::class, 'submitSupervisorForm'])->name('evaluation.form.submit');
Route::get('/evaluation/submitted', [EvaluationController::class, 'thankYou'])->name('evaluation.form.thankyou');
Route::post('/chatbot/message', [ChatbotController::class, 'message'])->name('chatbot.message');

// ─── AUTHENTICATED: ANY LOGGED-IN USER ──────────────────────────────

Route::middleware(['auth.session.custom'])->group(function () {
    Route::match(['get', 'post'], '/logout',[AuthController::class, 'logout']);
    Route::post('/auth/set-local-password', [AuthController::class, 'setLocalPassword'])->name('auth.setLocalPassword');
    Route::post('/student/accept-terms', [StudentController::class, 'acceptTerms'])->name('student.acceptTerms');
    Route::get('/completion-certificates/{certificate}/view', [CompletionCertificateController::class, 'view'])->name('completion-certificates.view')->middleware('throttle:document-previews');
    Route::get('/completion-certificates/{certificate}/download', [CompletionCertificateController::class, 'download'])->name('completion-certificates.download')->middleware('throttle:document-downloads');
});

// ─── OJT COORDINATOR (role 1) ───────────────────────────────────────

Route::middleware(['auth.session.custom', 'role:1'])->group(function () {
    Route::get('/dashboard',[AuthController::class,'dashboard']);
    Route::get('/analytics',[AuthController::class,'analytics'])->name('analytics');
    Route::get('/analytics/data',[AuthController::class,'coordinatorAnalyticsData'])->name('coordinator.analytics.data');
    Route::get('/analytics/drilldown',[AuthController::class,'coordinatorAnalyticsDrilldown'])->name('coordinator.analytics.drilldown');
    Route::get('/analytics/export/csv',[AuthController::class,'coordinatorAnalyticsExportCsv'])->name('coordinator.analytics.export.csv');
    Route::get('/analytics/export/pdf',[AuthController::class,'coordinatorAnalyticsExportPdf'])->name('coordinator.analytics.export.pdf');
    Route::get('/professorTab', [AuthController::class,'professorTab']);
    Route::post('/professorCreate', [AuthController::class,'professorCreate'])->name('professorCreate');
    Route::post('/coordinator/sync-faculty', [AuthController::class, 'syncFacultyFromFlss'])->name('coordinator.syncFaculty');
    Route::post('/coordinator/sync-users-idp', [AuthController::class, 'syncUsersFromIdp'])->name('coordinator.syncUsersIdp');
    Route::post('/coordinator/sync-users-guisis', [AuthController::class, 'syncUsersFromGuisis'])->name('coordinator.syncUsersGuisis');
    Route::post('/coordinator/prune-missing-faculty', [AuthController::class, 'pruneMissingFaculty'])->name('coordinator.pruneMissingFaculty');
    Route::post('/coordinator/transfer-role', [AuthController::class, 'transferCoordinatorRole'])->name('coordinator.transferRole');
    Route::put('/updateProfessor', [ProfessorController::class, 'update'])->name('updateProfessor');
    Route::get('/maintenance',[MaintenanceController::class,'maintenance']);
    Route::get('/coordinator/ojt-completion', [\App\Http\Controllers\OjtLifecycleController::class, 'index'])->name('ojt-completion.index');
    Route::post('/coordinator/ojt-completion', [\App\Http\Controllers\OjtLifecycleController::class, 'complete'])->name('ojt-completion.complete');
    Route::post('/coordinator/ojt-legacy-inactive', [\App\Http\Controllers\OjtLifecycleController::class, 'deactivateLegacy'])->name('ojt-completion.legacyInactive');
    Route::post('/coordinator/academic-periods', [\App\Http\Controllers\AcademicSettingsController::class, 'savePeriod'])->name('academic-periods.store');
    Route::post('/coordinator/retention/state', [\App\Http\Controllers\DataRetentionController::class, 'update'])->name('retention.update');
    Route::post('/coordinator/retention/preview', [\App\Http\Controllers\DataRetentionController::class, 'preview'])->name('retention.preview');
    Route::post('/coordinator/retention/dispose', [\App\Http\Controllers\DataRetentionController::class, 'dispose'])->middleware('throttle:5,1')->name('retention.dispose');
    Route::post('/coordinator/retention/{disposal}/retry', [\App\Http\Controllers\DataRetentionController::class, 'retry'])->middleware('throttle:5,1')->name('retention.retry');
    Route::post('/coordinator/sync-programs-puptas', [MaintenanceController::class, 'syncProgramsFromPuptas'])->name('coordinator.syncProgramsPuptas');
    Route::post('/remove/course/{id}', [MaintenanceController::class,'remove']);
    Route::post('/courses', [MaintenanceController::class,'courses'])->name('courses');
    Route::put('/courses/{id}', [MaintenanceController::class,'updateCourse'])->name('courses.update');
    Route::get('/auditlog', [MaintenanceController::class, 'auditTrail'])->name('auditlog');
    Route::get('/reports', [ReportsController::class, 'reports'])->name('reports');
    Route::match(['get', 'post'], '/OJTReports', [ReportsController::class, 'generateReport'])->name('studentojt.report.generate');
    Route::post('/reports/send-email', [ReportsController::class, 'sendEmail'])->name('reports.send.email');
    Route::get('/reportsExpired', [ReportsController::class, 'reportsExpired'])->name('reportsExpired');
    Route::match(['get', 'post'], '/ExpiredMOAReports', [ReportsController::class, 'generateMOAReport'])->name('reports.generate');

    Route::get('/MOA', [CompanyController::class,'companies']);
    Route::get('/MOA/assignable-students', [CompanyController::class, 'assignableStudents'])->name('moa.assignableStudents');
    Route::post('/company/{id}/unlink-students', [MOAUploadController::class, 'unlinkStudents'])->name('moa.unlinkStudents');
    Route::put('/company/{id}', [CompanyController::class,'companyUpdate'])->middleware('upload.lock')->name('company.update');
    Route::post('/company/{id}/renew', [CompanyController::class, 'renewMoa'])->middleware('upload.lock')->name('company.renew');
    Route::post('/uploadMOA', [MOAUploadController::class,'uploadfile']);
    Route::post('/moa/remove/{id}', [MOAUploadController::class,'remove']);
    Route::get('/moa/view/{companyId}', [MOAUploadController::class, 'view'])->name('moa.view');
    Route::get('/moa/unlock-requests', [MOAUploadController::class, 'unlockRequests'])->name('coordinator.moa.unlockRequests');
    Route::post('/moa/unlock-requests/{id}/approve', [MOAUploadController::class, 'approveUnlock'])->name('coordinator.moa.approveUnlock');
    Route::post('/moa/unlock-requests/{id}/deny', [MOAUploadController::class, 'denyUnlock'])->name('coordinator.moa.denyUnlock');
    Route::get('/coordinator/student-requirements', [PassDocuController::class, 'coordinatorStudentRequirements'])->name('coordinator.studentRequirements');
    Route::get('/coordinator/completion-certificates', [CompletionCertificateController::class, 'coordinatorIndex'])->name('coordinator.completion-certificates.index');
    Route::post('/coordinator/completion-certificates/{certificate}/approve', [CompletionCertificateController::class, 'coordinatorApprove'])->name('coordinator.completion-certificates.approve');
    Route::post('/coordinator/completion-certificates/{certificate}/reject', [CompletionCertificateController::class, 'coordinatorReject'])->name('coordinator.completion-certificates.reject');
    Route::get('/coordinator/requirements/view/{id}', [PassDocuController::class, 'coordinatorViewRequirement'])->name('coordinator.requirements.view')->middleware('throttle:document-previews');
    Route::get('/coordinator/requirements/download/{id}', [PassDocuController::class, 'coordinatorDownloadRequirement'])->name('coordinator.requirements.download')->middleware('throttle:document-downloads');
    Route::post('/sendFile', [MOAUploadController::class,'sendFiles']);
    Route::get('/send/download/{file}', [MOAUploadController::class, 'downloadFile'])->name('download.file')->middleware('throttle:document-downloads');
    Route::post('/status/{studentNum}', [StudentController::class,'update']);
    Route::get('/studentLists', [StudentController::class,'StuList']);
    Route::get('/ojt-report', [OJTController::class, 'showForm'])->name('ojt.report.form');
    Route::post('/ojt-report', [OJTController::class, 'generateReport'])->name('ojt.report.generate');
    Route::get('/accountinfo', [AccountInfo::class,'accountinfo']);
    Route::put('/edit/{email}', [AccountInfo::class,'editojt']);
    Route::get('/pending',[AuthController::class,'pending']);
    Route::post('/removeProfessor/{id}', [ProfessorController::class, 'removeProfessor'])->name('removeProfessor');
});

// ─── STUDENT (role 0) ───────────────────────────────────────────────

Route::middleware([
    \App\Http\Middleware\AuthMiddleware::class,
    \App\Http\Middleware\RoleMiddleware::class . ':0',
])->group(function () {
    Route::get('/student/home', [StudentController::class, 'home'])->name('student_home');
    Route::post('/student/setup-guide/welcome', [\App\Http\Controllers\StudentSetupGuideController::class, 'acknowledgeWelcome'])->name('student.setup-guide.welcome');
    Route::match(['get', 'post'], 'student/login',[AuthController::class, 'logout']);
    Route::get('/student/accountinfo', [StudentController::class,'student_acc']);
    Route::put('/student/edit/{email}', [StudentController::class,'edit']);
    Route::post('/student/sync-guidance', [StudentController::class, 'syncFromGuidance'])->name('student.syncGuidance');
    Route::get('/student/class', [StudentController::class,'class']);
    Route::put('/student/update-professor', [StudentController::class, 'updateProfessor'])->name('student.updateProfessor');
    Route::post('/student/join/{email}/{classId}', [StudentController::class,'join']);
    Route::post('/student/leave', [StudentController::class,'leave']);
    Route::get('/student/files', [StudentController::class,'fileSee']);
    Route::get('/student/ojtinfo', [StudentController::class,'ojtInformation']);
    Route::put('/student/ojtEdit/{studentNum}', [StudentController::class,'ojt_edit']);
    Route::get('/student/MOA', [CompanyController::class,'companiesup']);
    Route::post('/student/MOA/link', [CompanyController::class,'linkExistingMoa'])->name('student.moa.link');
    Route::put('/student/MOA/{id}', [CompanyController::class,'companyUpdate'])->middleware('upload.lock')->name('student.moa.update');
    Route::post('/student/moa/remove/{id}', [MOAUploadController::class,'studentRemove'])->name('student.moa.remove');
    Route::post('/student/moa/request-unlock', [MOAUploadController::class, 'requestUnlock'])->name('student.moa.requestUnlock');
    Route::post('/student/moa/toggle-inhouse', [MOAUploadController::class, 'toggleInhouse'])->name('student.moa.toggleInhouse');
    Route::get('/student/pending', [CompanyController::class,'pending']);
    Route::get('/student/requirements', [PassDocuController::class,'fileReq']);
    Route::get('/student/completion-certificate', [CompletionCertificateController::class, 'studentIndex'])->name('student.completion-certificate.index');
    Route::post('/student/completion-certificate', [CompletionCertificateController::class, 'upload'])->name('student.completion-certificate.upload');
    Route::post('/uploadReq', [PassDocuController::class,'fileReqCreate']);
    Route::get('/student/requirements/view/{id}', [PassDocuController::class,'viewFile'])->middleware('throttle:document-previews');
    Route::get('/student/requirements/download/{id}', [PassDocuController::class,'downloadStudent'])->middleware('throttle:document-downloads');
    Route::post('/remove/filesReq/{id}', [PassDocuController::class,'removeFile']);
    Route::get('/student/evaluation', [EvaluationController::class, 'studentIndex'])->name('student.evaluation');
    Route::post('/student/evaluation/send', [EvaluationController::class, 'sendEvaluationForm'])->name('student.evaluation.send');
    Route::post('/student/evaluation/{requestId}/resend', [EvaluationController::class, 'resendEvaluationForm'])->name('student.evaluation.resend');
    Route::post('/student/evaluation/{requestId}/cancel', [EvaluationController::class, 'cancelEvaluationForm'])->name('student.evaluation.cancel');
    Route::get('/student/evaluation/{requestId}', [EvaluationController::class, 'studentShowEvaluation'])->name('student.evaluation.show');
});

// ─── PROFESSOR (role 2) ─────────────────────────────────────────────

Route::middleware(['auth.session.custom', 'role:2'])->group(function () {
    Route::post('/professor/setup-guide/welcome', [\App\Http\Controllers\ProfessorSetupGuideController::class, 'acknowledgeWelcome'])->name('professor.setup-guide.welcome');
    Route::get('/professor/home',[AuthController::class,'professor_home'])->name('professor_home');
    Route::get('/professor/analytics',[AuthController::class,'professorAnalytics'])->name('professor.analytics');
    Route::get('/professor/analytics/data',[AuthController::class,'professorAnalyticsData'])->name('professor.analytics.data');
    Route::get('/professor/analytics/drilldown',[AuthController::class,'professorAnalyticsDrilldown'])->name('professor.analytics.drilldown');
    Route::get('/professor/analytics/export/csv',[AuthController::class,'professorAnalyticsExportCsv'])->name('professor.analytics.export.csv');
    Route::get('/professor/analytics/export/pdf',[AuthController::class,'professorAnalyticsExportPdf'])->name('professor.analytics.export.pdf');
    Route::get('/professor/analytics/print',[AuthController::class,'professorAnalyticsPrint'])->name('professor.analytics.print');
    Route::match(['get', 'post'], '/professor/login',[AuthController::class, 'logout']);
    Route::get('/professor/accountinfo', [AccountInfo::class,'profAcc']);
    Route::put('/professor/edit/{id}', [AccountInfo::class,'edit']);
    Route::put('/professor/change_password/{id}', [AccountInfo::class,'change_password']);
    Route::get('/professor/class', [ProfessorController::class,'class']);
    Route::get('/professor/listStudents/{roomId}', [ProfessorController::class,'show']);
    Route::get('/professor/classList/{roomId}', [ProfessorController::class,'show_list']);
    Route::get('/professor/requirement-status', [ProfessorController::class,'requirementStatusClasses'])->name('professor.requirementStatus.classes');
    Route::get('/professor/requirement-status/{roomId}', [ProfessorController::class,'requirementStatus'])->name('professor.requirementStatus');
    Route::get('/professor/completion-certificates', [CompletionCertificateController::class, 'professorIndex'])->name('professor.completion-certificates.index');
    Route::post('/professor/completion-certificates/{certificate}/approve', [CompletionCertificateController::class, 'professorApprove'])->name('professor.completion-certificates.approve');
    Route::post('/professor/completion-certificates/{certificate}/reject', [CompletionCertificateController::class, 'professorReject'])->name('professor.completion-certificates.reject');
    Route::post('/professor/approve/{email}', [ProfessorController::class,'approve']);
    Route::post('/professor/approve-all/{roomId}', [ProfessorController::class,'approveAll']);
    Route::post('/professor/deny/{email}', [ProfessorController::class,'deny']);
    Route::get('/professor/upload', function () {
        return redirect('/professor/class');
    });
    Route::get('/allStudents', [ProfessorController::class,'allStudents']);
    Route::post('/roomCreate', [ProfessorController::class,'roomCreate'])->name('roomCreate');
    Route::put('/roomUpdate/{id}', [ProfessorController::class,'roomUpdate'])->name('roomUpdate');
    Route::post('/roomArchive/{id}', [ProfessorController::class,'roomArchive'])->name('roomArchive');
    Route::post('/roomUnarchive/{id}', [ProfessorController::class,'roomUnarchive'])->name('roomUnarchive');
    Route::post('/roomDelete/{id}', [ProfessorController::class,'roomDelete'])->name('roomDelete');
    Route::get('/professor/maintain',[PassDocuController::class,'maintainFileCategory']);
    Route::post('/fileCategory', [PassDocuController::class,'fileCategory']);
    Route::put('/fileCategory/{id}', [PassDocuController::class,'updateCategory'])->name('fileCategory.update');
    Route::post('/remove/files/{id}', [PassDocuController::class,'removeCategory']);
    Route::get('/studentrequire',[PassDocuController::class,'studentRequirements']);
    Route::post('/update/approve/status/bulk', [PassDocuController::class, 'updateApproveStatusBulk']);
    Route::post('/update/approve/status/{id}', [PassDocuController::class, 'updateApproveStatus']);
    Route::post('/update/denied/status/{id}', [PassDocuController::class, 'updateDeniedStatus']);
    Route::get('/requireview',[PassDocuController::class,'requirementsView']);
    Route::get('/reportsExpiredProf', [ReportsController::class, 'reportsExpiredProf'])->name('reportsExpiredProf');
    Route::match(['get', 'post'], '/professor/reports', [ReportsController::class, 'professorStudentReports'])->name('professor.reports');
    Route::match(['get', 'post'], '/ExpiredMOAReportsProf', [ReportsController::class, 'generateMOAReportProf'])->name('reports.generate.prof');
    Route::post('/professor/template/remove/{id}', [FileController::class, 'removeProfessorTemplate']);
    Route::get('/professor/evaluation', [EvaluationController::class, 'professorIndex'])->name('professor.evaluation');
    Route::get('/professor/evaluation/class/{classId}', [EvaluationController::class, 'professorClassList'])->name('professor.evaluation.class');
    Route::get('/professor/evaluation/export', [EvaluationController::class, 'exportProfessorEvaluation'])->name('professor.evaluation.export');
    Route::get('/professor/evaluation/print', [EvaluationController::class, 'printProfessorEvaluation'])->name('professor.evaluation.print');
    Route::get('/professor/evaluation/history/{studentId}', [EvaluationController::class, 'professorStudentHistory'])->name('professor.evaluation.history');
    Route::put('/professor/evaluation/template/{templateId}', [EvaluationController::class, 'updateTemplate'])->name('professor.evaluation.template.update');
    Route::get('/professor/evaluation/{requestId}', [EvaluationController::class, 'professorShowEvaluation'])->name('professor.evaluation.show');
    Route::post('/professor/evaluation/{requestId}/release', [EvaluationController::class, 'releaseEvaluationToStudent'])->name('professor.evaluation.release');
});

// ─── SHARED: ALL AUTHENTICATED USERS (roles 0, 1 & 2) ──────────────

Route::middleware(['auth.session.custom', 'role:0,1,2'])->group(function () {
    Route::get('/download/{file}', [FileController::class,'download'])->middleware('throttle:document-downloads');
    Route::get('/view/file/{file}', [FileController::class, 'viewFile'])->name('template.view')->middleware('throttle:document-previews');
    Route::put('/change_password/{id}', [AccountInfo::class,'change_password']);
    Route::post('/change_password/verify-current/{id}', [AccountInfo::class,'verifyCurrentPassword']);
    Route::post('/announcements', [AnnouncementController::class,'announcement']);
    Route::post('/announcements/audience/professors', [\App\Http\Controllers\TargetedAnnouncementController::class, 'professors'])->middleware('throttle:60,1')->name('announcements.professors');
    Route::post('/announcements/audience/preview', [\App\Http\Controllers\TargetedAnnouncementController::class, 'preview'])->middleware('throttle:30,1')->name('announcements.preview');
    Route::post('/announcements/{id}/retry-emails', [\App\Http\Controllers\TargetedAnnouncementController::class, 'retryEmails'])->middleware('throttle:10,1')->name('announcements.emails.retry');
    Route::post('/announcements/ojt-professors', [\App\Http\Controllers\TargetedAnnouncementController::class, 'designate'])->name('announcements.designate');
    Route::delete('/announcements/ojt-professors/{id}', [\App\Http\Controllers\TargetedAnnouncementController::class, 'removeDesignation'])->name('announcements.designations.destroy');
    Route::get('/companyCreate', function () {
        $user = User::where('id', session('loginId'))->first();
        $fallbackPath = $user && (int) $user->role === 0 ? '/student/MOA' : '/MOA';

        return redirect($fallbackPath)
            ->with('fail', 'The MOA upload link was reopened incorrectly. Please submit the notarized MOA from the form again if needed.');
    });
    Route::post('/companyCreate', [CompanyController::class,'companyCreate'])->middleware('upload.lock')->name('companyCreate');
    Route::post('/moa/duplicate-check', [CompanyController::class, 'checkDuplicate'])->middleware('throttle:30,1')->name('moa.duplicateCheck');
    Route::get('/print-data/{company}', [MOAUploadController::class, 'printData'])->name('print-data');
    Route::get('/voucher/{company}', [CompanyController::class,'voucher'])->name('voucher');
    Route::post('/notify/{studentNum}', [StudentController::class, 'notify']);
    Route::get('/moa/download/{file}', [MOAUploadController::class,'download'])->middleware('throttle:document-downloads');
    Route::get('/moa/file/{company}/preview', [MOAUploadController::class, 'preview'])->name('moa.file.preview')->middleware('throttle:document-previews');
    Route::get('/moa/{company}/renewals', [MOAUploadController::class, 'renewalHistory'])->name('moa.renewals.history')->middleware('throttle:60,1');
    Route::get('/moa/renewals/{renewal}/{version}/preview', [MOAUploadController::class, 'renewalPreview'])->name('moa.renewals.preview')->middleware('throttle:document-previews');
    Route::get('/moa/renewals/{renewal}/{version}/download', [MOAUploadController::class, 'renewalDownload'])->name('moa.renewals.download')->middleware('throttle:document-downloads');
});

// ─── SHARED: COORDINATOR + PROFESSOR (roles 1 & 2) ── Reports ───────

Route::middleware(['auth.session.custom', 'role:1,2'])->group(function () {
    Route::put('/announcements/{announcement}', [AnnouncementController::class, 'update'])->name('announcements.update');
    Route::delete('/announcements/{announcement}', [AnnouncementController::class, 'destroy'])->name('announcements.destroy');
    Route::post('/reportsExpired/send-email', [ReportsController::class, 'sendEmailExpired'])->name('reportsExpired.send.email');
    Route::post('/reports/ai/ask', [ReportsController::class, 'askAi'])->name('reports.ai.ask');
    Route::post('/reports/ai/insight', [ReportsController::class, 'generateAiInsight'])->name('reports.ai.insight');
    Route::get('/requirements/preview/{id}', [PassDocuController::class, 'previewRequirement'])->name('requirements.preview')->middleware('throttle:document-previews');
});

// ─── SHARED: COORDINATOR + PROFESSOR (roles 1 & 2) ─────────────────

Route::middleware(['auth.session.custom', 'role:1,2'])->group(function () {
    Route::post('/uploadfile', [FileController::class,'uploadfile'])->middleware('upload.lock');
    Route::get('/download/req/{file}', [PassDocuController::class,'download'])->middleware('throttle:document-downloads');
    Route::post('/coordinator/student/toggle-inhouse/{id}', [PassDocuController::class, 'toggleStudentInhouse'])->name('coordinator.student.toggleInhouse');
});

Route::middleware(['auth.session.custom', 'role:1'])->group(function () {
    Route::get('/uploadpage', [FileController::class, 'show'])->name('uploadpage');
    Route::get('/view/{is}', [FileController::class,'view']);
    Route::post('/remove/{id}', [FileController::class,'remove']);
    Route::post('/remove/file/{id}', [FileController::class,'remove']);
    Route::get('/search', [FileController::class,'search']);
});
