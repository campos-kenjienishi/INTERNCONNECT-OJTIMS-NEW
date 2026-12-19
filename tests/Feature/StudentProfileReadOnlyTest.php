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

    public function test_year_and_section_can_advance_with_an_assigned_class_without_transferring_membership(): void
    {
        DB::table('students')->where('user_id', 1)->update(['class_id' => 27]);
        Schema::create('enrolls', function (Blueprint $table) {
            $table->id();
            $table->integer('student_id');
            $table->integer('class_id');
        });
        DB::table('enrolls')->insert(['student_id' => 1, 'class_id' => 27]);
        $service = $this->mock(GuidanceApiService::class);
        $service->shouldReceive('getStudentByNumber')->twice()->andReturn([
            'idpUuid' => 'student-uuid', 'studentNumber' => '2023-00098-TG-0',
            'yearLevel' => 4, 'section' => 1,
        ]);
        $service->shouldReceive('getPersonalInfo')->twice()->andReturn(null);
        $service->shouldReceive('getAddresses')->twice()->andReturn([]);
        $response = $this->withCredentials()->postJson('/student/sync-guidance')->assertOk()
            ->assertJsonPath('success', true)->assertJsonCount(1, 'data.changed_fields')
            ->assertJsonPath('data.changed_fields.0.label', 'Year & Section')
            ->assertJsonPath('data.changed_fields.0.value', '4-1');
        $this->assertContains('Class Assignment', array_column($response->json('data.skipped_fields'), 'label'));
        $this->assertDatabaseHas('students', ['user_id' => 1, 'year_and_section' => '4-1', 'class_id' => 27]);
        $this->assertDatabaseHas('enrolls', ['student_id' => 1, 'class_id' => 27]);
        $this->assertDatabaseCount('enrolls', 1);
        $this->withCredentials()->postJson('/student/sync-guidance')->assertJsonCount(0, 'data.changed_fields');
    }

    public function test_snake_case_and_combined_year_section_responses_are_normalized(): void
    {
        $service = $this->mock(GuidanceApiService::class);
        $service->shouldReceive('getStudentByNumber')->once()->andReturn([
            'studentNumber' => '2023-00098-TG-0', 'year_level' => ' 4 ', 'section' => ' 1 ',
        ]);
        $service->shouldReceive('getStudentByNumber')->once()->andReturn([
            'studentNumber' => '2023-00098-TG-0', 'year_section' => ' 4 – 2 ',
        ]);
        $service->shouldReceive('getPersonalInfo')->twice()->andReturn(null);
        $service->shouldReceive('getAddresses')->twice()->andReturn([]);
        $this->withCredentials()->postJson('/student/sync-guidance')->assertJsonPath('success', true);
        $this->assertDatabaseHas('students', ['user_id' => 1, 'year_and_section' => '4-1']);
        $this->withCredentials()->postJson('/student/sync-guidance')->assertJsonPath('success', true);
        $this->assertDatabaseHas('students', ['user_id' => 1, 'year_and_section' => '4-2']);
    }

    public function test_missing_and_malformed_year_section_are_explicitly_skipped(): void
    {
        $service = $this->mock(GuidanceApiService::class);
        foreach ([[], ['yearLevel' => ['unexpected'], 'section' => 1], ['year_section' => 'not a section']] as $fields) {
            $service->shouldReceive('getStudentByNumber')->once()->andReturn(array_merge([
                'studentNumber' => '2023-00098-TG-0',
            ], $fields));
        }
        $service->shouldReceive('getPersonalInfo')->times(3)->andReturn(null);
        $service->shouldReceive('getAddresses')->times(3)->andReturn([]);
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $response = $this->withCredentials()->postJson('/student/sync-guidance')->assertOk()->assertJsonPath('success', true);
            $this->assertContains('Year & Section', array_column($response->json('data.skipped_fields'), 'label'));
            $this->assertDatabaseHas('students', ['user_id' => 1, 'year_and_section' => '3-1']);
        }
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

    public function test_sync_preserves_the_original_ojt_cohort_before_applying_maintenance(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->unsignedSmallInteger('ojt_period_start')->nullable();
            $table->unsignedSmallInteger('ojt_period_end')->nullable();
            $table->string('ojt_semester')->nullable();
        });
        $this->createPeriodsTable();
        DB::table('academic_periods')->insert(['year_start' => 2027, 'year_end' => 2028, 'semester' => '2nd Sem', 'is_open' => true, 'is_default' => true]);
        DB::table('students')->where('user_id', 1)->update(['semester' => 'Summer']);
        $this->fakeUnchangedProfile(2);
        foreach ([1, 2] as $attempt) {
            $this->withCredentials()->postJson('/student/sync-guidance')->assertOk();
            $this->assertDatabaseHas('students', [
                'user_id' => 1, 'school_year_start' => '2027', 'school_year_end' => '2028', 'semester' => '2nd Sem',
                'ojt_period_start' => 2026, 'ojt_period_end' => 2027, 'ojt_semester' => 'Summer',
            ]);
        }
    }

    public function test_coordinator_guisis_sync_uses_the_same_profile_fields_and_maintenance_period(): void
    {
        $this->createPeriodsTable();
        DB::table('academic_periods')->insert(['year_start' => 2027, 'year_end' => 2028, 'semester' => '2nd Sem', 'is_open' => true, 'is_default' => true]);
        DB::table('students')->where('user_id', 1)->update(['class_id' => 27]);
        DB::table('courses')->insert(['course' => 'Official English', 'acronym' => 'BSED-ENGLISH']);
        $api = $this->mock(GuidanceApiService::class);
        $api->shouldReceive('getAllStudentProfiles')->never();
        $api->shouldReceive('getStudentByNumber')->once()->with('2023-00098-TG-0')->andReturn([
            'idpUuid' => 'student-uuid', 'studentNumber' => '2023-00098-TG-0',
            'yearLevel' => 4, 'section' => 1, 'mobileNumber' => '09987654321',
            'program' => ['code' => 'BSED-ENGLISH'], 'academicYear' => '2000-2001',
        ]);
        $api->shouldReceive('getPersonalInfo')->once()->andReturn(['dateOfBirth' => '2005-06-01']);
        $api->shouldReceive('getAddresses')->once()->andReturn([['streetDetail' => 'Test Street', 'city' => ['name' => 'Test City']]]);
        DB::table('users')->insert(['id' => 3, 'full_name' => 'Coordinator', 'role' => 1]);
        session()->put('loginId', 3);
        $response = app(\App\Http\Controllers\AuthController::class)->syncUsersFromGuisis(
            \Illuminate\Http\Request::create('/coordinator/sync-users-guisis', 'POST'),
            new \App\Services\CoordinatorGuidanceSync()
        )->getData(true);
        $this->assertSame(2, $response['summary']['processed']);
        $this->assertSame(1, $response['summary']['profiles_updated']);
        $this->assertSame(1, $response['summary']['profiles_failed']);
        $this->assertFalse($response['has_more']);
        $this->assertDatabaseHas('students', [
            'user_id' => 1, 'year_and_section' => '4-1', 'class_id' => 27,
            'course' => 'Original Program', 'school_year_start' => '2027', 'school_year_end' => '2028',
            'semester' => '2nd Sem', 'date_of_birth' => '2005-06-01',
            'contact_number' => '09987654321', 'address' => 'Test Street, Test City',
        ]);
        $this->assertDatabaseHas('users', ['id' => 1, 'idp_user_id' => 'student-uuid']);
        $this->assertDatabaseCount('students', 1);
        $labels = array_column($response['summary']['details'], 'label');
        $this->assertTrue((bool) array_filter($labels, fn ($label) => str_contains($label, 'Class Assignment')));
    }

    public function test_coordinator_sync_batches_have_stable_cursors_and_count_unchanged_profiles(): void
    {
        $this->fakeUnchangedProfile(2);
        DB::table('users')->insert(['id' => 4, 'full_name' => 'Later Student', 'first_name' => 'Later', 'last_name' => 'Student', 'role' => 0]);
        $profile = DB::table('students')->where('user_id', 1)->first();
        $copy = (array) $profile;
        unset($copy['id']);
        $copy['user_id'] = 4;
        DB::table('students')->insert($copy);
        $service = new \App\Services\CoordinatorGuidanceSync();
        $first = $service->batch(0, null, app(\App\Services\StudentGuidanceSync::class), app(GuidanceApiService::class));
        $this->assertSame(2, $first['next_after_id']);
        $this->assertTrue($first['has_more']);
        $this->assertSame(1, $first['summary']['profiles_unchanged']);
        $this->assertSame(1, $first['summary']['profiles_failed']);
        DB::table('users')->insert(['id' => 5, 'full_name' => 'New Registration', 'role' => 0]);
        $second = $service->batch($first['next_after_id'], $first['through_id'], app(\App\Services\StudentGuidanceSync::class), app(GuidanceApiService::class));
        $this->assertSame(4, $second['next_after_id']);
        $this->assertSame(1, $second['summary']['processed']);
        $this->assertFalse($second['has_more']);
        $this->assertDatabaseCount('audit_logs', 2);
    }

    public function test_coordinator_sync_rejects_identity_mismatches_without_mutating_accounts(): void
    {
        $api = $this->mock(GuidanceApiService::class);
        $api->shouldReceive('getStudentByNumber')->once()->andReturn(['studentNumber' => '2023-00098-TG-0', 'idpUuid' => 'wrong-uuid', 'firstName' => 'Incorrect']);
        $result = (new \App\Services\CoordinatorGuidanceSync())->batch(0, 1, app(\App\Services\StudentGuidanceSync::class), $api);
        $this->assertSame(1, $result['summary']['profiles_failed']);
        $this->assertSame(0, $result['summary']['profiles_updated']);
        $this->assertDatabaseHas('users', ['id' => 1, 'first_name' => 'Original', 'idp_user_id' => 'student-uuid']);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_coordinator_sync_does_not_report_failed_saves_as_updated(): void
    {
        Schema::drop('audit_logs');
        $api = $this->mock(GuidanceApiService::class);
        $api->shouldReceive('getStudentByNumber')->once()->andReturn(['studentNumber' => '2023-00098-TG-0', 'yearLevel' => 4, 'section' => 1]);
        $api->shouldReceive('getPersonalInfo')->once()->andReturn(null);
        $api->shouldReceive('getAddresses')->once()->andReturn([]);
        $result = (new \App\Services\CoordinatorGuidanceSync())->batch(0, 1, app(\App\Services\StudentGuidanceSync::class), $api);
        $this->assertSame(1, $result['summary']['profiles_failed']);
        $this->assertSame(0, $result['summary']['profiles_updated']);
        $this->assertDatabaseHas('students', ['user_id' => 1, 'year_and_section' => '3-1']);
    }

    public function test_bulk_sync_requires_a_coordinator_and_legacy_uuid_button_is_removed(): void
    {
        try {
            app(\App\Http\Controllers\AuthController::class)->syncUsersFromGuisis(
                \Illuminate\Http\Request::create('/coordinator/sync-users-guisis', 'POST'), new \App\Services\CoordinatorGuidanceSync()
            );
            $this->fail('Expected forbidden response');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $view = file_get_contents(resource_path('views/ojtCoordinator/students.blade.php'));
        $this->assertStringNotContainsString('btnSyncIdp', $view);
        $this->assertStringNotContainsString('syncUsersIdpUrl', $view);
        $this->assertStringContainsString('coordinator/guisis-sync.js', $view);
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
