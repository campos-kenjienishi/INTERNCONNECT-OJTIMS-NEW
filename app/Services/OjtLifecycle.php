<?php

namespace App\Services;

use App\Models\AcademicPeriod;
use App\Models\CompletionCertificate;
use App\Models\FileRequirement;
use App\Models\OjtEvaluationRequest;
use App\Models\Student;
use Illuminate\Support\Facades\Schema;

class OjtLifecycle
{
    public function firstWorkflowPeriod(): AcademicPeriod
    {
        return new AcademicPeriod(config('ojt.first_full_workflow_period', [
            'year_start' => 2026, 'year_end' => 2027, 'semester' => '2nd Sem',
        ]));
    }

    public function legacyCutoffSignature(): string
    {
        $period = $this->firstWorkflowPeriod();
        return $period->year_start . '-' . $period->year_end . '|' . $period->semester;
    }

    public function legacyReview(Student $student): array
    {
        if ($student->ojt_status !== Student::OJT_ONGOING) return ['eligible' => false, 'reason' => 'Only ongoing records can be classified as legacy inactive.'];
        if (!$student->user || (int) $student->user->role !== 0) return ['eligible' => false, 'reason' => 'Student account is unavailable.'];
        if (!$this->beforePeriod($student, $this->firstWorkflowPeriod())) {
            return ['eligible' => false, 'reason' => 'New-workflow batch, future cohort, or unknown OJT period. Do not mark legacy inactive.'];
        }
        return ['eligible' => true, 'reason' => 'Recorded OJT period is before the first full-workflow batch. Confirm this is an old, no-longer-ongoing record. This does not certify OJT completion.'];
    }

    public function ready(): bool
    {
        return Schema::hasColumns('students', ['ojt_status', 'ojt_period_start', 'ojt_period_end', 'ojt_semester', 'ojt_completed_at', 'ojt_completed_by']);
    }

    public function beforePeriod(Student $student, AcademicPeriod $period): bool
    {
        $start = (int) $student->ojt_period_start;
        if ($start < 2000 || $start > 2200 || (int) $student->ojt_period_end !== $start + 1) return false;
        if ($start !== $period->year_start) return $start < $period->year_start;
        $rank = ['1st Sem' => 1, '1st Semester' => 1, '2nd Sem' => 2, '2nd Semester' => 2, 'Summer' => 3, 'Summer Term' => 3];
        return isset($rank[$student->ojt_semester], $rank[$period->semester]) && $rank[$student->ojt_semester] < $rank[$period->semester];
    }

    public function review(Student $student, AcademicPeriod $period, bool $lock = false): array
    {
        if (!$this->beforePeriod($student, $period)) return ['eligible' => false, 'reason' => 'Current/future or unknown OJT period. Keep ongoing.'];
        if ($student->ojt_status !== Student::OJT_ONGOING) return ['eligible' => false, 'reason' => 'Already marked completed.'];
        if (!Schema::hasTable('completion_certificates')) return ['eligible' => false, 'reason' => 'Completion certificate records are unavailable.'];
        $certificates = CompletionCertificate::where('student_id', $student->id)->current()->orderByDesc('version')->orderByDesc('id');
        if ($lock) $certificates->lockForUpdate();
        $certificate = $certificates->first();
        if (!$certificate || (int) $certificate->student_user_id !== (int) $student->user_id || $certificate->status !== CompletionCertificate::APPROVED
            || !$certificate->coordinator_reviewed_at || !$certificate->coordinator_reviewed_by) {
            return ['eligible' => false, 'reason' => 'Latest COC is missing, pending, rejected, or not coordinator-approved.'];
        }
        if (!$student->user || (int) $student->user->role !== 0) return ['eligible' => false, 'reason' => 'Student account is unavailable.'];
        if (!Schema::hasTable('file_requirements')) return ['eligible' => false, 'reason' => 'Requirement records are unavailable.'];
        $requirements = FileRequirement::forUser($student->user)->where(function ($query) {
            $query->whereNull('status')->orWhere('status', '!=', 1);
        });
        if ($lock) $requirements->lockForUpdate();
        if ($requirements->get()->isNotEmpty()) return ['eligible' => false, 'reason' => 'Submitted requirements still need approval or correction.'];
        if (!Schema::hasTable('ojt_evaluation_requests') || !Schema::hasTable('ojt_evaluations')) return ['eligible' => false, 'reason' => 'Evaluation records are unavailable.'];
        $requests = OjtEvaluationRequest::where('student_id', $student->user_id)->where(function ($query) {
            $query->whereNull('status')->orWhere('status', '!=', 'cancelled');
        })->orderByDesc('id');
        if ($lock) $requests->lockForUpdate();
        $request = $requests->first();
        if (!$request || $request->status !== 'submitted') return ['eligible' => false, 'reason' => 'Supervisor evaluation is missing or still pending.'];
        $evaluations = $request->evaluation()->orderByDesc('id');
        if ($lock) $evaluations->lockForUpdate();
        $evaluation = $evaluations->first();
        if (!$evaluation?->released_to_student_at) return ['eligible' => false, 'reason' => 'Evaluation still needs professor release.'];
        return ['eligible' => true, 'reason' => 'Approved COC, no outstanding submitted requirements, and released evaluation. Confirm all OJT obligations are complete.', 'certificate_id' => $certificate->id];
    }
}
