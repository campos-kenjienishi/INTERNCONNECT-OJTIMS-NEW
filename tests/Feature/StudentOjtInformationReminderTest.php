<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Services\StudentOjtInformationReminder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class StudentOjtInformationReminderTest extends TestCase
{
    private string $originalConnection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalConnection = config('database.default');
        config([
            'database.default' => 'ojt_reminder_testing',
            'database.connections.ojt_reminder_testing' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        ]);
        DB::purge('ojt_reminder_testing');
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('full_name');
            $table->integer('role');
        });
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->integer('user_id');
            $table->string('studentNum')->nullable();
        });
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('uploader_name')->nullable();
            $table->string('file')->nullable();
        });
        Schema::create('company_student', function (Blueprint $table) {
            $table->integer('company_id');
            $table->integer('student_id');
            $table->timestamps();
        });
        Schema::create('o_j_t_information', function (Blueprint $table) {
            $table->id();
            $table->string('studentNum');
            $table->string('company_name')->nullable();
            $table->string('company_address')->nullable();
        });
        DB::table('users')->insert([
            ['id' => 1, 'full_name' => 'Student One', 'role' => 0],
            ['id' => 2, 'full_name' => 'Student Two', 'role' => 0],
            ['id' => 3, 'full_name' => 'Professor', 'role' => 2],
        ]);
        DB::table('students')->insert([
            ['id' => 10, 'user_id' => 1, 'studentNum' => 'STU-1'],
            ['id' => 20, 'user_id' => 2, 'studentNum' => 'STU-2'],
        ]);
        DB::table('companies')->insert(['id' => 100, 'uploader_name' => 'Coordinator', 'file' => 'moa.pdf']);
    }

    protected function tearDown(): void
    {
        DB::purge('ojt_reminder_testing');
        config(['database.default' => $this->originalConnection]);
        parent::tearDown();
    }

    private function needsReminder(): bool
    {
        return app(StudentOjtInformationReminder::class)->shouldRemind(User::findOrFail(1));
    }

    private function linkMoa(int $studentId = 10): void
    {
        DB::table('company_student')->insert(['company_id' => 100, 'student_id' => $studentId]);
    }

    public function test_browsing_available_moas_does_not_trigger_a_reminder(): void
    {
        $this->assertFalse($this->needsReminder());
        $this->assertSame(0, DB::table('o_j_t_information')->count());
    }

    public function test_selected_moa_with_no_ojt_information_shows_the_reminder_without_writing_records(): void
    {
        $this->linkMoa();
        $this->assertTrue($this->needsReminder());
        $this->assertSame(0, DB::table('o_j_t_information')->count());
        $this->assertSame(1, DB::table('company_student')->count());
    }

    public function test_another_students_moa_does_not_trigger_the_reminder(): void
    {
        $this->linkMoa(20);
        $this->assertFalse($this->needsReminder());
    }

    public function test_basic_information_must_have_both_company_name_and_address(): void
    {
        $this->linkMoa();
        DB::table('o_j_t_information')->insert(['studentNum' => 'STU-1', 'company_name' => 'Test company', 'company_address' => '   ']);
        $this->assertTrue($this->needsReminder());
        DB::table('o_j_t_information')->where('studentNum', 'STU-1')->update(['company_address' => 'Taguig City']);
        $this->assertFalse($this->needsReminder());
        DB::table('o_j_t_information')->where('studentNum', 'STU-1')->update(['company_name' => '']);
        $this->assertTrue($this->needsReminder());
    }

    public function test_another_students_saved_information_does_not_suppress_the_reminder(): void
    {
        $this->linkMoa();
        DB::table('o_j_t_information')->insert(['studentNum' => 'STU-2', 'company_name' => 'Other company', 'company_address' => 'Other address']);
        $this->assertTrue($this->needsReminder());
    }

    public function test_unlinking_or_missing_moa_file_removes_the_reminder(): void
    {
        $this->linkMoa();
        DB::table('companies')->where('id', 100)->update(['file' => null]);
        $this->assertFalse($this->needsReminder());
        DB::table('companies')->where('id', 100)->update(['file' => 'moa.pdf']);
        DB::table('company_student')->delete();
        $this->assertFalse($this->needsReminder());
    }

    public function test_legacy_owned_upload_only_counts_when_not_linked_to_another_student(): void
    {
        DB::table('companies')->where('id', 100)->update(['uploader_name' => 'Student One']);
        $this->assertTrue($this->needsReminder());
        $this->linkMoa(20);
        $this->assertFalse($this->needsReminder());
    }

    public function test_moa_page_can_reuse_its_already_scoped_company_collection(): void
    {
        $service = app(StudentOjtInformationReminder::class);
        $user = User::findOrFail(1);
        $this->assertFalse($service->shouldRemind($user, collect()));
        $this->assertTrue($service->shouldRemind($user, Company::whereKey(100)->get()));
        DB::table('companies')->where('id', 100)->update(['file' => '   ']);
        $this->assertFalse($service->shouldRemind($user, Company::whereKey(100)->get()));
    }

    public function test_non_students_and_missing_student_numbers_do_not_get_a_reminder(): void
    {
        $this->assertFalse(app(StudentOjtInformationReminder::class)->shouldRemind(User::findOrFail(3)));
        $this->linkMoa();
        DB::table('students')->where('id', 10)->update(['studentNum' => null]);
        $this->assertFalse($this->needsReminder());
    }

    public function test_reminder_is_an_optional_inline_notice_not_a_form_or_modal(): void
    {
        $html = Blade::render("@include('students.ojt-information-reminder')", ['remindOjtInformation' => true]);
        $this->assertStringContainsString('role="note"', $html);
        $this->assertStringContainsString('You can continue browsing and using the system.', $html);
        $this->assertStringContainsString(url('/student/ojtinfo'), $html);
        $this->assertStringNotContainsString('<form', $html);
        $this->assertStringNotContainsString('role="dialog"', $html);
        $this->assertStringNotContainsString('required', $html);
        $hidden = Blade::render("@include('students.ojt-information-reminder')", ['remindOjtInformation' => false]);
        $this->assertStringNotContainsString('ojtInformationReminderTitle', $hidden);
        foreach (['student_home', 'companiesup'] as $page) {
            $this->assertStringContainsString("@include('students.ojt-information-reminder')", file_get_contents(resource_path('views/students/' . $page . '.blade.php')));
        }
    }
}
