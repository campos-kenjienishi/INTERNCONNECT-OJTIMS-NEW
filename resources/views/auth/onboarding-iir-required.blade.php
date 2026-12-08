<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>InternConnect - GuiSIS IIR Required</title>
    <link rel="shortcut icon" href="{{ vasset('images/final-puptg_logo-ojtims_nbg.png') }}" type="image/png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ vasset('css/pages/onboarding.css') }}">
    <link rel="stylesheet" href="{{ vasset('css/darkmode.css') }}">
    <script src="{{ vasset('js/darkmode.js') }}"></script>
</head>
<body class="auth-centered-page">
<main class="main-wrapper">
    <div class="login-container">
        <div class="right-panel">
            <div class="auth-brand mb-4">
                <div class="auth-brand-row">
                    <img src="{{ vasset('images/final-puptg_logo-ojtims_nbg.png') }}" alt="InternConnect Logo" class="auth-logo">
                    <div class="brand-name">Intern<span>Connect</span></div>
                </div>
                <div class="system-title">New Student Registration</div>
            </div>
            <section aria-labelledby="iir-heading">
                @if($status === 'unavailable')
                    <h1 id="iir-heading" class="h4">GuiSIS is temporarily unavailable</h1>
                    <p>We could not verify your IIR right now. This does not mean your IIR is missing. Please try again shortly.</p>
                @else
                    <h1 id="iir-heading" class="h4">{{ $status === 'incomplete' ? 'Your IIR is not yet complete' : 'No IIR detected' }}</h1>
                    <p>Please complete and submit your Individual Inventory Record (IIR) at the GuiSIS website before registering with InternConnect. If you do not have a GuiSIS account yet, create one first.</p>
                    <ol class="ps-3">
                        <li>Open GuiSIS and sign in using the same student account.</li>
                        <li>Complete and submit your IIR form.</li>
                        <li>Come back here and select <strong>Check Again</strong>.</li>
                    </ol>
                @endif
                <p>Your InternConnect account has not been created yet.</p>
                <div class="d-flex flex-wrap gap-2 my-3">
                    <a href="{{ config('services.guisis.website_url') }}" target="_blank" rel="noopener noreferrer" class="btn btn-danger">Open GuiSIS</a>
                    <a href="{{ route('onboarding.show') }}" class="btn btn-outline-secondary">Check Again</a>
                </div>
                <form action="{{ route('onboarding.cancel') }}" method="POST">
                    @csrf
                    <button type="submit" class="btn btn-link">Sign Out</button>
                </form>
            </section>
        </div>
    </div>
</main>
</body>
</html>
