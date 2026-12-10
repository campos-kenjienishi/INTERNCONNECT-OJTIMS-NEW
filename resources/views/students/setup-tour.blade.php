@once
<link rel="stylesheet" href="{{ vasset('css/student/setup-tour.css') }}">
<div id="studentSetupGuide" data-student-id="{{ session('loginId') }}" data-base-url="{{ url('/') }}" data-login-key="{{ session('student_setup_guide_session', '') }}" data-welcome-eligible="{{ !empty($setupGuideFirstVisit) ? '1' : '0' }}" data-welcome-url="{{ route('student.setup-guide.welcome') }}" data-bud-base="{{ asset('images/mascot') }}/" data-csrf-token="{{ csrf_token() }}">
    <div class="setup-guide-layer" data-guide-layer hidden>
        <div class="setup-guide-shade" data-guide-shade="top"></div>
        <div class="setup-guide-shade" data-guide-shade="left"></div>
        <div class="setup-guide-shade" data-guide-shade="right"></div>
        <div class="setup-guide-shade" data-guide-shade="bottom"></div>
        <div class="setup-guide-spotlight" data-guide-spotlight hidden></div>
        <div class="setup-guide-center-block" data-guide-center-block hidden></div>
        <section class="setup-guide-panel" role="dialog" aria-modal="false" aria-labelledby="setupGuideTitle" aria-describedby="setupGuideDescription" tabindex="-1">
            <header class="setup-guide-header">
                <span class="setup-guide-brand">Intern<span>Connect</span> <small>BUD'S SETUP GUIDE</small></span>
                <div>
                    <button type="button" data-guide-action="minimize" aria-label="Minimize instructions" aria-expanded="true">−</button>
                    <button type="button" data-guide-action="pause" aria-label="Pause setup guide">×</button>
                </div>
            </header>
            <div class="setup-guide-body">
                <p class="setup-guide-eyebrow" data-guide-counter></p>
                <div class="setup-guide-progress" role="progressbar" aria-label="Guide progress" aria-valuemin="0" aria-valuemax="6" aria-valuenow="0"><span></span></div>
                <div class="setup-guide-bud-intro">
                    <img class="setup-guide-bud" src="{{ vasset('images/mascot/bud_waving.png') }}" alt="Bud, your OJT Buddy" data-guide-bud>
                    <div><span class="setup-guide-bud-label">BUD · YOUR OJT BUDDY</span><h2 id="setupGuideTitle"></h2></div>
                </div>
                <p class="setup-guide-bud-message" data-guide-bud-message></p>
                <p id="setupGuideDescription"></p>
                <p class="setup-guide-hint" data-guide-hint role="status" aria-live="polite"></p>
                <label class="setup-guide-confirm" data-guide-confirm-wrap hidden>
                    <input type="checkbox" data-guide-confirm>
                    <span data-guide-confirm-label></span>
                </label>
                <p class="setup-guide-storage" data-guide-storage hidden>Progress cannot be saved in this browser. Keep this tab open; changing pages may reset the guide.</p>
                <div class="setup-guide-actions">
                    <button type="button" class="setup-guide-secondary" data-guide-action="back">Back</button>
                    <button type="button" class="setup-guide-secondary" data-guide-action="skip">Skip for now</button>
                    <button type="button" class="setup-guide-primary" data-guide-action="next">Next</button>
                </div>
                <p class="setup-guide-footnote">Guide progress is not proof of submitted or approved documents. Press Esc to pause. Find me again in <strong>+ Tools → Student Tutorial</strong>.</p>
            </div>
        </section>
    </div>
</div>
<script src="{{ vasset('js/student/setup-tour.js') }}" defer></script>
@endonce
