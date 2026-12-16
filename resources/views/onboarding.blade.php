<!DOCTYPE html>
<html lang="en">
<head>
    
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>InternConnect - Onboarding</title>
    <link rel="shortcut icon" href="{{ vasset('images/final-puptg_logo-ojtims_nbg.png') }}" type="image/png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.13.0/css/all.min.css">
    <link rel="stylesheet" href="{{ asset('/frontend/css/custom.css') }}">
    <link rel="stylesheet" href="{{ vasset('css/dashboard-global.css') }}">
    <link rel="stylesheet" href="{{ vasset('css/components/quick-tools-fab.css') }}">
    <link rel="stylesheet" href="{{ vasset('css/components/chatbot-widget.css') }}">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <link rel="stylesheet" href="{{ vasset('css/pages/onboarding.css') }}?v={{ time() }}">
    <link rel="stylesheet" href="{{ vasset('css/darkmode.css') }}">
    <script src="{{ vasset('js/darkmode.js') }}"></script>
</head>
<body class="auth-centered-page">
<div class="main-wrapper">
    <div class="login-container">
        <div class="right-panel">
            <div class="d-flex justify-content-center w-100 mb-2">
                <div class="auth-brand">
                    <div class="auth-brand-row">
                        <img src="{{ vasset('images/final-puptg_logo-ojtims_nbg.png') }}" alt="InternConnect Logo" class="auth-logo">
                        <div class="brand-name">Intern<span>Connect</span></div>
                    </div>
                    <div class="system-title">On-the-Job Training (OJT) Information Management System</div>
                </div>
            </div>
            <!-- Step indicator -->
            <div class="step-indicator">
                <div class="step-dot active" id="dot1">1</div>
                <div class="step-line" id="line1"></div>
                <div class="step-dot" id="dot2">2</div>
                <div class="step-line" id="line2"></div>
                <div class="step-dot" id="dot3">3</div>
            </div>
            <div class="step-label-row">
                <span class="step-label active" id="label1">Personal Information</span>
                <span class="step-label" id="label2">Academic Information</span>
                <span class="step-label" id="label3">Review & Confirm</span>
            </div>
            <form method="POST" action="{{ route('onboarding.store', ['email' => $idp['email'] ?? '']) }}" id="onboardForm" novalidate>
                @csrf
                <p class="onboarding-required-note"><span class="required-star" aria-hidden="true">*</span> Required fields. Personal details are provided by IdP; middle name is optional.</p>
                @if($errors->any())
                    <div class="alert alert-info-custom" role="alert">
                        <strong>Please check your information.</strong>
                        <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                    </div>
                @endif

                <div class="form-steps-wrapper">
                    <!-- STEP 1: Personal Info -->
                    <div class="form-step active" id="step1">
                        @if(!empty($guisisData))
                            <div class="alert alert-success-custom d-flex align-items-center mb-3">
                                <i class="fa fa-check-circle me-2 alert-icon"></i>
                                <div>
                                    <strong class="alert-title">Guidance System (GuiSIS) Match:</strong> Your academic record was auto-found! Details have been pre-filled for verification.
                                </div>
                            </div>
                        @endif
                        <div class="reg-header mb-3">
                            <h2>Personal Information</h2>
                            <p>Step 1 of 3 — Review your details</p>
                        </div>
                        <div class="fields-grid">
                            <div class="field-group span-3">
                                <label class="form-label">First Name <span class="required-star">*</span></label>
                                <div class="input-wrap">
                                    <i class="fa fa-user i-icon"></i>
                                    <input type="text" id="onboarding-first-name" class="form-control" value="{{ $idp['first_name'] ?? '' }}" disabled>
                                </div>
                            </div>
                            <div class="field-group span-3">
                                <label class="form-label">Middle Name <small>(Optional)</small></label>
                                <div class="input-wrap">
                                    <i class="fa fa-user i-icon"></i>
                                    <input type="text" id="onboarding-middle-name" class="form-control" value="{{ $idp['middle_name'] ?? '' }}" disabled>
                                </div>
                            </div>
                            <div class="field-group span-3">
                                <label class="form-label">Last Name <span class="required-star">*</span></label>
                                <div class="input-wrap">
                                    <i class="fa fa-user i-icon"></i>
                                    <input type="text" id="onboarding-last-name" class="form-control" value="{{ $idp['last_name'] ?? '' }}" disabled>
                                </div>
                            </div>
                            <div class="field-group span-3">
                                <label class="form-label">E-mail Address <span class="required-star">*</span></label>
                                <div class="input-wrap">
                                    <i class="fa fa-envelope i-icon"></i>
                                    <input type="email" id="onboarding-email" class="form-control" value="{{ $idp['email'] ?? '' }}" disabled>
                                </div>
                            </div>
                        </div>
                        <div class="nav-btn-row mt-4">
                            <button type="button" id="btnProceed" class="btn-proceed" onclick="goToStep2()">
                                Proceed to Academic Information &nbsp;<i class="fa fa-arrow-right"></i>
                            </button>
                        </div>
                    </div>
                    <!-- STEP 2: Academic Info -->
                    <div class="form-step" id="step2">
                        <div class="reg-header mb-3">
                            <h2>Academic Information</h2>
                            <p>Step 2 of 3 — Fill in your academic details</p>
                        </div>
                        @php
                            $fetchedStudentNum = $guisisData['studentNumber'] ?? $guisisData['student_number'] ?? $guisisData['studentNum'] ?? '';
                            $fetchedYearSection = (isset($guisisData['yearLevel']) && isset($guisisData['section'])) 
                                ? ($guisisData['yearLevel'] . '-' . $guisisData['section']) 
                                : ($guisisData['year_and_section'] ?? $guisisData['year_section'] ?? '');
                            $fetchedCourse = (is_array($guisisData['program'] ?? null) ? ($guisisData['program']['name'] ?? $guisisData['program']['program'] ?? '') : ($guisisData['program'] ?? ''))
                                ?: (is_array($guisisData['course'] ?? null) ? ($guisisData['course']['course'] ?? $guisisData['course']['name'] ?? '') : ($guisisData['course'] ?? ''));
                            $selectedCourse = old('course', $fetchedCourse);
                            $selectedCourse = is_string($selectedCourse) ? $selectedCourse : '';
                            $hasSelectedCourse = $courses->contains(fn ($course) => strcasecmp($selectedCourse, $course->course) === 0);
                        @endphp
                        <div class="fields-grid">
                            <div class="field-group span-3">
                                <label class="form-label">Student Number <span class="required-star">*</span></label>
                                <div class="input-wrap">
                                    <i class="fa fa-id-card i-icon"></i>
                                    <input type="text" name="studentNum" class="form-control" required readonly value="{{ $fetchedStudentNum }}">
                                </div>
                            </div>
                            <div class="field-group span-3">
                                <label class="form-label">Semester <span class="required-star">*</span></label>
                                <div class="input-wrap has-select">
                                    <i class="fa fa-calendar i-icon"></i>
                                    <select name="semester" class="form-control" required>
                                        <option value="" disabled {{ old('semester') ? '' : 'selected' }}>Select Semester</option>
                                        <option value="1st Sem" {{ old('semester') === '1st Sem' ? 'selected' : '' }}>1st Sem</option>
                                        <option value="2nd Sem" {{ old('semester') === '2nd Sem' ? 'selected' : '' }}>2nd Sem</option>
                                        <option value="Summer" {{ old('semester') === 'Summer' ? 'selected' : '' }}>Summer</option>
                                    </select>
                                </div>
                            </div>
                            <div class="field-group span-3">
                                <label class="form-label">Academic Year <span class="required-star">*</span> <small style="color: #fca5a5; font-size: 11px;">(Auto-consecutive)</small></label>
                                <div class="year-row d-flex gap-2 align-items-center">
                                    <div class="input-wrap has-select flex-grow-1">
                                        <i class="fa fa-calendar-alt i-icon"></i>
                                        <select name="academic_year_start" id="academic_year_start" class="form-control" required>
                                            <option value="" disabled {{ old('academic_year_start') ? '' : 'selected' }}>Start Year</option>
                                            @php $currY = (int) date('Y'); @endphp
                                            @for ($year = ($currY + 2); $year >= ($currY - 5); $year--)
                                                <option value="{{ $year }}" {{ old('academic_year_start') == $year ? 'selected' : '' }}>{{ $year }}</option>
                                            @endfor
                                        </select>
                                    </div>
                                    <span class="year-sep" style="color: #ffffff; font-weight: 700; font-size: 16px;">—</span>
                                    <div class="input-wrap has-select flex-grow-1">
                                        <i class="fa fa-calendar-alt i-icon"></i>
                                        <select id="academic_year_end_display" class="form-control" disabled style="opacity: 0.85; cursor: not-allowed;">
                                            <option value="" disabled {{ old('academic_year_end') ? '' : 'selected' }}>End Year</option>
                                            @for ($year = ($currY + 3); $year >= ($currY - 4); $year--)
                                                <option value="{{ $year }}" {{ old('academic_year_end') == $year ? 'selected' : '' }}>{{ $year }}</option>
                                            @endfor
                                        </select>
                                        <input type="hidden" name="academic_year_end" id="academic_year_end" value="{{ old('academic_year_end', '') }}">
                                    </div>
                                </div>
                            </div>
                            <div class="field-group span-3">
                                <label class="form-label">Year and Section <span class="required-star">*</span></label>
                                <div class="input-wrap">
                                    <i class="fa fa-users i-icon"></i>
                                    <input type="text" name="year_and_section" class="form-control" required placeholder="e.g. 4-1" value="{{ old('year_and_section', $fetchedYearSection) }}">
                                </div>
                            </div>
                            <div class="field-group span-3">
                                <label class="form-label">Program <span class="required-star">*</span></label>
                                <div class="input-wrap has-select">
                                    <i class="fa fa-university i-icon"></i>
                                    <select name="course" class="form-control" required>
                                        <option value="" disabled {{ $hasSelectedCourse ? '' : 'selected' }}>Select Program</option>
                                        @foreach($courses as $c)
                                            <option value="{{ $c->course }}" {{ (strcasecmp($selectedCourse, $c->course) === 0) ? 'selected' : '' }}>{{ $c->course }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="field-group span-3">
                                <div class="alert alert-info-custom d-flex align-items-start mb-0" role="note">
                                    <i class="fa fa-info-circle me-2 alert-icon" aria-hidden="true"></i>
                                    <div><strong class="alert-title">Choose your professor later.</strong> You can register now, even before next semester starts. Once your OJT professor is confirmed, select them on the <strong>Class</strong> page.</div>
                                </div>
                            </div>
                        </div>
                        <div class="nav-btn-row">
                            <button type="button" class="btn-back-step" onclick="goToStep1()">
                                <i class="fa fa-arrow-left"></i> Back
                            </button>
                            <button type="button" class="btn-proceed" onclick="goToReview()">
                                Review Information <i class="fa fa-arrow-right"></i>
                            </button>
                        </div>
                    </div>
                    <div class="form-step" id="step3" aria-labelledby="review-title">
                        <div class="reg-header mb-3">
                            <h2 id="review-title" tabindex="-1">Review & Confirm</h2>
                            <p id="review-progress" aria-live="polite">Review page 1 of 2 — Personal information</p>
                        </div>
                        <div id="review-personal" class="review-page">
                            <div class="alert alert-info-custom" role="note">
                                <i class="fa fa-id-card me-2" aria-hidden="true"></i>
                                Check your personal details first. These are read-only. For corrections, contact your IdP or GuiSIS administrator before continuing.
                            </div>
                            <dl class="onboarding-review-grid">
                                <div><dt>First Name</dt><dd data-review="first-name"></dd></div>
                                <div><dt>Middle Name</dt><dd data-review="middle-name"></dd></div>
                                <div><dt>Last Name</dt><dd data-review="last-name"></dd></div>
                                <div><dt>Email Address</dt><dd data-review="email"></dd></div>
                                <div class="review-wide"><dt>Student Number</dt><dd data-review="studentNum"></dd></div>
                            </dl>
                            <div class="nav-btn-row">
                                <button type="button" class="btn-back-step" onclick="goToStep2()">
                                    <i class="fa fa-arrow-left" aria-hidden="true"></i> Back to Details
                                </button>
                                <button type="button" class="btn-proceed" onclick="showReviewPage(2)">
                                    Review Academic Information <i class="fa fa-arrow-right" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>
                        <div id="review-academic" class="review-page" hidden>
                            <div class="alert alert-info-custom" role="note">
                                <i class="fa fa-info-circle me-2" aria-hidden="true"></i>
                                Check your <strong>program/major</strong> carefully. Your profile will be read-only after registration.
                                <button type="button" class="review-edit-link" onclick="goToStep2()">Edit Academic Information</button>
                            </div>
                            <dl class="onboarding-review-grid">
                                <div class="review-program"><dt>Program / Major</dt><dd data-review="course"></dd></div>
                                <div><dt>Semester</dt><dd data-review="semester"></dd></div>
                                <div><dt>Academic Year</dt><dd data-review="academic-year"></dd></div>
                                <div><dt>Year and Section</dt><dd data-review="year_and_section"></dd></div>
                                <div><dt>Professor / Class</dt><dd>Choose later on the Class page once your professor is confirmed.</dd></div>
                            </dl>
                            <label class="onboarding-confirmation" for="confirm-information">
                                <input type="checkbox" id="confirm-information" name="information_confirmed" value="1" required>
                                <span>I have checked both pages, especially my program and major, and confirm that my information is correct. <span class="required-star" aria-hidden="true">*</span></span>
                            </label>
                            <div class="nav-btn-row">
                                <button type="button" class="btn-back-step" onclick="showReviewPage(1)">
                                    <i class="fa fa-arrow-left" aria-hidden="true"></i> Personal Information
                                </button>
                                <button type="submit" class="btn-proceed" id="complete-registration">
                                    <i class="fa fa-user-plus" aria-hidden="true"></i> Complete Registration
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="{{ vasset('js/components/chatbot-widget.js') }}"></script>
<script src="{{ vasset('assets/js/voice-input.js') }}"></script>
<script src="{{ vasset('js/pages/onboarding.js') }}"></script>
</body>
</html>
