<link rel="stylesheet" href="{{ vasset('css/components/academic-settings.css') }}">
<section class="table-card academic-settings" id="academic-periods">
    <div class="table-card-header">
        <div class="table-card-header-left">
            <div class="header-icon"><i class="fa fa-calendar" aria-hidden="true"></i></div>
            <div><h2>School Year & Semester</h2><p>These values prefill onboarding, student report filters, and student profile sync. Students can correct them before registering.</p></div>
        </div>
    </div>
    <div class="table-card-body">
        @if($errors->any())
            <div class="alert alert-danger" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif
        @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
        @if($rollover = session('academic_rollover_prompt'))
            <div class="academic-rollover-preview" role="region" aria-labelledby="rollover-preview-title">
                <div class="academic-review-heading">
                    <span class="academic-review-icon"><i class="fa fa-shield-alt" aria-hidden="true"></i></span>
                    <div>
                        <span class="academic-eyebrow">Review before continuing</span>
                        <h3 id="rollover-preview-title">{{ ($rollover['review_previous_year_records'] ?? false) ? 'Review older records for the current school year' : 'Confirm school-year rollover' }}</h3>
                        <span class="academic-period-badge">{{ $rollover['year_start'] }}–{{ $rollover['year_start'] + 1 }} / {{ $rollover['semester'] }}</span>
                    </div>
                </div>
                @if($rollover['review_changed'])<p role="alert"><strong>Please review again:</strong> the affected records or confirmation changed or expired. Nothing has been changed yet.</p>@endif
                <div class="academic-impact-grid">
                    <div class="academic-impact-card">
                        <i class="fa fa-archive" aria-hidden="true"></i>
                        <strong>{{ $rollover['class_count'] }}</strong><span>Classes to archive</span>
                        <small>Older school years only. Rosters and class records remain.</small>
                    </div>
                    <div class="academic-impact-card">
                        <i class="fa fa-unlink" aria-hidden="true"></i>
                        <strong>{{ $rollover['moa_count'] }}</strong><span>MOA links to remove</span>
                        <small>Prior-year associations only. Documents and submissions remain.</small>
                    </div>
                </div>
                <p class="academic-preserved"><i class="fa fa-check-circle" aria-hidden="true"></i> Current/future-year associations and links to current/future-year MOAs stay unchanged.</p>
                <p class="academic-preserved"><i class="fa fa-user-shield" aria-hidden="true"></i> {{ $rollover['protected_classes'] ?? 0 }} class(es) and {{ $rollover['protected_links'] ?? 0 }} MOA link(s) are protected because OJT is still ongoing or completion has not been confirmed.</p>
                @if(!($rollover['lifecycle_ready'] ?? false))
                    <p class="academic-skipped">Apply the OJT lifecycle migration before any older class or MOA-link cleanup. Until then, these records remain protected.</p>
                @endif
                @if($rollover['skipped_classes'] || $rollover['skipped_links'])
                    <p class="academic-skipped"><i class="fa fa-info-circle" aria-hidden="true"></i> <strong>Not changed:</strong> {{ $rollover['skipped_classes'] }} class(es) and {{ $rollover['skipped_links'] }} MOA link(s) have missing or inconsistent year information.</p>
                @endif
                @if(!$rollover['history_ready'])
                    <p class="alert alert-warning">Apply the academic-year rollover migration before confirming. Nothing has been changed yet.</p>
                @endif
                <p class="academic-safety-note">No files will be deleted. The original associations will be recorded in rollover history before unlinking.</p>
                <form method="POST" action="{{ route('academic-periods.store') }}" class="academic-rollover-confirm">
                    @csrf
                    <input type="hidden" name="year_start" value="{{ $rollover['year_start'] }}">
                    <input type="hidden" name="semester" value="{{ $rollover['semester'] }}">
                    <input type="hidden" name="rollover_token" value="{{ $rollover['token'] }}">
                    @if($rollover['review_previous_year_records'] ?? false)
                        <input type="hidden" name="review_previous_year_records" value="1">
                    @endif
                    <label class="academic-settings-checkbox"><input type="checkbox" name="rollover_confirmed" value="1" required><span>I reviewed these changes and confirm the school-year rollover.</span></label>
                    <div class="academic-rollover-actions">
                    <a href="{{ url('/maintenance') }}" class="btn btn-outline-secondary academic-button academic-button-secondary">Cancel</a>
                        <button type="submit" class="btn btn-danger academic-button academic-button-danger" @disabled(!$rollover['history_ready'])><i class="fa fa-check" aria-hidden="true"></i> Confirm & Save Settings</button>
                    </div>
                </form>
            </div>
        @endif
        @if(!$academicSettingsReady)
            <div class="alert alert-warning">Apply the academic settings migration before saving the school year and semester.</div>
        @else
            <form method="POST" action="{{ route('academic-periods.store') }}" class="academic-settings-form">
                @csrf
                <div class="academic-settings-field">
                    <label for="current-period-start">School Year *</label>
                    <div class="academic-year-inputs">
                        <input class="form-control" id="current-period-start" type="number" name="year_start" required min="2000" max="2200" placeholder="Start year" value="{{ old('year_start', $academicPeriod?->year_start) }}" aria-label="School year start">
                        <span aria-hidden="true">–</span>
                        <input class="form-control" id="current-period-end" type="number" value="{{ old('year_start') ? (int) old('year_start') + 1 : $academicPeriod?->year_end }}" readonly aria-label="School year end">
                    </div>
                    <small>The ending year is automatically the next year.</small>
                </div>
                <div class="academic-settings-field">
                    <label for="current-period-semester">Semester *</label>
                    <select class="form-control" id="current-period-semester" name="semester" required>
                        <option value="">Choose a semester</option>
                        @foreach(['1st Sem', '2nd Sem', 'Summer'] as $semester)<option {{ old('semester', $academicPeriod?->semester) === $semester ? 'selected' : '' }}>{{ $semester }}</option>@endforeach
                    </select>
                </div>
                <div class="academic-form-footer">
                    <small>Semester changes only update the default. Moving to a newer school year previews older class archives and MOA unlinking for confirmation.</small>
                    <button class="btn btn-success academic-button" type="submit"><i class="fa fa-save" aria-hidden="true"></i> Save Settings</button>
                </div>
            </form>
            <div class="academic-cleanup-form">
                <div class="academic-cleanup-content"><span class="academic-cleanup-icon"><i class="fa fa-user-check" aria-hidden="true"></i></span><div><h3>OJT completion review</h3><p>A new semester does not mean OJT is finished. Review prior-period students with approved COCs before marking their OJT completed. Login access is kept.</p></div></div>
                <div class="d-flex flex-wrap gap-2">
                    <a class="btn btn-outline-secondary academic-button academic-button-review" href="{{ route('ojt-completion.index') }}">Review OJT Completion</a>
                    <a class="btn btn-outline-secondary academic-button academic-button-review" href="{{ route('ojt-completion.index', ['review' => 'legacy']) }}">Review Legacy Students</a>
                </div>
            </div>
            @if($academicPeriod)
                <form method="POST" action="{{ route('academic-periods.store') }}" class="academic-settings-form academic-cleanup-form">
                    @csrf
                    <input type="hidden" name="year_start" value="{{ $academicPeriod->year_start }}">
                    <input type="hidden" name="semester" value="{{ $academicPeriod->semester }}">
                    <input type="hidden" name="review_previous_year_records" value="1">
                    <div class="academic-cleanup-content">
                        <span class="academic-cleanup-icon"><i class="fa fa-history" aria-hidden="true"></i></span>
                        <div><h3>Previous-year cleanup</h3><p>Already saved the current year? Review older classes and MOA links without changing the period. Nothing changes until you confirm.</p></div>
                    </div>
                    <button class="btn btn-outline-danger academic-button academic-button-review" type="submit"><i class="fa fa-search" aria-hidden="true"></i> Review Previous-Year Records</button>
                </form>
            @endif
        @endif
    </div>
</section>
<script src="{{ vasset('js/coordinator/academic-settings.js') }}" defer></script>
