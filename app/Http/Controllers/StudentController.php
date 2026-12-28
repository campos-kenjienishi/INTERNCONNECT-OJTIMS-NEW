<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use App\Models\User;
use App\Models\Enroll;
use App\Models\Classes;
use App\Models\Courses;
use App\Models\Student;
Use App\Mail\TemporaryPasswordNotification;
use App\Models\Subject;
use App\Models\Schedule;
use App\Models\Professor;
use Illuminate\Support\Str;
use App\Models\UploadedFile;
use Illuminate\Http\Request;
use App\Models\Announcements;
use App\Models\OJTInformation;
use App\Models\FileRequirement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use App\Mail\StudentNotificationMail;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Log;
use App\Helpers\AuditLogger;
use App\Models\Company; // ADD THIS at the top
use App\Services\GuidanceApiService;

class StudentController extends Controller
{
private function requireStudentSession()
{
    if (!Session::has('loginId')) {
        return response()->view('errors.something-went-wrong', ['statusCode' => 401], 401);
    }

    $user = User::where('id', Session::get('loginId'))->first();

    if (!$user || (string) $user->role !== '0') {
        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return response()->view('errors.something-went-wrong', ['statusCode' => 401], 401);
    }

    return $user;
}

private function coordinatorAnnouncementsForStudent($data)
{
    return app(\App\Services\AnnouncementAudienceService::class)->visibleTo($data)->latest()->get();
}

private function classAnnouncementsForStudent($data, $classRoomNames = [])
{
    $adviserNames = collect([$data->adviser_name ?? null])->filter()->values();

    // If student is assigned to a class, include class adviser name as well
    if (!empty($data->class_id)) {
        $classObj = Classes::find($data->class_id);
        if ($classObj && !empty($classObj->adviser_name)) {
            $adviserNames->push($classObj->adviser_name);
        }
    }

    $adviserNames = $adviserNames->unique()->values()->all();

    if (empty($adviserNames)) {
        return collect([]);
    }

    // Build list of name variants (handling ñ vs n and casing)
    $allNameVariants = collect();
    foreach ($adviserNames as $name) {
        $allNameVariants->push($name);
        $allNameVariants->push(str_replace(['ñ', 'Ñ'], ['n', 'N'], $name));
        $allNameVariants->push(str_replace(['n', 'N'], ['ñ', 'Ñ'], $name));
    }
    $allNameVariants = $allNameVariants->unique()->values()->all();

    $professorIds = User::where('role', 2)
        ->where(function ($q) use ($allNameVariants) {
            $q->whereIn('full_name', $allNameVariants);
            foreach ($allNameVariants as $v) {
                $q->orWhere('full_name', 'like', '%' . $v . '%');
            }
        })
        ->pluck('id')
        ->filter()
        ->values()
        ->all();

    $hasAnnouncerUserIdColumn = Schema::hasColumn('announcements', 'announcer_user_id');
    $hasAudienceColumn = Schema::hasColumn('announcements', 'audience');
    $hasTargetCourseColumn = Schema::hasColumn('announcements', 'target_course');
    $hasTargetRoomColumn = Schema::hasColumn('announcements', 'target_room');

    return Announcements::where(function ($query) use ($data, $classRoomNames, $professorIds, $allNameVariants, $hasAudienceColumn, $hasTargetCourseColumn, $hasTargetRoomColumn, $hasAnnouncerUserIdColumn) {
        // Must be posted by student's adviser (by user ID or any full_name spelling variation)
        $query->where(function ($profQuery) use ($allNameVariants, $professorIds, $hasAnnouncerUserIdColumn) {
            if ($hasAnnouncerUserIdColumn && !empty($professorIds)) {
                $profQuery->whereIn('announcer_user_id', $professorIds)
                          ->orWhereIn('announcer', $allNameVariants);
            } else {
                $profQuery->whereIn('announcer', $allNameVariants);
            }
            foreach ($allNameVariants as $v) {
                $profQuery->orWhere('announcer', 'like', '%' . $v . '%');
            }
        });

        // Filter by class audience if column exists
        if ($hasAudienceColumn) {
            $query->where(function ($q) {
                $q->where('audience', 'class')
                  ->orWhereNull('audience')
                  ->orWhere('audience', '');
            });
        }

        // Filter by target course if specified on announcement
        if ($hasTargetCourseColumn && !empty($data->course)) {
            $query->where(function ($q) use ($data) {
                $q->where('target_course', $data->course)
                  ->orWhere('target_course', 'like', '%' . $data->course . '%')
                  ->orWhereNull('target_course')
                  ->orWhere('target_course', '');
            });
        }

        // Filter by target room if student is in a specific room
        if ($hasTargetRoomColumn && !empty($classRoomNames)) {
            $query->where(function ($q) use ($classRoomNames) {
                $q->whereIn('target_room', $classRoomNames)
                  ->orWhereNull('target_room')
                  ->orWhere('target_room', '');
            });
        }
    })->latest()->get();
}

public function home()
{
    $sessionCheck = $this->requireStudentSession();

    if ($sessionCheck instanceof \Illuminate\Http\RedirectResponse) {
        return $sessionCheck;
    }

    $data = $sessionCheck;

    // GET COMPANIES
    $companies = Company::all();

    // GET FILE COUNT — mirrors the fileSee() filter so the count matches what the student actually sees
    if (\Illuminate\Support\Facades\Schema::hasColumn('uploaded_files', 'class_id')) {
        $fileCount = UploadedFile::where(function ($q) {
                $q->whereNull('class_id')->orWhere('class_id', 0);
            })
            ->where('name', '!=', '')
            ->whereNotNull('name')
            ->count();
    } else {
        $fileCount = UploadedFile::where('name', '!=', '')->whereNotNull('name')->count();
    }

    $announcements = $this->coordinatorAnnouncementsForStudent($data)->take(5);

    return view('students.student_home', [
        'user' => $data,
        'setupGuideFirstVisit' => array_key_exists('student_setup_guide_seen_at', $data->getAttributes()) && $data->student_setup_guide_seen_at === null,
        'remindOjtInformation' => app(\App\Services\StudentOjtInformationReminder::class)->shouldRemind($data),
        'companies' => $companies,
        'fileCount' => $fileCount,
        'announcements' => $announcements
    ]);
}
    public function student_acc()
    {
       $sessionCheck = $this->requireStudentSession();

       if ($sessionCheck instanceof \Illuminate\Http\RedirectResponse) {
           return $sessionCheck;
       }

       $data = $sessionCheck;
       
        $course=Courses::all();
            if ($data) {
                $studentProfile = Student::where('user_id', $data->id)->first();

                if ($studentProfile) {
                    // Ensure student profile values are always shown from students table.
                    $data->studentNum = $studentProfile->studentNum;
                    $data->course = $studentProfile->course;
                    $data->year_and_section = $studentProfile->year_and_section;
                    $data->school_year_start = $studentProfile->school_year_start;
                    $data->school_year_end = $studentProfile->school_year_end;
                    $data->adviser_name = $studentProfile->adviser_name;
                    $data->address = $studentProfile->address;
                    $data->contact_number = $studentProfile->contact_number;
                    $data->date_of_birth = $studentProfile->date_of_birth;
                }
            }

	    return view('students.student_account', compact('data','course'));

    }
    public function edit(Request $request, $email)
    {
        abort(403, 'Student profile information is managed by GuiSIS and cannot be edited in InternConnect.');
    }

