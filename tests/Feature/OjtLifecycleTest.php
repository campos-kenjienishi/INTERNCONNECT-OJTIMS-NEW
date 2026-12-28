<?php

namespace Tests\Feature;

use App\Http\Middleware\PreventRequestsDuringMaintenance;
use App\Models\AcademicPeriod;
use App\Models\Student;
use App\Models\User;
use App\Services\AcademicYearRollover;
use App\Services\GuidanceApiService;
use App\Services\OjtLifecycle;
use App\Services\StudentGuidanceSync;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OjtLifecycleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'ojt_lifecycle_testing',
            'database.connections.ojt_lifecycle_testing' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'cache.default' => 'array',
        ]);
        DB::purge('ojt_lifecycle_testing');
        Http::preventStrayRequests();
        $this->withoutMiddleware(PreventRequestsDuringMaintenance::class);
        $tables = [
            'users' => ['full_name', 'first_name', 'last_name', 'middle_name', 'suffix', 'role', 'status', 'idp_user_id', 'last_activity_at'],
            'students' => ['user_id', 'class_id', 'studentNum', 'course', 'adviser_name', 'school_year_start', 'school_year_end', 'semester', 'year_and_section', 'contact_number', 'address', 'date_of_birth', 'academic_period_id'],
            'academic_periods' => ['year_start', 'year_end', 'semester', 'is_default', 'is_open'],
            'completion_certificates' => ['student_id', 'student_user_id', 'version', 'status', 'superseded_at', 'coordinator_reviewed_at', 'coordinator_reviewed_by'],
            'file_requirements' => ['uploader_user_id', 'uploadedBy', 'fileName', 'file', 'status'],
            'ojt_evaluation_requests' => ['student_id', 'status'],
            'ojt_evaluations' => ['request_id', 'released_to_student_at'],
            'courses' => ['course', 'acronym'],
            'classes' => ['school_year_start', 'school_year_end', 'archived_at'],
            'companies' => ['company_name', 'school_year', 'student_names_display', 'file'],
            'company_student' => ['company_id', 'student_id'],
            'o_j_t_information' => ['studentNum'],
            'audit_logs' => ['user_id', 'user_name', 'user_role', 'affected_user_id', 'affected_name', 'module', 'action', 'description', 'ip_address'],
        ];
        foreach ($tables as $name => $columns) {
            Schema::create($name, function (Blueprint $table) use ($columns) {
                $table->id();
                foreach ($columns as $column) $table->string($column)->nullable();
                $table->timestamps();
            });
        }
        DB::table('users')->insert([
            ['id' => 1, 'full_name' => 'Coordinator', 'first_name' => 'Coordinator', 'last_name' => '', 'role' => 1, 'status' => 1, 'idp_user_id' => 'coordinator'],
            ['id' => 2, 'full_name' => 'Completed Candidate', 'first_name' => 'Completed', 'last_name' => 'Candidate', 'role' => 0, 'status' => 1, 'idp_user_id' => 'student-2'],
            ['id' => 3, 'full_name' => 'Late Starter', 'first_name' => 'Late', 'last_name' => 'Starter', 'role' => 0, 'status' => 1, 'idp_user_id' => 'student-3'],
        ]);
        foreach ([10 => 2, 11 => 3] as $studentId => $userId) {
            DB::table('students')->insert(['id' => $studentId, 'user_id' => $userId, 'class_id' => 27, 'studentNum' => 'STU-' . $userId,
                'school_year_start' => 2026, 'school_year_end' => 2027, 'semester' => '1st Sem', 'year_and_section' => '3-1']);
        }
        $this->migration()->up();
        DB::table('academic_periods')->insert(['id' => 1, 'year_start' => 2026, 'year_end' => 2027, 'semester' => '2nd Sem', 'is_default' => 1, 'is_open' => 1]);
        DB::table('completion_certificates')->insert([
            ['id' => 1, 'student_id' => 10, 'student_user_id' => 2, 'version' => 1, 'status' => 'approved', 'coordinator_reviewed_at' => now(), 'coordinator_reviewed_by' => 1],
            ['id' => 2, 'student_id' => 11, 'student_user_id' => 3, 'version' => 1, 'status' => 'pending_professor', 'coordinator_reviewed_at' => null, 'coordinator_reviewed_by' => null],
        ]);
        DB::table('ojt_evaluation_requests')->insert(['id' => 1, 'student_id' => 2, 'status' => 'submitted']);
        DB::table('ojt_evaluations')->insert(['request_id' => 1, 'released_to_student_at' => now()]);
        DB::table('classes')->insert(['id' => 27, 'school_year_start' => 2025, 'school_year_end' => 2026]);
        DB::table('companies')->insert(['id' => 20, 'company_name' => 'Shared MOA', 'school_year' => '2025-2026', 'file' => 'preserved.pdf']);
        DB::table('company_student')->insert([['company_id' => 20, 'student_id' => 10], ['company_id' => 20, 'student_id' => 11]]);
        (require database_path('migrations/2026_12_19_000001_create_academic_year_rollovers_table.php'))->up();
        $this->withSession(['loginId' => 1]);
        $this->withCookie(config('session.cookie'), session()->getId());
        Cache::put('active_session_id:1', session()->getId(), 600);
    }

    protected function tearDown(): void
    {
        DB::purge('ojt_lifecycle_testing');
        parent::tearDown();
    }

    private function migration()
    {
        return require database_path('migrations/2026_12_20_000001_add_student_ojt_lifecycle.php');
    }

    private function review(int $studentId = 10): array
    {
        return app(OjtLifecycle::class)->review(Student::findOrFail($studentId), AcademicPeriod::findOrFail(1));
    }

    private function complete(array $studentIds = [10], array $extra = [])
    {
        return $this->withCredentials()->post('/coordinator/ojt-completion', array_merge([
            'student_ids' => $studentIds, 'academic_period_id' => 1, 'confirmed' => 1,
        ], $extra));
    }

    private function legacyInactive(array $studentIds = [10, 11], array $extra = [])
    {
        return $this->withCredentials()->post('/coordinator/ojt-legacy-inactive', array_merge([
            'student_ids' => $studentIds, 'confirmed' => 1,
            'reason' => 'Verified old students from before the first full-workflow intake.',
            'cutoff_signature' => app(OjtLifecycle::class)->legacyCutoffSignature(),
        ], $extra));
    }

    public function test_legacy_review_requires_confirmation_but_not_a_coc_or_completion_claim(): void
    {
        $this->legacyInactive([10, 11], ['confirmed' => 0])->assertSessionHasErrors('confirmed');
        $this->assertDatabaseHas('students', ['id' => 11, 'ojt_status' => 'ongoing']);
        $this->legacyInactive()->assertRedirect(route('ojt-completion.index', ['review' => 'legacy']));
        foreach ([10, 11] as $studentId) {
            $this->assertDatabaseHas('students', ['id' => $studentId, 'ojt_status' => 'legacy_inactive', 'ojt_completed_at' => null, 'ojt_completed_by' => null, 'class_id' => 27]);
        }
        $this->assertDatabaseHas('users', ['id' => 2, 'status' => 1]);
        $this->assertDatabaseHas('users', ['id' => 3, 'status' => 1]);
        $this->assertDatabaseCount('company_student', 2);
        $this->assertDatabaseHas('completion_certificates', ['student_id' => 11, 'status' => 'pending_professor']);
        $this->assertDatabaseCount('audit_logs', 2);
        $audit = json_decode(DB::table('audit_logs')->first()->description, true);
        $this->assertSame('2026-2027|2nd Sem', $audit['cutoff']);
        $this->assertTrue($audit['account_access_unchanged']);
    }

    public function test_legacy_cutoff_is_fixed_when_maintenance_moves_to_later_periods(): void
    {
        DB::table('academic_periods')->update(['year_start' => 2027, 'year_end' => 2028, 'semester' => '1st Sem']);
        $student = Student::findOrFail(10);
        foreach ([
            [2025, 2026, null, true], [2026, 2027, '1st Sem', true], [2026, 2027, '1st Semester', true],
            [2026, 2027, '2nd Sem', false], [2026, 2027, '2nd Semester', false], [2026, 2027, 'Summer', false],
            [2027, 2028, '1st Sem', false], [2026, 2027, null, false], [null, null, null, false],
        ] as [$start, $end, $semester, $eligible]) {
            $student->ojt_period_start = $start;
            $student->ojt_period_end = $end;
            $student->ojt_semester = $semester;
            $this->assertSame($eligible, app(OjtLifecycle::class)->legacyReview($student)['eligible']);
        }
    }

    public function test_mixed_old_and_new_cohorts_are_not_bulk_marked_legacy_inactive(): void
    {
        DB::table('students')->where('id', 11)->update(['ojt_semester' => '2nd Sem']);
        $this->legacyInactive()->assertSessionHasErrors('student_ids');
        $this->assertDatabaseHas('students', ['id' => 10, 'ojt_status' => 'ongoing']);
        $this->assertDatabaseHas('students', ['id' => 11, 'ojt_status' => 'ongoing']);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_legacy_inactive_records_are_not_reactivated_by_activity_or_gui_sync(): void
    {
        $this->legacyInactive([10])->assertRedirect();
        User::findOrFail(2)->touchActivity();
        $api = $this->mock(GuidanceApiService::class);
        $api->shouldReceive('getStudentByNumber')->once()->andReturn(['studentNumber' => 'STU-2', 'idpUuid' => 'student-2', 'yearLevel' => 4, 'section' => 1]);
        $api->shouldReceive('getPersonalInfo')->once()->andReturn(null);
        $api->shouldReceive('getAddresses')->once()->andReturn([]);
        app(StudentGuidanceSync::class)->sync(User::findOrFail(2), $api);
        $this->assertDatabaseHas('students', ['id' => 10, 'ojt_status' => 'legacy_inactive', 'year_and_section' => '4-1', 'ojt_semester' => '1st Sem']);
        $this->withCredentials()->get('/studentLists')->assertOk()->assertDontSee('Completed Candidate');
        $this->withCredentials()->get('/studentLists?ojt_status=legacy_inactive')->assertOk()->assertSee('Legacy Inactive')->assertSee('Completed Candidate')->assertDontSee('Late Starter');
        $impact = DB::transaction(fn () => app(AcademicYearRollover::class)->preview(2027));
        $this->assertSame([10], array_map('intval', array_column($impact['links'], 'student_id')));
        $this->assertDatabaseCount('company_student', 2);
        $this->assertCount(0, $impact['classes']);
    }

    public function test_legacy_classification_requires_a_reason_and_matching_cutoff_and_rolls_back_on_audit_failure(): void
    {
        $this->legacyInactive([10], ['reason' => ''])->assertSessionHasErrors('reason');
        $this->legacyInactive([10], ['cutoff_signature' => '2030-2031|2nd Sem'])->assertSessionHasErrors('cutoff_signature');
        Schema::drop('audit_logs');
        $this->legacyInactive([10])->assertStatus(500);
        $this->assertDatabaseHas('students', ['id' => 10, 'ojt_status' => 'ongoing']);
    }

    public function test_legacy_review_preview_makes_no_changes_and_is_coordinator_only(): void
    {
        $this->withCredentials()->get('/coordinator/ojt-completion?review=legacy')->assertOk()
            ->assertSee('2026–2027 / 2nd Sem')->assertSee('Mark Selected Legacy Inactive')->assertSee('not mean OJT Completed');
        $this->assertDatabaseHas('students', ['id' => 10, 'ojt_status' => 'ongoing']);
        session()->put('loginId', 2);
        try {
            app(\App\Http\Controllers\OjtLifecycleController::class)->deactivateLegacy(request(), app(OjtLifecycle::class));
            $this->fail('Expected forbidden response');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
    }

    public function test_migration_snapshots_periods_without_marking_anyone_completed(): void
    {
        $this->assertDatabaseHas('students', ['id' => 10, 'ojt_status' => 'ongoing', 'ojt_period_start' => 2026, 'ojt_period_end' => 2027, 'ojt_semester' => '1st Sem']);
        $this->assertDatabaseHas('users', ['id' => 2, 'status' => 1]);
        $this->assertTrue($this->review()['eligible']);
    }

    public function test_completion_requires_confirmation_and_preserves_account_access_and_records(): void
    {
        $this->complete([10], ['confirmed' => 0])->assertSessionHasErrors('confirmed');
        $this->assertDatabaseHas('students', ['id' => 10, 'ojt_status' => 'ongoing']);
        $this->complete()->assertRedirect(route('ojt-completion.index'));
        $this->assertDatabaseHas('students', ['id' => 10, 'ojt_status' => 'completed', 'class_id' => 27, 'ojt_completed_by' => 1]);
        $this->assertDatabaseHas('users', ['id' => 2, 'status' => 1]);
        $this->assertDatabaseCount('company_student', 2);
        $this->assertDatabaseHas('companies', ['id' => 20, 'file' => 'preserved.pdf']);
        $this->assertDatabaseCount('audit_logs', 1);
        User::findOrFail(2)->touchActivity();
        $this->assertDatabaseHas('students', ['id' => 10, 'ojt_status' => 'completed']);
    }

    public function test_pending_rejected_missing_and_superseded_cocs_remain_ongoing(): void
    {
        foreach (['pending_professor', 'pending_coordinator', 'professor_rejected', 'coordinator_rejected'] as $status) {
            DB::table('completion_certificates')->where('id', 1)->update(['status' => $status]);
            $this->assertFalse($this->review()['eligible']);
        }
        DB::table('completion_certificates')->where('id', 1)->update(['status' => 'approved', 'superseded_at' => now()]);
        $this->assertFalse($this->review()['eligible']);
        DB::table('completion_certificates')->delete();
        $this->assertFalse($this->review()['eligible']);
    }

    public function test_latest_coc_pending_requirements_and_unreleased_evaluation_block_completion(): void
    {
        DB::table('file_requirements')->insert(['uploader_user_id' => 2, 'fileName' => 'Resume', 'status' => 0]);
        $this->assertFalse($this->review()['eligible']);
        DB::table('file_requirements')->delete();
        DB::table('ojt_evaluations')->update(['released_to_student_at' => null]);
        $this->assertFalse($this->review()['eligible']);
        DB::table('ojt_evaluations')->update(['released_to_student_at' => now()]);
        DB::table('completion_certificates')->insert(['student_id' => 10, 'version' => 2, 'status' => 'pending_coordinator']);
        $this->assertFalse($this->review()['eligible']);
    }

    public function test_same_and_future_or_unknown_ojt_periods_are_not_completed(): void
    {
        foreach ([['ojt_semester' => '2nd Sem'], ['ojt_period_start' => 2027, 'ojt_period_end' => 2028], ['ojt_period_start' => null]] as $changes) {
            DB::table('students')->where('id', 10)->update($changes);
            $this->assertFalse($this->review()['eligible']);
        }
    }

    public function test_stale_or_ineligible_selection_rolls_back_all_completion_changes(): void
    {
        $this->complete([10, 11])->assertSessionHasErrors('student_ids');
        $this->assertDatabaseHas('students', ['id' => 10, 'ojt_status' => 'ongoing']);
        $this->assertDatabaseCount('audit_logs', 0);
        $this->complete([10], ['academic_period_id' => 99])->assertSessionHasErrors('academic_period_id');
        $this->assertDatabaseHas('students', ['id' => 10, 'ojt_status' => 'ongoing']);
    }

    public function test_audit_failure_rolls_back_completion(): void
    {
        Schema::drop('audit_logs');
        $this->complete()->assertStatus(500);
        $this->assertDatabaseHas('students', ['id' => 10, 'ojt_status' => 'ongoing', 'ojt_completed_at' => null]);
    }

    public function test_rollover_protects_ongoing_students_links_and_shared_classes(): void
    {
        $this->complete()->assertRedirect();
        $impact = DB::transaction(fn () => app(AcademicYearRollover::class)->preview(2027));
        $this->assertCount(1, $impact['links']);
        $this->assertSame(10, (int) $impact['links'][0]['student_id']);
        $this->assertCount(0, $impact['classes']);
        $this->assertSame(1, $impact['protected_classes']);
        $this->assertSame(1, $impact['protected_links']);
    }

    public function test_changing_periods_never_automatically_completes_late_starters(): void
    {
        $this->withCredentials()->post('/coordinator/academic-periods', ['year_start' => 2026, 'semester' => 'Summer'])->assertRedirect();
        $this->assertDatabaseHas('students', ['id' => 10, 'ojt_status' => 'ongoing']);
        $this->assertDatabaseHas('students', ['id' => 11, 'ojt_status' => 'ongoing']);
        $this->assertDatabaseCount('company_student', 2);
    }

    public function test_cleanup_uses_saved_ojt_period_not_the_period_applied_by_profile_sync(): void
    {
        $this->complete()->assertRedirect();
        DB::table('students')->update(['school_year_start' => 2027, 'school_year_end' => 2028]);
        $impact = DB::transaction(fn () => app(AcademicYearRollover::class)->preview(2027));
        $this->assertCount(1, $impact['links']);
        $this->assertSame(10, (int) $impact['links'][0]['student_id']);
        $this->assertSame(1, $impact['protected_links']);
    }

    public function test_missing_lifecycle_migration_protects_existing_classes_and_moa_links(): void
    {
        $this->migration()->down();
        $impact = DB::transaction(fn () => app(AcademicYearRollover::class)->preview(2027));
        $this->assertFalse($impact['lifecycle_ready']);
        $this->assertCount(0, $impact['links']);
        $this->assertCount(0, $impact['classes']);
        $this->assertSame(2, $impact['protected_links']);
        $this->withCredentials()->get('/coordinator/ojt-completion')->assertOk()->assertSee('migration first');
    }

    public function test_profile_sync_does_not_reset_completed_status_or_the_ojt_period(): void
    {
        $this->complete()->assertRedirect();
        $api = $this->mock(GuidanceApiService::class);
        $api->shouldReceive('getStudentByNumber')->once()->with('STU-2')->andReturn(['studentNumber' => 'STU-2', 'idpUuid' => 'student-2', 'yearLevel' => 4, 'section' => 1]);
        $api->shouldReceive('getPersonalInfo')->once()->andReturn(null);
        $api->shouldReceive('getAddresses')->once()->andReturn([]);
        app(StudentGuidanceSync::class)->sync(User::findOrFail(2), $api);
        $this->assertDatabaseHas('students', ['id' => 10, 'ojt_status' => 'completed', 'ojt_period_start' => 2026, 'ojt_semester' => '1st Sem', 'semester' => '2nd Sem', 'year_and_section' => '4-1']);
    }

    public function test_review_page_explains_eligibility_and_non_coordinators_are_forbidden(): void
    {
        $this->withCredentials()->get('/coordinator/ojt-completion')->assertOk()->assertSee('Eligible for confirmation')->assertSee('Latest COC');
        session()->put('loginId', 2);
        try {
            app(\App\Http\Controllers\OjtLifecycleController::class)->index(request(), app(OjtLifecycle::class));
            $this->fail('Expected forbidden response');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
    }

    public function test_default_student_list_excludes_completed_students_even_after_activity(): void
    {
        $this->complete()->assertRedirect();
        User::findOrFail(2)->touchActivity();
        $this->withCredentials()->get('/studentLists')->assertOk()->assertDontSee('Completed Candidate')->assertSee('Late Starter');
        $this->withCredentials()->get('/studentLists?ojt_status=completed')->assertOk()->assertSee('Completed')->assertDontSee('Late Starter');
    }

    public function test_student_filters_have_separate_aligned_fields_and_status_aware_heading(): void
    {
        $response = $this->withCredentials()->get('/studentLists')->assertOk()->assertSee('Ongoing OJT Students')->assertDontSee('Active Student List');
        $document = new \DOMDocument();
        @$document->loadHTML($response->getContent(), LIBXML_NONET);
        $xpath = new \DOMXPath($document);
        $this->assertSame(1, $xpath->query('//div[contains(@class,"student-list-filters")]/form[contains(@class,"student-status-filter")]')->length);
        $this->assertSame(0, $xpath->query('//form[contains(@class,"student-status-filter")]//select[@id="courseFilter" or @id="schoolYearFilter"]')->length);
        $this->assertSame(0, $xpath->query('//div[contains(@class,"student-status-controls")]/button[@type="submit"]')->length);
        $this->assertSame(1, $xpath->query('//span[@id="filtered-student-count" and @aria-live="polite"]')->length);
    }
}
