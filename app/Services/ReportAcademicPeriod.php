<?php

namespace App\Services;

use App\Models\AcademicPeriod;
use App\Models\Classes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class ReportAcademicPeriod
{
    public function defaults(): array
    {
        $period = Schema::hasTable('academic_periods')
            ? AcademicPeriod::where('is_default', true)->where('is_open', true)->first() : null;

        return [
            'school_year' => $period ? $period->year_start . '-' . $period->year_end : '',
            'semester' => $this->semester($period?->semester),
        ];
    }

    public function semester(?string $semester): string
    {
        return match (strtolower(trim((string) $semester))) {
            '1st sem', '1st semester' => '1st Semester',
            '2nd sem', '2nd semester' => '2nd Semester',
            'summer', 'summer term' => 'Summer Term',
            default => '',
        };
    }

    public function students(Collection $students, string $schoolYear, string $semester): Collection
    {
        $classIds = $students->map(fn ($student) => $student->studentInfo?->class_id)->filter()->unique();
        $classes = Schema::hasTable('classes')
            ? Classes::whereIn('id', $classIds)->get()->keyBy('id') : collect();

        return $students->filter(function ($student) use ($schoolYear, $semester, $classes) {
            $info = $student->studentInfo;
            if (!$info) {
                return false;
            }
            $class = $classes->get($info->class_id);
            $hasCohort = $info->ojt_period_start && $info->ojt_period_end;
            $hasClassPeriod = $class && $class->school_year_start && $class->school_year_end;
            if ($hasCohort) {
                $recordYear = $info->ojt_period_start.'-'.$info->ojt_period_end;
                $recordSemester = $this->semester($info->ojt_semester);
                if ($recordSemester === '' && $hasClassPeriod
                    && $class->school_year_start.'-'.$class->school_year_end === $recordYear) {
                    $recordSemester = $this->semester($class->semester);
                }
            } elseif ($hasClassPeriod) {
                $recordYear = $class->school_year_start.'-'.$class->school_year_end;
                $recordSemester = $this->semester($class->semester);
            } else {
                $recordYear = $info->school_year_start.'-'.$info->school_year_end;
                $recordSemester = $this->semester($info->semester);
            }
            return ($schoolYear === '' || $recordYear === $schoolYear)
                && ($semester === '' || $recordSemester === $semester);
        })->values();
    }
}
