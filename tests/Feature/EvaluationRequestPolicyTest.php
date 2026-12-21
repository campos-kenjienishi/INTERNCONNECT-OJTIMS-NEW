<?php

namespace Tests\Feature;

use App\Http\Controllers\EvaluationController;
use App\Models\OjtEvaluation;
use App\Models\OjtEvaluationRequest;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;
use Tests\TestCase;

class EvaluationRequestPolicyTest extends TestCase
{
    private string $originalConnection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalConnection = config('database.default');
        config(['database.default' => 'evaluation_policy_testing', 'database.connections.evaluation_policy_testing' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]]);
        DB::purge('evaluation_policy_testing');
        Mail::fake();
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('full_name');
            $table->string('email')->nullable();
            $table->integer('role')->default(0);
            $table->integer('status')->default(1);
        });
        foreach ([
            'classes' => ['room', 'adviser_name', 'course', 'semester'],
            'students' => ['user_id', 'class_id', 'studentNum', 'adviser_name', 'course'],
            'companies' => ['company_email'],
            'company_student' => ['company_id', 'student_id'],
            'audit_logs' => ['user_id', 'user_name', 'user_role', 'affected_user_id', 'affected_name', 'module', 'action', 'description', 'ip_address'],
        ] as $name => $columns) {
            Schema::create($name, function (Blueprint $table) use ($columns) {
                $table->id();
                foreach ($columns as $column) $table->string($column)->nullable();
                $table->timestamps();
            });
        }
        Schema::table('classes', fn (Blueprint $table) => $table->timestamp('archived_at')->nullable());
        foreach (['2026_04_02_100000_create_ojt_evaluation_tables.php', '2026_07_16_000001_add_supervisor_confirmation_to_ojt_evaluations.php', '2026_07_16_000003_add_released_to_student_at_to_ojt_evaluations.php'] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
        DB::table('users')->insert([
            ['id' => 1, 'full_name' => 'Current Student', 'role' => 0, 'email' => 'student@example.test'],
            ['id' => 2, 'full_name' => 'Professor', 'role' => 2, 'email' => 'professor@example.test'],
            ['id' => 3, 'full_name' => 'Archived Student', 'role' => 0, 'email' => 'old@example.test'],
        ]);
        DB::table('classes')->insert([
            ['id' => 10, 'room' => 'Active Class', 'adviser_name' => 'Professor', 'archived_at' => null],
            ['id' => 20, 'room' => 'Archived Class', 'adviser_name' => 'Professor', 'archived_at' => now()],
        ]);
        DB::table('students')->insert([
            ['id' => 101, 'user_id' => 1, 'class_id' => 10, 'studentNum' => 'STUDENT-1', 'adviser_name' => 'Professor'],
            ['id' => 103, 'user_id' => 3, 'class_id' => 20, 'studentNum' => 'STUDENT-3', 'adviser_name' => 'Professor'],
        ]);
        Session::put('loginId', 1);
    }

    protected function tearDown(): void
    {
        DB::purge('evaluation_policy_testing');
        config(['database.default' => $this->originalConnection]);
        parent::tearDown();
    }

    private function invitation(int $studentId = 1): OjtEvaluationRequest
    {
        return OjtEvaluationRequest::create([
            'student_id' => $studentId, 'class_id' => $studentId === 1 ? 10 : 20, 'template_id' => 1,
            'supervisor_email' => 'supervisor@example.test', 'student_num' => 'STUDENT-'.$studentId,
            'token' => str_repeat((string) (OjtEvaluationRequest::count() + 1), 64),
            'token_expires_at' => now()->addDay(), 'status' => 'sent',
        ]);
    }

    private function recordScore(OjtEvaluationRequest $invitation, int $score = 5): OjtEvaluation
    {
        return OjtEvaluation::create([
            'request_id' => $invitation->id, 'template_id' => 1,
            'responses_json' => json_encode([['score' => $score]]), 'submitted_at' => now(),
        ]);
    }

    public function test_recorded_score_blocks_new_requests_and_resending_another_pending_request(): void
    {
        $original = $this->invitation();
        $score = $this->recordScore($original);
        $pending = $this->invitation();
        $token = $pending->token;
        $controller = new EvaluationController;
        $sent = $controller->sendEvaluationForm(Request::create('/student/evaluation/send', 'POST', ['supervisor_email' => 'other@example.test']));
        $this->assertTrue($sent->getSession()->has('error'));
        $resent = $controller->resendEvaluationForm($pending->id);
        $this->assertTrue($resent->getSession()->has('error'));
        $this->assertSame($token, $pending->fresh()->token);
        $this->assertDatabaseCount('ojt_evaluation_requests', 2);
        $this->assertSame(5, $score->fresh()->responses[0]['score']);
        Mail::assertNothingSent();
    }

    public function test_preexisting_second_link_cannot_submit_a_second_score(): void
    {
        $score = $this->recordScore($this->invitation());
        $pending = $this->invitation();
        $controller = new EvaluationController;
        $response = $controller->submitSupervisorForm(Request::create('/evaluation', 'POST'), $pending->token);
        $this->assertTrue($response->getSession()->has('error'));
        $this->assertDatabaseCount('ojt_evaluations', 1);
        $this->assertSame('sent', $pending->fresh()->status);
        $this->assertSame(5, $score->fresh()->responses[0]['score']);
        $view = $controller->showSupervisorForm($pending->token)->getData();
        $this->assertTrue((bool) $view['submitted']);
        $this->assertSame('sent', $pending->fresh()->status);
    }

    public function test_first_request_is_still_allowed_without_a_recorded_evaluation(): void
    {
        $response = (new EvaluationController)->sendEvaluationForm(Request::create('/student/evaluation/send', 'POST', ['supervisor_email' => 'supervisor@example.test']));
        $this->assertTrue($response->getSession()->has('success'));
        $this->assertDatabaseCount('ojt_evaluation_requests', 1);
        Mail::assertSent(\App\Mail\SupervisorEvaluationInvite::class, 1);
    }

    public function test_another_students_score_does_not_block_the_current_student(): void
    {
        $this->recordScore($this->invitation(3));
        $response = (new EvaluationController)->sendEvaluationForm(Request::create('/student/evaluation/send', 'POST', ['supervisor_email' => 'supervisor@example.test']));
        $this->assertTrue($response->getSession()->has('success'));
        $this->assertDatabaseCount('ojt_evaluation_requests', 2);
    }

    public function test_evaluation_status_excludes_archived_classes_and_keeps_the_first_score_authoritative(): void
    {
        $original = $this->invitation();
        $this->recordScore($original, 5);
        $original->update(['status' => 'submitted', 'submitted_at' => now(), 'supervisor_email' => 'original@example.test']);
        $later = $this->invitation();
        $this->recordScore($later, 1);
        $this->invitation();
        Session::put('loginId', 2);
        $controller = new EvaluationController;
        $data = $controller->professorIndex()->getData();
        $this->assertSame([10], $data['classrooms']->pluck('id')->all());
        $this->assertSame([1], $data['students']->pluck('id')->all());
        $this->assertSame($original->id, $data['requestsByStudent'][1]->first()->id);
        $classData = $controller->professorClassList(10)->getData();
        $this->assertSame(5, $classData['requestsByStudent'][1]->first()->evaluation->responses[0]['score']);
        $printData = $controller->printProfessorEvaluation()->getData();
        $this->assertSame([10], $printData['classrooms']->pluck('id')->all());
        $this->assertSame($original->id, $printData['requestsByStudent'][1]->first()->id);
        ob_start();
        $controller->exportProfessorEvaluation()->sendContent();
        $csv = ob_get_clean();
        $this->assertStringContainsString('original@example.test', $csv);
        $this->assertStringNotContainsString('Archived Student', $csv);
        $this->assertDatabaseCount('ojt_evaluations', 2);
    }

    public function test_student_page_hides_send_and_resend_controls_after_a_score_exists(): void
    {
        $this->recordScore($this->invitation());
        $this->invitation();
        $view = (new EvaluationController)->studentIndex();
        $this->assertTrue($view->getData()['hasSubmittedEvaluation']);
        $html = $view->with('errors', new \Illuminate\Support\ViewErrorBag())->render();
        $this->assertStringNotContainsString('id="sendEvaluationForm"', $html);
        $this->assertStringNotContainsString('> Resend', $html);
        $this->assertStringContainsString('Your original score is preserved', $html);
    }
}
