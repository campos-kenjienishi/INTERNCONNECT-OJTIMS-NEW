<?php

namespace App\Http\Controllers;

use App\Services\DocumentAccessService;
use App\Services\PrivateDocumentStorage;
use App\Services\SecureDocumentResponse;
use Carbon\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Session;
use App\Models\User;
use App\Models\Classes;
use App\Mail\SendFileNotif;
Use App\Mail\TemporaryPasswordNotification;
use App\Models\Company;
use App\Models\Courses;
use App\Models\Student;
use App\Models\Professor;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use App\Models\FileRequirement;
use App\Models\MoaUnlockRequest;
use App\Models\MoaRenewal;
use App\Helpers\AuditLogger;

class MOAUploadController extends Controller
{
    public function unlinkStudents(Request $request, int $id)
    {
        $actor = User::find(Session::get('loginId'));
        abort_unless($actor && (int) $actor->role === 1, 403);

        $data = $request->validate([
            'student_ids' => ['required', 'array', 'min:1', 'max:500'],
            'student_ids.*' => ['required', 'integer', 'distinct'],
            'confirm_unlink' => ['required', 'accepted'],
        ]);

        DB::transaction(function () use ($id, $data) {
            $company = Company::whereKey($id)->lockForUpdate()->firstOrFail();
            $links = DB::table('company_student')->where('company_id', $id)
                ->whereIn('student_id', $data['student_ids'])->lockForUpdate()->get();
            if ($links->count() !== count($data['student_ids'])) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'student_ids' => 'The linked students changed. Refresh the MOA list and select the students again.',
                ]);
            }

            $students = $company->students()->with('user')->whereIn('students.id', $data['student_ids'])->get();
            $company->students()->detach($data['student_ids']);
            foreach ($students as $student) {
                $this->updateCompanyStudentDisplay($company, $student->full_name);
            }

