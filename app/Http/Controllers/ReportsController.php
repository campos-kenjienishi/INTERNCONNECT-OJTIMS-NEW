<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use App\Models\User;
use App\Models\Company;
use App\Models\Courses;
use App\Models\Classes;
use App\Models\Student;
use App\Models\Professor;
use App\Mail\MOAReportEmail;
use App\Models\UploadedFile;
use Illuminate\Http\Request;
use App\Models\OJTInformation;
use App\Mail\PrintContentsEmail;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Schema;
use App\Helpers\AuditLogger;
use App\Services\ReportAiInsightService;
use App\Services\PrivateDocumentStorage;
use App\Services\MoaValidityService;
use App\Services\ReportAcademicPeriod;
use App\Services\MoaReportFilter;

class ReportsController extends Controller
{
    public function __construct(
        private readonly PrivateDocumentStorage $documents,
        private readonly MoaValidityService $moaValidity
    ) {
    }

    private function normalizeCourseSelection($courseInput): array
    {
        if (is_array($courseInput)) {
            $values = $courseInput;
        } else {
            $values = preg_split('/[\r\n,]+/', (string) $courseInput);
        }

        return collect($values)
            ->map(fn ($course) => trim((string) $course))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private function companyMatchesCourse(?Company $company, ?string $course): bool
    {
        $course = trim((string) $course);

        if ($course === '') {
            return true;
        }

        return in_array($course, $this->normalizeCourseSelection($company->course ?? null), true);
    }

    private function normalizeSchoolYearRange(?string $startYear, ?string $endYear): ?string
    {
        $startYear = trim((string) $startYear);
        $endYear = trim((string) $endYear);

        if ($startYear === '' || $endYear === '') {
            return null;
        }

        return $startYear . '-' . $endYear;
    }

    private function normalizeSchoolYearValue(?string $schoolYear): ?string
    {
        $schoolYear = preg_replace('/\s+/', '', trim((string) $schoolYear));

        return $schoolYear === '' ? null : $schoolYear;
    }



    public function reports()
    {
        $defaults = app(ReportAcademicPeriod::class)->defaults();
        $selectedSchoolYear = $defaults['school_year'];
        $selectedSemester = $defaults['semester'];
        $user = [];

        if (Session::has('loginId')) {
            $user = User::where('id', '=', Session::get('loginId'))->first();
        }
    
        
    
        $students = User::where('role', 0)
                    ->where('status', 1)
                    ->with('studentInfo')
                    ->get();
        $studentData = [];
        
        // Initialize subject data array outside the loop
        $subjectData = [];
        $course = Courses::all();
    
    
        $allReportStudents = $students;
        $students = app(ReportAcademicPeriod::class)->students($students, $selectedSchoolYear, $selectedSemester);
        foreach ($students as $student) {
            $ojt = OJTInformation::where('studentNum', $student->studentNum)->first();
        
            // Find the professor associated with the logged-in user's adviser_name
            $professor = Professor::where('full_name', $student->adviser_name)->first();
        
            // Clear subject data array for each student
            $subjectData = [];
        
            if ($professor) {
                // Get the subjects associated with the professor through the relationship
                $subjects = $professor->subjects;
        
                foreach ($subjects as $subject) {
                    // Add the subject data to the array
                    $subjectData[] = [
                        'subject_code' => $subject->subject_code,
                        'subject_description' => $subject->subject_description,
                    ];
                }
            }
        
            // Add the student and associated OJT and subject data to the data array
            $studentData[] = [
                'student' => $student,
                'ojt' => $ojt,
                'subjects' => $subjectData, // Include subject data here
            ];
        }

        $schoolYears = $allReportStudents
            ->map(function ($student) {
                $info = $student->studentInfo;
                if (!$info || empty($info->school_year_start) || empty($info->school_year_end)) {
                    return null;
                }

                return trim($info->school_year_start . '-' . $info->school_year_end);
            })
            ->filter()
            ->unique()
            ->sortByDesc(function ($schoolYear) {
                $parts = explode('-', str_replace(' ', '', $schoolYear));
                return (int) ($parts[0] ?? 0);
            })
            ->values();

        $reportInsights = $this->buildStudentReportInsights($studentData, null);
        if ($selectedSchoolYear && !$schoolYears->contains($selectedSchoolYear)) {
            $schoolYears->prepend($selectedSchoolYear);
        }
        $selectedCourse = '';
    
        return view('ojtCoordinator.reportsT', compact('studentData', 'user', 'subjectData','course', 'reportInsights', 'schoolYears', 'selectedSemester', 'selectedCourse'))
            ->with('selectedSchoolYear', $selectedSchoolYear);

    }



    public function generateReport(Request $request)
    {
        $defaults = app(ReportAcademicPeriod::class)->defaults();
        $selectedSchoolYear = trim((string) $request->input('school_year', $defaults['school_year']));
        $selectedSemester = app(ReportAcademicPeriod::class)->semester($request->input('semester', $defaults['semester']));
        $selectedCourse = trim((string) $request->input('course', ''));
        $course = Courses::all();

        // Get the current user
        $user = [];
        if (Session::has('loginId')) {
            $user = User::where('id', '=', Session::get('loginId'))->first();
        }

        $allStudents = User::where('role', 0)
            ->where('status', 1)
            ->with('studentInfo')
            ->get();

        $schoolYears = $allStudents
            ->map(function ($student) {
                $info = $student->studentInfo;
                if (!$info || empty($info->school_year_start) || empty($info->school_year_end)) {
                    return null;
                }

                return trim($info->school_year_start . '-' . $info->school_year_end);
            })
            ->filter()
            ->unique()
            ->sortByDesc(function ($schoolYear) {
                $parts = explode('-', str_replace(' ', '', $schoolYear));
                return (int) ($parts[0] ?? 0);
            })
            ->values();

        [$schoolYearStart, $schoolYearEnd] = array_pad(explode('-', str_replace(' ', '', $selectedSchoolYear)), 2, null);
    
        // Query users based on criteria
        $students = User::where('role', 0)
                        ->where('status', 1)
                        ->whereHas('studentInfo', function ($query) use ($selectedCourse, $schoolYearStart, $schoolYearEnd) {
                            if ($selectedCourse !== '') {
                                $query->where('course', $selectedCourse);
                            }
                            if (!empty($schoolYearStart) && !empty($schoolYearEnd)) {
                                $query->where('school_year_start', $schoolYearStart)
                                    ->where('school_year_end', $schoolYearEnd);
                            }
                        })
                        ->get();


                        $students = app(ReportAcademicPeriod::class)->students($students, $selectedSchoolYear, $selectedSemester);
                        if ($selectedSchoolYear && !$schoolYears->contains($selectedSchoolYear)) {
                            $schoolYears->prepend($selectedSchoolYear);
                        }
                        $studentData = [];
        
                        // Initialize subject data array outside the loop
                        $subjectData = [];
                        
                    
                    
                        foreach ($students as $student) {
                            $ojt = OJTInformation::where('studentNum', $student->studentNum)->first();
                        
                            // Find the professor associated with the logged-in user's adviser_name
                            $professor = Professor::where('full_name', $student->adviser_name)->first();
                        
                            // Clear subject data array for each student
                            $subjectData = [];
                        
                            if ($professor) {
                                // Get the subjects associated with the professor through the relationship
                                $subjects = $professor->subjects;
                        
                                foreach ($subjects as $subject) {
                                    // Add the subject data to the array
                                    $subjectData[] = [
                                        'subject_code' => $subject->subject_code,
                                        'subject_description' => $subject->subject_description,
                                    ];
                                }
                            }
                        
                            // Add the student and associated OJT and subject data to the data array
                            $studentData[] = [
                                'student' => $student,
                                'ojt' => $ojt,
                                'subjects' => $subjectData, // Include subject data here
                            ];
                        }

            $reportInsights = $this->buildStudentReportInsights($studentData, $selectedCourse ?: null);
            
        AuditLogger::log(
            'Reports',
            'Generate',
            'Generated Student OJT Information report for ' . ($selectedCourse ?: 'all programs') . ' (' . ($selectedSchoolYear ?: 'all school years') . ')',
            Session::get('loginId') ?? null
        );
    
        // Pass the course variable to the view
            return view('ojtCoordinator.reportsT', compact('studentData', 'user', 'subjectData','course', 'reportInsights', 'schoolYears', 'selectedSchoolYear', 'selectedSemester', 'selectedCourse'));
    }


    public function professorStudentReports(Request $request)
    {
        $user = User::find(Session::get('loginId'));
        abort_unless($user, 401);
        abort_unless(in_array((int) $user->role, [1, 2], true), 403);

        $filters = $request->validate([
            'class_id' => 'nullable|integer|min:1',
            'course' => 'nullable|string|max:255',
            'school_year' => ['nullable', 'regex:/^\d{4}\s*-\s*\d{4}$/'],
            'semester' => 'nullable|in:1st Semester,2nd Semester,Summer Term',
        ]);
        $classes = Classes::where('adviser_name', $user->full_name)
            ->when(trim((string) $user->full_name) === '', fn ($query) => $query->whereRaw('1 = 0'))
            ->orderByDesc('id')->get();
        $selectedClassId = (string) ($filters['class_id'] ?? '');
        abort_if($selectedClassId !== '' && !$classes->contains('id', (int) $selectedClassId), 403);

        $selectedCourse = trim($filters['course'] ?? '');
        $defaults = app(ReportAcademicPeriod::class)->defaults();
        $selectedSchoolYear = preg_replace('/\s+/', '', array_key_exists('school_year', $filters) ? ($filters['school_year'] ?? '') : $defaults['school_year']);
        $selectedSemester = array_key_exists('semester', $filters) ? ($filters['semester'] ?? '') : $defaults['semester'];
        $normalizeSemester = static function ($semester) {
            return match (strtolower(trim((string) $semester))) {
                '1st sem', '1st semester' => '1st Semester',
                '2nd sem', '2nd semester' => '2nd Semester',
                'summer', 'summer term' => 'Summer Term',
                default => '',
            };
        };
        $reportClasses = $classes->filter(function ($class) use ($selectedClassId, $selectedCourse, $selectedSchoolYear, $selectedSemester, $normalizeSemester) {
            return ($selectedClassId === '' || (int) $class->id === (int) $selectedClassId)
                && ($selectedCourse === '' || $class->course === $selectedCourse)
                && ($selectedSchoolYear === '' || $class->school_year_start . '-' . $class->school_year_end === $selectedSchoolYear)
                && ($selectedSemester === '' || $normalizeSemester($class->semester) === $selectedSemester);
        });
        $classIds = $reportClasses->pluck('id');
        $legacyPrograms = $reportClasses->filter(fn ($class) => empty($class->school_year_start) || empty($class->school_year_end))
            ->pluck('course')->filter()->unique();
        $students = User::where('role', 0)->where('status', 1)->with('studentInfo')
            ->whereHas('studentInfo', function ($query) use ($classIds, $legacyPrograms, $user) {
                $query->where(function ($scope) use ($classIds, $legacyPrograms, $user) {
                    $scope->whereIn('class_id', $classIds);
                    if ($legacyPrograms->isNotEmpty()) {
                        $scope->orWhere(function ($legacy) use ($legacyPrograms, $user) {
                            $legacy->whereNull('class_id')->where('adviser_name', $user->full_name)
                                ->whereIn('course', $legacyPrograms);
                        });
                    }
                });
            })->orderBy('full_name')->orderBy('id')->get();
        $studentNumbers = $students->map(fn ($student) => $student->studentNum)->filter()->unique();
        $ojtRecords = OJTInformation::whereIn('studentNum', $studentNumbers)->orderBy('id')->get()->unique('studentNum')->keyBy('studentNum');
        $studentData = $students->map(fn ($student) => [
            'student' => $student,
            'ojt' => $ojtRecords->get($student->studentNum),
            'subjects' => [],
        ])->all();
        $course = $classes->pluck('course')->filter()->unique()->sort()->values()
            ->map(fn ($name) => (object) ['course' => $name]);
        $schoolYears = $classes->filter(fn ($class) => $class->school_year_start && $class->school_year_end)
            ->map(fn ($class) => $class->school_year_start . '-' . $class->school_year_end)
            ->unique()->sortDesc()->values();
        if ($selectedSchoolYear && !$schoolYears->contains($selectedSchoolYear)) {
            $schoolYears->prepend($selectedSchoolYear);
        }
        $classLabel = $selectedClassId === '' ? 'All My Classes' : (string) $classes->firstWhere('id', (int) $selectedClassId)->room;
        $isProfessorReport = true;
        $reportInsights = $this->buildStudentReportInsights($studentData, $selectedCourse ?: null);

        return view('ojtCoordinator.reportsT', compact('user', 'studentData', 'course', 'schoolYears',
            'classes', 'selectedClassId', 'classLabel', 'selectedCourse', 'selectedSchoolYear', 'selectedSemester',
            'isProfessorReport', 'reportInsights'));
    }

    public function sendEmail(Request $request)
{
    
    $email = $request->input('email');
    $user = User::where('email', $email)->first(); // Retrieve the logged-in user
    $students = User::where('role', 0)
                    ->where('status', 1)
                    ->get();
    $studentData = [];
    
    // Initialize subject data array outside the loop
    $subjectData = [];
    $course = Courses::all();


    foreach ($students as $student) {
        $ojt = OJTInformation::where('studentNum', $student->studentNum)->first();
    
        // Find the professor associated with the logged-in user's adviser_name
        $professor = Professor::where('full_name', $student->adviser_name)->first();
    
        // Clear subject data array for each student
        $subjectData = [];
    
        if ($professor) {
            // Get the subjects associated with the professor through the relationship
            $subjects = $professor->subjects;
    
            foreach ($subjects as $subject) {
                // Add the subject data to the array
                $subjectData[] = [
                    'subject_code' => $subject->subject_code,
                    'subject_description' => $subject->subject_description,
                ];
            }
        }
    
        // Add the student and associated OJT and subject data to the data array
        $studentData[] = [
            'student' => $student,
            'ojt' => $ojt,
            'subjects' => $subjectData, // Include subject data here
        ];
    }

    // Send email with print contents
    Mail::to($email)->send(new PrintContentsEmail($studentData));

    AuditLogger::log(
        'Reports',
        'Send Email',
        'Sent Student OJT Information report to ' . $email,
        Session::get('loginId') ?? null
    );

    return back()->with(['message' => 'Email sent successfully']);
}


public function reportsExpired()
    {
        return $this->moaReport(request(), false, false);
    }

    public function generateMOAReport(Request $request)
    {
        return $this->moaReport($request, false, true);
    }

    private function moaReport(Request $request, bool $professor, bool $generated)
    {
        $filters = $request->validate([
            'course' => 'nullable|string|max:255',
            'status' => 'nullable|in:active,expiring_soon,expired,unknown',
        ]);
        $selectedCourse = trim((string) ($filters['course'] ?? ''));
        $selectedStatus = $filters['status'] ?? '';
        $user = User::find(Session::get('loginId'));
        $course = Courses::orderBy('course')->get();
        $courseAll = $course;
        $companies = Company::with('students')->get();
        if ($selectedCourse !== '') {
            $companies = $companies->filter(function ($company) use ($selectedCourse) {
                return $this->companyMatchesCourse($company, $selectedCourse)
                    || $company->students->contains('course', $selectedCourse);
            });
        }
        $companies = app(MoaReportFilter::class)->apply($companies, $selectedStatus);
        $companies = $this->annotateMoaFileStatus($companies);
        $companies = $this->annotateNatureOfBusiness($companies);
        $companies = $this->prepareMoaReportCompanies($companies);
        $reportInsights = $this->buildMoaReportInsights($companies, $selectedCourse ?: null);
        $campusName = config('campus.name', 'PUP Taguig Campus');

        if ($generated) {
            AuditLogger::log('Reports', 'Generate',
                'Generated ' . ($professor ? 'professor ' : '') . 'MOA report for '
                . ($selectedCourse ?: 'all programs') . '; status: ' . ($selectedStatus ?: 'all'),
                Session::get('loginId'));
        }

        return view($professor ? 'professor.expiredMOAReports' : 'ojtCoordinator.reportsExpired',
            compact('companies', 'user', 'course', 'courseAll', 'selectedCourse', 'selectedStatus', 'reportInsights', 'campusName'));
    }

public function sendEmailExpired(Request $request)
{
    $email = $request->input('email');
    $course = $request->input('course');
    $schoolYear = $this->normalizeSchoolYearValue($request->input('school_year'));

    $companies = Company::all();

    if ($schoolYear) {
        $companies = $companies->filter(function ($company) use ($schoolYear) {
            return $this->normalizeSchoolYearValue($company->school_year ?? '') === $schoolYear;
        });
    }

    if ($course) {
        $companies = $companies->filter(function ($company) use ($course) {
            return $this->companyMatchesCourse($company, $course)
                || $company->students()->where('course', $course)->exists();
        });
    }

    $companyNames = $companies->pluck('company_name')->toArray();

    $students = Student::whereHas('companies', function ($query) use ($companyNames) {
        $query->whereIn('company_name', $companyNames);
    })
    ->when($course, function ($query) use ($course) {
        $query->where('course', $course);
    })
    ->get();

    $reportInsights = $this->buildMoaReportInsights($companies, $course);

    Mail::to($email)->send(new MOAReportEmail($companies, $students));

    AuditLogger::log(
        'Reports',
        'Send Email',
        'Sent MOA report to ' . $email . ($course ? ' for ' . $course : '') . ($schoolYear ? ' (' . $schoolYear . ')' : ''),
        Session::get('loginId') ?? null
    );

    return back()->with(['message' => 'Email sent successfully', 'reportInsights' => $reportInsights]);
}

public function askAi(Request $request)
{
    $validated = $request->validate([
        'question' => 'required|string|max:500',
        'report_type' => 'nullable|string|max:80',
        'metrics' => 'nullable|array',
        'insight' => 'nullable|array',
    ]);

    $answer = app(ReportAiInsightService::class)->answerQuestion(
        $validated['question'],
        $validated['report_type'] ?? 'report',
        $validated['metrics'] ?? [],
        $validated['insight'] ?? []
    );

    return response()->json($answer);
}

public function generateAiInsight(Request $request)
{
    $validated = $request->validate([
        'report_type' => 'nullable|string|max:80',
        'metrics' => 'nullable|array',
        'highlights' => 'nullable|array',
        'watchouts' => 'nullable|array',
        'actions' => 'nullable|array',
    ]);

    $insight = app(ReportAiInsightService::class)->summarize(
        $validated['report_type'] ?? 'report',
        $validated['metrics'] ?? [],
        $validated['highlights'] ?? [],
        $validated['watchouts'] ?? [],
        $validated['actions'] ?? [],
        true
    );

    return response()->json($insight);
}





public function reportsExpiredProf()
    {
        return $this->moaReport(request(), true, false);
    }

    public function generateMOAReportProf(Request $request)
    {
        return $this->moaReport($request, true, true);
    }



    protected function buildStudentReportInsights($studentData, ?string $course = null)
    {
        $records = collect($studentData);
        $recordsWithOjt = $records->filter(function ($row) {
            return !empty($row['ojt']);
        });

        $companyNames = $recordsWithOjt->pluck('ojt.company_name')->filter()->unique()->values();
        $missingOjt = $records->count() - $recordsWithOjt->count();

        $highlights = [
            'Loaded ' . $records->count() . ' student record' . ($records->count() === 1 ? '' : 's') . '.',
            'Found ' . $companyNames->count() . ' unique company placement' . ($companyNames->count() === 1 ? '' : 's') . '.',
        ];

        if ($companyNames->isNotEmpty()) {
            $highlights[] = 'Top company examples: ' . $companyNames->take(3)->implode(', ') . '.';
        }

        $watchouts = [];
        if ($missingOjt > 0) {
            $watchouts[] = $missingOjt . ' student record' . ($missingOjt === 1 ? '' : 's') . ' still need OJT details before export or print.';
        }

        $actions = [
            'Review student placements before generating the final report.',
            'Use the print preview once the OJT information is complete.',
        ];

        return app(ReportAiInsightService::class)->summarize('student_ojt_report', [
            'total_records' => $records->count(),
            'total_companies' => $companyNames->count(),
            'records_with_ojt' => $recordsWithOjt->count(),
            'missing_ojt' => $missingOjt,
            'course' => $course,
        ], $highlights, $watchouts, $actions);
    }

    protected function buildMoaReportInsights($companies, ?string $course = null)
    {
        $items = collect($companies);
        $active = 0;
        $expired = 0;

        foreach ($items as $company) {
            $status = ($company->moa_validity ?? $this->moaValidity->describe($company))['status'];

            if (in_array($status, [MoaValidityService::STATUS_EXPIRED, MoaValidityService::STATUS_UNKNOWN], true)) {
                $expired++;
            } else {
                $active++;
            }
        }

        $highlights = [
            'Loaded ' . $items->count() . ' partner company record' . ($items->count() === 1 ? '' : 's') . '.',
            'Active agreements: ' . $active . '.',
            'Expired agreements: ' . $expired . '.',
        ];

        $watchouts = [];
        if ($expired > 0) {
            $watchouts[] = $expired . ' agreement' . ($expired === 1 ? '' : 's') . ' are already outside the preferred validity window.';
        }

        $actions = [
            'Prioritize renewal follow-up for expired MOAs.',
            'Use the report to review active partner coverage by course.',
        ];

        return app(ReportAiInsightService::class)->summarize('moa_report', [
            'total_moa' => $items->count(),
            'active_moa' => $active,
            'expired_moa' => $expired,
            'course' => $course,
        ], $highlights, $watchouts, $actions);
    }

    private function prepareMoaReportCompanies($companies)
    {
        return collect($companies)->map(function ($company) {
            $company->loadMissing('latestRenewal.renewedBy');
            $company->loadCount('renewals');
            $company->setAttribute('moa_validity', $this->moaValidity->describe($company));

            return $company;
        })->values();
    }

    private function annotateMoaFileStatus($companies)
    {
        return collect($companies)->map(function ($company) {
            $fileSize = !empty($company->file)
                ? $this->documents->size(PrivateDocumentStorage::MOA, $company->file)
                : 0;
            $fileExists = $fileSize > 0;

            $company->moa_file_ready = $fileExists && $fileSize > 0;
            $company->moa_file_empty = !empty($company->file) && (!$fileExists || $fileSize === 0);

            return $company;
        })->values();
    }

    /**
     * Annotate each company with the most common nature_of_bus from linked
     * student OJT information records. Falls back to empty string if none found.
     */
    private function annotateNatureOfBusiness($companies)
    {
        return collect($companies)->map(function ($company) {
            $nature = OJTInformation::where('company_name', $company->company_name)
                ->whereNotNull('nature_of_bus')
                ->where('nature_of_bus', '!=', '')
                ->select('nature_of_bus')
                ->get()
                ->groupBy('nature_of_bus')
                ->sortByDesc(fn ($group) => $group->count())
                ->keys()
                ->first();

            $company->nature_of_bus = $nature ?? '';

            return $company;
        })->values();
    }



}
