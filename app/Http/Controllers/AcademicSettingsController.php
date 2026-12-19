<?php

namespace App\Http\Controllers;

use App\Helpers\AuditLogger;
use App\Models\AcademicPeriod;
use App\Services\AcademicYearRollover;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;

class AcademicSettingsController extends Controller
{
    public function savePeriod(Request $request, AcademicYearRollover $rollover)
    {
        $data = $request->validate([
            'year_start' => ['required', 'integer', 'between:2000,2200'],
            'semester' => ['required', Rule::in(['1st Sem', '2nd Sem', 'Summer'])],
            'rollover_token' => ['nullable', 'string', 'max:64'],
            'review_previous_year_records' => ['sometimes', 'accepted'],
        ]);
        $data['year_end'] = (int) $data['year_start'] + 1;
        $data['is_open'] = true;
        $data['is_default'] = true;
        $result = DB::transaction(function () use ($data, $request, $rollover) {
            AcademicPeriod::query()->orderBy('id')->lockForUpdate()->get();
            $previousPeriod = AcademicPeriod::where('is_default', true)->first();
            $previous = $previousPeriod?->label;
            $pending = $request->session()->get('academic_rollover_pending', []);
            if (($request->filled('rollover_token') || $request->boolean('rollover_confirmed'))
                && (!$previousPeriod || ($pending['previous_period_id'] ?? null) !== $previousPeriod->id
                    || ($pending['previous_year'] ?? null) !== $previousPeriod->year_start
                    || ($pending['target_year'] ?? null) !== (int) $data['year_start']
                    || ($pending['target_semester'] ?? null) !== $data['semester']
                    || ($pending['review_previous_year_records'] ?? false) !== $request->boolean('review_previous_year_records')
                    || ($pending['actor_id'] ?? null) !== $request->session()->get('loginId'))) {
                return ['stale' => true];
            }
            $impact = null;
            $reviewExistingYear = $request->boolean('review_previous_year_records') && $previousPeriod
                && (int) $data['year_start'] === $previousPeriod->year_start && $data['semester'] === $previousPeriod->semester;
            if ($request->boolean('review_previous_year_records') && !$reviewExistingYear) {
                return ['stale' => true];
            }
            if ($previousPeriod && ((int) $data['year_start'] > $previousPeriod->year_start || $reviewExistingYear)) {
                $impact = $rollover->preview((int) $data['year_start']);
                if ($impact['classes'] || $impact['links'] || $impact['skipped_classes'] || $impact['skipped_links'] || $impact['protected_classes'] || $impact['protected_links']) {
                    $fingerprint = hash('sha256', json_encode([$previousPeriod->id, $previousPeriod->year_start, $data['year_start'], $data['semester'], $reviewExistingYear, $impact], JSON_THROW_ON_ERROR));
                    $confirmed = $request->boolean('rollover_confirmed') && isset($pending['token'], $pending['fingerprint'], $pending['expires_at'])
                        && $pending['expires_at'] >= now()->timestamp && $pending['fingerprint'] === $fingerprint
                        && hash_equals($pending['token'], (string) $request->input('rollover_token', ''));
                    if (!$confirmed) {
                        $token = Str::random(40);
                        $request->session()->put('academic_rollover_pending', ['token' => $token, 'fingerprint' => $fingerprint, 'expires_at' => now()->addMinutes(10)->timestamp,
                            'previous_period_id' => $previousPeriod->id, 'previous_year' => $previousPeriod->year_start,
                            'target_year' => (int) $data['year_start'], 'target_semester' => $data['semester'], 'review_previous_year_records' => $reviewExistingYear, 'actor_id' => $request->session()->get('loginId')]);
                        return ['preview' => ['year_start' => (int) $data['year_start'], 'semester' => $data['semester'], 'token' => $token,
                            'previous_label' => $previous, 'review_previous_year_records' => $reviewExistingYear, 'review_changed' => $request->filled('rollover_token') || $request->boolean('rollover_confirmed'),
                            'class_count' => count($impact['classes']), 'moa_count' => count($impact['links']),
                            'skipped_classes' => $impact['skipped_classes'], 'skipped_links' => $impact['skipped_links'], 'history_ready' => $impact['history_ready'],
                            'lifecycle_ready' => $impact['lifecycle_ready'], 'protected_classes' => $impact['protected_classes'], 'protected_links' => $impact['protected_links']]];
                    }
                    $rollover->apply($impact, $previousPeriod->year_start, (int) $data['year_start'], $data['semester'], $request->session()->get('loginId'));
                }
            }
            AcademicPeriod::query()->update(['is_default' => false]);
            $record = AcademicPeriod::firstOrNew(['year_start' => $data['year_start'], 'semester' => $data['semester']]);
            $record->fill($data)->save();
            $rolloverNote = $impact ? ' Archived classes: ' . count($impact['classes']) . '; unlinked MOA associations: ' . count($impact['links']) . '.' : '';
            AuditLogger::log('Maintenance', 'update', 'Academic settings: ' . ($previous ?? 'Not configured') . ' to ' . $record->label . $rolloverNote);
            return ['saved' => true, 'classes' => $impact ? count($impact['classes']) : 0, 'links' => $impact ? count($impact['links']) : 0];
        });
        if (isset($result['stale'])) {
            $request->session()->forget(['academic_rollover_pending', 'academic_rollover_prompt']);
            return redirect(url('/maintenance') . '#academic-periods')->withInput($request->only(['year_start', 'semester']))->withErrors(['year_start' => 'Academic settings changed or this confirmation is no longer valid. Review the current settings and save again.']);
        }
        if (isset($result['preview'])) {
            return redirect(url('/maintenance') . '#academic-periods')->withInput($request->only(['year_start', 'semester']))->with('academic_rollover_prompt', $result['preview']);
        }
        $request->session()->forget(['academic_rollover_pending', 'academic_rollover_prompt']);
        return redirect(url('/maintenance') . '#academic-periods')->with('success', 'School year and semester saved. Archived ' . $result['classes'] . ' older class(es) and unlinked ' . $result['links'] . ' older MOA association(s). Documents and history were preserved.');
    }

}
