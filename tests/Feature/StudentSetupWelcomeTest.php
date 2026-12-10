<?php

namespace Tests\Feature;

use App\Http\Middleware\PreventRequestsDuringMaintenance;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class StudentSetupWelcomeTest extends TestCase
{
    private string $originalConnection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalConnection = config('database.default');
        config([
            'database.default' => 'setup_welcome_testing',
            'database.connections.setup_welcome_testing' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'cache.default' => 'array',
        ]);
        DB::purge('setup_welcome_testing');
        Cache::flush();
        $this->withoutMiddleware(PreventRequestsDuringMaintenance::class);
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('full_name');
            $table->integer('role');
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();
        });
        DB::table('users')->insert([
            ['id' => 42, 'full_name' => 'New Student', 'role' => 0, 'last_login_at' => null],
            ['id' => 43, 'full_name' => 'Existing Student', 'role' => 0, 'last_login_at' => '2026-12-01 10:00:00'],
            ['id' => 44, 'full_name' => 'Other Student', 'role' => 0, 'last_login_at' => null],
            ['id' => 77, 'full_name' => 'Professor', 'role' => 2, 'last_login_at' => null],
        ]);
        (require database_path('migrations/2026_12_10_000001_add_student_setup_guide_seen_at_to_users.php'))->up();
    }

    protected function tearDown(): void
    {
        DB::purge('setup_welcome_testing');
        config(['database.default' => $this->originalConnection]);
        parent::tearDown();
    }

    private function loginAs(int $userId): void
    {
        $this->withSession(['loginId' => $userId]);
        $this->withCookie(config('session.cookie'), session()->getId());
        Cache::put('active_session_id:' . $userId, session()->getId(), 600);
    }

    public function test_welcome_is_claimed_once_per_account_not_once_per_browser(): void
    {
        $this->loginAs(42);
        $this->withCredentials()->postJson('/student/setup-guide/welcome')->assertOk()->assertJsonPath('show_welcome', true);
        $firstSeen = DB::table('users')->where('id', 42)->value('student_setup_guide_seen_at');
        $this->assertNotNull($firstSeen);
        $this->withCredentials()->postJson('/student/setup-guide/welcome')->assertOk()->assertJsonPath('show_welcome', false);
        $this->assertSame($firstSeen, DB::table('users')->where('id', 42)->value('student_setup_guide_seen_at'));
    }

    public function test_the_payload_cannot_mark_another_account_as_seen(): void
    {
        $this->loginAs(42);
        $this->withCredentials()->postJson('/student/setup-guide/welcome', ['user_id' => 44])->assertJsonPath('show_welcome', true);
        $this->assertNull(DB::table('users')->where('id', 44)->value('student_setup_guide_seen_at'));
    }

    public function test_recorded_existing_logins_are_not_treated_as_first_logins(): void
    {
        $this->assertNotNull(DB::table('users')->where('id', 43)->value('student_setup_guide_seen_at'));
        $this->assertNull(DB::table('users')->where('id', 42)->value('student_setup_guide_seen_at'));
        $this->assertNull(DB::table('users')->where('id', 77)->value('student_setup_guide_seen_at'));
        $this->loginAs(43);
        $this->withCredentials()->postJson('/student/setup-guide/welcome')->assertOk()->assertJsonPath('show_welcome', false);
    }

    public function test_non_students_cannot_claim_a_student_welcome(): void
    {
        $this->loginAs(77);
        $this->withCredentials()->postJson('/student/setup-guide/welcome')->assertRedirect();
        $this->assertNull(DB::table('users')->where('id', 77)->value('student_setup_guide_seen_at'));
    }

    public function test_unauthenticated_requests_are_rejected(): void
    {
        $this->postJson('/student/setup-guide/welcome')->assertUnauthorized();
        $this->assertNull(DB::table('users')->where('id', 42)->value('student_setup_guide_seen_at'));
    }

    public function test_migration_can_be_rolled_back(): void
    {
        (require database_path('migrations/2026_12_10_000001_add_student_setup_guide_seen_at_to_users.php'))->down();
        $this->assertFalse(Schema::hasColumn('users', 'student_setup_guide_seen_at'));
    }
}