    protected function nameValidationPattern(): string
    {
        return "/^[\\p{L}]+(?:[ '\\-][\\p{L}]+)*$/u";
    }

    protected function nameValidationMessages(): array
    {
        return [
            'first_name.regex' => "First name may only contain letters, spaces, apostrophes, and hyphens.",
            'middle_name.regex' => "Middle name may only contain letters, spaces, apostrophes, and hyphens.",
            'last_name.regex' => "Last name may only contain letters, spaces, apostrophes, and hyphens.",
        ];
    }

    protected function studentNumberValidationPattern(): string
    {
        return "/^\\d{4}-\\d{5}-TG-[01]$/";
    }

    protected function studentNumberValidationMessages(): array
    {
        return [
            'studentNum.regex' => 'Student number must follow this format: YYYY-12345-TG-0 or YYYY-12345-TG-1.',
        ];
    }

    protected function yearAndSectionValidationPattern(): string
    {
        return "/^\\d+-\\d+$/";
    }

    protected function yearAndSectionValidationMessages(): array
    {
        return [
            'year_and_section.required' => 'Year and section is required.',
            'year_and_section.regex' => 'Year and section must follow this format: 4-1.',
        ];
    }

    public function class()
    {   
        $sessionCheck = $this->requireStudentSession();

        if ($sessionCheck instanceof \Illuminate\Http\RedirectResponse) {
            return $sessionCheck;
        }

        $data = $sessionCheck;

        $sched = []; 
        $class = collect();
        $currentClass = null;
        $roomTemplates = collect();
        $course=Courses::all();
       
        
        $announce=[];
                         
            $class = [];

            // Check if $data is not empty before accessing the property
            if (!empty($data) && !empty($data->adviser_name) && $data->adviser_name !== 'Not Yet Listed') {
                $classQuery = Classes::where('adviser_name', $data->adviser_name)
                    ->where('course', $data->course);

                if (Schema::hasColumn('classes', 'archived_at')) {
                    $classQuery->whereNull('archived_at');
                }

                if (Schema::hasColumn('classes', 'school_year_start')) {
                    $classQuery->orderByDesc('school_year_start');
                }
                if (Schema::hasColumn('classes', 'school_year_end')) {
                    $classQuery->orderByDesc('school_year_end');
                }
                $classQuery->latest('created_at')->latest('id');

                $class = $classQuery->get();

                $hasScheduleClassId = Schema::hasTable('schedules') && Schema::hasColumn('schedules', 'class_id');
                $hasClassScheduleDay = Schema::hasColumn('classes', 'schedule_day');
                $hasClassScheduleTime = Schema::hasColumn('classes', 'schedule_time');

                foreach ($class as $room) {
                    if ($hasScheduleClassId) {
                        $roomSchedule = Schedule::where('class_id', $room->id)->latest('id')->first();
                        if ($roomSchedule) {
                            $room->schedule_day = $roomSchedule->schedule_day;
                            $room->schedule_time = $roomSchedule->schedule_time;
                        }
                    }

                    if (!$hasScheduleClassId) {
                        if (!$hasClassScheduleDay) {
                            $room->schedule_day = null;
                        }
                        if (!$hasClassScheduleTime) {
                            $room->schedule_time = null;
                        }
                    }

                    $room->schedule_slots = !empty($room->schedule_time) ? (int) $room->schedule_time : 1;
                    $room->schedule_parsed = [];
                    if (!empty($room->schedule_day)) {
                        $decodedSchedule = json_decode($room->schedule_day, true);
                        if (is_array($decodedSchedule)) {
                            $room->schedule_parsed = $decodedSchedule;
                        }
                    }
                }

                if (Schema::hasColumn('uploaded_files', 'class_id') && Schema::hasColumn('students', 'class_id') && !empty($data->class_id)) {
                    $roomTemplates = UploadedFile::where('class_id', $data->class_id)
                        ->latest()
                        ->get();
                }

                if (!empty($data->class_id)) {
                    $currentClass = Classes::find($data->class_id) ?? $class->firstWhere('id', $data->class_id);

                    if ($currentClass) {
                        if ($hasScheduleClassId) {
                            $roomSchedule = Schedule::where('class_id', $currentClass->id)->latest('id')->first();
                            if ($roomSchedule) {
                                $currentClass->schedule_day = $roomSchedule->schedule_day;
                                $currentClass->schedule_time = $roomSchedule->schedule_time;
                            }
                        }

                        if (!$hasScheduleClassId) {
                            if (!$hasClassScheduleDay) {
                                $currentClass->schedule_day = null;
                            }
                            if (!$hasClassScheduleTime) {
                                $currentClass->schedule_time = null;
                            }
                        }

                        $currentClass->schedule_slots = !empty($currentClass->schedule_time) ? (int) $currentClass->schedule_time : 1;
                        $currentClass->schedule_parsed = [];
                        if (!empty($currentClass->schedule_day)) {
                            $decodedSchedule = json_decode($currentClass->schedule_day, true);
                            if (is_array($decodedSchedule)) {
                                $currentClass->schedule_parsed = $decodedSchedule;
                            }
                        }
                    }
                }

                $professor = Professor::where('full_name', $data->adviser_name)->with('subjects')->get();

            // Iterate over each professor to retrieve subjects and related schedules
            foreach ($professor as $prof) {
                $subjectCodes = $prof->subjects->pluck('subject_code')->all();

                $sched = array_merge($sched, Schedule::whereIn('subject_code', $subjectCodes)
                    ->whereIn('course', $class->pluck('course')->all())
                    ->get()->all());
            }
            }
       
        //    $class = Classes::where('adviser_name', $data->adviser_name)->get();


        $classRoomNames = collect([$currentClass])->filter()->pluck('room')->values()->all();
        $isEnrolledAndApproved = !empty($data) && (int) ($data->status ?? 0) === 1 && (!empty($data->class_id) || !empty($currentClass));
        $announce = $isEnrolledAndApproved
            ? $this->classAnnouncementsForStudent($data, $classRoomNames)
            : collect([]);
        

        $professors = Professor::all();

    // Pass the $professor and $students variables to the view
    return view('students.student_class', compact('data', 'course', 'class', 'currentClass', 'announce', 'sched', 'roomTemplates', 'professors'));


}

public function updateProfessor(Request $request)
{
    $sessionCheck = $this->requireStudentSession();

    if ($sessionCheck instanceof \Illuminate\Http\RedirectResponse) {
        return $sessionCheck;
    }

    $user = $sessionCheck;

    $request->validate([
        'adviser_name' => ['required', 'string', 'max:255', 'not_in:Not Yet Listed', 'exists:professors,full_name'],
    ], [
        'adviser_name.required' => 'Please select a professor.',
        'adviser_name.not_in' => 'Please select a valid professor.',
        'adviser_name.exists' => 'Please select a professor from the current list.',
    ]);

    $student = Student::where('user_id', $user->id)->first();
    if (!$student) {
        $student = new Student();
        $student->user_id = $user->id;
    }

    $student->adviser_name = $request->adviser_name;
    $student->save();

    if (Schema::hasColumn('students', 'class_id') && !empty($student->adviser_name) && $student->adviser_name !== 'Not Yet Listed') {
        $matchingQuery = Classes::where('adviser_name', $student->adviser_name)->where('course', $student->course);
        if (Schema::hasColumn('classes', 'archived_at')) {
            $matchingQuery->whereNull('archived_at');
        }
        $matchingClass = $matchingQuery->latest('created_at')->first();
        if ($matchingClass) {
            $student->class_id = $matchingClass->id;
            $student->save();
            $user->status = 3;
            $user->save();
        }
    }

    AuditLogger::log(
        'Student Account',
        'update',
        'Updated professor to: ' . $student->adviser_name,
        $user->id
    );

    return back()->with('success', 'Professor updated successfully!');
}


public function join(Request $request, $email, $classId)
    {
        $user = User::where('email', $email)->first();
        $class = Classes::where('id', $classId);
        if (Schema::hasColumn('classes', 'archived_at')) {
            $class->whereNull('archived_at');
        }
        $class = $class->first();

        if (!$user) {
            return back()->with('error', 'User not found.');
        }

        if (!$class) {
            return back()->with('error', 'Class not found.');
        }
    
    
        // Update user data

        $user->status = 3;
        if (Schema::hasColumn('students', 'class_id')) {
            Student::where('user_id', $user->id)->update(['class_id' => $classId]);
        }
    
        $user->save();
        AuditLogger::log(
            'Student Account',
            'join',
            'Student joined class: ' . $class->room . ' (' . $class->course . ')',
            $user->id
        );   
        return back()->with('success', 'You have updated the information successfully!');

    }

