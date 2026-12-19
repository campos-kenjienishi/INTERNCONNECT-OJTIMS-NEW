<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Log;

class CoordinatorGuidanceSync
{
    public function batch(int $afterId, ?int $throughId, StudentGuidanceSync $profiles, GuidanceApiService $api): array
    {
        $throughId ??= (int) User::where('role', 0)->max('id');
        $query = User::where('role', 0)->where('id', '<=', $throughId);
        $total = (clone $query)->count();
        $students = (clone $query)->where('id', '>', $afterId)->orderBy('id')->limit(2)->get();
        $summary = [
            'total_students' => $total, 'processed' => 0, 'profiles_updated' => 0,
            'profiles_unchanged' => 0, 'profiles_failed' => 0, 'fields_updated' => 0,
            'profiles_with_skipped_fields' => 0, 'details' => [],
        ];

        foreach ($students as $student) {
            $summary['processed']++;
            try {
                $result = $profiles->sync($student, $api);
                if (!$result['success']) {
                    $summary['profiles_failed']++;
                    $summary['details'][] = ['label' => $student->full_name ?: 'Student ' . $student->id, 'value' => $result['message']];
                    continue;
                }
                $changed = count($result['data']['changed_fields']);
                $summary[$changed ? 'profiles_updated' : 'profiles_unchanged']++;
                $summary['fields_updated'] += $changed;
                $skipped = $result['data']['skipped_fields'];
                if ($skipped) $summary['profiles_with_skipped_fields']++;
                foreach ($skipped as $field) {
                    $summary['details'][] = [
                        'label' => ($student->full_name ?: 'Student ' . $student->id) . ' — ' . $field['label'],
                        'value' => $field['value'],
                    ];
                }
            } catch (\Throwable $exception) {
                Log::warning('Coordinator GuiSIS sync could not update student', ['user_id' => $student->id]);
                $summary['profiles_failed']++;
                $summary['details'][] = [
                    'label' => $student->full_name ?: 'Student ' . $student->id,
                    'value' => 'Profile sync could not complete. Check that the local student profile exists, then retry. Any failed save was rolled back for this student.',
                ];
            }
        }

        $nextId = $students->last()?->id ?? $afterId;
        return [
            'success' => true, 'summary' => $summary,
            'through_id' => $throughId, 'next_after_id' => $nextId,
            'has_more' => (clone $query)->where('id', '>', $nextId)->exists(),
        ];
    }
}
