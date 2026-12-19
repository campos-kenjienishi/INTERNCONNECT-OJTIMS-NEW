<?php

namespace Tests\Feature;

use App\Http\Controllers\MOAUploadController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class MoaUnlinkStudentsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'moa_unlink_testing',
            'database.connections.moa_unlink_testing' => [
                'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
            ],
        ]);
        DB::purge('moa_unlink_testing');
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('full_name');
            $table->integer('role');
        });
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->integer('user_id');
        });
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('file');
            $table->string('student_names_display')->nullable();
            $table->timestamps();
        });
        Schema::create('company_student', function (Blueprint $table) {
            $table->id();
            $table->integer('company_id');
            $table->integer('student_id');
            $table->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            foreach (['user_id', 'user_name', 'user_role', 'affected_user_id', 'affected_name', 'action', 'module', 'description', 'ip_address'] as $column) {
                $table->text($column)->nullable();
            }
            $table->timestamps();
        });
        DB::table('users')->insert([
            ['id' => 1, 'full_name' => 'Coordinator', 'role' => 1],
            ['id' => 2, 'full_name' => 'Student One', 'role' => 0],
            ['id' => 3, 'full_name' => 'Student Two', 'role' => 0],
            ['id' => 4, 'full_name' => 'Professor', 'role' => 2],
        ]);
        DB::table('students')->insert([['id' => 10, 'user_id' => 2], ['id' => 11, 'user_id' => 3]]);
        DB::table('companies')->insert([
            ['id' => 20, 'file' => 'preserved.pdf', 'student_names_display' => 'Student One, Student Two, Manual Name'],
            ['id' => 21, 'file' => 'other.pdf', 'student_names_display' => 'Student One'],
        ]);
        DB::table('company_student')->insert([
            ['company_id' => 20, 'student_id' => 10],
            ['company_id' => 20, 'student_id' => 11],
            ['company_id' => 21, 'student_id' => 10],
        ]);
        Session::put('loginId', 1);
    }

    protected function tearDown(): void
    {
        DB::purge('moa_unlink_testing');
        parent::tearDown();
    }

    private function unlink(array $students, bool $confirmed = true)
    {
        $request = Request::create('/company/20/unlink-students', 'POST', [
            'student_ids' => $students, 'confirm_unlink' => $confirmed ? '1' : '0',
        ]);
        return app(MOAUploadController::class)->unlinkStudents($request, 20);
    }

    public function test_only_selected_links_are_removed_and_documents_and_manual_names_are_preserved(): void
    {
        $this->assertSame(url('/MOA'), $this->unlink([10])->getTargetUrl());
        $this->assertDatabaseMissing('company_student', ['company_id' => 20, 'student_id' => 10]);
        $this->assertDatabaseHas('company_student', ['company_id' => 20, 'student_id' => 11]);
        $this->assertDatabaseHas('company_student', ['company_id' => 21, 'student_id' => 10]);
        $this->assertDatabaseHas('companies', ['id' => 20, 'file' => 'preserved.pdf', 'student_names_display' => 'Manual Name, Student Two']);
        $snapshot = json_decode(DB::table('audit_logs')->value('description'), true);
        $this->assertSame(10, $snapshot['removed_links'][0]['student_id']);
        $this->assertTrue($snapshot['documents_preserved']);
    }

    public function test_multiple_selected_students_are_unlinked_without_deleting_the_company(): void
    {
        $this->unlink([10, 11]);
        $this->assertSame(0, DB::table('company_student')->where('company_id', 20)->count());
        $this->assertDatabaseHas('companies', ['id' => 20, 'file' => 'preserved.pdf', 'student_names_display' => 'Manual Name']);
    }

    public function test_non_coordinators_cannot_unlink_students(): void
    {
        foreach ([2, 4, 999] as $actor) {
            Session::put('loginId', $actor);
            try {
                $this->unlink([10]);
                $this->fail('Expected forbidden response');
            } catch (HttpException $exception) {
                $this->assertSame(403, $exception->getStatusCode());
            }
        }
        $this->assertSame(3, DB::table('company_student')->count());
    }

    public function test_empty_duplicate_unconfirmed_and_stale_selections_are_rejected_atomically(): void
    {
        foreach ([[[], true], [[10, 10], true], [[10], false], [[10, 999], true]] as [$students, $confirmed]) {
            try {
                $this->unlink($students, $confirmed);
                $this->fail('Expected validation error');
            } catch (ValidationException $exception) {
                $this->assertNotEmpty($exception->errors());
            }
            $this->assertSame(3, DB::table('company_student')->count());
            $this->assertSame(0, DB::table('audit_logs')->count());
        }
    }

    public function test_actions_view_renders_one_trigger_and_safe_student_data(): void
    {
        DB::table('company_student')->where('company_id', 20)->delete();
        $company = \App\Models\Company::findOrFail(20);
        $company->company_name = 'Test Partner';
        $company->setRelation('students', $company->students()->with('user')->get());
        $company->setRelation('vouchers', new \Illuminate\Database\Eloquent\Collection());
        $company->setRelation('latestRenewal', null);
        $company->renewals_count = 0;
        $html = view('ojtCoordinator.companies', [
            'errors' => new \Illuminate\Support\ViewErrorBag(),
            'companies' => collect([$company]), 'students' => collect(),
            'user' => \App\Models\User::findOrFail(1), 'course' => collect(),
            'schoolYears' => collect(), 'studentSchoolYears' => collect(),
            'selectedCourse' => '', 'selectedSchoolYear' => '',
        ])->render();
        $this->assertStringContainsString('id="moaActionsModal"', $html);
        $this->assertStringContainsString('id="moaUnlinkForm" method="POST" hidden', $html);
        $this->assertStringNotContainsString('id="moaUnlinkModal"', $html);
        $this->assertStringContainsString('id="moa-actions-source-20" hidden', $html);
        $this->assertStringContainsString('Unlink Students', $html);
        $this->assertStringContainsString('No students are linked to this MOA', $html);
        $document = new \DOMDocument();
        @$document->loadHTML($html, LIBXML_NONET);
        $xpath = new \DOMXPath($document);
        $this->assertSame(1, $xpath->query('//button[contains(@class,"btn-unlink-students") and not(@disabled)]')->length);
    }

    public function test_audit_failure_rolls_back_unlinking(): void
    {
        Schema::drop('audit_logs');
        try {
            $this->unlink([10]);
            $this->fail('Expected audit failure');
        } catch (\Illuminate\Database\QueryException $exception) {
            $this->assertSame(3, DB::table('company_student')->count());
            $this->assertDatabaseHas('companies', ['id' => 20, 'student_names_display' => 'Student One, Student Two, Manual Name']);
        }
    }
}