    public function leave(Request $request)
    {
        if (Session::has('loginId')) {

            $user = User::where('id', Session::get('loginId'))->first();

            if (!$user) {
                return response()->json(['error' => true], 404);
            }

            // Just change the status to "not joined"
            $studentProfile = Student::where('user_id', $user->id)->first();
            $class = null;

            if ($studentProfile && !empty($studentProfile->class_id)) {
                $class = Classes::find($studentProfile->class_id);
            }

            $user->status = 0;
            if (Schema::hasColumn('students', 'class_id')) {
                Student::where('user_id', $user->id)->update(['class_id' => null]);
            }

            $user->save();
            AuditLogger::log(
                'Student Account',
                'leave',
                $class
                    ? ('Student left class: ' . $class->room . ' (' . $class->course . ')')
                    : 'Student left class',
                $user->id
            );
            return response()->json(['success' => true]);
        }

        return response()->json(['error' => true], 403);
    }
    public function fileSee()
    {   
        $sessionCheck = $this->requireStudentSession();

        if ($sessionCheck instanceof \Illuminate\Http\RedirectResponse || $sessionCheck instanceof \Illuminate\Http\Response) {
            return $sessionCheck;
        }

        $user = $sessionCheck;
        $data = $user;

        $student = null;
        $currentClass = null;
        $roomTemplates = collect();

        if (Schema::hasTable('students')) {
            $student = Student::where('user_id', $user->id)->first();
        }

        $classId = $student->class_id ?? $user->class_id ?? null;

        if (!empty($classId)) {
            $currentClass = Classes::find($classId);
            if ($currentClass && Schema::hasColumn('uploaded_files', 'class_id')) {
                $roomTemplates = UploadedFile::where('class_id', $classId)
                    ->latest()
                    ->get();
            }
        }

        $class = Classes::where('adviser_name', $user->adviser_name);
        if (Schema::hasColumn('classes', 'archived_at')) {
            $class->whereNull('archived_at');
        }
        $class = $class->orderByDesc('created_at')->orderByDesc('id')->get();

        // Student download page shows global templates (not room-specific).
        if (Schema::hasColumn('uploaded_files', 'class_id')) {
            $upload = UploadedFile::where(function ($query) {
                    $query->whereNull('class_id')
                          ->orWhere('class_id', 0);
                })
                ->latest()
                ->get();
        } else {
            $upload = UploadedFile::latest()->get();
        }

        return view('students.student_file', compact('data', 'upload', 'class', 'user', 'student', 'currentClass', 'roomTemplates'));
    }

public function StuList()
{
    $user = [];

    if (Session::has('loginId')) {
        $user = User::where('id', '=', Session::get('loginId'))->first();
    }

    $filters = request()->validate(['ojt_status' => ['nullable', 'in:ongoing,completed,legacy_inactive,all']]);
    $selectedOjtStatus = $filters['ojt_status'] ?? 'ongoing';
    $ojtLifecycleReady = app(\App\Services\OjtLifecycle::class)->ready();
    $allStudents = User::where('role', 0)->with('studentInfo')->get();
    $students = $ojtLifecycleReady
        ? $allStudents->filter(fn ($student) => $selectedOjtStatus === 'all'
            || ($student->studentInfo?->ojt_status ?? 'ongoing') === $selectedOjtStatus)
        : $allStudents->filter(fn ($student) => $student->isStudentActive(90));
    $studentData = [];
    
    // Initialize subject data array outside the loop
    $subjectData = [];
    $course = Courses::all();

    foreach ($students as $student) {
        $ojt = OJTInformation::where('studentNum', $student->studentNum)->first();
        $studentProfile = Student::with('companies')->where('user_id', $student->id)->first();
        $moaRequirement = FileRequirement::forUser($student)
            ->where('fileName', 'Notarized MOA')
            ->latest('id')
            ->first();

        $linkedMoa = null;

        if ($moaRequirement && !empty($moaRequirement->file)) {
            $linkedMoa = Company::when($studentProfile, function ($query) use ($studentProfile) {
                    $query->whereHas('students', function ($studentQuery) use ($studentProfile) {
                        $studentQuery->where('students.id', $studentProfile->id);
                    });
                })
                ->where('file', $moaRequirement->file)
                ->latest('id')
                ->first();
        }

        if (!$linkedMoa && $studentProfile) {
            $linkedMoa = $studentProfile->companies->sortByDesc('created_at')->first();
        }

        $schoolYearLabel = '—';
        if ($studentProfile && !empty($studentProfile->school_year_start) && !empty($studentProfile->school_year_end)) {
            $schoolYearLabel = trim($studentProfile->school_year_start . '-' . $studentProfile->school_year_end);
        } elseif ($linkedMoa && !empty($linkedMoa->school_year)) {
            $schoolYearLabel = trim((string) $linkedMoa->school_year);
        }
    
        $adviserName = !empty($student->adviser_name)
            ? $student->adviser_name
            : ($studentProfile && !empty($studentProfile->adviser_name) ? $studentProfile->adviser_name : null);
        $student->adviser_name = $adviserName;

        // Find the professor associated with the student's adviser_name
        $professor = !empty($adviserName) ? Professor::where('full_name', $adviserName)->first() : null;
    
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
            'moa_requirement' => $moaRequirement,
            'moa_company' => $linkedMoa,
            'school_year_label' => $schoolYearLabel,
            'subjects' => $subjectData, // Include subject data here
        ];
    }

