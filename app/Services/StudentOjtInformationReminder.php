<?php

namespace App\Services;

use App\Models\Company;
use App\Models\OJTInformation;
use App\Models\User;
use Illuminate\Support\Collection;

class StudentOjtInformationReminder
{
    public function shouldRemind(User $user, ?Collection $studentCompanies = null): bool
    {
        if ((int) $user->role !== 0) {
            return false;
        }

        $student = $user->studentInfo;
        $studentNum = trim((string) $user->studentNum);
        if ($studentNum === '') {
            return false;
        }

        $information = OJTInformation::where('studentNum', $studentNum)->first();
        if (trim((string) $information?->company_name) !== '' && trim((string) $information?->company_address) !== '') {
            return false;
        }

        if ($studentCompanies !== null) {
            return $studentCompanies->contains(fn ($company) => trim((string) $company->file) !== '');
        }

        return Company::whereNotNull('file')->whereRaw('TRIM(file) <> ?', [''])
            ->where(function ($query) use ($student, $user) {
                if ($student) {
                    $query->whereHas('students', fn ($students) => $students->where('students.id', $student->id));
                }
                if (trim((string) $user->full_name) !== '') {
                    $query->orWhere(fn ($owned) => $owned->where('uploader_name', $user->full_name)->whereDoesntHave('students'));
                }
                if (!$student && trim((string) $user->full_name) === '') {
                    $query->whereRaw('1 = 0');
                }
            })->exists();
    }
}
