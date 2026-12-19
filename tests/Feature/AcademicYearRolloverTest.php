<?php

namespace Tests\Feature;

use App\Http\Middleware\PreventRequestsDuringMaintenance;
use App\Models\AcademicPeriod;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AcademicYearRolloverTest extends TestCase
{
    private string $originalConnection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalConnection = config('database.default');
        config(['database.connections.rollover_testing' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''], 'database.default' => 'rollover_testing', 'cache.default' => 'array']);
        DB::purge('rollover_testing');
        $this->withoutMiddleware(PreventRequestsDuringMaintenance::class);
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('full_name');
            $table->integer('role')->default(0);
        });
        Schema::create('academic_periods', function (Blueprint $table) {
            $table->id();
            $table->integer('year_start');
            $table->integer('year_end');
            $table->string('semester');
            $table->boolean('is_open')->default(true);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });
        Schema::create('classes', function (Blueprint $table) {
            $table->id();
            $table->string('school_year_start')->nullable();
            $table->string('school_year_end')->nullable();
            $table->timestamp('archived_at')->nullable();
        });
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->integer('user_id');
            $table->integer('class_id')->nullable();
            $table->string('school_year_start')->nullable();
            $table->string('school_year_end')->nullable();
        });
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('school_year')->nullable();
            $table->string('student_names_display')->nullable();
            $table->string('file');
            $table->string('uploader_name');
        });
        Schema::create('company_student', function (Blueprint $table) {
            $table->id();
            $table->integer('company_id');
            $table->integer('student_id');
            $table->timestamps();
        });
        Schema::create('file_requirements', function (Blueprint $table) {
            $table->id();
            $table->string('file');
            $table->integer('status');
        });
        Schema::create('enrolls', function (Blueprint $table) {
            $table->id();
            $table->integer('student_id');
            $table->integer('class_id');
        });
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->integer('user_id')->nullable();
            $table->integer('affected_user_id')->nullable();
            foreach (['user_name', 'user_role', 'affected_name', 'module', 'action', 'description', 'ip_address'] as $column) {
                $table->string($column)->nullable();
            }
            $table->timestamps();
        });
        (require database_path('migrations/2026_12_19_000001_create_academic_year_rollovers_table.php'))->up();
        DB::table('users')->insert(['id' => 1, 'full_name' => 'Coordinator', 'role' => 1]);
        foreach ([11 => 'Old Student', 12 => 'Current Student', 13 => 'Future Student', 14 => 'Unknown Student', 15 => 'Older Student', 16 => 'Invalid Student', 17 => 'Solo Student'] as $studentId => $name) {
            DB::table('users')->insert(['id' => $studentId, 'full_name' => $name, 'role' => 0]);
        }
        DB::table('students')->insert([
            ['id' => 11, 'user_id' => 11, 'class_id' => 1, 'school_year_start' => '2026', 'school_year_end' => '2027'],
            ['id' => 12, 'user_id' => 12, 'class_id' => 3, 'school_year_start' => '2027', 'school_year_end' => '2028'],
            ['id' => 13, 'user_id' => 13, 'class_id' => 4, 'school_year_start' => '2028', 'school_year_end' => '2029'],
            ['id' => 14, 'user_id' => 14, 'class_id' => null, 'school_year_start' => null, 'school_year_end' => null],
            ['id' => 15, 'user_id' => 15, 'class_id' => 1, 'school_year_start' => '2025', 'school_year_end' => '2026'],
            ['id' => 16, 'user_id' => 16, 'class_id' => null, 'school_year_start' => '2024', 'school_year_end' => '2030'],
            ['id' => 17, 'user_id' => 17, 'class_id' => 2, 'school_year_start' => '2025', 'school_year_end' => '2026'],
        ]);
        (require database_path('migrations/2026_12_20_000001_add_student_ojt_lifecycle.php'))->up();
        DB::table('students')->whereIn('id', [11, 15, 17])->update(['ojt_status' => 'completed']);
        DB::table('classes')->insert([
            ['id' => 1, 'school_year_start' => '2025', 'school_year_end' => '2026', 'archived_at' => null],
            ['id' => 2, 'school_year_start' => '2026', 'school_year_end' => '2027', 'archived_at' => null],
            ['id' => 3, 'school_year_start' => '2027', 'school_year_end' => '2028', 'archived_at' => null],
            ['id' => 4, 'school_year_start' => '2028', 'school_year_end' => '2029', 'archived_at' => null],
            ['id' => 5, 'school_year_start' => null, 'school_year_end' => null, 'archived_at' => null],
            ['id' => 6, 'school_year_start' => '2024', 'school_year_end' => '2030', 'archived_at' => null],
            ['id' => 7, 'school_year_start' => '2025', 'school_year_end' => '2026', 'archived_at' => '2026-01-01 00:00:00'],
        ]);
        DB::table('companies')->insert([
            ['id' => 1, 'school_year' => '2026-2027', 'student_names_display' => 'Old Student, Current Student, Older Student, Manual Guest', 'file' => 'old.pdf', 'uploader_name' => 'Old Student'],
            ['id' => 2, 'school_year' => '2027-2028', 'student_names_display' => 'Older Student', 'file' => 'current.pdf', 'uploader_name' => 'Older Student'],
            ['id' => 3, 'school_year' => '2025-2026', 'student_names_display' => 'Solo Student', 'file' => 'solo.pdf', 'uploader_name' => 'Solo Student'],
            ['id' => 4, 'school_year' => 'invalid', 'student_names_display' => 'Old Student', 'file' => 'unknown.pdf', 'uploader_name' => 'Old Student'],
        ]);
        foreach ([[1, 11], [1, 12], [1, 13], [1, 14], [2, 15], [1, 16], [3, 17], [4, 11], [1, 15]] as $index => $link) {
            DB::table('company_student')->insert(['id' => $index + 1, 'company_id' => $link[0], 'student_id' => $link[1], 'created_at' => '2026-10-01 00:00:00', 'updated_at' => '2026-10-01 00:00:00']);
        }
        DB::table('file_requirements')->insert(['file' => 'solo.pdf', 'status' => 1]);
        DB::table('enrolls')->insert(['student_id' => 11, 'class_id' => 1]);
        AcademicPeriod::create(['year_start' => 2026, 'year_end' => 2027, 'semester' => '2nd Sem', 'is_open' => true, 'is_default' => true]);
        Storage::fake('local');
        Storage::disk('local')->put('moa/old.pdf', 'test document');
        Storage::disk('local')->put('moa/solo.pdf', 'test document');
        $this->withSession(['loginId' => 1]);
        $this->withCookie(config('session.cookie'), session()->getId());
        Cache::put('active_session_id:1', session()->getId(), 600);
    }

    protected function tearDown(): void
    {
        DB::purge('rollover_testing');
        config(['database.default' => $this->originalConnection]);
        parent::tearDown();
    }

    private function preview(): array
    {
        $this->from('/maintenance')->withCredentials()->post('/coordinator/academic-periods', ['year_start' => 2027, 'semester' => '1st Sem'])
            ->assertRedirect(url('/maintenance') . '#academic-periods')->assertSessionHas('academic_rollover_prompt');
        return session('academic_rollover_prompt');
    }

    private function confirmation(array $preview): array
    {
        return ['year_start' => 2027, 'semester' => '1st Sem', 'rollover_confirmed' => 1, 'rollover_token' => $preview['token']];
    }

    public function test_confirmed_legacy_cleanup_unlinks_all_legacy_associations_but_protects_ongoing_students(): void
    {
        DB::table('students')->whereIn('id', [11, 15, 17])->update(['ojt_status' => 'legacy_inactive']);
        DB::table('students')->where('id', 11)->update(['ojt_period_start' => 2027, 'ojt_period_end' => 2028]);
        DB::table('students')->where('id', 15)->update(['ojt_period_start' => null, 'ojt_period_end' => null]);
        $service = app(\App\Services\AcademicYearRollover::class);
        $impact = DB::transaction(fn () => $service->preview(2027));

        $this->assertEqualsCanonicalizing([1, 5, 7, 8, 9], array_column($impact['links'], 'id'));
        $this->assertEqualsCanonicalizing([1, 2], array_column($impact['classes'], 'id'));
        $this->assertDatabaseCount('company_student', 9);
        DB::transaction(fn () => $service->apply($impact, 2026, 2027, '1st Sem', 1));

        $this->assertEqualsCanonicalizing([12, 13, 14, 16], DB::table('company_student')->pluck('student_id')->all());
        $this->assertDatabaseHas('students', ['id' => 11, 'ojt_status' => 'legacy_inactive', 'ojt_completed_at' => null]);
        $this->assertDatabaseCount('students', 7);
        $this->assertDatabaseCount('companies', 4);
        $this->assertDatabaseCount('file_requirements', 1);
        $this->assertDatabaseHas('companies', ['id' => 1, 'student_names_display' => 'Current Student, Manual Guest, Future Student, Unknown Student, Invalid Student']);
        $snapshot = json_decode(DB::table('academic_year_rollovers')->value('snapshot'), true);
        $this->assertCount(5, $snapshot['links']);
        $this->assertTrue(Storage::disk('local')->exists('moa/old.pdf'));
    }

    public function test_ongoing_student_still_protects_a_shared_legacy_class(): void
    {
        DB::table('students')->where('id', 11)->update(['ojt_status' => 'legacy_inactive']);
        DB::table('students')->where('id', 12)->update(['class_id' => 1]);
        $impact = DB::transaction(fn () => app(\App\Services\AcademicYearRollover::class)->preview(2027));
        $this->assertNotContains(1, array_column($impact['classes'], 'id'));
        $this->assertNotContains(12, array_column($impact['links'], 'student_id'));
    }

    public function test_forward_rollover_first_previews_without_modifying_any_records(): void
    {
        $preview = $this->preview();
        $this->assertSame(2, $preview['class_count']);
        $this->assertSame(3, $preview['moa_count']);
        $this->assertSame(2, $preview['skipped_classes']);
        $this->assertSame(3, $preview['skipped_links']);
        $this->assertDatabaseHas('academic_periods', ['year_start' => 2026, 'is_default' => true]);
        $this->assertDatabaseHas('classes', ['id' => 1, 'archived_at' => null]);
        $this->assertDatabaseCount('company_student', 9);
        $this->assertDatabaseCount('academic_year_rollovers', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_confirmed_rollover_archives_and_unlinks_only_eligible_records_and_preserves_documents(): void
    {
        $preview = $this->preview();
        $this->from('/maintenance')->withCredentials()->post('/coordinator/academic-periods', $this->confirmation($preview))->assertRedirect(url('/maintenance') . '#academic-periods')->assertSessionHas('success');
        $this->assertNotNull(DB::table('classes')->where('id', 1)->value('archived_at'));
        $this->assertNotNull(DB::table('classes')->where('id', 2)->value('archived_at'));
        foreach ([3, 4, 5, 6] as $classId) {
            $this->assertDatabaseHas('classes', ['id' => $classId, 'archived_at' => null]);
        }
        $this->assertDatabaseHas('classes', ['id' => 7, 'archived_at' => '2026-01-01 00:00:00']);
        foreach ([1, 7, 9] as $linkId) {
            $this->assertDatabaseMissing('company_student', ['id' => $linkId]);
        }
        foreach ([2, 3, 4, 5, 6, 8] as $linkId) {
            $this->assertDatabaseHas('company_student', ['id' => $linkId]);
        }
        $this->assertDatabaseCount('companies', 4);
        $this->assertDatabaseHas('companies', ['id' => 3, 'file' => 'solo.pdf', 'uploader_name' => 'Solo Student', 'student_names_display' => '']);
        $this->assertStringNotContainsString('Old Student', DB::table('companies')->where('id', 1)->value('student_names_display'));
        $this->assertStringContainsString('Current Student', DB::table('companies')->where('id', 1)->value('student_names_display'));
        $this->assertStringContainsString('Manual Guest', DB::table('companies')->where('id', 1)->value('student_names_display'));
        $this->assertDatabaseHas('students', ['id' => 11, 'class_id' => 1, 'school_year_start' => '2026']);
        $this->assertDatabaseHas('enrolls', ['student_id' => 11, 'class_id' => 1]);
        $this->assertDatabaseHas('file_requirements', ['file' => 'solo.pdf', 'status' => 1]);
        Storage::disk('local')->assertExists(['moa/old.pdf', 'moa/solo.pdf']);
        $history = DB::table('academic_year_rollovers')->first();
        $snapshot = json_decode($history->snapshot, true);
        $this->assertSame([1, 2], array_column($snapshot['classes'], 'id'));
        $this->assertSame([1, 7, 9], array_column($snapshot['links'], 'id'));
        $this->assertSame('2026-10-01 00:00:00', $snapshot['links'][0]['created_at']);
        $this->assertDatabaseHas('academic_periods', ['year_start' => 2027, 'semester' => '1st Sem', 'is_default' => true]);
        $this->assertDatabaseCount('audit_logs', 1);
    }

    public static function invalidConfirmations(): array
    {
        return ['missing token' => ['rollover_token', null], 'wrong token' => ['rollover_token', 'incorrect'], 'not confirmed' => ['rollover_confirmed', 0]];
    }

    #[DataProvider('invalidConfirmations')]
    public function test_rollover_cannot_be_confirmed_without_the_matching_preview_and_checkbox(string $field, $value): void
    {
        $input = $this->confirmation($this->preview());
        $input[$field] = $value;
        $this->from('/maintenance')->withCredentials()->post('/coordinator/academic-periods', $input)->assertSessionHas('academic_rollover_prompt');
        $this->assertDatabaseCount('academic_year_rollovers', 0);
        $this->assertDatabaseCount('company_student', 9);
        $this->assertDatabaseHas('academic_periods', ['year_start' => 2026, 'is_default' => true]);
    }

    public function test_changed_impact_requires_a_fresh_preview(): void
    {
        $preview = $this->preview();
        DB::table('company_student')->insert(['id' => 10, 'company_id' => 1, 'student_id' => 17]);
        $this->from('/maintenance')->withCredentials()->post('/coordinator/academic-periods', $this->confirmation($preview))->assertSessionHas('academic_rollover_prompt');
        $this->assertNotSame($preview['token'], session('academic_rollover_prompt.token'));
        $this->assertSame(4, session('academic_rollover_prompt.moa_count'));
        $this->assertDatabaseCount('company_student', 10);
        $this->assertDatabaseCount('academic_year_rollovers', 0);
    }

    public function test_expired_preview_requires_reconfirmation(): void
    {
        $preview = $this->preview();
        $this->travel(11)->minutes();
        Cache::put('active_session_id:1', session()->getId(), 600);
        $this->from('/maintenance')->withCredentials()->post('/coordinator/academic-periods', $this->confirmation($preview))->assertSessionHas('academic_rollover_prompt');
        $this->assertNotSame($preview['token'], session('academic_rollover_prompt.token'));
        $this->assertDatabaseCount('academic_year_rollovers', 0);
        $this->travelBack();
    }

    public function test_changed_settings_in_another_session_cannot_be_overwritten_by_an_old_confirmation(): void
    {
        $preview = $this->preview();
        AcademicPeriod::query()->update(['is_default' => false]);
        AcademicPeriod::create(['year_start' => 2028, 'year_end' => 2029, 'semester' => '2nd Sem', 'is_open' => true, 'is_default' => true]);
        $this->from('/maintenance')->withCredentials()->post('/coordinator/academic-periods', $this->confirmation($preview))->assertSessionHasErrors('year_start');
        $this->assertDatabaseHas('academic_periods', ['year_start' => 2028, 'is_default' => true]);
        $this->assertDatabaseCount('company_student', 9);
        $this->assertDatabaseCount('academic_year_rollovers', 0);
    }

    public function test_confirmation_is_bound_to_the_previewed_target_year_and_semester(): void
    {
        $input = $this->confirmation($this->preview());
        $input['semester'] = 'Summer';
        $this->from('/maintenance')->withCredentials()->post('/coordinator/academic-periods', $input)->assertSessionHasErrors('year_start');
        $this->assertDatabaseHas('academic_periods', ['year_start' => 2026, 'is_default' => true]);
        $this->assertDatabaseCount('academic_year_rollovers', 0);
    }

    public function test_confirmed_request_without_a_server_preview_does_not_change_records(): void
    {
        $this->from('/maintenance')->withCredentials()->post('/coordinator/academic-periods', ['year_start' => 2027, 'semester' => '1st Sem', 'rollover_confirmed' => 1, 'rollover_token' => 'invented'])
            ->assertSessionHasErrors('year_start');
        $this->assertDatabaseCount('company_student', 9);
        $this->assertDatabaseCount('academic_year_rollovers', 0);
    }

    public function test_preview_renders_explicit_document_preservation_and_required_confirmation(): void
    {
        $preview = $this->preview();
        $html = view('partials.academic-settings', ['academicSettingsReady' => true, 'academicPeriod' => AcademicPeriod::first(), 'errors' => new \Illuminate\Support\ViewErrorBag()])->render();
        $this->assertStringContainsString('Confirm school-year rollover', $html);
        $this->assertStringContainsString('No files will be deleted.', $html);
        $this->assertStringNotContainsString('Review OJT Completion', $html);
        $this->assertStringNotContainsString('Review Legacy Students', $html);
        $this->assertStringContainsString('Review Previous-Year Records', $html);
        $this->assertStringContainsString($preview['token'], $html);
        $document = new \DOMDocument();
        @$document->loadHTML($html, LIBXML_NONET);
        $xpath = new \DOMXPath($document);
        $this->assertSame(1, $xpath->query('//input[@name="rollover_confirmed" and @required]')->length);
        $this->assertSame(1, $xpath->query('//input[@name="rollover_token" and @type="hidden"]')->length);
    }

    public function test_failure_rolls_back_settings_archives_links_and_history_together(): void
    {
        $preview = $this->preview();
        Schema::drop('audit_logs');
        $this->from('/maintenance')->withCredentials()->post('/coordinator/academic-periods', $this->confirmation($preview))->assertStatus(500);
        $this->assertDatabaseHas('academic_periods', ['year_start' => 2026, 'is_default' => true]);
        $this->assertDatabaseHas('classes', ['id' => 1, 'archived_at' => null]);
        $this->assertDatabaseCount('company_student', 9);
        $this->assertDatabaseCount('academic_year_rollovers', 0);
        $this->assertStringContainsString('Old Student', DB::table('companies')->where('id', 1)->value('student_names_display'));
    }

    public function test_current_year_cleanup_can_be_explicitly_previewed_and_confirmed_after_initial_setup(): void
    {
        DB::table('academic_periods')->delete();
        $input = ['year_start' => 2027, 'semester' => '1st Sem'];
        $this->withCredentials()->post('/coordinator/academic-periods', $input)->assertRedirect();
        $this->assertDatabaseCount('academic_year_rollovers', 0);
        $input['review_previous_year_records'] = 1;
        $this->withCredentials()->post('/coordinator/academic-periods', $input)->assertSessionHas('academic_rollover_prompt');
        $preview = session('academic_rollover_prompt');
        $this->assertTrue($preview['review_previous_year_records']);
        $this->assertSame(2, $preview['class_count']);
        $this->assertDatabaseCount('company_student', 9);
        $input['rollover_token'] = $preview['token'];
        $input['rollover_confirmed'] = 1;
        $this->withCredentials()->post('/coordinator/academic-periods', $input)->assertSessionHas('success');
        $this->assertDatabaseCount('academic_year_rollovers', 1);
        $this->assertDatabaseCount('company_student', 6);
        $this->assertNotNull(DB::table('classes')->where('id', 1)->value('archived_at'));
        $this->assertDatabaseHas('classes', ['id' => 3, 'archived_at' => null]);
    }

    public function test_current_year_cleanup_cannot_reuse_a_regular_rollover_confirmation(): void
    {
        $preview = $this->preview();
        $input = $this->confirmation($preview);
        $input['review_previous_year_records'] = 1;
        $this->withCredentials()->post('/coordinator/academic-periods', $input)->assertSessionHasErrors('year_start');
        $this->assertDatabaseCount('company_student', 9);
        $this->assertDatabaseCount('academic_year_rollovers', 0);
    }

    public function test_repeating_the_save_does_not_repeat_rollover_actions(): void
    {
        $this->from('/maintenance')->withCredentials()->post('/coordinator/academic-periods', $this->confirmation($this->preview()))->assertRedirect();
        $this->from('/maintenance')->withCredentials()->post('/coordinator/academic-periods', ['year_start' => 2027, 'semester' => '1st Sem'])->assertRedirect();
        $this->assertDatabaseCount('academic_year_rollovers', 1);
        $this->assertDatabaseCount('company_student', 6);
    }

    public function test_semester_changes_backwards_changes_and_initial_setup_do_not_roll_over_records(): void
    {
        foreach ([['year_start' => 2026, 'semester' => '1st Sem'], ['year_start' => 2025, 'semester' => '2nd Sem']] as $input) {
            $this->from('/maintenance')->withCredentials()->post('/coordinator/academic-periods', $input)->assertRedirect()->assertSessionMissing('academic_rollover_prompt');
        }
        DB::table('academic_periods')->delete();
        $this->from('/maintenance')->withCredentials()->post('/coordinator/academic-periods', ['year_start' => 2027, 'semester' => '1st Sem'])->assertRedirect();
        $this->assertDatabaseHas('classes', ['id' => 1, 'archived_at' => null]);
        $this->assertDatabaseCount('company_student', 9);
        $this->assertDatabaseCount('academic_year_rollovers', 0);
    }

    public function test_rollover_cannot_remove_links_without_the_history_migration(): void
    {
        Schema::drop('academic_year_rollovers');
        $preview = $this->preview();
        $this->assertFalse($preview['history_ready']);
        $this->from('/maintenance')->withCredentials()->post('/coordinator/academic-periods', $this->confirmation($preview))->assertSessionHasErrors('year_start');
        $this->assertDatabaseCount('company_student', 9);
        $this->assertDatabaseHas('academic_periods', ['year_start' => 2026, 'is_default' => true]);
    }

    public function test_an_unlinked_former_uploader_cannot_edit_an_moa_used_by_current_students(): void
    {
        $this->from('/maintenance')->withCredentials()->post('/coordinator/academic-periods', $this->confirmation($this->preview()))->assertRedirect();
        session()->put('loginId', 11);
        app(\App\Http\Controllers\CompanyController::class)->companyUpdate(\Illuminate\Http\Request::create('/student/MOA/1', 'PUT', ['company_name' => 'Changed']), 1);
        $this->assertSame('You do not have permission to update this MOA.', session('fail'));
        $this->assertDatabaseHas('companies', ['id' => 1, 'file' => 'old.pdf', 'uploader_name' => 'Old Student']);
        $this->assertDatabaseHas('company_student', ['id' => 2, 'student_id' => 12, 'company_id' => 1]);
    }
}
