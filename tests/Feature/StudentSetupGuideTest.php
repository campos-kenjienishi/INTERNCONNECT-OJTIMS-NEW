<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Session;
use Tests\TestCase;

class StudentSetupGuideTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Session::put('loginId', 42);
        Session::put('student_setup_guide_session', 'test-login-one');
    }

    public function test_guide_is_scoped_to_the_current_student_and_contains_escape_controls(): void
    {
        $html = Blade::render("@include('students.setup-tour')");
        $this->assertStringContainsString('data-student-id="42"', $html);
        $this->assertStringContainsString('data-login-key="test-login-one"', $html);
        $this->assertStringContainsString('data-welcome-eligible="0"', $html);
        $this->assertStringContainsString('bud_waving.png', $html);
        $this->assertStringNotContainsString('setup-guide-launcher', $html);
        $this->assertStringContainsString('data-guide-action="pause"', $html);
        $this->assertStringContainsString('data-guide-action="skip"', $html);
        $this->assertStringContainsString('aria-live="polite"', $html);
        $this->assertStringContainsString('Guide progress is not proof', $html);
        $this->assertStringContainsString('js/student/setup-tour.js', $html);
        Http::assertNothingSent();
    }

    public function test_the_shared_component_is_not_duplicated(): void
    {
        $html = Blade::render("@include('students.setup-tour') @include('students.setup-tour')");
        $this->assertSame(1, substr_count($html, 'id="studentSetupGuide"'));
    }

    public function test_all_guided_student_pages_include_the_guide_and_stable_targets(): void
    {
        $pages = [
            'students/ojtinfo.blade.php' => 'ojt',
            'students/student_class.blade.php' => 'class',
            'students/companiesup.blade.php' => 'moa',
            'students/fileReq.blade.php' => 'requirements',
            'students/evaluation.blade.php' => 'evaluation',
            'completionCertificates/index.blade.php' => 'certificate',
        ];
        foreach ($pages as $path => $target) {
            $source = file_get_contents(resource_path('views/' . $path));
            $this->assertStringContainsString("@include('students.setup-tour')", $source);
            $this->assertStringContainsString('data-tour-target="' . $target . '"', $source);
        }
        $this->assertStringContainsString("@include('students.setup-tour')", file_get_contents(resource_path('views/students/student_home.blade.php')));
        $this->assertStringNotContainsString("@include('students.setup-tour')", file_get_contents(resource_path('views/professor/profAcc.blade.php')));
    }

    public function test_saved_and_joined_markers_come_from_existing_server_records(): void
    {
        $ojt = file_get_contents(resource_path('views/students/ojtinfo.blade.php'));
        $class = file_get_contents(resource_path('views/students/student_class.blade.php'));
        $moa = file_get_contents(resource_path('views/students/companiesup.blade.php'));
        $this->assertStringContainsString('optional($user)->company_name', $ojt);
        $this->assertStringContainsString('optional($user)->company_address', $ojt);
        $this->assertStringContainsString('data-tour-joined="{{ $currentClass', $class);
        $this->assertStringContainsString('$companies->contains', $moa);
    }
}
