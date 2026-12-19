<?php

namespace Tests\Feature;

use App\Http\Middleware\PreventRequestsDuringMaintenance;
use App\Services\GuidanceApiService;
use DOMDocument;
use DOMXPath;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StudentProfileReadOnlyTest extends TestCase
{
    private string $originalConnection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalConnection = config('database.default');
        config([
            'database.connections.profile_testing' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'database.default' => 'profile_testing',
            'cache.default' => 'array',
        ]);
        DB::purge('profile_testing');
        Cache::flush();
        Http::preventStrayRequests();
        $this->withoutMiddleware(PreventRequestsDuringMaintenance::class);

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            foreach (['full_name', 'first_name', 'middle_name', 'last_name', 'suffix', 'email', 'idp_user_id', 'password', 'role'] as $column) {
                $table->string($column)->nullable();
            }
            $table->boolean('has_local_password')->default(true);
            $table->timestamps();
        });
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('class_id')->nullable();
            $table->unsignedBigInteger('academic_period_id')->nullable();
            $table->string('semester')->nullable();
            foreach (['studentNum', 'course', 'year_and_section', 'school_year_start', 'school_year_end', 'adviser_name', 'address', 'contact_number', 'date_of_birth'] as $column) {
                $table->string($column)->nullable();
            }
            $table->timestamps();
        });
        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            $table->string('course');
            $table->string('acronym')->nullable();
        });
        Schema::create('o_j_t_information', function (Blueprint $table) {
            $table->id();
            $table->string('studentNum');
            $table->timestamps();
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
        DB::table('users')->insert([
            ['id' => 1, 'full_name' => 'Original Student', 'first_name' => 'Original', 'last_name' => 'Student', 'email' => 'student@example.test', 'idp_user_id' => 'student-uuid', 'password' => Hash::make('Original1!'), 'role' => '0'],
            ['id' => 2, 'full_name' => 'Other Student', 'first_name' => 'Other', 'last_name' => 'Student', 'email' => 'other@example.test', 'idp_user_id' => 'other-uuid', 'password' => Hash::make('OtherPass1!'), 'role' => '0'],
        ]);
        DB::table('students')->insert([
            'user_id' => 1, 'studentNum' => '2023-00098-TG-0', 'course' => 'Original Program',
            'year_and_section' => '3-1', 'school_year_start' => '2026', 'school_year_end' => '2027',
            'address' => 'Original Address', 'contact_number' => '09123456789',
        ]);
        $this->withSession(['loginId' => 1]);
        $this->withCookie(config('session.cookie'), session()->getId());
        Cache::put('active_session_id:1', session()->getId(), 600);
    }

    protected function tearDown(): void
    {
        DB::purge('profile_testing');
        config(['database.default' => $this->originalConnection]);
        parent::tearDown();
    }

    public function test_profile_is_read_only_with_guidance_and_an_independent_password_form(): void
    {
        $response = $this->get('/student/accountinfo')->assertOk()
            ->assertSee('Profile information is managed by GuiSIS')
            ->assertSee('cannot be changed here')->assertSee('Open GuiSIS')
            ->assertSee('btnSyncGuidance')->assertSee('Change Local Password')
            ->assertSee('Original Program')->assertSee('2027')
            ->assertDontSee('Save Changes')->assertDontSee('studentProfileForm');

        $document = new DOMDocument();
        @$document->loadHTML($response->getContent(), LIBXML_NONET);
        $xpath = new DOMXPath($document);
        $this->assertSame(1, $xpath->query('//fieldset[@disabled and @aria-describedby="profileSourceNotice"]')->length);
        $this->assertGreaterThan(10, $xpath->query('//fieldset[@disabled]//input | //fieldset[@disabled]//select')->length);
        $this->assertSame(0, $xpath->query('//fieldset[@disabled]//input[@type="password"]')->length);
        $this->assertSame(1, $xpath->query('//div[@id="changePasswordModal"]//form//input[@name="new_password" and not(@disabled)]')->length);
        Http::assertNothingSent();
    }

    public static function profileTargets(): array
    {
        return ['own profile' => ['student@example.test'], 'another profile' => ['other@example.test']];
    }

    #[DataProvider('profileTargets')]
    public function test_direct_profile_updates_are_denied_without_mutating_records(string $email): void
    {
        $this->put('/student/edit/' . $email, [
            'first_name' => 'Changed', 'last_name' => 'Name', 'email' => 'changed@example.test',
            'studentNum' => '2023-11111-TG-0', 'course' => 'Changed Program', 'address' => 'Changed Address',
            'year_and_section' => '4-1', 'academic_year_start' => 2026, 'academic_year_end' => 2027,
        ])->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => 1, 'full_name' => 'Original Student', 'email' => 'student@example.test']);
        $this->assertDatabaseHas('users', ['id' => 2, 'full_name' => 'Other Student', 'email' => 'other@example.test']);
        $this->assertDatabaseHas('students', ['user_id' => 1, 'studentNum' => '2023-00098-TG-0', 'course' => 'Original Program', 'address' => 'Original Address']);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_student_cannot_use_the_coordinator_profile_edit_endpoint(): void
    {
        $this->put('/edit/student@example.test', ['first_name' => 'Changed'])->assertRedirect();
        $this->assertDatabaseHas('users', ['id' => 1, 'first_name' => 'Original']);
    }

    public function test_local_password_can_change_without_changing_profile_information(): void
    {
        $this->from('/student/accountinfo')->put('/change_password/1', [
            'current_password' => 'Original1!', 'new_password' => 'UpdatedPass2!', 'confirm_password' => 'UpdatedPass2!',
            'first_name' => 'Changed', 'email' => 'changed@example.test',
        ])->assertRedirect('/student/accountinfo')->assertSessionHas('success');
        $this->assertTrue(Hash::check('UpdatedPass2!', DB::table('users')->where('id', 1)->value('password')));
        $this->assertDatabaseHas('users', ['id' => 1, 'full_name' => 'Original Student', 'email' => 'student@example.test']);
        $this->assertDatabaseHas('students', ['user_id' => 1, 'course' => 'Original Program']);
    }

    public function test_incorrect_current_password_does_not_change_password(): void
    {
        $this->from('/student/accountinfo')->put('/change_password/1', [
            'current_password' => 'WrongPass1!', 'new_password' => 'UpdatedPass2!', 'confirm_password' => 'UpdatedPass2!',
        ])->assertSessionHasErrors('current_password');
        $this->assertTrue(Hash::check('Original1!', DB::table('users')->where('id', 1)->value('password')));
    }

    public function test_password_change_is_limited_to_the_current_account(): void
    {
        $this->put('/change_password/2', [
            'current_password' => 'OtherPass1!', 'new_password' => 'UpdatedPass2!', 'confirm_password' => 'UpdatedPass2!',
        ])->assertForbidden();
        $this->assertTrue(Hash::check('OtherPass1!', DB::table('users')->where('id', 2)->value('password')));
    }

    public function test_guisis_sync_remains_available_and_ignores_client_profile_values(): void
    {
        $service = $this->mock(GuidanceApiService::class);
        $service->shouldReceive('getStudentByNumber')->once()->with('2023-00098-TG-0')->andReturn([
            'idpUuid' => 'student-uuid', 'studentNumber' => '2023-00098-TG-0',
            'firstName' => 'Guidance', 'lastName' => 'Student', 'program' => 'GuiSIS Program',
            'mobileNumber' => '09987654321', 'yearLevel' => 4, 'section' => 2,
        ]);
        $service->shouldReceive('getPersonalInfo')->once()->andReturn(null);
        $service->shouldReceive('getAddresses')->once()->andReturn([]);

        $this->withCredentials()->postJson('/student/sync-guidance', ['first_name' => 'Forged', 'course' => 'Forged Program'])
            ->assertOk()->assertJsonPath('success', true);
        $this->assertDatabaseHas('users', ['id' => 1, 'first_name' => 'Guidance']);
        $this->assertDatabaseHas('students', ['user_id' => 1, 'course' => 'Original Program', 'contact_number' => '09987654321', 'year_and_section' => '4-2']);
    }

    public function test_sync_corrects_an_unassigned_program_using_the_official_name_and_counts_real_changes(): void
    {
        DB::table('courses')->insert(['course' => 'Bachelor of Secondary Education major in English', 'acronym' => 'BSED-ENGLISH']);
        $service = $this->mock(GuidanceApiService::class);
        $service->shouldReceive('getStudentByNumber')->twice()->andReturn([
            'idpUuid' => 'student-uuid', 'studentNumber' => '2023-00098-TG-0',
            'program' => ['code' => 'BSED-ENGLISH', 'name' => 'Bachelor of Science in Education - English'],
            'yearLevel' => 3, 'section' => 1,
        ]);
        $service->shouldReceive('getPersonalInfo')->twice()->andReturn(null);
        $service->shouldReceive('getAddresses')->twice()->andReturn([]);
        $this->withCredentials()->postJson('/student/sync-guidance')->assertOk()->assertJsonCount(1, 'data.changed_fields')
            ->assertJsonPath('data.changed_fields.0.label', 'Program');
        $this->withCredentials()->postJson('/student/sync-guidance')->assertOk()->assertJsonCount(0, 'data.changed_fields');
        $this->assertDatabaseHas('students', ['user_id' => 1, 'course' => 'Bachelor of Secondary Education major in English', 'school_year_start' => '2026', 'school_year_end' => '2027']);
    }

    public function test_sync_preserves_assigned_class_and_flags_a_conflicting_program(): void
    {
        DB::table('courses')->insert(['course' => 'Official English', 'acronym' => 'BSED-ENGLISH']);
        DB::table('students')->where('user_id', 1)->update(['class_id' => 27]);
        $service = $this->mock(GuidanceApiService::class);
        $service->shouldReceive('getStudentByNumber')->once()->andReturn(['idpUuid' => 'student-uuid', 'studentNumber' => '2023-00098-TG-0', 'program' => ['code' => 'BSED-ENGLISH']]);
        $service->shouldReceive('getPersonalInfo')->once()->andReturn(null);
        $service->shouldReceive('getAddresses')->once()->andReturn([]);
        $this->withCredentials()->postJson('/student/sync-guidance')->assertOk()->assertJsonCount(0, 'data.changed_fields')
            ->assertJsonFragment(['label' => 'Program']);
        $this->assertDatabaseHas('students', ['user_id' => 1, 'class_id' => 27, 'course' => 'Original Program']);
    }

    public function test_sync_rejects_another_identity_before_mutating_anything(): void
    {
        $service = $this->mock(GuidanceApiService::class);
        $service->shouldReceive('getStudentByNumber')->once()->andReturn(['idpUuid' => 'other-uuid', 'studentNumber' => '2023-00098-TG-0', 'firstName' => 'Wrong']);
        $this->withCredentials()->postJson('/student/sync-guidance')->assertOk()->assertJsonPath('success', false);
        $this->assertDatabaseHas('users', ['id' => 1, 'first_name' => 'Original']);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_sync_rolls_back_if_saving_or_audit_fails(): void
    {
        Schema::drop('audit_logs');
        $service = $this->mock(GuidanceApiService::class);
        $service->shouldReceive('getStudentByNumber')->once()->andReturn(['studentNumber' => '2023-00098-TG-0', 'firstName' => 'Changed']);
        $service->shouldReceive('getPersonalInfo')->once()->andReturn(null);
        $service->shouldReceive('getAddresses')->once()->andReturn([]);
        $this->withCredentials()->postJson('/student/sync-guidance')->assertStatus(500);
        $this->assertDatabaseHas('users', ['id' => 1, 'first_name' => 'Original']);
    }

    private function createPeriodsTable(): void
    {
        Schema::create('academic_periods', function (Blueprint $table) {
            $table->id();
            $table->integer('year_start');
            $table->integer('year_end');
            $table->string('semester');
            $table->boolean('is_open')->default(false);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });
    }

    private function fakeUnchangedProfile(int $calls = 1): void
    {
        $service = $this->mock(GuidanceApiService::class);
        $service->shouldReceive('getStudentByNumber')->times($calls)->andReturn([
            'idpUuid' => 'student-uuid', 'studentNumber' => '2023-00098-TG-0',
            'academicYear' => '2000-2001', 'semester' => 'Summer',
        ]);
        $service->shouldReceive('getPersonalInfo')->times($calls)->andReturn(null);
        $service->shouldReceive('getAddresses')->times($calls)->andReturn([]);
    }

    public function test_sync_uses_the_maintenance_default_not_guisis_years_and_does_not_transfer_the_class(): void
    {
        $this->createPeriodsTable();
        DB::table('academic_periods')->insert([
            ['year_start' => 2027, 'year_end' => 2028, 'semester' => '2nd Sem', 'is_open' => true, 'is_default' => true],
            ['year_start' => 2028, 'year_end' => 2029, 'semester' => 'Summer', 'is_open' => true, 'is_default' => false],
        ]);
        DB::table('students')->where('user_id', 1)->update(['class_id' => 27, 'semester' => '1st Sem']);
        $this->fakeUnchangedProfile(2);
        $this->withCredentials()->postJson('/student/sync-guidance')->assertOk()->assertJsonCount(2, 'data.changed_fields')
            ->assertJsonPath('data.changed_fields.0.label', 'Academic Year')
            ->assertJsonPath('data.changed_fields.0.source', 'InternConnect Maintenance')
            ->assertJsonPath('data.changed_fields.1.label', 'Semester');
        $this->assertDatabaseHas('students', ['user_id' => 1, 'school_year_start' => '2027', 'school_year_end' => '2028', 'semester' => '2nd Sem', 'academic_period_id' => 1, 'class_id' => 27]);
        $this->withCredentials()->postJson('/student/sync-guidance')->assertOk()->assertJsonCount(0, 'data.changed_fields');
        $this->assertDatabaseHas('audit_logs', ['description' => 'Profile sync: 2 fields changed. Academic period: 2026–2027 / 1st Sem to 2027–2028 / 2nd Sem.']);
    }

    public static function unavailableDefaultPeriods(): array
    {
        return [
            'none configured' => [[]],
            'closed default' => [[['year_start' => 2027, 'year_end' => 2028, 'semester' => '2nd Sem', 'is_open' => false, 'is_default' => true]]],
            'no default selected' => [[['year_start' => 2027, 'year_end' => 2028, 'semester' => '2nd Sem', 'is_open' => true, 'is_default' => false]]],
            'multiple open defaults' => [[
                ['year_start' => 2027, 'year_end' => 2028, 'semester' => '2nd Sem', 'is_open' => true, 'is_default' => true],
                ['year_start' => 2028, 'year_end' => 2029, 'semester' => 'Summer', 'is_open' => true, 'is_default' => true],
            ]],
            'invalid consecutive years' => [[['year_start' => 2027, 'year_end' => 2030, 'semester' => '2nd Sem', 'is_open' => true, 'is_default' => true]]],
        ];
    }

    #[DataProvider('unavailableDefaultPeriods')]
    public function test_sync_retains_academic_values_and_explains_missing_or_invalid_defaults(array $periods): void
    {
        $this->createPeriodsTable();
        if ($periods) {
            DB::table('academic_periods')->insert($periods);
        }
        DB::table('students')->where('user_id', 1)->update(['semester' => '1st Sem']);
        $this->fakeUnchangedProfile();
        $this->withCredentials()->postJson('/student/sync-guidance')->assertOk()->assertJsonCount(0, 'data.changed_fields')
            ->assertJsonFragment(['label' => 'Academic Year'])->assertJsonFragment(['label' => 'Semester']);
        $this->assertDatabaseHas('students', ['user_id' => 1, 'school_year_start' => '2026', 'school_year_end' => '2027', 'semester' => '1st Sem', 'academic_period_id' => null]);
    }

    public function test_academic_period_changes_are_also_rolled_back_on_audit_failure(): void
    {
        $this->createPeriodsTable();
        DB::table('academic_periods')->insert(['year_start' => 2027, 'year_end' => 2028, 'semester' => '2nd Sem', 'is_open' => true, 'is_default' => true]);
        Schema::drop('audit_logs');
        $this->fakeUnchangedProfile();
        $this->withCredentials()->postJson('/student/sync-guidance')->assertStatus(500);
        $this->assertDatabaseHas('students', ['user_id' => 1, 'school_year_start' => '2026', 'school_year_end' => '2027', 'semester' => null, 'academic_period_id' => null]);
    }
}
