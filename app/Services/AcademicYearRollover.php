<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class AcademicYearRollover
{
    public function preview(int $targetYear): array
    {
        $classes = [];
        $links = [];
        $skippedClasses = 0;
        $skippedLinks = 0;
        $lifecycleReady = app(OjtLifecycle::class)->ready();
        $protectedClasses = 0;
        $protectedLinks = 0;
        $ongoingClassIds = $lifecycleReady ? DB::table('students')->where(function ($query) {
            $query->whereNull('ojt_status')->orWhereNotIn('ojt_status', ['completed', 'legacy_inactive']);
        })->whereNotNull('class_id')->pluck('class_id')->all() : [];
        if (Schema::hasTable('classes')) {
            $columns = Schema::getColumnListing('classes');
            if (count(array_intersect(['school_year_start', 'school_year_end', 'archived_at'], $columns)) === 3) {
                $rows = DB::table('classes')->whereNull('archived_at')->orderBy('id')->lockForUpdate()->get(['id', 'school_year_start', 'school_year_end', 'archived_at']);
                foreach ($rows as $row) {
                    $year = $this->validYear($row->school_year_start, $row->school_year_end);
                    if ($year === null) {
                        $skippedClasses++;
                    } elseif ($year < $targetYear) {
                        if (!$lifecycleReady || in_array($row->id, $ongoingClassIds)) {
                            $protectedClasses++;
                        } else {
                            $classes[] = (array) $row;
                        }
                    }
                }
            } else {
                $skippedClasses = DB::table('classes')->count();
            }
        }
        if (Schema::hasTable('company_student')) {
            if (Schema::hasTable('students') && Schema::hasTable('companies')
                && Schema::hasColumn('students', 'school_year_start') && Schema::hasColumn('students', 'school_year_end')) {
                $query = DB::table('company_student as link')->join('students as student', 'student.id', '=', 'link.student_id')
                    ->join('companies as company', 'company.id', '=', 'link.company_id')
                    ->select('link.*')
                    ->orderBy('link.id');
                $query->addSelect($lifecycleReady
                    ? ['student.ojt_period_start as student_year_start', 'student.ojt_period_end as student_year_end']
                    : ['student.school_year_start as student_year_start', 'student.school_year_end as student_year_end']);
                if (Schema::hasColumn('companies', 'school_year')) {
                    $query->addSelect('company.school_year as moa_school_year');
                }
                if ($lifecycleReady) $query->addSelect('student.ojt_status');
                foreach ($query->lockForUpdate()->get() as $row) {
                    if ($lifecycleReady && $row->ojt_status === 'legacy_inactive') {
                        $links[] = (array) $row;
                        continue;
                    }
                    $year = $this->validYear($row->student_year_start, $row->student_year_end);
                    if ($year === null) {
                        $skippedLinks++;
                        continue;
                    }
                    if ($year >= $targetYear) {
                        continue;
                    }
                    $moaYear = trim((string) ($row->moa_school_year ?? ''));
                    if ($moaYear !== '') {
                        if (!preg_match('/^(\d{4})\s*[-–—\/]\s*(\d{4})$/u', $moaYear, $parts)
                            || $this->validYear($parts[1], $parts[2]) === null) {
                            $skippedLinks++;
                            continue;
                        }
                        if ((int) $parts[1] >= $targetYear) {
                            continue;
                        }
                    }
                    if (!$lifecycleReady || $row->ojt_status !== 'completed') {
                        $protectedLinks++;
                        continue;
                    }
                    $links[] = (array) $row;
                }
            } else {
                $skippedLinks = DB::table('company_student')->count();
            }
        }
        return ['classes' => $classes, 'links' => $links, 'skipped_classes' => $skippedClasses,
            'skipped_links' => $skippedLinks, 'history_ready' => Schema::hasTable('academic_year_rollovers'),
            'lifecycle_ready' => $lifecycleReady, 'protected_classes' => $protectedClasses, 'protected_links' => $protectedLinks];
    }

    public function apply(array $impact, int $previousYear, int $targetYear, string $semester, ?int $actorId): void
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Academic-year rollover must run within the settings transaction.');
        }
        if (!$impact['history_ready']) {
            throw ValidationException::withMessages(['year_start' => 'Apply the academic-year rollover migration before confirming this change.']);
        }
        DB::table('academic_year_rollovers')->insert([
            'from_year_start' => $previousYear, 'to_year_start' => $targetYear, 'semester' => $semester,
            'coordinator_user_id' => $actorId, 'archived_class_count' => count($impact['classes']), 'unlinked_moa_count' => count($impact['links']),
            'snapshot' => json_encode($impact, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($impact['classes']) {
            DB::table('classes')->whereIn('id', array_column($impact['classes'], 'id'))->whereNull('archived_at')->update(['archived_at' => now()]);
        }
        if ($impact['links']) {
            $this->detachMoaLinks($impact['links']);
        }
    }

    private function detachMoaLinks(array $links): void
    {
        $removedNamesByStudent = collect();
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'full_name')) {
            $removedNamesByStudent = DB::table('students')->join('users', 'users.id', '=', 'students.user_id')
                ->whereIn('students.id', array_column($links, 'student_id'))->pluck('users.full_name', 'students.id');
        }
        DB::table('company_student')->whereIn('id', array_column($links, 'id'))->delete();
        if (!Schema::hasColumn('companies', 'student_names_display') || !Schema::hasTable('users')) {
            return;
        }
        foreach (array_unique(array_column($links, 'company_id')) as $companyId) {
            $removedNames = collect($links)->where('company_id', $companyId)->pluck('student_id')
                ->map(fn ($studentId) => $removedNamesByStudent->get($studentId))->filter();
            $company = DB::table('companies')->where('id', $companyId)->lockForUpdate()->first();
            if (!$company) {
                continue;
            }
            $remainingNames = DB::table('company_student as link')->join('students', 'students.id', '=', 'link.student_id')
                ->join('users', 'users.id', '=', 'students.user_id')->where('link.company_id', $companyId)->pluck('users.full_name');
            $manualNames = collect(explode(',', (string) $company->student_names_display))->map(fn ($name) => trim($name))
                ->reject(fn ($name) => $name === '' || $removedNames->contains($name));
            DB::table('companies')->where('id', $companyId)->update(['student_names_display' => $manualNames->merge($remainingNames)->filter()->unique()->implode(', ')]);
        }
    }

    private function validYear($start, $end): ?int
    {
        if (!preg_match('/^\d{4}$/', (string) $start) || !preg_match('/^\d{4}$/', (string) $end)) {
            return null;
        }
        $year = (int) $start;
        return $year >= 2000 && $year <= 2200 && (int) $end === $year + 1 ? $year : null;
    }
}
