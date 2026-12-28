<?php

namespace App\Http\Controllers;

use App\Exceptions\UnsafeUploadException;
use App\Services\PrivateDocumentStorage;
use App\Services\SecureUploadService;
use App\Services\UploadSecurityRecorder;
use App\Services\MoaValidityService;
use App\Models\User;
use App\Models\Classes;
use App\Models\Company;
use App\Models\Courses;
use App\Models\Student;
Use App\Mail\TemporaryPasswordNotification;
use App\Models\Voucher;
use App\Models\Professor;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use App\Models\OJTInformation;
use App\Models\FileRequirement;
use App\Models\MoaUnlockRequest;
use App\Models\MoaRenewal;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use App\Helpers\AuditLogger;

class CompanyController extends Controller
{
public function __construct(
    private readonly SecureUploadService $secureUploads,
    private readonly PrivateDocumentStorage $documents,
    private readonly UploadSecurityRecorder $securityEvidence,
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

private function isMoaActive(?Company $company): bool
{
    if (!$company) {
        return false;
    }

    return $this->moaValidity->isActive($company);
}

private function studentProfileForUser(User $user): ?Student
{
    return Student::where('user_id', $user->id)->first();
}

private function updateCompanyStudentDisplay(Company $company, ?string $removedName = null): void
{
    if (!Schema::hasColumn('companies', 'student_names_display')) {
        return;
    }

    $existingNames = collect(explode(',', (string) ($company->student_names_display ?? '')))
        ->map(fn ($name) => trim((string) $name))
        ->filter();

    $linkedNames = $company->students()->with('user')->get()
        ->pluck('full_name')
        ->map(fn ($name) => trim((string) $name))
        ->filter();

    $manualNames = $existingNames->reject(function ($name) use ($linkedNames, $removedName) {
        return $linkedNames->contains($name) || (!empty($removedName) && $name === trim($removedName));
    });

    $company->student_names_display = $manualNames
        ->merge($linkedNames)
        ->filter()
        ->unique()
        ->implode(', ');

    $company->save();
}

private function syncLinkedNotarizedRequirement(Company $company, User $user): void
{
    $requirement = FileRequirement::forUser($user)
        ->where('fileName', 'Notarized MOA')
        ->where('file', $company->file)
        ->first();

    $sourceRequirement = FileRequirement::where('uploadedBy', $company->uploader_name)
        ->where('fileName', 'Notarized MOA')
        ->where('file', $company->file)
        ->latest('id')
        ->first();

    $requirement = $requirement ?: new FileRequirement();
    $requirement->fileName = 'Notarized MOA';
    $requirement->file = $company->file;
    $requirement->status = $sourceRequirement->status ?? 0;
    $requirement->adviser = $user->adviser_name;
    $requirement->uploadedBy = $user->full_name;
    $requirement->uploader_user_id = $user->id;

    if (Schema::hasColumn('file_requirements', 'denial_reason')) {
        $requirement->denial_reason = $sourceRequirement->denial_reason ?? null;
    }

    if (Schema::hasColumn('file_requirements', 'professor_id') && isset($sourceRequirement->professor_id)) {
        $requirement->professor_id = $sourceRequirement->professor_id;
    }

    $requirement->save();
}

private function ensureCompanyVoucher(Company $company): void
{
    if (Voucher::where('company_id', $company->id)->exists()) {
        return;
    }

    $voucher = new Voucher();
    $voucher->company_id = $company->id;
    $voucher->filename = $this->generateVoucherCode(10);
    $voucher->uploader_name = $company->uploader_name;
    $voucher->save();
}

private function requireStudentSession()
{
    if (!Session::has('loginId')) {
        return redirect('/login');
    }

    $user = User::where('id', Session::get('loginId'))->first();

    if (!$user || (string) $user->role !== '0') {
        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return redirect('/login');
    }

    return $user;
}

    public function companies(Request $request)
    {
        $filters = $request->validate([
            'status' => 'nullable|in:active,expiring_soon,expired,unknown',
        ]);
        $selectedStatus = $filters['status'] ?? '';
        $user = [];
        $course = Courses::all();
        $selectedCourse = $request->query('course');
        $selectedSchoolYear = $request->query('school_year');
    
        if (Session::has('loginId')) {
            $user = User::where('id', '=', Session::get('loginId'))->first();
        }

        
    
        // Retrieve the selected company or companies
        $companies = Company::with(['students.user', 'vouchers', 'latestRenewal.renewedBy'])
            ->withCount('renewals')
            ->get();
        $schoolYears = Company::whereNotNull('school_year')
            ->pluck('school_year')
            ->filter()
            ->unique()
            ->sortByDesc(function ($schoolYear) {
                $normalizedYear = str_replace(' ', '', $schoolYear);
                $parts = explode('-', $normalizedYear);
                return (int) ($parts[0] ?? 0);
            })
            ->values();
    
        $studentSchoolYears = Student::whereNotNull('school_year_start')
            ->whereNotNull('school_year_end')
            ->get()
            ->map(function ($student) {
                return trim((string) $student->school_year_start . '-' . (string) $student->school_year_end);
            })
            ->filter()
            ->unique()
            ->sortDesc()
            ->values();
    
        if (!empty($selectedCourse)) {
            $companies = $companies->filter(function ($company) use ($selectedCourse) {
                return $this->companyMatchesCourse($company, $selectedCourse);
            });
        }

        if (!empty($selectedSchoolYear)) {
            $normalizedSelectedYear = str_replace(' ', '', $selectedSchoolYear);
            $companies = $companies->filter(function ($company) use ($normalizedSelectedYear) {
                return str_replace(' ', '', $company->school_year) === $normalizedSelectedYear;
            });
        }

        $companies = app(\App\Services\MoaReportFilter::class)->apply($companies, $selectedStatus);
    
        $companyNames = $companies->pluck('company_name')->toArray();
    
        // Retrieve students under the specified companies using where and get
        $students = Student::whereHas('companies', function ($query) use ($companyNames) {
            $query->whereIn('company_name', $companyNames);
        })->get();
    
    return view('ojtCoordinator.companies', compact('companies', 'students', 'user', 'course', 'selectedCourse', 'schoolYears', 'selectedSchoolYear', 'selectedStatus', 'studentSchoolYears'));
    }

    public function assignableStudents(Request $request)
    {
        $course = trim((string) $request->query('course', ''));
        $schoolYear = trim((string) $request->query('school_year', ''));
        $search = trim((string) $request->query('search', ''));

        $query = Student::with('user');

        if ($course !== '') {
            $query->where('course', $course);
        }

        if ($schoolYear !== '') {
            $query->whereRaw(
                "CONCAT(COALESCE(school_year_start, ''), '-', COALESCE(school_year_end, '')) = ?",
                [$schoolYear]
            );
        }

        if ($search !== '') {
            $query->where(function ($studentQuery) use ($search) {
                $studentQuery->where('studentNum', 'like', '%' . $search . '%')
                    ->orWhere('year_and_section', 'like', '%' . $search . '%')
                    ->orWhere('course', 'like', '%' . $search . '%')
                    ->orWhereHas('user', function ($userQuery) use ($search) {
                        $userQuery->where('full_name', 'like', '%' . $search . '%');
                    });
            });
        }

        $students = $query->orderBy('course')
            ->orderBy('school_year_start')
            ->orderBy('year_and_section')
            ->get()
            ->map(function (Student $student) {
                return [
                    'id' => $student->id,
                    'full_name' => trim((string) $student->full_name),
                    'course' => trim((string) $student->course),
                    'year_and_section' => trim((string) $student->year_and_section),
                    'school_year' => trim((string) $student->school_year_start . '-' . (string) $student->school_year_end),
                    'student_num' => trim((string) $student->studentNum),
                ];
            })
            ->values();

        return response()->json([
            'students' => $students,
        ]);
    }
    



    private function generateVoucherCode($length = 10)
    {
        $characters = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $code = '';

        for ($i = 0; $i < $length; $i++) {
            $code .= $characters[rand(0, strlen($characters) - 1)];
        }

        return $code;
    }


public function companiesup(Request $request)
{
    $sessionCheck = $this->requireStudentSession();

    if ($sessionCheck instanceof \Illuminate\Http\RedirectResponse) {
        return $sessionCheck;
    }

    $user = $sessionCheck;

    $studentProfile = $this->studentProfileForUser($user);

    $companies = Company::with(['students', 'latestRenewal.renewedBy'])
        ->withCount('renewals')
        ->where(function ($query) use ($user, $studentProfile) {
            if ($studentProfile) {
                $query->whereHas('students', function ($studentQuery) use ($studentProfile) {
                    $studentQuery->where('students.id', $studentProfile->id);
                })->orWhere(function ($ownerQuery) use ($user) {
                    $ownerQuery->where('uploader_name', $user->full_name)
                        ->whereDoesntHave('students');
                });
            } else {
                $query->where('uploader_name', $user->full_name);
            }
        })
        ->orderByDesc('created_at')
        ->get()
        ->unique('id')
        ->values();

    $linkedCompanyIds = $companies->pluck('id');

    $isLocked = $companies->isNotEmpty();

    if ($isLocked) {
        $availableLinkableCompanies = collect();
    } else {
        $availableLinkableCompanies = Company::with('students')
            ->whereNotIn('id', $linkedCompanyIds)
            ->orderBy('company_name')
            ->get()
            ->filter(function ($company) use ($studentProfile) {
                if (empty($company->file)) {
                    return false;
                }

                if (!$this->isMoaActive($company)) {
                    return false;
                }

                if (empty($studentProfile?->course)) {
                    return true;
                }

                return $this->companyMatchesCourse($company, $studentProfile->course);
            })
            ->values();
    }

    $unlockRequest = $studentProfile 
        ? MoaUnlockRequest::where('student_id', $studentProfile->id)->latest()->first() 
        : null;

    $hasApprovedEditUnlock = function ($companyId) use ($studentProfile) {
        if (!$studentProfile) return false;
        return MoaUnlockRequest::where('student_id', $studentProfile->id)
            ->where('company_id', $companyId)
            ->where('request_type', 'edit')
            ->where('status', 'approved')
            ->exists();
    };

    $stu= Student::all();

    $companyNames = $companies->pluck('company_name')->toArray(); // Get an array of company names

    // Retrieve students under the specified companies using where and get
    $students = Student::whereHas('companies', function ($query) use ($companyNames) {
        $query->whereIn('company_name', $companyNames); // Use whereIn to match multiple company names
    })->get();
    $ojt = OJTInformation::where('studentNum', $user->studentNum)->get();

    $remindOjtInformation = app(\App\Services\StudentOjtInformationReminder::class)->shouldRemind($user, $companies);

    return view('students.companiesup', compact('companies', 'students', 'user','stu','ojt', 'availableLinkableCompanies', 'isLocked', 'unlockRequest', 'hasApprovedEditUnlock', 'remindOjtInformation'));
}

public function linkExistingMoa(Request $request)
{
    $sessionCheck = $this->requireStudentSession();

    if ($sessionCheck instanceof \Illuminate\Http\RedirectResponse) {
        return $sessionCheck;
    }

    $user = $sessionCheck;
    $studentProfile = $this->studentProfileForUser($user);

    if (!$studentProfile) {
        return back()->with('fail', 'Student profile not found.');
    }

    if ($studentProfile->companies()->exists()) {
        return back()->with('fail', 'Your MOA selection is currently locked. You must submit an unlock request to your coordinator to change companies.');
    }

    $validated = $request->validate([
        'company_id' => 'required|exists:companies,id',
    ]);

    $company = Company::with('students')->find($validated['company_id']);

    if (!$company || empty($company->file) || !$this->isMoaActive($company)) {
        return back()->with('fail', 'Selected MOA is unavailable or has expired.');
    }

    if (!empty($company->course) && !empty($studentProfile->course) && !$this->companyMatchesCourse($company, $studentProfile->course)) {
        return back()->with('fail', 'The selected MOA does not match your course.');
    }

    if ($company->students->contains('id', $studentProfile->id)) {
        return back()->with('fail', 'This MOA is already linked to your account.');
    }

    $company->students()->attach($studentProfile->id);
    $this->updateCompanyStudentDisplay($company->fresh(), null);
    $this->syncLinkedNotarizedRequirement($company, $user);
    $this->ensureCompanyVoucher($company);

    AuditLogger::log(
        'MOA Upload',
        'Link',
        'Linked existing MOA: ' . $company->company_name . ' to student ' . $user->full_name,
        Session::get('loginId') ?? null,
        ['company_id' => $company->id],
        ['student_id' => $studentProfile->id]
    );

    return back()
        ->with('success', 'Existing MOA linked successfully.')
        ->with('showVoucherModal', route('voucher', $company->id));
}


public function checkDuplicate(Request $request, \App\Services\MoaDuplicateCheck $duplicates)
{
    $user = User::find(Session::get('loginId'));
    abort_unless($user && in_array((int) $user->role, [0, 1], true), 403);
    $data = $request->validate(['company_name' => ['required', 'string', 'max:255']]);
    $count = $duplicates->countMatches($data['company_name']);

    return response()->json([
        'possible_duplicate' => $count > 0,
        'match_count' => $count,
        'match_basis' => 'company_name',
    ])->header('Cache-Control', 'no-store');
}

public function companyCreate(Request $request)
{
    $data = [];

    if (Session::has('loginId')) {
        $data = User::where('id', '=', Session::get('loginId'))->first();
    }

    $validator = Validator::make($request->all(), [
        'school_year_start' => 'required|integer|digits:4',
        'school_year_end' => 'required|integer|digits:4',
        'file' => 'required|mimes:pdf|max:30720', // max:30720 is the maximum file size in kilobytes (30 MB)
    ]);

    $validator->after(function ($validator) use ($request) {
        $startYear = (int) $request->input('school_year_start');
        $endYear = (int) $request->input('school_year_end');

        if ($startYear && $endYear && $endYear !== $startYear + 1) {
            $validator->errors()->add('school_year_end', 'School year must be two continuous years.');
        }
    });

    if ($validator->fails()) {
        return redirect()->back()
            ->withErrors($validator)
            ->withInput();
    }

    if ($data->role == 1) {
        $request->validate([
            'course' => 'required|array|min:1',
            'course.*' => 'required|exists:courses,course',
            'date_notarized' => 'nullable|date',
            'valid_until' => 'required|date',
        ]);
    }

    if ($data->role == 0) {
        $request->validate([
            'date_notarized' => 'nullable|date',
            'valid_until' => 'required|date',
        ]);
    }

    $expirationDate = $request->input('valid_until');

    // Create or retrieve the company
    $com = new Company();
    $com->company_name = $request->company_name;
    $com->company_address = $request->company_address;
    $com->company_rep = $request->company_rep;
    $com->companyNo = $request->filled('companyNo') ? $request->companyNo : 'N/A';
    $com->company_email = $request->company_email;
    $startYear = $request->input('school_year_start');
    $endYear = $request->input('school_year_end');
    $schoolYear = $startYear . '-' . $endYear; // Combine the start and end years
    $com->school_year = $schoolYear;

    if ($data->role == 0) {
        $studentCourse = $data->course;

        if (empty($studentCourse)) {
            $student = Student::where('studentNum', $data->studentNum)->first();
            $studentCourse = $student->course ?? null;
        }

        $com->course = $studentCourse;
    } else {
        $com->course = implode(', ', $this->normalizeCourseSelection($request->input('course')));
    }

    // Set the uploader_name field based on the logged-in user's name
    $com->uploader_name = $data->full_name;
    $com->date_notarized = $request->input('date_notarized');
    $com->valid_until = $expirationDate;
  


    $selectedStudentNames = $request->input('student_names', []);
    $manualStudentNames = $request->input('manual_student_names', '');

    $parsedManualNames = array_values(array_unique(array_filter(array_map('trim', preg_split('/[\r\n,]+/', (string) $manualStudentNames)))));
    $studentNames = array_values(array_unique(array_filter(array_map('trim', array_merge($selectedStudentNames, $parsedManualNames)))));

    if ($data->role == 0) {
        $studentNames = [$data->full_name];
    }

    $hasStudentDisplayColumn = Schema::hasColumn('companies', 'student_names_display');

    if ($hasStudentDisplayColumn) {
        $com->student_names_display = implode(', ', $studentNames);
    } elseif ($data->role == 1 && !empty($manualStudentNames)) {
        return back()
            ->withInput()
            ->with('fail', 'Manual student names cannot be saved yet. Please add column companies.student_names_display first.');
    }

    // Resolve selected student names via users table and map to student profiles via user_id.
    if ($data->role == 0) {
        $existingStudents = Student::where('user_id', $data->id)->with('user')->get();
    } else {
        $selectedUserIds = User::whereIn('full_name', $studentNames)->pluck('id');
        $existingStudents = Student::whereIn('user_id', $selectedUserIds)->with('user')->get();
    }
    $selectedCourses = $data->role == 1 ? $this->normalizeCourseSelection($request->input('course')) : $this->normalizeCourseSelection($com->course);

    if ($data->role == 1 && !empty($studentNames)) {
        $mismatchedStudents = $existingStudents->filter(function ($student) use ($selectedCourses) {
            return !in_array($student->course, $selectedCourses, true);
        });

        if ($mismatchedStudents->isNotEmpty()) {
            $studentList = $mismatchedStudents->map(function ($student) {
                return $student->full_name;
            })->implode(', ');
            return back()
                ->withInput()
                ->with('fail', 'Selected student course does not match the MOA course: ' . $studentList);
        }
    }

    try {
        $storedUpload = $this->secureUploads->store(
            $request->file('file'),
            'pdf',
            PrivateDocumentStorage::MOA
        );
    } catch (UnsafeUploadException $exception) {
        return back()->withInput()->withErrors(['file' => $exception->getMessage()]);
    }

    $com->file = $storedUpload->filename;

    $fileup = new FileRequirement();
    $fileup->fileName = 'Notarized MOA';
    $fileup->file = $storedUpload->filename;
    $fileup->status = 0;
    $fileup->adviser = $data->adviser_name;
    $fileup->uploadedBy = $data->full_name;
    $fileup->uploader_user_id = $data->id;

    try {
        $companySaved = $com->save();
    } catch (\Throwable $exception) {
        $this->documents->delete(PrivateDocumentStorage::MOA, $storedUpload->filename);
        throw $exception;
    }

    // Save the company to the database
    if ($companySaved) {

        try {
            $requirementSaved = $fileup->save();
        } catch (\Throwable $exception) {
            $com->delete();
            $this->documents->delete(PrivateDocumentStorage::MOA, $storedUpload->filename);
            throw $exception;
        }

        if (!$requirementSaved) {
            $com->delete();
            $this->documents->delete(PrivateDocumentStorage::MOA, $storedUpload->filename);

            return back()->withInput()
                ->with('fail', 'The MOA requirement record could not be saved.')
                ->with('upload_error', 'The MOA requirement record could not be saved.');
        }

        $this->securityEvidence->link($storedUpload->securityRecordId, $com, $data->id);

        // Attach the existing students to the company
        foreach ($existingStudents as $student) {
            $com->students()->attach($student->id);
        }

        // Generate voucher logic
        $voucherContent = $this->generateVoucherCode(10);

        // Assuming there's a Voucher model, you can save voucher details to the database
        $voucher = new Voucher();
        $voucher->company_id = $com->id;
        $voucher->filename = $voucherContent;
        $voucher->uploader_name = $data->full_name;
        $voucher->save();

        AuditLogger::log(
            'MOA Upload',
            'Create',
            'Created MOA: ' . $com->company_name . ' (' . $com->school_year . ')',
            Session::get('loginId') ?? null
        );

    

        return back()
            ->with('success', 'Company and students have been successfully associated.')
            ->with('upload_success', 'The MOA passed validation and was uploaded successfully.')
            ->with('showVoucherModal', route('voucher', $com->id));
    } 
    
    else {
        $this->documents->delete(PrivateDocumentStorage::MOA, $storedUpload->filename);

        return back()
            ->with('fail', 'Something went wrong. Company and students could not be created.')
            ->with('upload_error', 'The MOA could not be saved. Please try again.');
    }
}

public function companyUpdate(Request $request, $id)
{
    $data = [];

    if (Session::has('loginId')) {
        $data = User::where('id', '=', Session::get('loginId'))->first();
    }

    $company = Company::with('students')->find($id);

    if (!$company) {
        return back()->with('fail', 'MOA record not found.');
    }

    if ($data->role == 0 && ($company->uploader_name !== $data->full_name
        || !$company->students()->where('students.user_id', $data->id)->exists())) {
        return back()->with('fail', 'You do not have permission to update this MOA.');
    }

    if ($data->role == 0 && $company->students()->count() > 1) {
        $student = Student::where('user_id', $data->id)->first();
        $hasApprovedEditUnlock = $student
            ? MoaUnlockRequest::where('student_id', $student->id)
                ->where('company_id', $company->id)
                ->where('request_type', 'edit')
                ->where('status', 'approved')
                ->exists()
            : false;

        if (!$hasApprovedEditUnlock) {
            return back()->with('fail', 'This MOA is locked because multiple students are linked to it. Company details and files cannot be edited without Coordinator unlock approval.');
        }
    }

    $rules = [
        'company_name' => 'required|string|max:255',
        'company_address' => 'required|string|max:255',
        'company_rep' => 'required|string|max:255',
        'companyNo' => 'nullable|string|max:255',
        'company_email' => 'nullable|email|max:255',
        'school_year_start' => 'required|integer|digits:4',
        'school_year_end' => 'required|integer|digits:4',
        'file' => 'nullable|mimes:pdf|max:30720',
        'date_notarized' => 'nullable|date',
    ];

    if ($data->role == 0) {
        $rules['valid_until'] = 'required|date';
    } else {
        $rules['course'] = 'nullable|array';
        $rules['course.*'] = 'required|exists:courses,course';
        $rules['valid_until'] = 'required|date';
    }

    $validator = Validator::make($request->all(), $rules);

    $validator->after(function ($validator) use ($request) {
        $startYear = (int) $request->input('school_year_start');
        $endYear = (int) $request->input('school_year_end');

        if ($startYear && $endYear && $endYear !== $startYear + 1) {
            $validator->errors()->add('school_year_end', 'School year must be two continuous years.');
        }
    });

    if ($validator->fails()) {
        return redirect()->back()
            ->withErrors($validator)
            ->withInput();
    }

    $currentValidUntil = $this->moaValidity->parseDate($company->valid_until);
    $requestedValidUntil = $this->moaValidity->parseDate($request->input('valid_until'));

    if ($currentValidUntil && $requestedValidUntil && $requestedValidUntil->isAfter($currentValidUntil)) {
        return back()
            ->withInput()
            ->withErrors([
                'valid_until' => 'Use the Renew MOA action to extend the validity period so the renewal is recorded in the official history.',
            ]);
    }

    $oldValues = [
        'company_name' => $company->company_name,
        'company_address' => $company->company_address,
        'company_rep' => $company->company_rep,
        'companyNo' => $company->companyNo,
        'company_email' => $company->company_email,
        'school_year' => $company->school_year,
        'course' => $company->course,
        'date_notarized' => $company->date_notarized,
        'student_names_display' => $company->student_names_display ?? null,
    ];

    $company->company_name = $request->company_name;
    $company->company_address = $request->company_address;
    $company->company_rep = $request->company_rep;
    $company->companyNo = $request->filled('companyNo') ? $request->companyNo : 'N/A';
    $company->company_email = $request->company_email;
    $startYear = $request->input('school_year_start');
    $endYear = $request->input('school_year_end');
    $company->school_year = $startYear . '-' . $endYear;
    $company->date_notarized = $request->input('date_notarized');
    $company->valid_until = $request->input('valid_until');

    if ($data->role != 0) {
        $selectedCourses = $this->normalizeCourseSelection($request->input('course'));

        if (empty($selectedCourses)) {
            $selectedCourses = $this->normalizeCourseSelection($company->course);
        }

        $company->course = implode(', ', $selectedCourses);
    }

    $oldFileName = $company->file;
    $newFileName = $oldFileName;
    $storedUpload = null;

    $selectedStudentNames = $request->input('student_names', []);
    $manualStudentNames = $request->input('manual_student_names', '');
    $parsedManualNames = array_values(array_unique(array_filter(array_map('trim', preg_split('/[\r\n,]+/', (string) $manualStudentNames)))));
    $studentNames = array_values(array_unique(array_filter(array_map('trim', array_merge($selectedStudentNames, $parsedManualNames)))));

    if ($data->role == 0) {
        $studentNames = [$data->full_name];
    }

    $hasStudentDisplayColumn = Schema::hasColumn('companies', 'student_names_display');

    if ($hasStudentDisplayColumn) {
        $company->student_names_display = implode(', ', $studentNames);
    } elseif (!empty($manualStudentNames)) {
        return back()
            ->withInput()
            ->with('fail', 'Manual student names cannot be saved yet. Please add column companies.student_names_display first.');
    }

    if ($data->role == 0) {
        $existingStudents = Student::where('user_id', $data->id)->with('user')->get();
    } else {
        $selectedUserIds = User::whereIn('full_name', $studentNames)->pluck('id');
        $existingStudents = Student::whereIn('user_id', $selectedUserIds)->with('user')->get();
    }
    $selectedCourses = $data->role == 0 ? $this->normalizeCourseSelection($company->course) : $this->normalizeCourseSelection($request->input('course'));
    $effectiveCourses = !empty($selectedCourses) ? $selectedCourses : $this->normalizeCourseSelection($company->course);

    if ($data->role != 0 && !empty($studentNames)) {
        $mismatchedStudents = $existingStudents->filter(function ($student) use ($effectiveCourses) {
            return !in_array($student->course, $effectiveCourses, true);
        });

        if ($mismatchedStudents->isNotEmpty()) {
            $studentList = $mismatchedStudents->map(function ($student) {
                return $student->full_name;
            })->implode(', ');

            return back()
                ->withInput()
                ->with('fail', 'Selected student course does not match the MOA course: ' . $studentList);
        }
    }

    if ($request->hasFile('file')) {
        try {
            $storedUpload = $this->secureUploads->store(
                $request->file('file'),
                'pdf',
                PrivateDocumentStorage::MOA
            );
        } catch (UnsafeUploadException $exception) {
            return back()->withInput()->withErrors(['file' => $exception->getMessage()]);
        }

        $company->file = $storedUpload->filename;
        $newFileName = $storedUpload->filename;
    }

    try {
        $companySaved = $company->save();
    } catch (\Throwable $exception) {
        if ($newFileName !== $oldFileName) {
            $this->documents->delete(PrivateDocumentStorage::MOA, $newFileName);
        }
        throw $exception;
    }

    if ($companySaved) {
        if ($storedUpload !== null) {
            $this->securityEvidence->link($storedUpload->securityRecordId, $company, $data->id);
        }

        if ($data->role != 0 && !empty($studentNames)) {
            $company->students()->sync($existingStudents->pluck('id')->all());
        }

        if (!empty($newFileName) && $oldFileName !== $newFileName) {
            $linkedStudentNames = $company->students()->with('user')->get()
                ->pluck('full_name')
                ->filter()
                ->push($company->uploader_name)
                ->unique()
                ->values();

            FileRequirement::whereIn('uploadedBy', $linkedStudentNames)
                ->where('fileName', 'Notarized MOA')
                ->update(['file' => $newFileName]);

            if (!empty($oldFileName)) {
                $this->documents->delete(PrivateDocumentStorage::MOA, $oldFileName);
            }
        }

        AuditLogger::log(
            'MOA Upload',
            'Update',
            'Updated MOA: ' . $company->company_name,
            Session::get('loginId') ?? null,
            $oldValues,
            [
                'company_name' => $company->company_name,
                'company_address' => $company->company_address,
                'company_rep' => $company->company_rep,
                'companyNo' => $company->companyNo,
                'company_email' => $company->company_email,
                'school_year' => $company->school_year,
                'course' => $company->course,
                'student_names_display' => $company->student_names_display ?? null,
            ]
        );

        $response = back()->with('success', 'MOA updated successfully.');

        if ($storedUpload !== null) {
            $response->with('upload_success', 'The replacement MOA passed validation and was uploaded successfully.');
        }

        return $response;
    }

    if ($newFileName !== $oldFileName) {
        $this->documents->delete(PrivateDocumentStorage::MOA, $newFileName);
    }

    return back()->with('fail', 'Something went wrong. MOA could not be updated.');
}

public function renewMoa(Request $request, $id)
{
    $user = User::whereKey(Session::get('loginId'))->first();

    if (!$user || (string) $user->role !== '1') {
        return response()->view('errors.something-went-wrong', ['statusCode' => 403], 403);
    }

    $company = Company::find($id);

    if (!$company) {
        return back()->with('renewal_error', 'The MOA record could not be found.');
    }

    $validator = Validator::make($request->all(), [
        'renewal_date_notarized' => 'required|date|before_or_equal:today',
        'renewal_valid_until' => 'required|date|after:renewal_date_notarized',
        'file' => 'required|mimes:pdf|max:30720',
        'notes' => 'nullable|string|max:2000',
    ]);

    $validator->after(function ($validator) use ($request, $company) {
        $currentValidUntil = $this->moaValidity->parseDate($company->valid_until);
        $newValidUntil = $this->moaValidity->parseDate($request->input('renewal_valid_until'));

        if ($currentValidUntil && $newValidUntil && !$newValidUntil->isAfter($currentValidUntil)) {
            $validator->errors()->add(
                'renewal_valid_until',
                'The renewed validity date must be later than the current expiration date.'
            );
        }
    });

    if ($validator->fails()) {
        return back()
            ->withErrors($validator, 'renewal')
            ->withInput()
            ->with('renewal_error', $validator->errors()->first());
    }

    try {
        $storedUpload = $this->secureUploads->store(
            $request->file('file'),
            'pdf',
            PrivateDocumentStorage::MOA
        );
    } catch (UnsafeUploadException $exception) {
        return back()
            ->withInput()
            ->withErrors(['file' => $exception->getMessage()], 'renewal')
            ->with('renewal_error', $exception->getMessage());
    }

    try {
        $renewal = DB::transaction(function () use ($company, $request, $storedUpload, $user) {
            $lockedCompany = Company::whereKey($company->id)->lockForUpdate()->firstOrFail();
            $currentValidUntil = $this->moaValidity->parseDate($lockedCompany->valid_until);
            $newValidUntil = $this->moaValidity->parseDate($request->input('renewal_valid_until'));

            if ($newValidUntil === null || ($currentValidUntil && !$newValidUntil->isAfter($currentValidUntil))) {
                throw ValidationException::withMessages([
                    'renewal_valid_until' => 'The MOA validity was changed by another request. Review the latest expiration date and try again.',
                ]);
            }

            $previousFile = $lockedCompany->file;
            $previousNotarized = $this->moaValidity->parseDate($lockedCompany->date_notarized);

            $renewal = MoaRenewal::create([
                'company_id' => $lockedCompany->id,
                'previous_date_notarized' => $previousNotarized?->toDateString(),
                'previous_valid_until' => $currentValidUntil?->toDateString(),
                'previous_file' => $previousFile,
                'new_date_notarized' => $request->input('renewal_date_notarized'),
                'new_valid_until' => $newValidUntil->toDateString(),
                'new_file' => $storedUpload->filename,
                'renewed_by' => $user->id,
                'renewed_at' => now(),
                'notes' => $request->filled('notes') ? trim((string) $request->input('notes')) : null,
            ]);

            $lockedCompany->date_notarized = $request->input('renewal_date_notarized');
            $lockedCompany->valid_until = $newValidUntil->toDateString();
            $lockedCompany->file = $storedUpload->filename;
            $lockedCompany->save();

            FileRequirement::where('fileName', 'Notarized MOA')
                ->where('file', $previousFile)
                ->update(['file' => $storedUpload->filename]);

            $this->securityEvidence->link($storedUpload->securityRecordId, $renewal, $user->id);

            return $renewal;
        });
    } catch (ValidationException $exception) {
        $this->documents->delete(PrivateDocumentStorage::MOA, $storedUpload->filename);

        return back()
            ->withInput()
            ->withErrors($exception->errors(), 'renewal')
            ->with('renewal_error', collect($exception->errors())->flatten()->first());
    } catch (\Throwable $exception) {
        $this->documents->delete(PrivateDocumentStorage::MOA, $storedUpload->filename);
        report($exception);

        return back()
            ->withInput()
            ->with('renewal_error', 'The MOA could not be renewed. No existing document or record was changed.');
    }

    AuditLogger::log(
        'MOA Renewal',
        'Renew',
        'Renewed MOA for '.$company->company_name.' until '.$renewal->new_valid_until->format('M d, Y'),
        $user->id
    );

    return back()
        ->with('success', 'MOA renewed successfully.')
        ->with('upload_success', 'The renewed MOA passed validation and was recorded successfully.')
        ->with('renewal_success', 'The MOA renewal was recorded successfully.');
}


public function pending()
{
    $sessionCheck = $this->requireStudentSession();

    if ($sessionCheck instanceof \Illuminate\Http\RedirectResponse) {
        return $sessionCheck;
    }

    $user = $sessionCheck;

    $ojt = OJTInformation::where('studentNum', $user->studentNum)
                        ->where(function($query) {
                            $query->where('status', 'Pending')
                                ->orWhere('status', 'With Revision');
                        })
                        ->get();

    return view('students.pending', compact('user', 'ojt'));
}

public function voucher(Company $company){

    $company->vouchers = Voucher::where('company_id', $company->id)->get();
    return view('students.voucher', compact('company'));
}


}