    return view('ojtCoordinator.students', compact('studentData', 'user', 'subjectData', 'course', 'selectedOjtStatus', 'ojtLifecycleReady'));
}



public function ojtInformation()
{
    $sessionCheck = $this->requireStudentSession();

    if ($sessionCheck instanceof \Illuminate\Http\RedirectResponse) {
        return $sessionCheck;
    }

    $course=Courses::all();
    $data = $sessionCheck;
                $studentNum = $data->studentNum;

                if (empty($studentNum) && !empty($data->id)) {
                    $studentProfile = Student::where('user_id', $data->id)->first();
                    $studentNum = $studentProfile->studentNum ?? null;
                }

                $user = !empty($studentNum)
                    ? OJTInformation::firstOrCreate(['studentNum' => $studentNum])
                    : new OJTInformation();

    return view('students.ojtinfo', compact('data','course','user', 'studentNum'));

}
public function ojt_edit(Request $request,$studentNum)
    {
        $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'finish_date' => array_merge(['nullable', 'date_format:Y-m-d'], $request->filled('start_date') ? ['after_or_equal:start_date'] : []),
        ]);

        $data=array();
        if(Session::has('loginId')){
    
            $data=User::where('id','=', Session::get('loginId'))->first();
                    }
    
        $resolvedStudentNum = $data->studentNum;

        if (empty($resolvedStudentNum) && !empty($data->id)) {
            $studentProfile = Student::where('user_id', $data->id)->first();
            $resolvedStudentNum = $studentProfile->studentNum ?? null;
        }

        if (empty($resolvedStudentNum)) {
            return back()->with('fail', 'Student number is missing for this account.');
        }

        $user = OJTInformation::firstOrCreate(['studentNum' => $resolvedStudentNum]);

        // Update user data
        $user->company_name = $request->company_name;
        $user->company_address = $request->company_address;
        $user->nature_of_bus = $request->nature_of_bus;
        $user->assigned_department = $request->assigned_department;
        $user->student_role = $request->student_role;
        $user->start_date = $request->start_date;
        $user->finish_date = $request->finish_date;
        $user->contact_name = $request->contact_name;
        $user->report_time = $request->report_time;
        $user->contact_position = $request->contact_position;
        $user->contact_number = $request->contact_number;
    
        $user->save();
        AuditLogger::log(
            'OJT Information',
            'update',
            'Edited OJT information',
            $data->id
        );
    
        return back()->with('success', 'You have updated the information successfully!');

    }

    public function update(Request $request, $studentNum)
    {
        $request->validate([
            'status' => ['required', \Illuminate\Validation\Rule::in(['Pending', 'Approved and For Notary', 'With Revision'])],
        ]);
        // Update OJTInformation model if necessary
        $ojtInformation = OJTInformation::where('studentNum', $studentNum)->first();
    
        if (!$ojtInformation) {
            return back()->with('error', 'OJT Information not found for the student.');
        }
    
        // Update the status of the OJTInformation model
        $ojtInformation->status = $request->status;
        $ojtInformation->save();
        AuditLogger::log(
            'OJT Status',
            'update',
            'Changed OJT status',
            $data->id ?? null
        );
    
        return back()->with('success', 'You have updated the information successfully!');
    }

    public function notify(Request $request, $studentNum)
    {
        // Find the student's profile and linked user record
        $studentProfile = Student::with('user')->where('studentNum', $studentNum)->first();
    
        if (!$studentProfile || !$studentProfile->user) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Student not found.'], 422);
            }

            return back()->with('error', 'Student not found.');
        }

        $student = $studentProfile->user;

        if (empty($student->email)) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'This student does not have an email address saved yet.'], 422);
            }

            return back()->with('error', 'This student does not have an email address saved yet.');
        }

        // Find the OJTInformation for the student
        $ojtInformation = OJTInformation::where('studentNum', $studentNum)->first();
    
        if (!$ojtInformation) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'No OJT information is saved yet for this student, so the notification cannot be sent.'], 422);
            }

            return back()->with('error', 'OJT Information not found for the student.');
        }
    
        try {
            // Get the status from OJTInformation
            $status = $ojtInformation->status;
            $studentName = $student->full_name ?? 'the student';
            $successMessage = 'Notification email sent to ' . $studentName . ' for OJT status: ' . $status . '.';

            // Send the notification email with the status
            $notificationMail = new StudentNotificationMail($student, $status);
            Mail::to($student->email)->send($notificationMail);

            if ($request->expectsJson()) {
                return response()->json(['message' => $successMessage]);
            }

            return back()->with('success', $successMessage);
        } catch (\Throwable $e) {
            \Log::error('Student notification failed', [
                'studentNum' => $studentNum,
                'student_email' => $student->email ?? null,
                'error' => $e->getMessage(),
            ]);

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Notification could not be sent: ' . $e->getMessage(),
                ], 500);
            }

            return back()->with('error', 'Notification could not be sent.');
        }
    }
    
    
    public function acceptTerms(Request $request)
    {
        Session::put('termsAccepted', true);
        Session::save();
        return response()->json(['success' => true]);
    }

    /**
     * Sync logged-in student's profile information from GuiSIS (Guidance API).
     */
    public function syncFromGuidance(Request $request, GuidanceApiService $guidanceApi)
    {
        $user = $this->requireStudentSession();
        if (!$user instanceof User) {
            return $user;
        }
        try {
            return response()->json(app(\App\Services\StudentGuidanceSync::class)->sync($user, $guidanceApi));
        } catch (\Throwable $exception) {
            Log::error('GuiSIS profile sync failed.', ['exception_type' => get_class($exception)]);
            return response()->json(['success' => false, 'message' => 'Unable to complete the GuiSIS sync. No changes were saved. Please retry or contact the coordinator.'], 500);
        }
    }

}
