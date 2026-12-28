@once
@php
    $professorGuideWelcome = request()->is('professor/home')
        && \Illuminate\Support\Facades\Schema::hasColumn('users', 'professor_setup_guide_seen_at')
        && \App\Models\User::whereKey(session('loginId'))->where('role', 2)->whereNull('professor_setup_guide_seen_at')->exists();
@endphp
<link rel="stylesheet" href="{{ vasset('css/student/setup-tour.css') }}">
<div id="professorSetupGuide" data-professor-id="{{ session('loginId') }}" data-base-url="{{ url('/') }}" data-login-key="{{ session('professor_setup_guide_session', session()->getId()) }}" data-welcome-eligible="{{ $professorGuideWelcome ? '1' : '0' }}" data-welcome-url="{{ route('professor.setup-guide.welcome') }}" data-bud-base="{{ asset('images/mascot') }}/" data-csrf-token="{{ csrf_token() }}">
    <div class="setup-guide-layer" data-guide-layer hidden>
        <div class="setup-guide-shade" data-guide-shade="top"></div>
        <div class="setup-guide-shade" data-guide-shade="left"></div>
        <div class="setup-guide-shade" data-guide-shade="right"></div>
        <div class="setup-guide-shade" data-guide-shade="bottom"></div>
        <div class="setup-guide-spotlight" data-guide-spotlight hidden></div>
        <div class="setup-guide-center-block" data-guide-center-block hidden></div>
        <section class="setup-guide-panel" role="dialog" aria-modal="false" aria-labelledby="professorGuideTitle" aria-describedby="professorGuideDescription" tabindex="-1">
            <header class="setup-guide-header">
                <span class="setup-guide-brand">Intern<span>Connect</span> <small>BUD'S PROFESSOR GUIDE</small></span>
                <div><button type="button" data-guide-action="minimize" aria-label="Minimize instructions" aria-expanded="true">−</button><button type="button" data-guide-action="pause" aria-label="Pause professor guide">×</button></div>
            </header>
            <div class="setup-guide-body">
                <p class="setup-guide-eyebrow" data-guide-counter></p>
                <div class="setup-guide-progress" role="progressbar" aria-label="Guide progress" aria-valuemin="0" aria-valuemax="7" aria-valuenow="0"><span></span></div>
                <div class="setup-guide-bud-intro">
                    <img class="setup-guide-bud" src="{{ vasset('images/mascot/bud_waving.png') }}" alt="Bud, your OJT Buddy" data-guide-bud>
                    <div><span class="setup-guide-bud-label">BUD · YOUR OJT BUDDY</span><h2 id="professorGuideTitle"></h2></div>
                </div>
                <p class="setup-guide-bud-message" data-guide-bud-message></p>
                <p id="professorGuideDescription"></p>
                <p class="setup-guide-hint" data-guide-hint role="status" aria-live="polite" hidden></p>
                <label class="setup-guide-confirm" data-guide-confirm-wrap hidden><input type="checkbox" data-guide-confirm><span>I saved or reviewed this setup.</span></label>
                <p class="setup-guide-storage" data-guide-storage hidden>Progress cannot be saved in this browser. Changing pages may reset the guide. You can still use the system normally by pausing.</p>
                <div class="setup-guide-actions">
                    <button type="button" class="setup-guide-secondary" data-guide-action="back">Back</button>
                    <button type="button" class="setup-guide-secondary" data-guide-action="skip">Skip for now</button>
                    <button type="button" class="setup-guide-primary" data-guide-action="next">Next</button>
                </div>
                <p class="setup-guide-footnote">Only your normal Save / Create buttons change system records. Guide completion does not approve students, release scores, or validate certificates. Press Esc to pause. Replay from <strong>+ Tools → Professor Tutorial</strong>.</p>
            </div>
        </section>
    </div>
</div>
<script src="{{ vasset('js/professor/setup-tour.js') }}" defer></script>
@endonce
