<?php

namespace Tests\Feature;

use App\Http\Middleware\PreventRequestsDuringMaintenance;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StudentProfessorSelectionTest extends TestCase
{
    private string $originalConnection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalConnection = config('database.default');
        config([
            'database.default' => 'professor_selection_testing',
            'database.connections.professor_selection_testing' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'cache.default' => 'array',
        ]);
        DB::purge('professor_selection_testing');
        Cache::flush();
        $this->withoutMiddleware(PreventRequestsDuringMaintenance::class);
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('full_name');
            $table->string('email');
            $table->integer('role');
            $table->integer('status')->default(0);
            $table->timestamps();
        });
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('class_id')->nullable();
            foreach (['studentNum', 'course', 'adviser_name'] as $column) {
                $table->string($column)->nullable();
            }
            $table->timestamps();
        });
        Schema::create('professors', function (Blueprint $table) {
            $table->id();
            $table->string('full_name');
        });
        Schema::create('classes', function (Blueprint $table) {
            $table->id();
            $table->string('adviser_name');
            $table->string('course');
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });
        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            $table->string('course');
        });
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('affected_user_id')->nullable();
            foreach (['user_name', 'user_role', 'affected_name', 'module', 'action', 'description', 'ip_address'] as $column) {
                $table->string($column)->nullable();
            }
            $table->timestamps();
        });
        DB::table('users')->insert(['id' => 1, 'full_name' => 'Early Student', 'email' => 'early@example.test', 'role' => 0]);
        DB::table('students')->insert(['id' => 10, 'user_id' => 1, 'studentNum' => '2023-00098-TG-0', 'course' => 'BSIT']);
        $this->withSession(['loginId' => 1]);
        $this->withCookie(config('session.cookie'), session()->getId());
        Cache::put('active_session_id:1', session()->getId(), 600);
    }

    protected function tearDown(): void
    {
        DB::purge('professor_selection_testing');
        config(['database.default' => $this->originalConnection]);
        parent::tearDown();
    }

    public function test_unassigned_students_can_open_class_page_before_professors_are_listed(): void
    {
        $this->get('/student/class')->assertOk()->assertSee('Your account is ready.')
            ->assertSee('No professors are listed yet.');
        $this->assertDatabaseHas('students', ['id' => 10, 'adviser_name' => null, 'class_id' => null]);
    }

    public function test_professor_selection_cannot_assign_a_student_to_an_archived_class(): void
    {
        DB::table('professors')->insert(['full_name' => 'Confirmed Professor']);
        DB::table('classes')->insert(['id' => 40, 'adviser_name' => 'Confirmed Professor', 'course' => 'BSIT', 'archived_at' => now(), 'created_at' => now()]);
        $this->from('/student/class')->put('/student/update-professor', ['adviser_name' => 'Confirmed Professor'])->assertRedirect();
        $this->assertDatabaseHas('students', ['user_id' => 1, 'adviser_name' => 'Confirmed Professor', 'class_id' => null]);
    }

    public function test_student_can_choose_a_professor_when_the_list_is_ready(): void
    {
        DB::table('professors')->insert(['full_name' => 'Confirmed Professor']);
        $this->from('/student/class')->put('/student/update-professor', ['adviser_name' => 'Confirmed Professor'])
            ->assertRedirect('/student/class')->assertSessionHas('success');
        $this->assertDatabaseHas('students', ['id' => 10, 'adviser_name' => 'Confirmed Professor', 'class_id' => null]);
    }

    public function test_existing_class_assignment_still_runs_after_professor_selection(): void
    {
        DB::table('professors')->insert(['full_name' => 'Confirmed Professor']);
        DB::table('classes')->insert(['id' => 24, 'adviser_name' => 'Confirmed Professor', 'course' => 'BSIT', 'created_at' => now()]);
        $this->from('/student/class')->put('/student/update-professor', ['adviser_name' => 'Confirmed Professor'])
            ->assertRedirect('/student/class')->assertSessionHas('success');
        $this->assertDatabaseHas('students', ['id' => 10, 'adviser_name' => 'Confirmed Professor', 'class_id' => 24]);
    }

    public static function unavailableProfessors(): array
    {
        return ['not announced' => ['Unlisted Professor'], 'legacy placeholder' => ['Not Yet Listed'], 'empty choice' => ['']];
    }

    #[DataProvider('unavailableProfessors')]
    public function test_only_an_available_professor_can_be_selected(string $professor): void
    {
        $this->from('/student/class')->put('/student/update-professor', ['adviser_name' => $professor])
            ->assertSessionHasErrors('adviser_name');
        $this->assertDatabaseHas('students', ['id' => 10, 'adviser_name' => null, 'class_id' => null]);
    }
}
