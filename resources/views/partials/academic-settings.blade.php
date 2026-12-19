<link rel="stylesheet" href="{{ vasset('css/components/academic-settings.css') }}">
<section class="table-card academic-settings" id="academic-periods">
    <div class="table-card-header">
        <div class="table-card-header-left">
            <div class="header-icon"><i class="fa fa-calendar" aria-hidden="true"></i></div>
            <div><h2>School Year & Semester</h2><p>These values prefill onboarding and apply during student profile sync. Students can correct them before registering.</p></div>
        </div>
    </div>
    <div class="table-card-body">
        @if($errors->any())
            <div class="alert alert-danger" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif
        @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
        @if($rollover = session('academic_rollover_prompt'))
            <div class="academic-rollover-preview" role="region" aria-labelledby="rollover-preview-title">
                <h3 id="rollover-preview-title">Confirm school-year rollover</h3>
                <p>Moving from <strong>{{ $rollover['previous_label'] }}</strong> to <strong>{{ $rollover['year_start'] }}–{{ $rollover['year_start'] + 1 }} / {{ $rollover['semester'] }}</strong> will:</p>
                @if($rollover['review_changed'])<p role="alert"><strong>Please review again:</strong> the affected records or confirmation changed or expired. Nothing has been changed yet.</p>@endif
                <ul>
                    <li>Archive <strong>{{ $rollover['class_count'] }}</strong> active classes from older school years. Rosters and class records will remain.</li>
                    <li>Unlink <strong>{{ $rollover['moa_count'] }}</strong> prior-year student–MOA associations. MOA documents, companies, and submitted requirements will remain.</li>
                    <li>Keep current/future-year associations and links to current/future-year MOAs unchanged.</li>
                </ul>
                @if($rollover['skipped_classes'] || $rollover['skipped_links'])
                    <p><strong>Not changed:</strong> {{ $rollover['skipped_classes'] }} class(es) and {{ $rollover['skipped_links'] }} MOA link(s) have missing or inconsistent year information.</p>
                @endif
                @if(!$rollover['history_ready'])
                    <p class="alert alert-warning">Apply the academic-year rollover migration before confirming. Nothing has been changed yet.</p>
                @endif
                <p>No files will be deleted. The original associations will be recorded in rollover history before unlinking.</p>
                <form method="POST" action="{{ route('academic-periods.store') }}" class="academic-rollover-confirm">
                    @csrf
                    <input type="hidden" name="year_start" value="{{ $rollover['year_start'] }}">
                    <input type="hidden" name="semester" value="{{ $rollover['semester'] }}">
                    <input type="hidden" name="rollover_token" value="{{ $rollover['token'] }}">
                    <label class="academic-settings-checkbox"><input type="checkbox" name="rollover_confirmed" value="1" required><span>I reviewed these changes and confirm the school-year rollover.</span></label>
                    <div class="academic-rollover-actions">
                        <a href="{{ url('/maintenance') }}" class="btn btn-outline-secondary">Cancel</a>
                        <button type="submit" class="btn btn-danger" @disabled(!$rollover['history_ready'])>Confirm & Save Settings</button>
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
                    <button class="btn btn-success" type="submit"><i class="fa fa-save" aria-hidden="true"></i> Save Settings</button>
                </div>
            </form>
        @endif
    </div>
</section>
<script src="{{ vasset('js/coordinator/academic-settings.js') }}" defer></script>
