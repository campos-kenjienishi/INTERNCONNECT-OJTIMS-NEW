<?php

namespace App\Http\Controllers;

use App\Helpers\AuditLogger;
use App\Models\AcademicPeriod;
use App\Models\Student;
use App\Models\User;
use App\Services\OjtLifecycle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OjtLifecycleController extends Controller
{
    private function coordinator(): User
    {
        $user = User::find(session('loginId'));
        abort_unless($user && (int) $user->role === 1, 403);
        return $user;
    }

    public function index(Request $request, OjtLifecycle $lifecycle)
    {
        $user = $this->coordinator();
        $filters = $request->validate(['review' => ['nullable', 'in:completion,legacy']]);
        $legacyReview = ($filters['review'] ?? '') === 'legacy';
        $cutoff = $lifecycle->firstWorkflowPeriod();
        $cutoffSignature = $lifecycle->legacyCutoffSignature();
        $ready = $lifecycle->ready();
        $periods = \Illuminate\Support\Facades\Schema::hasTable('academic_periods')
            ? AcademicPeriod::where('is_default', true)->where('is_open', true)->get() : collect();
        $period = $periods->count() === 1 ? $periods->first() : null;
        $students = $ready && $period ? Student::with('user')->where('ojt_status', Student::OJT_ONGOING)->orderBy('id')->paginate(20) : null;
        if ($students) $students->withQueryString();
        $reviews = $students ? $students->getCollection()->mapWithKeys(fn ($student) => [$student->id => $legacyReview ? $lifecycle->legacyReview($student) : $lifecycle->review($student, $period)]) : collect();
        return view('ojtCoordinator.ojt-completion', compact('user', 'ready', 'period', 'students', 'reviews', 'legacyReview', 'cutoff', 'cutoffSignature'));
    }

    public function deactivateLegacy(Request $request, OjtLifecycle $lifecycle)
    {
        $actor = $this->coordinator();
        abort_unless($lifecycle->ready(), 503, 'Apply the OJT lifecycle migration first.');
        $data = $request->validate([
            'student_ids' => ['required', 'array', 'min:1', 'max:100'],
            'student_ids.*' => ['required', 'integer', 'distinct'],
            'confirmed' => ['required', 'accepted'],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
            'cutoff_signature' => ['required', \Illuminate\Validation\Rule::in([$lifecycle->legacyCutoffSignature()])],
        ]);
        DB::transaction(function () use ($data, $lifecycle, $actor) {
            $students = Student::with('user')->whereIn('id', $data['student_ids'])->orderBy('id')->lockForUpdate()->get();
            if ($students->count() !== count($data['student_ids'])) throw ValidationException::withMessages(['student_ids' => 'The selected students changed. Review the list again.']);
            foreach ($students as $student) {
                $review = $lifecycle->legacyReview($student);
                if (!$review['eligible']) throw ValidationException::withMessages(['student_ids' => 'A selected record is not eligible for legacy inactivity. No changes were saved.']);
                $student->ojt_status = Student::OJT_LEGACY_INACTIVE;
                $student->save();
                AuditLogger::log('OJT Lifecycle', 'Legacy Inactive', json_encode([
                    'student_id' => $student->id,
                    'from_status' => Student::OJT_ONGOING,
                    'to_status' => Student::OJT_LEGACY_INACTIVE,
                    'coordinator_id' => $actor->id,
                    'cutoff' => $data['cutoff_signature'],
                    'recorded_period' => [$student->ojt_period_start, $student->ojt_period_end, $student->ojt_semester],
                    'reason' => $data['reason'],
                    'account_access_unchanged' => true,
                ], JSON_THROW_ON_ERROR), $student->user_id);
            }
        });
        return redirect()->route('ojt-completion.index', ['review' => 'legacy'])->with('success', count($data['student_ids']) . ' old student record(s) marked Legacy Inactive. No completion claim was made; account access and records were preserved.');
    }

    public function complete(Request $request, OjtLifecycle $lifecycle)
    {
        $actor = $this->coordinator();
        abort_unless($lifecycle->ready(), 503, 'Apply the OJT lifecycle migration first.');
        $data = $request->validate([
            'academic_period_id' => ['required', 'integer'],
            'student_ids' => ['required', 'array', 'min:1', 'max:100'],
            'student_ids.*' => ['required', 'integer', 'distinct'],
            'confirmed' => ['required', 'accepted'],
        ]);
        DB::transaction(function () use ($data, $lifecycle, $actor) {
            $periods = AcademicPeriod::where('is_default', true)->where('is_open', true)->lockForUpdate()->get();
            if ($periods->count() !== 1 || $periods->first()->id !== (int) $data['academic_period_id']) {
                throw ValidationException::withMessages(['academic_period_id' => 'Academic settings changed. Review the current period before confirming.']);
            }
            $students = Student::with('user')->whereIn('id', $data['student_ids'])->orderBy('id')->lockForUpdate()->get();
            if ($students->count() !== count($data['student_ids'])) throw ValidationException::withMessages(['student_ids' => 'The selected students changed. Review the list again.']);
            foreach ($students as $student) {
                $review = $lifecycle->review($student, $periods->first(), true);
                if (!$review['eligible']) throw ValidationException::withMessages(['student_ids' => 'A selected student is no longer eligible. No completion changes were saved. Review the list again.']);
                $student->ojt_status = Student::OJT_COMPLETED;
                $student->ojt_completed_at = now();
                $student->ojt_completed_by = $actor->id;
                $student->save();
                AuditLogger::log('OJT Lifecycle', 'Complete', 'Coordinator confirmed OJT completion for student record ' . $student->id . '; approved COC ' . $review['certificate_id'] . '. Login access and records retained.', $student->user_id);
            }
        });
        return redirect()->route('ojt-completion.index')->with('success', count($data['student_ids']) . ' student(s) marked OJT Completed. Login access, class history, and documents were retained.');
    }
}
