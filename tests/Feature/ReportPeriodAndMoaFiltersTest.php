<?php

namespace Tests\Feature;

use App\Http\Controllers\ReportsController;
use App\Services\ReportAiInsightService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class ReportPeriodAndMoaFiltersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'report_filters_testing',
            'database.connections.report_filters_testing' => [
                'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
            ],
            'cache.default' => 'array',
        ]);
        DB::purge('report_filters_testing');
        Http::preventStrayRequests();
        $this->travelTo(\Carbon\Carbon::parse('2026-12-19 12:00:00'));
        $this->mock(ReportAiInsightService::class)->shouldReceive('summarize')->andReturn([
            'summary' => 'Test summary', 'key_findings' => [], 'watchouts' => [], 'recommendations' => [],
        ]);
        $tables = [
            'users' => ['full_name', 'role', 'status'],
            'students' => ['user_id', 'class_id', 'studentNum', 'adviser_name', 'course', 'school_year_start', 'school_year_end', 'semester'],
            'classes' => ['room', 'adviser_name', 'course', 'school_year_start', 'school_year_end', 'semester'],
            'courses' => ['course'],
            'professors' => ['full_name'],
            'academic_periods' => ['year_start', 'year_end', 'semester', 'is_default', 'is_open'],
            'companies' => ['company_name', 'company_address', 'company_rep', 'companyNo', 'company_email', 'file', 'course', 'school_year', 'valid_until', 'date_notarized'],
            'company_student' => ['company_id', 'student_id'],
            'moa_renewals' => ['company_id', 'renewed_by', 'renewed_at'],
            'vouchers' => ['company_id'],
            'o_j_t_information' => ['studentNum', 'company_name', 'nature_of_bus'],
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
            ['id' => 1, 'full_name' => 'Coordinator', 'role' => 1, 'status' => 1],
            ['id' => 2, 'full_name' => 'Professor', 'role' => 2, 'status' => 1],
            ['id' => 3, 'full_name' => 'Current Student', 'role' => 0, 'status' => 1],
            ['id' => 4, 'full_name' => 'Other Semester', 'role' => 0, 'status' => 1],
        ]);
        DB::table('courses')->insert(['course' => 'BSIT']);
        DB::table('academic_periods')->insert(['year_start' => 2026, 'year_end' => 2027, 'semester' => '2nd Sem', 'is_default' => 1, 'is_open' => 1]);
        foreach ([3 => '2nd Semester', 4 => '1st Sem'] as $studentId => $semester) {
            DB::table('classes')->insert(['id' => $studentId, 'room' => 'Class ' . $studentId, 'adviser_name' => 'Professor', 'course' => 'BSIT', 'school_year_start' => 2026, 'school_year_end' => 2027, 'semester' => $semester]);
            DB::table('students')->insert(['id' => $studentId, 'user_id' => $studentId, 'class_id' => $studentId, 'studentNum' => 'TEST-' . $studentId, 'course' => 'BSIT', 'school_year_start' => 2026, 'school_year_end' => 2027, 'semester' => $semester]);
        }
        foreach ([1 => ['2025-2026', '2027-12-31'], 2 => ['2026-2027', '2026-12-20'], 9 => ['2026-2027', '2026-01-01'], 10 => ['2026-2027', null]] as $companyId => [$year, $until]) {
            DB::table('companies')->insert(['id' => $companyId, 'company_name' => 'Company ' . $companyId, 'course' => 'BSIT', 'school_year' => $year, 'valid_until' => $until]);
        }
        Session::put('loginId', 1);
        view()->share('errors', new ViewErrorBag());
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        DB::purge('report_filters_testing');
        parent::tearDown();
    }

    public function test_coordinator_moa_page_lists_active_agreements_first_and_renders_status_filter(): void
    {
        $view = app(\App\Http\Controllers\CompanyController::class)->companies(Request::create('/MOA'));
        $this->assertSame([1, 2, 9, 10], $view->getData()['companies']->pluck('id')->all());
        $this->assertSame('', $view->getData()['selectedStatus']);
        $html = $view->render();
        $this->assertStringContainsString('aria-label="Filter MOA status"', $html);
        $this->assertStringContainsString('All Statuses', $html);
    }

    public function test_moas_sort_active_first_then_newest_school_year_and_id(): void
    {
        foreach ([20 => '2022-2023', 21 => '2026 - 2027', 22 => '2026–2027', 23 => 'invalid'] as $companyId => $schoolYear) {
            DB::table('companies')->insert([
                'id' => $companyId, 'company_name' => 'Company '.$companyId,
                'school_year' => $schoolYear, 'valid_until' => '2027-12-31', 'course' => 'BSIT',
            ]);
        }
        $view = app(\App\Http\Controllers\CompanyController::class)->companies(Request::create('/MOA'));
        $this->assertSame([22, 21, 1, 20, 23, 2, 9, 10], $view->getData()['companies']->pluck('id')->all());
        $view = app(ReportsController::class)->reportsExpired();
        $this->assertSame([22, 21, 1, 20, 23, 2, 9, 10], $view->getData()['companies']->pluck('id')->all());
    }

    public function test_coordinator_moa_status_filter_combines_with_program_and_school_year(): void
    {
        $controller = app(\App\Http\Controllers\CompanyController::class);
        foreach (['active' => [1], 'expiring_soon' => [2], 'expired' => [9], 'unknown' => [10]] as $status => $expected) {
            $view = $controller->companies(Request::create('/MOA', 'GET', ['status' => $status, 'course' => 'BSIT']));
            $this->assertSame($expected, $view->getData()['companies']->pluck('id')->all());
            $this->assertSame($status, $view->getData()['selectedStatus']);
        }
        $view = $controller->companies(Request::create('/MOA', 'GET', ['status' => 'active', 'school_year' => '2026-2027']));
        $this->assertCount(0, $view->getData()['companies']);
        $view = $controller->companies(Request::create('/MOA', 'GET', ['status' => 'active', 'school_year' => '2025-2026', 'course' => 'BSIT']));
        $this->assertSame([1], $view->getData()['companies']->pluck('id')->all());
    }

    public function test_coordinator_moa_filter_rejects_invalid_status_values(): void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(\App\Http\Controllers\CompanyController::class)->companies(Request::create('/MOA', 'GET', ['status' => 'invalid']));
    }

    public function test_coordinator_reports_prefill_and_apply_the_maintenance_period(): void
    {
        $controller = app(ReportsController::class);
        foreach ([$controller->reports(), $controller->generateReport(Request::create('/OJTReports', 'POST'))] as $view) {
            $data = $view->getData();
            $this->assertSame('2026-2027', $data['selectedSchoolYear']);
            $this->assertSame('2nd Semester', $data['selectedSemester']);
            $this->assertSame([3], array_map(fn ($row) => $row['student']->id, $data['studentData']));
        }
    }

    public function test_coordinator_report_includes_current_students_before_class_approval(): void
    {
        $controller = app(ReportsController::class);
        foreach ([0, 3] as $accountStatus) {
            DB::table('users')->where('id', 3)->update(['status' => $accountStatus]);
            DB::table('students')->where('id', 3)->update(['class_id' => null]);
            foreach ([$controller->reports(), $controller->generateReport(Request::create('/OJTReports', 'POST'))] as $view) {
                $this->assertSame([3], array_map(fn ($row) => $row['student']->id, $view->getData()['studentData']));
            }
            $this->assertDatabaseHas('users', ['id' => 3, 'status' => $accountStatus]);
        }
    }

    public function test_reports_use_saved_ojt_cohort_instead_of_synced_profile_period(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->unsignedSmallInteger('ojt_period_start')->nullable();
            $table->unsignedSmallInteger('ojt_period_end')->nullable();
            $table->string('ojt_semester')->nullable();
        });
        DB::table('students')->where('id', 3)->update([
            'class_id' => null, 'school_year_start' => 2027, 'school_year_end' => 2028,
            'semester' => null, 'ojt_period_start' => 2026, 'ojt_period_end' => 2027, 'ojt_semester' => '2nd Sem',
        ]);
        DB::table('students')->where('id', 4)->update([
            'school_year_start' => 2026, 'school_year_end' => 2027, 'semester' => '2nd Sem',
            'ojt_period_start' => 2025, 'ojt_period_end' => 2026, 'ojt_semester' => 'Summer',
        ]);
        $controller = app(ReportsController::class);
        foreach ([$controller->reports(), $controller->generateReport(Request::create('/OJTReports', 'POST'))] as $view) {
            $this->assertSame([3], array_map(fn ($row) => $row['student']->id, $view->getData()['studentData']));
        }
        $view = $controller->generateReport(Request::create('/OJTReports', 'POST', [
            'school_year' => '2025-2026', 'semester' => 'Summer Term',
        ]));
        $this->assertSame([4], array_map(fn ($row) => $row['student']->id, $view->getData()['studentData']));
    }

    public function test_legacy_class_period_prevents_synced_students_entering_the_current_report(): void
    {
        DB::table('classes')->where('id', 4)->update([
            'school_year_start' => 2025, 'school_year_end' => 2026, 'semester' => 'Summer',
        ]);
        DB::table('students')->where('id', 4)->update(['semester' => '2nd Sem']);
        $view = app(ReportsController::class)->reports();
        $this->assertSame([3], array_map(fn ($row) => $row['student']->id, $view->getData()['studentData']));
    }

    public function test_professor_defaults_apply_but_explicit_filters_can_override_them(): void
    {
        Session::put('loginId', 2);
        $controller = app(ReportsController::class);
        $data = $controller->professorStudentReports(Request::create('/professor/reports'))->getData();
        $this->assertSame('2026-2027', $data['selectedSchoolYear']);
        $this->assertSame('2nd Semester', $data['selectedSemester']);
        $this->assertSame([3], array_map(fn ($row) => $row['student']->id, $data['studentData']));
        $data = $controller->professorStudentReports(Request::create('/professor/reports', 'POST', ['semester' => '1st Semester']))->getData();
        $this->assertSame([4], array_map(fn ($row) => $row['student']->id, $data['studentData']));
        $data = $controller->professorStudentReports(Request::create('/professor/reports', 'POST', ['semester' => '', 'school_year' => '']))->getData();
        $this->assertCount(2, $data['studentData']);
    }

    public function test_moa_reports_include_all_years_and_list_active_before_newer_expired_records(): void
    {
        $controller = app(ReportsController::class);
        foreach (['reportsExpired', 'reportsExpiredProf'] as $method) {
            $view = $controller->{$method}();
            $this->assertSame([1, 2, 9, 10], $view->getData()['companies']->pluck('id')->all());
            $html = $view->render();
            $this->assertStringContainsString('name="status"', $html);
            $this->assertStringNotContainsString('name="semester"', $html);
            $this->assertStringNotContainsString('id="school_year"', $html);
        }
    }

    public function test_both_generated_moa_reports_apply_program_and_status_but_ignore_removed_period_filters(): void
    {
        $controller = app(ReportsController::class);
        foreach (['generateMOAReport', 'generateMOAReportProf'] as $method) {
            $view = $controller->{$method}(Request::create('/moa-report', 'POST', [
                'course' => 'BSIT', 'status' => 'active', 'school_year' => '2026-2027', 'semester' => '1st Semester',
            ]));
            $this->assertSame([1], $view->getData()['companies']->pluck('id')->all());
            $this->assertSame('active', $view->getData()['selectedStatus']);
            $data = $controller->{$method}(Request::create('/moa-report', 'POST', ['status' => 'unknown']))->getData();
            $this->assertSame([10], $data['companies']->pluck('id')->all());
            $data = $controller->{$method}(Request::create('/moa-report', 'POST', ['course' => 'Other Program']))->getData();
            $this->assertCount(0, $data['companies']);
        }
    }
}
