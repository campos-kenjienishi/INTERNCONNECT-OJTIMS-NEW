<?php

namespace Tests\Feature;

use App\Http\Middleware\PreventRequestsDuringMaintenance;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProfessorSetupGuideTest extends TestCase
{
    private string $originalConnection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalConnection = config('database.default');
        config([
            'database.default' => 'professor_guide_testing',
            'database.connections.professor_guide_testing' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'cache.default' => 'array',
        ]);
        DB::purge('professor_guide_testing');
        Cache::flush();
        $this->withoutMiddleware(PreventRequestsDuringMaintenance::class);
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('full_name');
            $table->integer('role');
            $table->timestamps();
        });
        DB::table('users')->insert([
            ['id' => 42, 'full_name' => 'Professor One', 'role' => 2],
            ['id' => 43, 'full_name' => 'Professor Two', 'role' => 2],
            ['id' => 44, 'full_name' => 'Student', 'role' => 0],
            ['id' => 45, 'full_name' => 'Coordinator', 'role' => 1],
        ]);
        $this->migration()->up();
    }

    protected function tearDown(): void
    {
        DB::purge('professor_guide_testing');
        config(['database.default' => $this->originalConnection]);
        parent::tearDown();
    }

    private function migration(): object
    {
        return require database_path('migrations/2026_12_28_000001_add_professor_setup_guide_seen_at_to_users.php');
    }

    private function loginAs(int $userId): void
    {
        $this->withSession(['loginId' => $userId]);
        $this->withCookie(config('session.cookie'), session()->getId());
        Cache::put('active_session_id:' . $userId, session()->getId(), 600);
    }

    public function test_welcome_is_claimed_once_for_the_authenticated_professor_only(): void
    {
        $this->loginAs(42);
        $this->withCredentials()->postJson('/professor/setup-guide/welcome', ['user_id' => 43])->assertOk()->assertJsonPath('show_welcome', true);
        $timestamp = DB::table('users')->where('id', 42)->value('professor_setup_guide_seen_at');
        $this->assertNotNull($timestamp);
        $this->assertNull(DB::table('users')->where('id', 43)->value('professor_setup_guide_seen_at'));
        $this->withCredentials()->postJson('/professor/setup-guide/welcome')->assertOk()->assertJsonPath('show_welcome', false);
        $this->assertSame($timestamp, DB::table('users')->where('id', 42)->value('professor_setup_guide_seen_at'));
    }

    public function test_students_and_coordinators_cannot_claim_the_professor_welcome(): void
    {
        foreach ([44, 45] as $userId) {
            $this->loginAs($userId);
            $this->withCredentials()->postJson('/professor/setup-guide/welcome')->assertRedirect();
            $this->assertNull(DB::table('users')->where('id', $userId)->value('professor_setup_guide_seen_at'));
        }
    }

    public function test_unauthenticated_requests_are_rejected(): void
    {
        $this->postJson('/professor/setup-guide/welcome')->assertUnauthorized();
    }

    public function test_missing_migration_disables_automatic_welcome_without_breaking_manual_access(): void
    {
        $this->migration()->down();
        $this->loginAs(42);
        $this->withCredentials()->postJson('/professor/setup-guide/welcome')->assertOk()->assertJsonPath('show_welcome', false);
        $html = Blade::render("@include('professor.setup-tour')");
        $this->assertStringContainsString('id="professorSetupGuide"', $html);
    }

    public function test_component_is_rendered_once_and_has_bud_and_accessible_controls(): void
    {
        $this->loginAs(42);
        $html = Blade::render("@include('professor.setup-tour') @include('professor.setup-tour')");
        $this->assertSame(1, substr_count($html, 'id="professorSetupGuide"'));
        $this->assertSame(1, substr_count($html, 'js/professor/setup-tour.js'));
        $this->assertStringContainsString('bud_waving.png', $html);
        $this->assertStringContainsString('Professor Tutorial', $html);
        $this->assertStringContainsString('aria-describedby="professorGuideDescription"', $html);
        $this->assertNull(DB::table('users')->where('id', 42)->value('professor_setup_guide_seen_at'));
    }

    public function test_guided_pages_include_the_professor_guide_and_stable_saved_state_targets(): void
    {
        foreach (['home', 'class', 'fileCategory', 'requirementStatusClasses'] as $page) {
            $source = file_get_contents(resource_path('views/professor/' . $page . '.blade.php'));
            $this->assertStringContainsString("@include('professor.setup-tour')", $source);
        }
        $this->assertStringContainsString('data-professor-guide="class" data-guide-saved=', file_get_contents(resource_path('views/professor/class.blade.php')));
        $this->assertStringContainsString('data-professor-guide="categories" data-guide-saved=', file_get_contents(resource_path('views/professor/fileCategory.blade.php')));
        $this->assertStringContainsString('data-professor-guide="template" data-guide-saved=', file_get_contents(resource_path('views/professor/evaluation.blade.php')));
        $this->assertStringContainsString("@if(\$role === 'professor')", file_get_contents(resource_path('views/components/evaluation-shell.blade.php')));
        $this->assertStringContainsString("@if(\$portal === 'professor')", file_get_contents(resource_path('views/completionCertificates/index.blade.php')));
    }
}