            AuditLogger::log('MOA', 'Unlink Students', json_encode([
                'company_id' => $id,
                'removed_links' => $links->map(fn ($link) => (array) $link)->all(),
                'documents_preserved' => true,
            ], JSON_THROW_ON_ERROR));
        });

        return redirect('/MOA')->with('success', count($data['student_ids']) . ' student(s) unlinked. The MOA, documents, and history were preserved.');
    }

    public function __construct(
        private readonly PrivateDocumentStorage $documents,
        private readonly DocumentAccessService $documentAccess,
        private readonly SecureDocumentResponse $documentResponse
    ) {
    }

    private function resolveUserFromStudent(Student $student): ?User
    {
        $student->loadMissing('user');

        if ($student->user) {
            return $student->user;
        }

        $fullName = trim((string) ($student->full_name ?? ''));
        if ($fullName === '') {
            return null;
        }

        return User::where('full_name', $fullName)->first();
    }

    private function updateCompanyStudentDisplay(Company $company, ?string $removedName = null): void
    {
        if (!\Illuminate\Support\Facades\Schema::hasColumn('companies', 'student_names_display')) {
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

    private function deleteStudentNotarizedRequirement(User $user, Company $company): void
    {
        FileRequirement::forUser($user)
            ->where('fileName', 'Notarized MOA')
            ->where('file', $company->file)
            ->delete();
    }

    private function syncStudentNotarizedRequirement(Company $company, Student $student, ?FileRequirement $sourceRequirement = null): void
    {
        $user = $this->resolveUserFromStudent($student);

        if (!$user) {
            return;
        }

        $sourceRequirement = $sourceRequirement ?: FileRequirement::where('uploadedBy', $company->uploader_name)
            ->where('fileName', 'Notarized MOA')
            ->where('file', $company->file)
            ->latest('id')
            ->first();

        $requirement = FileRequirement::forUser($user)
            ->where('fileName', 'Notarized MOA')
            ->where('file', $company->file)
            ->first();

        $requirement = $requirement ?: new FileRequirement();
        $requirement->fileName = 'Notarized MOA';
        $requirement->file = $company->file;
        $requirement->status = $sourceRequirement->status ?? 0;
        $requirement->adviser = $user->adviser_name;
        $requirement->uploadedBy = $user->full_name;
        $requirement->uploader_user_id = $user->id;

        if (\Illuminate\Support\Facades\Schema::hasColumn('file_requirements', 'denial_reason')) {
            $requirement->denial_reason = $sourceRequirement->denial_reason ?? null;
        }

        if (\Illuminate\Support\Facades\Schema::hasColumn('file_requirements', 'professor_id') && isset($sourceRequirement->professor_id)) {
            $requirement->professor_id = $sourceRequirement->professor_id;
        }

        $requirement->save();
    }

    private function reconcileStudentNotarizedRequirements(User $user): void
    {
        $student = Student::where('user_id', $user->id)->first();

        if (!$student) {
            FileRequirement::forUser($user)
                ->where('fileName', 'Notarized MOA')
                ->delete();
            return;
        }

        $linkedCompanies = $student->companies()->get()->filter(fn ($company) => !empty($company->file))->values();
        $validFiles = $linkedCompanies->pluck('file')->filter()->unique()->values();

        $query = FileRequirement::forUser($user)
            ->where('fileName', 'Notarized MOA');

        if ($validFiles->isEmpty()) {
            $query->delete();
            return;
        }

        $query->whereNotIn('file', $validFiles)->delete();

        foreach ($linkedCompanies as $linkedCompany) {
            $this->syncStudentNotarizedRequirement($linkedCompany, $student);
        }
    }

    private function transferCompanyOwnership(Company $company, ?FileRequirement $sourceRequirement = null): ?string
    {
        $company->loadMissing('students.user');

        $newOwner = $company->students->first(function ($student) {
            return !empty(trim((string) ($student->full_name ?? ''))) || $this->resolveUserFromStudent($student);
        });

        if (!$newOwner) {
            return null;
        }

        $newOwnerUser = $this->resolveUserFromStudent($newOwner);
        $newOwnerName = trim((string) ($newOwnerUser->full_name ?? $newOwner->full_name ?? ''));

        if ($newOwnerName === '') {
            return null;
        }

        $company->uploader_name = $newOwnerName;
        $company->save();

        if (class_exists(\App\Models\Voucher::class)) {
            \App\Models\Voucher::where('company_id', $company->id)
                ->update(['uploader_name' => $newOwnerName]);
        }

        $this->syncStudentNotarizedRequirement($company, $newOwner, $sourceRequirement);

        if ($newOwnerUser) {
            $this->reconcileStudentNotarizedRequirements($newOwnerUser);
        }

        return $newOwnerName;
    }

    private function deleteCompanyAssets(Company $company): void
    {
        $this->deleteAllLinkedNotarizedRequirements($company);

        $this->deleteRenewalFiles($company);

        if (!empty($company->file)) {
            $otherCompanyUsingFile = Company::where('file', $company->file)->where('id', '!=', $company->id)->exists();
            if (!$otherCompanyUsingFile) {
                FileRequirement::where('file', $company->file)->delete();
                $this->documents->delete(PrivateDocumentStorage::MOA, $company->file);
            }
        }

        DB::table('company_student')
            ->where('company_id', $company->id)
            ->delete();

        $company->delete();
    }

    private function deleteRenewalFiles(Company $company): void
    {
        $currentFile = trim((string) $company->file);
        $historyFiles = $company->renewals()
            ->get(['previous_file', 'new_file'])
            ->flatMap(fn (MoaRenewal $renewal) => [$renewal->previous_file, $renewal->new_file])
            ->map(fn ($filename) => trim((string) $filename))
            ->filter(fn ($filename) => $filename !== '' && $filename !== $currentFile)
            ->unique();

        foreach ($historyFiles as $filename) {
            $usedByAnotherCompany = Company::where('id', '!=', $company->id)
                ->where('file', $filename)
                ->exists();
            $usedByAnotherRenewal = MoaRenewal::where('company_id', '!=', $company->id)
                ->where(function ($query) use ($filename) {
                    $query->where('previous_file', $filename)->orWhere('new_file', $filename);
                })
                ->exists();

            if (!$usedByAnotherCompany && !$usedByAnotherRenewal) {
                $this->documents->delete(PrivateDocumentStorage::MOA, $filename);
            }
        }
    }

    private function deleteLinkedNotarizedRequirement(?Company $company): void
    {
        if (!$company || empty($company->file) || empty($company->uploader_name)) {
            return;
        }

        FileRequirement::where('uploadedBy', $company->uploader_name)
            ->where('fileName', 'Notarized MOA')
            ->where('file', $company->file)
            ->delete();
    }

    private function deleteAllLinkedNotarizedRequirements(?Company $company): void
    {
        if (!$company || empty($company->file)) {
            return;
        }

        $linkedStudentIds = DB::table('company_student')
            ->where('company_id', $company->id)
            ->pluck('student_id');

        $linkedNames = DB::table('company_student')
            ->where('company_student.company_id', $company->id)
            ->join('students', 'students.id', '=', 'company_student.student_id')
            ->leftJoin('users', 'users.id', '=', 'students.user_id')
            ->selectRaw("TRIM(COALESCE(users.full_name, '')) AS linked_name")
            ->pluck('linked_name')
            ->push(trim((string) $company->uploader_name))
            ->filter()
            ->unique()
            ->values();

        if ($linkedNames->isEmpty()) {
            return;
        }

        FileRequirement::whereIn('uploadedBy', $linkedNames->all())
            ->where('fileName', 'Notarized MOA')
            ->where('file', $company->file)
            ->delete();
    }

    private function isReadableMoaFile(?Company $company): bool
    {
        if (!$company || empty($company->file)) {
            return false;
        }

        return $this->documents->size(PrivateDocumentStorage::MOA, $company->file) > 0;
    }

    public function download(Request $request, $file)
    {   
        $user = User::find(Session::get('loginId'));
        $fileRecord = Company::where('file', $file)
            ->get()
            ->first(fn (Company $company) => $user && $this->documentAccess->canAccessMoa($user, $company));

        if ($fileRecord) {
            // Check if the file is still valid
            if ($fileRecord->valid_until && now()->gt($fileRecord->valid_until)) {
                // File has expired, return a response indicating that
                return response()->json(['message' => 'File has expired'], 403);
            }

            if (!$this->isReadableMoaFile($fileRecord)) {
                return response()->json(['message' => 'The uploaded MOA file is empty or unavailable.'], 422);
            }

            $filePath = $this->documents->resolve(PrivateDocumentStorage::MOA, $file);
            if ($filePath === null) {
                return response()->json(['message' => 'File not found'], 404);
            }
            $ext = pathinfo($filePath, PATHINFO_EXTENSION);
            $companyName = Str::slug($fileRecord->company_name ?: 'Company', '_');
            $cleanDownloadName = ($companyName ?: 'Company') . '_Notarized_MOA.' . $ext;

            // File is valid, allow download
            return $this->documentResponse->download($filePath, $cleanDownloadName);
        }

        // File not found, return a response indicating that
        return response()->json(['message' => 'File not found'], 404);
    }

    public function remove($id)
{
    $company = Company::find($id);

    if ($company) {
        $students = $company->students;
        $this->deleteCompanyAssets($company);
        AuditLogger::log(
            'MOA Upload',
            'Delete',
            'Deleted company and associated students: ' . $company->company_name,
            Session::get('loginId') ?? null,
            ['company_id' => $company->id, 'students' => $students->pluck('id')->toArray()],
            null
        );
        return redirect()->back()->with('success', 'Company and associated students deleted successfully.');
    }

    return redirect()->back()->with('error', 'Company not found.');
}


public function view($id)
{
    $user = [];

    if (Session::has('loginId')) {
        $user = User::where('id', '=', Session::get('loginId'))->first();
    }

    // Find the company by its ID along with its associated students
    $company = Company::with('students')->find($id);

    if (!$company) {
        abort(404); // Handle the case where the company is not found
    }


    return view('ojtCoordinator.MOAview', compact('company', 'user'));
}

public function renewalHistory(Company $company)
{
    $user = User::find(Session::get('loginId'));

    abort_unless($user && $this->documentAccess->canAccessMoa($user, $company), 404);

    $company->load(['renewals.renewedBy']);

    return response()->json([
        'company' => [
            'id' => $company->id,
            'name' => $company->company_name,
            'date_notarized' => $company->date_notarized,
            'valid_until' => $company->valid_until,
            'renewal_count' => $company->renewals->count(),
        ],
        'renewals' => $company->renewals->map(function (MoaRenewal $renewal) {
            return [
                'id' => $renewal->id,
                'previous_date_notarized' => $renewal->previous_date_notarized?->toDateString(),
                'previous_valid_until' => $renewal->previous_valid_until?->toDateString(),
                'new_date_notarized' => $renewal->new_date_notarized->toDateString(),
                'new_valid_until' => $renewal->new_valid_until->toDateString(),
                'renewed_at' => $renewal->renewed_at->toIso8601String(),
                'renewed_by' => $renewal->renewedBy->full_name ?? 'Former user',
                'notes' => $renewal->notes,
            ];
        })->values(),
    ]);
}

public function renewalPreview(MoaRenewal $renewal, string $version)
{
    return $this->renewalDocumentResponse($renewal, $version, false);
}

public function renewalDownload(MoaRenewal $renewal, string $version)
{
    return $this->renewalDocumentResponse($renewal, $version, true);
}

private function renewalDocumentResponse(MoaRenewal $renewal, string $version, bool $download)
{
    abort_unless(in_array($version, ['previous', 'new'], true), 404);

    $user = User::find(Session::get('loginId'));
    $company = $renewal->company;

    abort_unless($user && $company && $this->documentAccess->canAccessMoa($user, $company), 404);

    $filename = $version === 'previous' ? $renewal->previous_file : $renewal->new_file;
    $filePath = $this->documents->resolve(PrivateDocumentStorage::MOA, $filename);

    abort_if($filePath === null || $this->documents->size(PrivateDocumentStorage::MOA, $filename) < 1, 404);

    $companyName = Str::slug($company->company_name ?: 'Company', '_') ?: 'Company';
    $period = $version === 'previous'
        ? ($renewal->previous_valid_until?->format('Y-m-d') ?? 'previous')
        : $renewal->new_valid_until->format('Y-m-d');
    $downloadName = $companyName.'_MOA_'.$period.'.pdf';

    return $download
        ? $this->documentResponse->download($filePath, $downloadName)
        : $this->documentResponse->inlinePdf($filePath, $downloadName);
}


    public function sendFiles(Request $request){
       
        $request->validate([
            'email' => 'required|email',
            'file_id', // Make sure the file exists in the 'moa_uploads' table
        ]);
    
        $fileId = $request->input('file_id');
        $file = Company::find($fileId);
    
        if (!$file) {
            return back()->with('error', 'File not found.');
        }
        
        $validUntilFromDatabase=$file->valid_until;
        $createdAt = Carbon::parse($validUntilFromDatabase);
        $attachmentPath = $createdAt->format('F j, Y \a\t g:i A'); 
    
        try {
            Mail::to($request->email)->send(new SendFileNotif($attachmentPath, $file->file));

            AuditLogger::log(
                'MOA Upload',
                'Send',
                'Sent MOA file for company: ' . $file->company_name . ' to ' . $request->email,
                Session::get('loginId') ?? null
            );
    
            return back()->with('success', 'Email sent with file attachment.');
        } catch (\Exception $e) {
            \Log::error('Email sending error: ' . $e->getMessage());
            return back()->with('error', 'Email sending failed.');
        }
    
    }

    public function downloadFile($file)
    {
        $user = User::find(Session::get('loginId'));
        $fileRecord = Company::where('file', $file)
            ->get()
            ->first(fn (Company $company) => $user && $this->documentAccess->canAccessMoa($user, $company));

        if ($fileRecord) {
            // Check if the file is still valid
            if ($fileRecord->valid_until && now()->gt($fileRecord->valid_until)) {
                // File has expired, return a response indicating that
                return response()->json(['message' => 'File has expired'], 403);
            }

            if (!$this->isReadableMoaFile($fileRecord)) {
                return response()->json(['message' => 'The uploaded MOA file is empty or unavailable.'], 422);
            }

            $filePath = $this->documents->resolve(PrivateDocumentStorage::MOA, $file);
            if ($filePath === null) {
                return response()->json(['message' => 'File not found'], 404);
            }
            $ext = pathinfo($filePath, PATHINFO_EXTENSION);
            $companyName = Str::slug($fileRecord->company_name ?: 'Company', '_');
            $cleanDownloadName = ($companyName ?: 'Company') . '_Notarized_MOA.' . $ext;

            return $this->documentResponse->download($filePath, $cleanDownloadName);
        }

        // File not found, return a response indicating that
        return response()->json(['message' => 'File not found'], 404);
    }

    public function preview(Company $company)
    {
        $user = User::find(Session::get('loginId'));

        abort_unless($user && $this->documentAccess->canAccessMoa($user, $company), 404);

        if (!$this->isReadableMoaFile($company)) {
            return response()->json(['message' => 'The uploaded MOA file is empty or unavailable.'], 404);
        }

        $filePath = $this->documents->resolve(PrivateDocumentStorage::MOA, $company->file);

        return $this->documentResponse->inlinePdf($filePath, 'moa.pdf');
    }

public function printData(Company $company)
{
    // Load the company's data along with its students
    $company->load('students');
    

    // Return the print preview view with the data
    return view('ojtCoordinator.print-data', compact('company'));
}

public function studentRemove($id)
{
    $user = User::where('id', Session::get('loginId'))->first();

    if (!$user) {
        return redirect()->back()->with('error', 'Unauthorized.');
    }

    $student = Student::where('user_id', $user->id)->first();
    $company = Company::with('students')->find($id);

    if (!$company || !$student || !$company->students->contains('id', $student->id)) {
        return redirect()->back()->with('error', 'MOA not found or you do not have permission to remove it.');
    }

    if ((int) $user->role === 0) {
        $approvedUnlock = MoaUnlockRequest::where('student_id', $student->id)
            ->where('status', 'approved')
            ->latest()
            ->first();

        if (!$approvedUnlock) {
            return redirect()->back()->with('error', 'Your MOA selection is locked. You cannot unlink or remove this company without Internship Coordinator approval. Please use the "Request MOA Unlock" button.');
        }
    }

    $isOwner = $company->uploader_name === $user->full_name;
    $ownerRequirement = $isOwner
        ? FileRequirement::where('uploadedBy', $user->full_name)
            ->where('fileName', 'Notarized MOA')
            ->where('file', $company->file)
            ->latest('id')
            ->first()
        : null;

    $this->deleteStudentNotarizedRequirement($user, $company);
    $company->students()->detach($student->id);
    $company = $company->fresh('students');
    $this->updateCompanyStudentDisplay($company, $user->full_name);
    $this->reconcileStudentNotarizedRequirements($user);

    if ($company->students->isEmpty()) {
        $owner = User::where('full_name', $company->uploader_name)->first();

        if (!$owner || (int) $owner->role === 0) {
            $this->deleteCompanyAssets($company);
        }
    } elseif ($isOwner) {
        $newOwnerName = $this->transferCompanyOwnership($company, $ownerRequirement);
        if ($newOwnerName) {
            AuditLogger::log(
                'MOA Upload',
                'Transfer Ownership',
                'Transferred MOA ownership for ' . $company->company_name . ' to ' . $newOwnerName,
                Session::get('loginId') ?? null,
                ['previous_owner' => $user->full_name],
                ['new_owner' => $newOwnerName]
            );
        }
    }

    AuditLogger::log(
        'MOA Upload',
        'Delete',
        ($isOwner ? 'Student removed own MOA: ' : 'Student unlinked shared MOA: ') . $company->company_name,
        Session::get('loginId') ?? null,
        ['company_id' => $company->id],
        null
    );

    return redirect()->back()->with('success', $isOwner ? 'MOA removed successfully.' : 'MOA unlinked successfully.');
}

public function requestUnlock(Request $request)
{
    $request->validate([
        'reason' => 'required|string|min:5',
        'request_type' => 'nullable|string',
    ]);

    $user = User::where('id', Session::get('loginId'))->first();
    if (!$user || (int) $user->role !== 0) {
        return redirect()->back()->with('error', 'Unauthorized.');
    }

    $student = Student::where('user_id', $user->id)->first();
    if (!$student) {
        return redirect()->back()->with('error', 'Student profile not found.');
    }

    $requestType = $request->input('request_type', 'unlink');

    if ($student->is_inhouse_ojt) {
        $requestType = 'switch_external';
        $companyId = null;
    } else {
        $linkedCompany = $student->companies()->first();
        if (!$linkedCompany && $requestType !== 'switch_inhouse') {
            return redirect()->back()->with('error', 'You are not linked to any MOA.');
        }

        $companyId = $linkedCompany ? $linkedCompany->id : null;
        if ($linkedCompany) {
            $isOwner = $linkedCompany->uploader_name === $user->full_name;
            if (!$isOwner && $requestType === 'edit') {
                $requestType = 'unlink';
            }
        }
    }

    $existingPending = MoaUnlockRequest::where('student_id', $student->id)
        ->where('status', 'pending')
        ->first();

    if ($existingPending) {
        $existingPending->company_id = $companyId;
        $existingPending->request_type = $requestType;
        $existingPending->reason = $request->input('reason');
        $existingPending->save();
        return redirect()->back()->with('success', 'Your request reason has been updated and is pending coordinator review.');
    }

    MoaUnlockRequest::create([
        'student_id' => $student->id,
        'company_id' => $companyId,
        'request_type' => $requestType,
        'reason' => $request->input('reason'),
        'status' => 'pending',
    ]);

    AuditLogger::log(
        'MOA Lock',
        'Request Unlock',
        'Student submitted MOA request (' . $requestType . ')',
        Session::get('loginId') ?? null,
        ['request_type' => $requestType, 'reason' => $request->input('reason')]
    );

    return redirect()->back()->with('success', 'Request submitted successfully. Please wait for coordinator approval.');
}

public function unlockRequests()
{
    $user = [];
    if (Session::has('loginId')) {
        $user = User::where('id', '=', Session::get('loginId'))->first();
    }

    $requests = MoaUnlockRequest::with(['student.user', 'company'])
        ->orderByRaw("FIELD(status, 'pending', 'approved', 'denied')")
        ->orderByDesc('created_at')
        ->get();

    return view('ojtCoordinator.moaUnlockRequests', compact('requests', 'user'));
}

public function approveUnlock(Request $request, $id)
{
    $user = User::where('id', Session::get('loginId'))->first();
    if (!$user || (int)$user->role !== 1) {
        return redirect()->back()->with('error', 'Unauthorized.');
    }

    $unlockReq = MoaUnlockRequest::with(['student.user', 'company'])->find($id);
    if (!$unlockReq) {
        return redirect()->back()->with('error', 'Request not found.');
    }

    $student = $unlockReq->student;
    $company = $unlockReq->company;

    if ($student) {
        if ($unlockReq->request_type === 'switch_external') {
            $student->is_inhouse_ojt = false;
            $student->save();
        } elseif ($unlockReq->request_type === 'switch_inhouse') {
            if ($company) {
                if ($student->user) {
                    $this->deleteStudentNotarizedRequirement($student->user, $company);
                }
                $company->students()->detach($student->id);
                $company = $company->fresh('students');
                if ($company->students->isEmpty()) {
                    $this->deleteCompanyAssets($company);
                }
            }
            $student->is_inhouse_ojt = true;
            $student->save();
        } elseif ($company && ($unlockReq->request_type ?? 'unlink') === 'unlink') {
            $isOwner = $company->uploader_name === ($student->user ? $student->user->full_name : $student->full_name);
            $ownerRequirement = $isOwner && $student->user
                ? FileRequirement::where('uploadedBy', $student->user->full_name)
                    ->where('fileName', 'Notarized MOA')
                    ->where('file', $company->file)
                    ->latest('id')
                    ->first()
                : null;

            if ($student->user) {
                $this->deleteStudentNotarizedRequirement($student->user, $company);
            }
            $company->students()->detach($student->id);
            $company = $company->fresh('students');

            if ($student->user) {
                $this->updateCompanyStudentDisplay($company, $student->user->full_name);
                $this->reconcileStudentNotarizedRequirements($student->user);
            }

            if ($company->students->isEmpty()) {
                $owner = User::where('full_name', $company->uploader_name)->first();

                if (!$owner || (int) $owner->role === 0) {
                    $this->deleteCompanyAssets($company);
                }
            } elseif ($isOwner) {
                $newOwnerName = $this->transferCompanyOwnership($company, $ownerRequirement);
                if ($newOwnerName) {
                    AuditLogger::log(
                        'MOA Upload',
                        'Transfer Ownership',
                        'Transferred MOA ownership for ' . $company->company_name . ' to ' . $newOwnerName,
                        Session::get('loginId') ?? null,
                        ['previous_owner' => $student->full_name],
                        ['new_owner' => $newOwnerName]
                    );
                }
            }
        }
    }

    $unlockReq->status = 'approved';
    $unlockReq->admin_notes = $request->input('admin_notes', 'Approved by coordinator.');
    $unlockReq->processed_by = $user->full_name;
    $unlockReq->save();

    AuditLogger::log(
        'MOA Lock',
        'Approve Unlock',
        'Approved MOA unlock request for student: ' . ($student ? $student->full_name : 'ID ' . $unlockReq->student_id),
        Session::get('loginId') ?? null,
        ['request_id' => $unlockReq->id]
    );

    return redirect()->back()->with('success', 'Unlock request approved. The student can now select a new MOA.');
}

public function denyUnlock(Request $request, $id)
{
    $user = User::where('id', Session::get('loginId'))->first();
    if (!$user || (int)$user->role !== 1) {
        return redirect()->back()->with('error', 'Unauthorized.');
    }

    $unlockReq = MoaUnlockRequest::with(['student'])->find($id);
    if (!$unlockReq) {
        return redirect()->back()->with('error', 'Request not found.');
    }

    $unlockReq->status = 'denied';
    $unlockReq->admin_notes = $request->input('admin_notes', 'Denied by coordinator.');
    $unlockReq->processed_by = $user->full_name;
    $unlockReq->save();

    AuditLogger::log(
        'MOA Lock',
        'Deny Unlock',
        'Denied MOA unlock request for student: ' . ($unlockReq->student ? $unlockReq->student->full_name : 'ID ' . $unlockReq->student_id),
        Session::get('loginId') ?? null,
        ['request_id' => $unlockReq->id]
    );

    return redirect()->back()->with('success', 'Unlock request denied.');
}

public function toggleInhouse(Request $request)
{
    $user = User::where('id', Session::get('loginId'))->first();
    if (!$user || (int) $user->role !== 0) {
        return redirect()->back()->with('error', 'Unauthorized.');
    }

    $student = Student::where('user_id', $user->id)->first();
    if (!$student) {
        return redirect()->back()->with('error', 'Student profile not found.');
    }

    $targetStatus = $request->has('is_inhouse') ? (bool) $request->input('is_inhouse') : !$student->is_inhouse_ojt;
    $student->is_inhouse_ojt = $targetStatus;
    $student->save();

    AuditLogger::log(
        'MOA Mode',
        'Toggle In-House OJT',
        ($targetStatus ? 'Student declared School In-House OJT mode' : 'Student switched to External MOA mode'),
        $user->id
    );

    $msg = $targetStatus 
        ? 'Switched to School In-House OJT mode. External MOA requirement is waived and requirement slots are unlocked!' 
        : 'Switched to External MOA mode.';

    return redirect()->back()->with('success', $msg);
}
}
