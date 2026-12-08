<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>InternConnect - GuiSIS IIR Required</title>
    <link rel="shortcut icon" href="{{ vasset('images/final-puptg_logo-ojtims_nbg.png') }}" type="image/png">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ vasset('css/pages/onboarding.css') }}">
    <link rel="stylesheet" href="{{ vasset('css/darkmode.css') }}">
    <link rel="stylesheet" href="{{ vasset('css/pages/onboarding-iir.css') }}">
    <script src="{{ vasset('js/darkmode.js') }}"></script>
</head>
<body class="auth-centered-page iir-onboarding">
<main class="main-wrapper">
    <div class="login-container">
        <div class="right-panel">
            <header class="iir-header">
                <div class="iir-brand">
                    <img src="{{ vasset('images/final-puptg_logo-ojtims_nbg.png') }}" alt="InternConnect Logo" class="iir-logo">
                    <div>
                        <div class="iir-brand-name">Intern<span>Connect</span></div>
                        <p class="iir-brand-caption">New Student Registration</p>
                    </div>
                </div>
                <span class="iir-status"><span aria-hidden="true"></span>{{ $status === 'unavailable' ? 'Connection check' : 'Action required' }}</span>
            </header>
            <section class="iir-content" aria-labelledby="iir-heading">
                <div class="iir-intro">
                    <div class="iir-emblem" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/>
                            <path d="M14 3v6h6M8 13h8M8 17h5"/>
                        </svg>
                    </div>
                    <p class="iir-eyebrow">GuiSIS verification</p>
                    @if($status === 'unavailable')
                        <h1 id="iir-heading">GuiSIS is temporarily unavailable</h1>
                        <p class="iir-description">We could not verify your IIR right now. This does not mean your IIR is missing. Please try again shortly.</p>
                    @else
                        <h1 id="iir-heading">{{ $status === 'incomplete' ? 'Your IIR is not yet complete' : 'No IIR detected' }}</h1>
                        <p class="iir-description">One quick step before you join InternConnect: complete and submit your <strong>Individual Inventory Record (IIR)</strong> on GuiSIS.</p>
                    @endif
                </div>
                @if($status !== 'unavailable')
                    <ol class="iir-steps" aria-label="How to continue registration">
                        <li>
                            <span class="iir-step-number" aria-hidden="true">01</span>
                            <div><h2>Open GuiSIS</h2><p>Sign in with the same student account, or create a GuiSIS account first.</p></div>
                        </li>
                        <li>
                            <span class="iir-step-number" aria-hidden="true">02</span>
                            <div><h2>Complete your IIR</h2><p>Fill in your information and submit the IIR form on their website.</p></div>
                        </li>
                        <li>
                            <span class="iir-step-number" aria-hidden="true">03</span>
                            <div><h2>Come back here</h2><p>Select <strong>Check Again</strong> to verify your record and continue registration.</p></div>
                        </li>
                    </ol>
                @endif
                <div class="iir-actions">
                    <a href="{{ config('services.guisis.website_url') }}" target="_blank" rel="noopener noreferrer" class="btn iir-button iir-button-primary">
                        Open GuiSIS
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3h7v7M21 3l-10 10M10 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-5"/></svg>
                        <span class="iir-sr-only">(opens in a new tab)</span>
                    </a>
                    <a href="{{ route('onboarding.show') }}" class="btn iir-button iir-button-secondary">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 7v5h-5M4 17v-5h5"/><path d="M6.1 7a7 7 0 0 1 11.6-2L20 8M4 16l2.3 3A7 7 0 0 0 18 17"/></svg>
                        Check Again
                    </a>
                </div>
                <footer class="iir-footer">
                    <p><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3M12 14v3"/></svg>Your InternConnect account has not been created yet.</p>
                    <form action="{{ route('onboarding.cancel') }}" method="POST">
                        @csrf
                        <button type="submit" class="iir-sign-out">Sign Out <span aria-hidden="true">&rarr;</span></button>
                    </form>
                </footer>
            </section>
        </div>
    </div>
</main>
</body>
</html>
