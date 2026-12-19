<?php

namespace Tests\Feature;

use App\Http\Middleware\PreventRequestsDuringMaintenance;
use App\Models\AcademicPeriod;
use App\Services\OfficialProgramResolver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AcademicSettingsTest extends TestCase
{
    private string $originalConnection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalConnection = config('database.default');
        config(['database.connections.academic_testing' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''], 'database.default' => 'academic_testing', 'cache.default' => 'array']);
        DB::purge('academic_testing');
        $this->withoutMiddleware(PreventRequestsDuringMaintenance::class);
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('full_name');
            $table->integer('role');
        });
        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            $table->string('course');
            $table->string('acronym');
        });
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->integer('user_id');
            $table->integer('school_year_start')->nullable();
        });
        $migration = require database_path('migrations/2026_12_17_000001_add_academic_periods_and_guisis_program_mappings.php');
        $migration->up();
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->integer('user_id')->nullable();
            $table->integer('affected_user_id')->nullable();
            foreach (['user_name', 'user_role', 'affected_name', 'module', 'action', 'description', 'ip_address'] as $column) {
                $table->string($column)->nullable();
            }
            $table->timestamps();
        });
        DB::table('users')->insert(['id' => 1, 'full_name' => 'Test Coordinator', 'role' => 1]);
        DB::table('courses')->insert([
            ['id' => 1, 'acronym' => 'BSED-ENGLISH', 'course' => 'Bachelor of Secondary Education major in English'],
            ['id' => 2, 'acronym' => 'BSED-MATH', 'course' => 'Bachelor of Secondary Education major in Mathematics'],
            ['id' => 3, 'acronym' => 'BSPSY', 'course' => 'Bachelor of Science in Psychology'],
            ['id' => 4, 'acronym' => 'DOMT-LOM', 'course' => 'Diploma in Office Management Technology with specialization in Legal Office Management'],
            ['id' => 5, 'acronym' => 'BSIT', 'course' => 'Bachelor of Science in Information Technology'],
            ['id' => 6, 'acronym' => 'BSME', 'course' => 'Bachelor of Science in Mechanical Engineering'],
            ['id' => 7, 'acronym' => 'BSOA', 'course' => 'Bachelor of Science in Office Administration'],
            ['id' => 8, 'acronym' => 'DIT', 'course' => 'Diploma in Information Technology'],
            ['id' => 9, 'acronym' => 'BSECE', 'course' => 'Bachelor of Science in Electronics Engineering'],
            ['id' => 10, 'acronym' => 'BSBA-HRM', 'course' => 'Bachelor of Science in Business Administration major in Human Resource Management'],
            ['id' => 11, 'acronym' => 'BSBA-MM', 'course' => 'Bachelor of Science in Business Administration major in Marketing Management'],
        ]);
        $this->withSession(['loginId' => 1]);
        $this->withCookie(config('session.cookie'), session()->getId());
        Cache::put('active_session_id:1', session()->getId(), 600);
    }

    protected function tearDown(): void
    {
        DB::purge('academic_testing');
        config(['database.default' => $this->originalConnection]);
        parent::tearDown();
    }

    public function test_coordinator_can_open_an_upcoming_period_and_change_default_without_changing_students(): void
    {
        DB::table('students')->insert(['user_id' => 1, 'school_year_start' => 2025]);
        foreach ([2026, 2027] as $year) {
            $this->withCredentials()->post('/coordinator/academic-periods', ['year_start' => $year, 'semester' => '2nd Sem', 'is_open' => 1, 'is_default' => 1])->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->assertSame(1, AcademicPeriod::where('is_default', true)->count());
        $this->assertDatabaseHas('academic_periods', ['year_start' => 2027, 'year_end' => 2028, 'is_default' => true]);
        $this->assertDatabaseHas('students', ['user_id' => 1, 'school_year_start' => 2025]);
    }

    public function test_saving_the_same_settings_reuses_the_period_and_keeps_one_default(): void
    {
        foreach ([2026, 2026, 2027, 2026] as $year) {
            $this->withCredentials()->post('/coordinator/academic-periods', ['year_start' => $year, 'semester' => '2nd Sem'])->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->assertDatabaseCount('academic_periods', 2);
        $this->assertSame(1, AcademicPeriod::where('is_default', true)->count());
        $this->assertDatabaseHas('academic_periods', ['year_start' => 2026, 'is_default' => true, 'is_open' => true]);
    }

    public function test_editing_settings_preserves_existing_student_and_period_history(): void
    {
        $period = AcademicPeriod::create(['year_start' => 2026, 'year_end' => 2027, 'semester' => '2nd Sem', 'is_open' => true, 'is_default' => true]);
        DB::table('students')->insert(['user_id' => 1, 'academic_period_id' => $period->id, 'school_year_start' => 2026]);
        $this->withCredentials()->post('/coordinator/academic-periods', ['year_start' => 2027, 'semester' => '1st Sem'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('academic_periods', ['id' => $period->id, 'year_start' => 2026, 'semester' => '2nd Sem', 'is_default' => false]);
        $this->assertDatabaseHas('students', ['user_id' => 1, 'school_year_start' => 2026, 'academic_period_id' => $period->id]);
        $this->assertDatabaseHas('academic_periods', ['year_start' => 2027, 'semester' => '1st Sem', 'is_default' => true, 'is_open' => true]);
    }

    public function test_invalid_settings_are_rejected(): void
    {
        $this->withCredentials()->post('/coordinator/academic-periods', ['year_start' => 1999, 'semester' => 'Unknown'])->assertSessionHasErrors(['year_start', 'semester']);
        $this->assertDatabaseCount('academic_periods', 0);
    }

    public static function nonCoordinators(): array
    {
        return ['student' => [0], 'professor' => [2]];
    }

    #[DataProvider('nonCoordinators')]
    public function test_only_coordinators_can_change_periods(int $role): void
    {
        DB::table('users')->where('id', 1)->update(['role' => $role]);
        $this->withCredentials()->post('/coordinator/academic-periods', ['year_start' => 2026, 'semester' => '2nd Sem'])->assertRedirect();
        $this->assertDatabaseCount('academic_periods', 0);
    }

    public static function verifiedPrograms(): array
    {
        return [
            'English code and alternate name' => [['program' => ['code' => 'BSED-ENGLISH', 'name' => 'Bachelor of Science in Education - English']], 1],
            'Mathematics alternate name' => [['program' => 'Bachelor of Science in Education - Mathematics'], 2],
            'Psychology code alias' => [['program' => ['code' => 'BSPSYCH']], 3],
            'official name case and spaces' => [['course' => ' bachelor of secondary education   major in english '], 1],
            'education alias with unicode dash' => [['program' => 'Bachelor of Science in Education – Mathematics'], 2],
            'official title with punctuation and optional major wording' => [['program' => 'Bachelor’s of Secondary Education: English'], 1],
            'Psychology code formatting' => [['program' => 'BSPSYCH'], 3],
            'DOMT code' => [['program' => ['code' => 'DOMT']], 4],
            'DOMT name' => [['program' => 'Diploma in Office Management Technology'], 4],
        ];
    }

    #[DataProvider('verifiedPrograms')]
    public function test_verified_aliases_resolve_only_to_official_programs(array $profile, int $expectedId): void
    {
        $result = app(OfficialProgramResolver::class)->resolve($profile);
        $this->assertSame('matched', $result['status']);
        $this->assertSame($expectedId, $result['course']->id);
    }

    public function test_conflicting_majors_are_not_guessed(): void
    {
        $result = app(OfficialProgramResolver::class)->resolve(['program' => ['code' => 'BSED-MATH', 'name' => 'Bachelor of Secondary Education major in English']]);
        $this->assertSame('ambiguous', $result['status']);
        $this->assertNull($result['course']);
    }

    public function test_smart_matching_does_not_pick_a_merely_similar_or_incomplete_major(): void
    {
        $resolver = app(OfficialProgramResolver::class);
        foreach (['Bachelor of Secondary Education', 'Bachelor of Secondary Education major in History', 'BSED', 'of in major'] as $value) {
            $this->assertNull($resolver->resolve(['program' => $value])['course']);
        }
    }

    public function test_legacy_manual_mappings_cannot_override_official_matching(): void
    {
        DB::table('guisis_program_mappings')->insert(['source_value' => 'bsit', 'course_id' => 2]);
        $result = app(OfficialProgramResolver::class)->resolve(['program' => 'BSIT']);
        $this->assertSame(5, $result['course']->id);
        $this->withCredentials()->post('/coordinator/guisis-program-mappings', ['source_value' => 'DOMT', 'course_id' => 4, 'mapping_confirmed' => 1])->assertNotFound();
    }

    public function test_all_eleven_observed_guisis_programs_resolve_to_the_official_list(): void
    {
        $programs = [
            ['code' => 'BSED-ENGLISH', 'name' => 'Bachelor of Science in Education - English', 'official' => 1],
            ['code' => 'BSED-MATH', 'name' => 'Bachelor of Science in Education - Mathematics', 'official' => 2],
            ['code' => 'BSPSYCH', 'name' => 'Bachelor of Science in Psychology', 'official' => 3],
            ['code' => 'DOMT', 'name' => 'Diploma in Office Management Technology', 'official' => 4],
            ['code' => 'BSIT', 'name' => 'Bachelor of Science in Information Technology', 'official' => 5],
            ['code' => 'BSME', 'name' => 'Bachelor of Science in Mechanical Engineering', 'official' => 6],
            ['code' => 'BSOA', 'name' => 'Bachelor of Science in Office Administration', 'official' => 7],
            ['code' => 'DIT', 'name' => 'Diploma in Information Technology', 'official' => 8],
            ['code' => 'BSECE', 'name' => 'Bachelor of Science in Electronics and Communications Engineering', 'official' => 9],
            ['code' => 'BSBA-HRM', 'name' => 'Bachelor of Science in Business Administration - Human Resource Management', 'official' => 10],
            ['code' => 'BSBA-MM', 'name' => 'Bachelor of Science in Business Administration - Marketing Management', 'official' => 11],
        ];
        $resolver = app(OfficialProgramResolver::class);
        foreach ($programs as $program) {
            foreach ([['program' => $program], ['program' => $program['name']]] as $profile) {
                $result = $resolver->resolve($profile);
                $this->assertSame('matched', $result['status'], $program['code']);
                $this->assertSame($program['official'], $result['course']->id, $program['code']);
                $this->assertSame(DB::table('courses')->where('id', $program['official'])->value('course'), $result['course']->course);
            }
        }
        $this->assertDatabaseCount('courses', 11);
    }

    public function test_migration_can_be_rolled_back_without_removing_existing_student_data(): void
    {
        DB::table('students')->insert(['user_id' => 1, 'school_year_start' => 2025]);
        $migration = require database_path('migrations/2026_12_17_000001_add_academic_periods_and_guisis_program_mappings.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable('academic_periods'));
        $this->assertFalse(Schema::hasColumn('students', 'semester'));
        $this->assertDatabaseHas('students', ['school_year_start' => 2025]);
    }

    public function test_maintenance_renders_periods_without_any_program_mapping_panel(): void
    {
        AcademicPeriod::create(['year_start' => 2026, 'year_end' => 2027, 'semester' => '2nd Sem', 'is_open' => true, 'is_default' => true]);
        $html = view('partials.academic-settings', [
            'academicSettingsReady' => true,
            'academicPeriod' => AcademicPeriod::first(),
            'data' => \App\Models\Courses::all(),
            'errors' => new \Illuminate\Support\ViewErrorBag(),
        ])->render();
        $this->assertStringContainsString('School Year & Semester', $html);
        $this->assertStringNotContainsString('Configured periods', $html);
        $this->assertStringNotContainsString('name="is_open"', $html);
        $this->assertStringNotContainsString('name="is_default"', $html);
        $this->assertStringNotContainsString('mapping_confirmed', $html);
        $this->assertStringNotContainsString('Smart Program Sync', $html);
        $this->assertStringNotContainsString('Matching preview', $html);
        $document = new \DOMDocument();
        @$document->loadHTML($html, LIBXML_NONET);
        $xpath = new \DOMXPath($document);
        $this->assertSame(0, $xpath->query('//section[@id="guisis-program-mappings"]')->length);
        $this->assertSame(1, $xpath->query('//input[@id="current-period-start" and @value="2026" and not(@readonly)]')->length);
        $this->assertSame(1, $xpath->query('//select[@name="semester"]/option[@selected and text()="2nd Sem"]')->length);
        $this->assertSame(2, $xpath->query('//form')->length);
        $this->assertSame(1, $xpath->query('//input[@name="review_previous_year_records" and @value="1"]')->length);
        $this->assertSame(0, $xpath->query('//details')->length);
    }
}
