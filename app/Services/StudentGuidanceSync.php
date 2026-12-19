<?php

namespace App\Services;

use App\Helpers\AuditLogger;
use App\Models\Student;
use App\Models\User;
use App\Models\AcademicPeriod;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class StudentGuidanceSync
{
    public function sync(User $user, GuidanceApiService $api): array
    {
        $student = Student::where('user_id', $user->id)->firstOrFail();
        $profile = $api->getStudentByNumber($student->studentNum);
        if (!$profile) {
            return ['success' => false, 'message' => 'GuiSIS did not return a fresh profile. No changes were made. Please retry or contact the coordinator.'];
        }
        $number = $profile['studentNumber'] ?? $profile['student_number'] ?? $profile['studentNum'] ?? '';
        $uuid = $profile['idpUuid'] ?? $profile['idp_uuid'] ?? null;
        if ($number !== $student->studentNum || ($uuid && $user->idp_user_id && strcasecmp($uuid, $user->idp_user_id) !== 0)) {
            return ['success' => false, 'message' => 'The returned GuiSIS identity does not match your account. No changes were made. Contact the coordinator.'];
        }
        $before = $this->values($user, $student);
        $skipped = [];
        $resolution = app(OfficialProgramResolver::class)->resolve($profile);
        if ($resolution['status'] === 'matched') {
            $official = $resolution['course']->course;
            if ($student->class_id && $student->course !== $official) {
                $skipped[] = ['label' => 'Program', 'value' => 'A class is assigned. The coordinator must review the program and class together.'];
            } else {
                $student->course = $official;
            }
        } else {
            $skipped[] = ['label' => 'Program', 'value' => $resolution['message']];
        }
        foreach (['first_name' => ['firstName', 'first_name'], 'middle_name' => ['middleName', 'middle_name'], 'last_name' => ['lastName', 'last_name'], 'suffix' => ['suffixName', 'suffix_name', 'suffix']] as $field => $keys) {
            foreach ($keys as $key) {
                if (isset($profile[$key]) && is_string($profile[$key]) && ($profile[$key] !== '' || in_array($field, ['middle_name', 'suffix'], true))) {
                    $user->{$field} = $profile[$key];
                    break;
                }
            }
        }
        $user->full_name = trim($user->first_name . ' ' . $user->last_name);
        $section = $this->yearAndSection($profile);
        if ($section !== null) {
            if ($student->class_id && $student->year_and_section !== $section) {
                $skipped[] = ['label' => 'Class Assignment', 'value' => 'Year & Section updated from GuiSIS. Your existing class membership and history were kept, not transferred. Check the Class page and choose the correct class, or ask the coordinator for help.'];
            }
            $student->year_and_section = $section;
        } else {
            $skipped[] = ['label' => 'Year & Section', 'value' => 'GuiSIS did not return a valid year and section. The existing value was retained.'];
        }
        $mobile = $profile['mobileNumber'] ?? $profile['mobile_number'] ?? $profile['contactNumber'] ?? $profile['contact_number'] ?? null;
        if (is_string($mobile) && $mobile !== '') {
            $student->contact_number = $mobile;
        }
        $personal = $api->getPersonalInfo($student->studentNum);
        $dob = $personal['dateOfBirth'] ?? $profile['dateOfBirth'] ?? $profile['date_of_birth'] ?? null;
        if ($dob) {
            try {
                $date = Carbon::parse($dob);
                if ($date->isFuture()) {
                    throw new \InvalidArgumentException();
                }
                $student->date_of_birth = $date->format('Y-m-d');
            } catch (\Throwable $exception) {
                $skipped[] = ['label' => 'Date of Birth', 'value' => 'GuiSIS returned an invalid or future date; retained the existing value.'];
            }
        }
        $addresses = $api->getAddresses($student->studentNum);
        $address = is_array($addresses) ? reset($addresses) : null;
        if (is_array($address)) {
            $parts = [];
            foreach (['streetDetail', 'barangay', 'city', 'province', 'region'] as $key) {
                $part = $address[$key] ?? ($key === 'streetDetail' ? ($address['street'] ?? null) : null);
                $part = is_array($part) ? ($part['name'] ?? null) : $part;
                if (is_string($part) && trim($part) !== '') {
                    $parts[] = trim($part);
                }
            }
            if ($parts) {
                $student->address = implode(', ', $parts);
            }
        }
        $changed = [];
        $unchanged = [];
        DB::transaction(function () use ($user, $student, $before, &$changed, &$unchanged, &$skipped) {
            $periods = Schema::hasTable('academic_periods')
                ? AcademicPeriod::where('is_default', true)->where('is_open', true)->lockForUpdate()->get() : collect();
            $period = $periods->count() === 1 ? $periods->first() : null;
            if ($period && $period->year_start >= 2000 && $period->year_start <= 2200 && $period->year_end === $period->year_start + 1 && in_array($period->semester, ['1st Sem', '2nd Sem', 'Summer'], true)) {
                if (Schema::hasColumns('students', ['ojt_period_start', 'ojt_period_end', 'ojt_semester'])
                    && !$student->ojt_period_start && !$student->ojt_period_end
                    && (int) $student->school_year_start >= 2000
                    && (int) $student->school_year_end === (int) $student->school_year_start + 1) {
                    $student->ojt_period_start = $student->school_year_start;
                    $student->ojt_period_end = $student->school_year_end;
                    $student->ojt_semester = $student->semester;
                }
                $student->school_year_start = $period->year_start;
                $student->school_year_end = $period->year_end;
                $student->semester = $period->semester;
                $student->academic_period_id = $period->id;
            } else {
                $period = null;
                foreach (['Academic Year', 'Semester'] as $label) {
                    $skipped[] = ['label' => $label, 'value' => 'No single valid, open default academic period is set in Maintenance. Existing value retained; contact the coordinator.'];
                }
            }
            $skippedLabels = array_column($skipped, 'label');
            foreach ($this->values($user, $student) as $label => $value) {
                if (in_array($label, $skippedLabels, true)) {
                    continue;
                }
                $source = in_array($label, ['Academic Year', 'Semester'], true) ? 'InternConnect Maintenance' : 'GuiSIS';
                if ((string) $before[$label] !== (string) $value) {
                    $changed[] = ['label' => $label, 'value' => $value, 'source' => $source];
                } else {
                    $unchanged[] = ['label' => $label, 'value' => $value ?: 'Not provided', 'source' => $source];
                }
            }
            $user->save();
            $student->save();
            $periodNote = $period ? 'Academic period: ' . ($before['Academic Year'] ?: 'Not provided') . ' / ' . ($before['Semester'] ?: 'Not provided') . ' to ' . $period->label . '.' : 'Academic period retained: no valid open default.';
            AuditLogger::log('Student Profile', 'sync', 'Profile sync: ' . count($changed) . ' fields changed. ' . $periodNote, $user->id);
        });
        return ['success' => true, 'message' => $changed ? count($changed) . ' field(s) updated using GuiSIS and InternConnect Maintenance.' : 'No profile values changed. Review unchanged and skipped fields below.',
            'data' => ['changed_fields' => $changed, 'unchanged_fields' => $unchanged, 'skipped_fields' => $skipped]];
    }

    private function yearAndSection(array $profile): ?string
    {
        $year = $profile['yearLevel'] ?? $profile['year_level'] ?? null;
        $section = $profile['section'] ?? null;
        $value = (is_int($year) || is_string($year)) && (is_int($section) || is_string($section))
            ? trim((string) $year) . '-' . trim((string) $section)
            : ($profile['year_and_section'] ?? $profile['year_section'] ?? null);
        if (!is_string($value) || !preg_match('/^([1-9][0-9]*)\s*[-–—]\s*([A-Za-z0-9]+)$/u', trim($value), $parts)) {
            return null;
        }
        return $parts[1] . '-' . $parts[2];
    }

    private function values(User $user, Student $student): array
    {
        return ['Full Name' => $user->full_name, 'Middle Name' => $user->middle_name, 'Suffix' => $user->suffix,
            'Student Number' => $student->studentNum, 'Program' => $student->course, 'Year & Section' => $student->year_and_section,
            'Contact Number' => $student->contact_number, 'Date of Birth' => $student->date_of_birth, 'Home Address' => $student->address,
            'Academic Year' => $student->school_year_start && $student->school_year_end ? $student->school_year_start . '–' . $student->school_year_end : null,
            'Semester' => $student->semester];
    }
}
