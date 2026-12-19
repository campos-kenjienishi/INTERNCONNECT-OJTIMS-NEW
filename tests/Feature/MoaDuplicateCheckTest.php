<?php

namespace Tests\Feature;

use App\Http\Controllers\CompanyController;
use App\Services\MoaDuplicateCheck;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class MoaDuplicateCheckTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'moa_duplicate_testing',
            'database.connections.moa_duplicate_testing' => [
                'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
            ],
        ]);
        DB::purge('moa_duplicate_testing');
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('full_name');
            $table->integer('role');
        });
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('company_name');
            $table->string('file');
        });
        DB::table('users')->insert([
            ['id' => 1, 'full_name' => 'Coordinator', 'role' => 1],
            ['id' => 2, 'full_name' => 'Student', 'role' => 0],
            ['id' => 3, 'full_name' => 'Professor', 'role' => 2],
        ]);
        DB::table('companies')->insert([
            ['company_name' => 'Acme Corporation', 'file' => 'private.pdf'],
            ['company_name' => 'ACME CORP.', 'file' => 'another-private.pdf'],
            ['company_name' => 'Smith & Sons, Inc.', 'file' => 'secret.pdf'],
        ]);
        Session::put('loginId', 1);
    }

    protected function tearDown(): void
    {
        DB::purge('moa_duplicate_testing');
        parent::tearDown();
    }

    public function test_equivalent_names_match_without_guessing_different_companies_or_departments(): void
    {
        $duplicates = new MoaDuplicateCheck();
        $this->assertSame(2, $duplicates->countMatches('  acme corp.  '));
        $this->assertSame(2, $duplicates->countMatches('ACME Corporation'));
        $this->assertSame(1, $duplicates->countMatches('Smith and Sons Incorporated'));
        $this->assertSame(0, $duplicates->countMatches('Acme Corporation HR Department'));
        $this->assertSame(0, $duplicates->countMatches('Acme Technology'));
        $this->assertSame(0, $duplicates->countMatches('%'));
        $this->assertSame(0, $duplicates->countMatches(''));
    }

    public function test_student_and_coordinator_receive_only_advisory_metadata_and_no_records_change(): void
    {
        foreach ([1, 2] as $actor) {
            Session::put('loginId', $actor);
            $response = app(CompanyController::class)->checkDuplicate(
                Request::create('/moa/duplicate-check', 'POST', ['company_name' => 'Acme Corp']), new MoaDuplicateCheck()
            );
            $this->assertSame(['possible_duplicate' => true, 'match_count' => 2, 'match_basis' => 'company_name'], $response->getData(true));
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            $this->assertStringNotContainsString('private.pdf', $response->getContent());
        }
        $this->assertDatabaseCount('companies', 3);
    }

    public function test_unrelated_names_do_not_warn(): void
    {
        $response = app(CompanyController::class)->checkDuplicate(
            Request::create('/moa/duplicate-check', 'POST', ['company_name' => 'Different Company']), new MoaDuplicateCheck()
        );
        $this->assertFalse($response->getData(true)['possible_duplicate']);
    }

    public function test_unauthorized_roles_cannot_check_names(): void
    {
        foreach ([3, 999] as $actor) {
            Session::put('loginId', $actor);
            try {
                app(CompanyController::class)->checkDuplicate(Request::create('/moa/duplicate-check', 'POST', ['company_name' => 'Acme']), new MoaDuplicateCheck());
                $this->fail('Expected forbidden response');
            } catch (HttpException $exception) {
                $this->assertSame(403, $exception->getStatusCode());
            }
        }
    }

    public function test_invalid_names_are_rejected_without_modifying_records(): void
    {
        foreach ([[], ['company_name' => ['Acme']], ['company_name' => str_repeat('A', 256)]] as $input) {
            try {
                app(CompanyController::class)->checkDuplicate(Request::create('/moa/duplicate-check', 'POST', $input), new MoaDuplicateCheck());
                $this->fail('Expected validation error');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('company_name', $exception->errors());
            }
        }
        $this->assertDatabaseCount('companies', 3);
    }

    public function test_preflight_route_requires_authentication_and_is_rate_limited(): void
    {
        $route = app('router')->getRoutes()->getByName('moa.duplicateCheck');
        $this->assertContains('auth.session.custom', $route->gatherMiddleware());
        $this->assertContains('throttle:30,1', $route->gatherMiddleware());
    }
}
