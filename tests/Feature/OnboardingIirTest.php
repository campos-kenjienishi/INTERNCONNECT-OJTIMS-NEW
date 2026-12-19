<?php

namespace Tests\Feature;

use App\Http\Middleware\PreventRequestsDuringMaintenance;
use App\Services\GuidanceApiService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OnboardingIirTest extends TestCase
{
    private string $originalConnection;

    private array $identity = [
        'idp_user_id' => 'student-uuid',
        'email' => 'student@example.test',
        'first_name' => 'Synthetic',
        'last_name' => 'Student',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalConnection = config('database.default');
        config([
            'database.connections.onboarding_testing' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'database.default' => 'onboarding_testing',
            'services.guisis.base_url' => 'https://guisis.example.test/api/v1',
            'services.guisis.client_id' => 'synthetic-client',
            'services.guisis.client_secret' => 'synthetic-secret',
        ]);
        DB::purge('onboarding_testing');
        Cache::flush();
        Http::preventStrayRequests();
        $this->withoutMiddleware(PreventRequestsDuringMaintenance::class);

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            foreach (['first_name', 'middle_name', 'last_name', 'full_name', 'email', 'password', 'idp_user_id', 'role'] as $column) {
                $table->string($column)->nullable();
            }
            $table->boolean('has_local_password')->default(false);
            $table->timestamps();
        });
        foreach (['professors', 'courses', 'schedules'] as $tableName) {
            Schema::create($tableName, function (Blueprint $table) use ($tableName) {
                $table->id();
                if ($tableName === 'courses') {
                    $table->string('course');
                    $table->string('acronym')->nullable();
                }
            });
        }
        DB::table('courses')->insert(['course' => 'Bachelor of Science in Information Technology', 'acronym' => 'BSIT']);
        Schema::create('academic_periods', function (Blueprint $table) {
            $table->id();
            $table->integer('year_start');
            $table->integer('year_end');
            $table->string('semester');
            $table->boolean('is_open')->default(false);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });
        DB::table('academic_periods')->insert(['year_start' => 2026, 'year_end' => 2027, 'semester' => '2nd Sem', 'is_open' => true, 'is_default' => true]);
    }

    protected function tearDown(): void
    {
        DB::purge('onboarding_testing');
        config(['database.default' => $this->originalConnection]);
        parent::tearDown();
    }

    private function fakeProfile(array $profile): void
    {
        Http::fake([
            '*/auth/m2m/token' => Http::response(['data' => ['accessToken' => 'synthetic-token']]),
            '*/integrations/students/idp/student-uuid' => Http::response(['status' => 'success', 'data' => $profile]),
            '*/integrations/students/2023-00098-TG-0*' => Http::response(['data' => []]),
        ]);
    }

    private function profile(): array
    {
        return ['idpUuid' => 'student-uuid', 'email' => 'student@example.test', 'studentNumber' => '2023-00098-TG-0'];
    }

    public function test_missing_record_shows_guidance_without_creating_an_account(): void
    {
        Http::fake([
            '*/auth/m2m/token' => Http::response(['data' => ['accessToken' => 'synthetic-token']]),
            '*/integrations/students/idp/student-uuid' => Http::response(['message' => 'Not found'], 404),
        ]);

        $this->withSession(['idp_onboarding_data' => $this->identity])->get('/onboarding')
            ->assertOk()->assertSee('No IIR detected')->assertSee('Open GuiSIS')
            ->assertSee('Check Again')->assertSee('Sign Out')->assertDontSee('onboardForm');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_existing_profile_allows_the_onboarding_form(): void
    {
        Schema::drop('professors');
        Schema::drop('schedules');
        $this->fakeProfile($this->profile());

        $this->withSession(['idp_onboarding_data' => $this->identity])->get('/onboarding')
            ->assertOk()->assertSee('onboardForm')
            ->assertSee('2023-00098-TG-0')->assertSee('readonly', false)->assertDontSee('Manual Registration')
            ->assertDontSee('name="adviser_name"', false)->assertSee('Choose your professor later.')
            ->assertSee('Review & Confirm', false)->assertSee('id="confirm-information"', false)
            ->assertSee('Select Program')->assertSee('Edit Academic Information');
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/integrations/students/idp/student-uuid')
            && $request->hasHeader('Authorization', 'Bearer synthetic-token'));
    }

    public function test_unmatched_guisis_program_does_not_default_to_the_first_course(): void
    {
        $this->fakeProfile($this->profile() + ['program' => 'Unmatched program']);

        $response = $this->withSession(['idp_onboarding_data' => $this->identity])->get('/onboarding')->assertOk();

        $this->assertMatchesRegularExpression('/<option value="" disabled selected>Select Program<\/option>/', $response->getContent());
        $this->assertDoesNotMatchRegularExpression('/<option value="Bachelor of Science in Information Technology" selected>/', $response->getContent());
    }

    public function test_validation_retry_retains_the_selected_program_instead_of_guisis_default(): void
    {
        DB::table('courses')->insert([
            ['course' => 'Bachelor of Secondary Education major in English'],
        ]);
        $this->fakeProfile($this->profile() + ['program' => 'Bachelor of Science in Information Technology']);

        $response = $this->withSession([
            'idp_onboarding_data' => $this->identity,
            '_old_input' => ['course' => 'Bachelor of Secondary Education major in English'],
        ])->get('/onboarding')->assertOk();

        $this->assertMatchesRegularExpression('/<option value="Bachelor of Secondary Education major in English" selected>/', $response->getContent());
        $this->assertDoesNotMatchRegularExpression('/<option value="Bachelor of Science in Information Technology" selected>/', $response->getContent());
    }

    public static function failures(): array
    {
        return [
            'missing' => [404, ['message' => 'Not found'], 'missing', 200],
            'server error' => [500, ['message' => 'Unavailable'], 'unavailable', 503],
            'unauthorized' => [401, ['message' => 'Unauthorized'], 'unavailable', 503],
            'forbidden' => [403, ['message' => 'Forbidden'], 'unavailable', 503],
            'rate limited' => [429, ['message' => 'Try later'], 'unavailable', 503],
            'invalid body' => [200, 'not-json', 'unavailable', 503],
            'null data' => [200, ['data' => null], 'unavailable', 503],
            'wrong identity' => [200, ['data' => ['idpUuid' => 'other', 'studentNumber' => '2023-00098-TG-0']], 'unavailable', 503],
            'incomplete' => [200, ['data' => ['idpUuid' => 'student-uuid']], 'incomplete', 200],
        ];
    }

    #[DataProvider('failures')]
    public function test_failed_verification_blocks_get_and_direct_post(int $httpStatus, array|string $body, string $status, int $pageStatus): void
    {
        Http::fake([
            '*/auth/m2m/token' => Http::response(['data' => ['accessToken' => 'synthetic-token']]),
            '*/integrations/students/idp/student-uuid' => Http::response($body, $httpStatus),
        ]);

        $this->assertSame($status, app(GuidanceApiService::class)->checkOnboardingIir('student-uuid', 'student@example.test')['status']);
        $this->withSession(['idp_onboarding_data' => $this->identity])->get('/onboarding')
            ->assertStatus($pageStatus)->assertDontSee('onboardForm');
        $this->post('/onboarding/student@example.test', ['studentNum' => '2023-00098-TG-0'])
            ->assertRedirect(route('onboarding.show'));
        $this->assertDatabaseCount('users', 0);
    }

    public function test_api_timeout_is_not_reported_as_missing_iir(): void
    {
        Cache::put('guisis_m2m_token', 'synthetic-token');
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('Synthetic timeout'));

        $this->withSession(['idp_onboarding_data' => $this->identity])->get('/onboarding')
            ->assertStatus(503)->assertSee('temporarily unavailable')->assertDontSee('No IIR detected');
    }

    public function test_failed_m2m_authentication_blocks_the_profile_request(): void
    {
        Http::fake(['*/auth/m2m/token' => Http::response(['message' => 'Unauthorized'], 401)]);

        $this->withSession(['idp_onboarding_data' => $this->identity])->get('/onboarding')
            ->assertStatus(503)->assertSee('temporarily unavailable');
        Http::assertSentCount(1);
    }

    public function test_check_again_uses_new_api_data_not_the_cached_student_list(): void
    {
        Cache::put('guisis_m2m_token', 'synthetic-token');
        Cache::put('guisis_all_student_profiles', []);
        Http::fake([
            '*/integrations/students/idp/student-uuid' => Http::sequence()
                ->push(['message' => 'Not found'], 404)
                ->push(['data' => $this->profile()]),
        ]);

        $this->withSession(['idp_onboarding_data' => $this->identity])->get('/onboarding')->assertSee('No IIR detected');
        $this->get('/onboarding')->assertOk()->assertSee('onboardForm');
        Http::assertSentCount(2);
    }

    public function test_post_rechecks_after_the_form_was_opened(): void
    {
        Cache::put('guisis_m2m_token', 'synthetic-token');
        Http::fake([
            '*/integrations/students/idp/student-uuid' => Http::sequence()
                ->push(['data' => $this->profile()])
                ->push(['message' => 'Not found'], 404),
        ]);

        $this->withSession(['idp_onboarding_data' => $this->identity])->get('/onboarding')->assertOk()->assertSee('onboardForm');
        $this->post('/onboarding/student@example.test', ['studentNum' => '2023-00098-TG-0'])
            ->assertRedirect(route('onboarding.show'));
        $this->assertDatabaseCount('users', 0);
    }

    public function test_post_rejects_another_student_number(): void
    {
        $this->fakeProfile($this->profile());

        $this->withSession(['idp_onboarding_data' => $this->identity])
            ->post('/onboarding/student@example.test', ['studentNum' => '2023-11111-TG-0'])
            ->assertRedirect(route('onboarding.show'))->assertSessionHasErrors('studentNum');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_post_requires_the_identity_provider_session_and_its_email(): void
    {
        $this->post('/onboarding/student@example.test')->assertRedirect('/');
        $this->withSession(['idp_onboarding_data' => $this->identity])
            ->post('/onboarding/other@example.test')->assertForbidden();
        Http::assertNothingSent();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_verified_post_continues_to_academic_validation(): void
    {
        $this->fakeProfile($this->profile());

        $this->withSession(['idp_onboarding_data' => $this->identity])
            ->post('/onboarding/student@example.test', ['studentNum' => '2023-00098-TG-0'])
            ->assertSessionHasErrors(['course', 'semester', 'academic_year_start', 'academic_year_end', 'year_and_section', 'information_confirmed'])
            ->assertSessionDoesntHaveErrors('adviser_name');
    }

    public static function requiredOnboardingFields(): array
    {
        return [
            'program missing' => ['course', ''],
            'unofficial program' => ['course', 'Invented Program'],
            'start year outside range' => ['academic_year_start', '1999'],
            'end year not consecutive' => ['academic_year_end', '2030'],
            'semester missing' => ['semester', ''],
            'semester invalid' => ['semester', 'Unknown'],
            'start year missing' => ['academic_year_start', ''],
            'end year missing' => ['academic_year_end', ''],
            'year and section missing' => ['year_and_section', ''],
            'confirmation missing' => ['information_confirmed', null],
            'confirmation declined' => ['information_confirmed', '0'],
        ];
    }

    #[DataProvider('requiredOnboardingFields')]
    public function test_required_academic_fields_and_confirmation_cannot_be_bypassed(string $field, ?string $value): void
    {
        $this->fakeProfile($this->profile());
        $input = [
            'studentNum' => '2023-00098-TG-0',
            'course' => 'Bachelor of Science in Information Technology',
            'semester' => '2nd Sem',
            'academic_year_start' => 2026,
            'academic_year_end' => 2027,
            'year_and_section' => '3-1',
            'information_confirmed' => '1',
        ];
        $input[$field] = $value;

        $this->withSession(['idp_onboarding_data' => $this->identity])
            ->post('/onboarding/student@example.test', $input)->assertSessionHasErrors($field);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_sign_out_discards_the_onboarding_session(): void
    {
        $this->withSession(['idp_onboarding_data' => $this->identity])
            ->post(route('onboarding.cancel'))->assertRedirect(route('login.gateway'))
            ->assertSessionMissing('idp_onboarding_data');
        $this->get('/onboarding')->assertRedirect('/');
        Http::assertNothingSent();
    }

    public function test_maintenance_values_prefill_editable_onboarding_inputs(): void
    {
        $this->fakeProfile($this->profile());
        $response = $this->withSession(['idp_onboarding_data' => $this->identity])->get('/onboarding')->assertOk();
        $document = new \DOMDocument();
        @$document->loadHTML($response->getContent(), LIBXML_NONET);
        $xpath = new \DOMXPath($document);
        $this->assertSame(1, $xpath->query('//input[@name="academic_year_start" and @value="2026" and not(@readonly) and not(@disabled)]')->length);
        $this->assertSame(1, $xpath->query('//select[@name="semester" and not(@disabled)]/option[@selected and text()="2nd Sem"]')->length);
        $this->assertSame(0, $xpath->query('//select[@name="academic_period_id"]')->length);
    }

    public static function manualAcademicChoices(): array
    {
        return ['outdated default' => ['outdated'], 'no settings yet' => ['missing'], 'legacy closed default' => ['closed']];
    }

    #[DataProvider('manualAcademicChoices')]
    public function test_students_can_correct_the_suggested_period_without_changing_maintenance(string $state): void
    {
        $this->createRegistrationTables();
        if ($state === 'missing') {
            DB::table('academic_periods')->delete();
        } elseif ($state === 'closed') {
            DB::table('academic_periods')->where('id', 1)->update(['is_open' => false]);
        }
        $this->fakeProfile($this->profile());
        $this->withSession(['idp_onboarding_data' => $this->identity])->post('/onboarding/student@example.test', [
            'studentNum' => '2023-00098-TG-0', 'course' => 'Bachelor of Science in Information Technology',
            'academic_period_id' => 999, 'semester' => '1st Sem', 'academic_year_start' => 2027,
            'academic_year_end' => 2028, 'year_and_section' => '4-1', 'information_confirmed' => 1,
        ])->assertRedirect(route('student_home'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('students', ['school_year_start' => '2027', 'school_year_end' => '2028', 'semester' => '1st Sem', 'academic_period_id' => null]);
        $this->assertDatabaseCount('academic_periods', $state === 'missing' ? 0 : 1);
        if ($state !== 'missing') {
            $this->assertDatabaseHas('academic_periods', ['id' => 1, 'year_start' => 2026, 'semester' => '2nd Sem', 'is_default' => true]);
        }
    }

    public function test_manual_choices_survive_validation_errors(): void
    {
        $this->fakeProfile($this->profile());
        $response = $this->withSession(['idp_onboarding_data' => $this->identity, '_old_input' => [
            'academic_year_start' => 2027, 'academic_year_end' => 2028, 'semester' => '1st Sem',
        ]])->get('/onboarding')->assertOk();
        $this->assertStringContainsString('value="2027" placeholder="Start year"', $response->getContent());
        $this->assertMatchesRegularExpression('/<option selected>1st Sem<\/option>/', $response->getContent());
    }

    public function test_guisis_program_code_prefills_the_official_program_name(): void
    {
        DB::table('courses')->insert(['course' => 'Bachelor of Secondary Education major in English', 'acronym' => 'BSED-ENGLISH']);
        $this->fakeProfile($this->profile() + ['program' => ['name' => 'Bachelor of Science in Education - English', 'code' => 'BSED-ENGLISH']]);
        $response = $this->withSession(['idp_onboarding_data' => $this->identity])->get('/onboarding')->assertOk();
        $this->assertMatchesRegularExpression('/<option value="Bachelor of Secondary Education major in English" selected>/', $response->getContent());
    }

    public function test_legacy_registration_cannot_bypass_identity_and_guisis_checks(): void
    {
        $this->get('/registration')->assertRedirect(route('idp.redirect'));
        $this->post('/register-user', ['email' => 'student@example.test'])
            ->assertRedirect(route('idp.redirect'));
        $this->withSession(['idp_onboarding_data' => $this->identity])
            ->get('/registration')->assertRedirect(route('onboarding.show'));
        $this->post('/register-user', ['email' => 'student@example.test'])
            ->assertRedirect(route('onboarding.show'));
        $this->assertDatabaseCount('users', 0);
        Http::assertNothingSent();
    }

    public static function deferredProfessorInputs(): array
    {
        return [
            'no professor submitted' => [[]],
            'old professor submitted' => [['adviser_name' => 'Previous Semester Professor']],
            'modified form value ignored' => [['adviser_name' => ['Unexpected', 'Value']]],
        ];
    }

    #[DataProvider('deferredProfessorInputs')]
    public function test_verified_student_can_complete_registration_once(array $professorInput): void
    {
        $this->createRegistrationTables();
        $this->fakeProfile($this->profile());

        $this->withSession(['idp_onboarding_data' => $this->identity])->post('/onboarding/student@example.test', array_merge([
            'studentNum' => '2023-00098-TG-0',
            'course' => 'Bachelor of Science in Information Technology',
            'semester' => '2nd Sem',
            'information_confirmed' => '1',
            'academic_period_id' => 1,
            'academic_year_start' => 2026,
            'academic_year_end' => 2027,
            'year_and_section' => '3-1',
        ], $professorInput))->assertRedirect(route('student_home'))->assertSessionMissing('idp_onboarding_data')->assertSessionHas('loginId');

        $this->assertDatabaseHas('users', ['email' => 'student@example.test', 'idp_user_id' => 'student-uuid', 'role' => '0']);
        $this->assertDatabaseHas('students', ['studentNum' => '2023-00098-TG-0', 'adviser_name' => null, 'class_id' => null]);
        $this->assertDatabaseHas('students', ['academic_period_id' => 1, 'semester' => '2nd Sem', 'school_year_start' => '2026', 'school_year_end' => '2027']);
        $this->assertDatabaseCount('o_j_t_information', 1);
        $this->post('/onboarding/student@example.test')->assertRedirect('/');
        $this->assertDatabaseCount('users', 1);
    }

    private function createRegistrationTables(): void
    {
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('class_id')->nullable();
            $table->unsignedBigInteger('academic_period_id')->nullable();
            $table->string('semester')->nullable();
            foreach (['studentNum', 'course', 'year_and_section', 'school_year_start', 'school_year_end', 'adviser_name'] as $column) {
                $table->string($column)->nullable();
            }
            $table->timestamps();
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
        Schema::drop('professors');
        Schema::drop('schedules');
    }
}
