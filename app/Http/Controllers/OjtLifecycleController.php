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
        $ready = $lifecycle->ready();
        $periods = \Illuminate\Support\Facades\Schema::hasTable('academic_periods')
            ? AcademicPeriod::where('is_default', true)->where('is_open', true)->get() : collect();
        $period = $periods->count() === 1 ? $periods->first() : null;
        $students = $ready && $period ? Student::with('user')->where('ojt_status', Student::OJT_ONGOING)->orderBy('id')->paginate(20) : null;
        $reviews = $students ? $students->getCollection()->mapWithKeys(fn ($student) => [$student->id => $lifecycle->review($student, $period)]) : collect();
        return view('ojtCoordinator.ojt-completion', compact('user', 'ready', 'period', 'students', 'reviews'));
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
