<!DOCTYPE html>
<html lang="en">
<head>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="//cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>InternConnect - Notarized MOA</title>
    <link rel="shortcut icon" href="{{ vasset('images/final-puptg_logo-ojtims_nbg.png') }}" type="image/png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.13.0/css/all.min.css">
    <link rel="stylesheet" href="//cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="{{ vasset('css/dashboard-global.css') }}">
    <link rel="stylesheet" href="{{ vasset('css/student_moa-responsive.css') }}">
    <link rel="stylesheet" href="{{ vasset('css/student/companies.css') }}">
    <link rel="stylesheet" href="{{ vasset('css/darkmode.css') }}">
    <link rel="stylesheet" href="{{ vasset('css/dark-mode.css') }}">
    <script src="{{ vasset('assets/js/dark-mode.js') }}"></script>
    <script src="{{ vasset('js/darkmode.js') }}"></script>
    <script>
        (function(){
            try {
                if (localStorage.getItem('internconnect_sidebar_collapsed') === 'true' && window.innerWidth > 900) {
                    document.documentElement.classList.add('sidebar-is-collapsed');
                }
            } catch(e){}
        })();
    </script>
</head>

<body>

<div class="sidebar-overlay" id="sidebarOverlay"></div>

<!-- =============== SIDEBAR =============== -->
<div class="sidebar" id="sidebar">

    <a href="#" class="sidebar-brand">
        <img src="{{ vasset('images/final-puptg_logo-ojtims_nbg.png') }}" alt="InternConnect">
        <div class="sidebar-brand-text">
            <span class="sidebar-brand-name">Intern<span>Connect</span></span>
            <span class="sidebar-brand-sub">OJTIMS</span>
        </div>
    </a>

    <a href="{{ url('/student/accountinfo') }}" class="sidebar-user">
        <div class="user-avatar"><i class="fa fa-user-graduate"></i></div>
        <div class="user-info">
            <span class="user-name">{{ $user->full_name }}</span>
            <span class="user-role">Student</span>
        </div>
    </a>

    <nav class="sidebar-nav">
        <a href="{{ url('/student/home') }}" class="nav-item">
            <span class="nav-icon"><i class="fa fa-home"></i></span>
            <span class="nav-label">Home</span>
            <span class="tooltip-label">Home</span>
        </a>
        <a href="{{ url('/student/ojtinfo') }}" class="nav-item">
            <span class="nav-icon"><i class="fa fa-layer-group"></i></span>
            <span class="nav-label">OJT Information</span>
            <span class="tooltip-label">OJT Information</span>
        </a>
        <a href="{{ url('/student/class') }}" class="nav-item">
            <span class="nav-icon"><i class="fa fa-clipboard"></i></span>
            <span class="nav-label">Class</span>
            <span class="tooltip-label">Class</span>
        </a>
        <a href="{{ url('/student/files') }}" class="nav-item">
            <span class="nav-icon"><i class="fa fa-download"></i></span>
            <span class="nav-label">Downloadable Files</span>
            <span class="tooltip-label">Downloadable Files</span>
        </a>
        <a href="{{ url('/student/MOA') }}" class="nav-item active">
            <span class="nav-icon"><i class="fa fa-file-contract"></i></span>
            <span class="nav-label">Notarized MOA</span>
            <span class="tooltip-label">Notarized MOA</span>
        </a>
        <a href="{{ url('/student/requirements') }}" class="nav-item">
            <span class="nav-icon"><i class="fa fa-cloud-upload-alt"></i></span>
            <span class="nav-label">Requirements</span>
            <span class="tooltip-label">Requirements</span>
        </a>
        <a href="{{ route('student.completion-certificate.index') }}" class="nav-item">
            <span class="nav-icon"><i class="fa fa-certificate"></i></span>
            <span class="nav-label">Completion Certificate</span>
            <span class="tooltip-label">Completion Certificate</span>
        </a>
            <a href="{{ url('/student/evaluation') }}" class="nav-item{{ request()->is('student/evaluation*') ? ' active' : '' }}">
            <span class="nav-icon"><i class="fa fa-star-half-alt"></i></span>
            <span class="nav-label">Evaluation</span>
            <span class="tooltip-label">Evaluation</span>
        </a>
    </nav>

    <div class="sidebar-footer">
        <a href="{{ url('/logout') }}" class="nav-item">
            <span class="nav-icon"><i class="fa fa-sign-out-alt"></i></span>
            <span class="nav-label">Log Out</span>
            <span class="tooltip-label">Log Out</span>
        </a>
    </div>
</div>

<!-- =============== MAIN CONTENT =============== -->
<div class="main-content" id="mainContent">

    <!-- Topbar -->
    <div class="topbar">
        <div class="topbar-left">
            <button class="menu-toggle" id="menuToggle">
                <i class="fa fa-bars"></i>
            </button>
            <button class="darkmode-toggle" id="darkmodeToggle" title="Toggle Dark Mode">
                <i class="fa fa-moon" id="darkmodeIcon"></i>
            </button>
            <span class="topbar-title">
                On-the-Job Training <span>Information Management System</span>
            </span>
        </div>
        <div class="topbar-right">
            <div class="topbar-badge">
                <i class="fa fa-graduation-cap"></i>
                Student Portal
            </div>
        </div>
    </div>

    <!-- Page Content -->
    <div class="page-content">

        @php
            $studentProfile = \App\Models\Student::where('user_id', $user->id)->first();
            $isInhouseOjt = (bool) ($studentProfile?->is_inhouse_ojt ?? false);
        @endphp

        <!-- Page Header -->
        <div class="page-header" data-tour-target="moa" data-tour-saved="{{ $companies->contains(fn ($company) => !empty($company->file)) ? '1' : '0' }}">
            <div>
                <h1>Notarized <span>MOA</span></h1>
                <div class="breadcrumb">
                    <a href="{{ url('/student/home') }}"><i class="fa fa-home"></i> Home</a>
                    <i class="fa fa-chevron-right"></i>
                    <span>Notarized MOA</span>
                </div>
            </div>
            @if(empty($isLocked) && !$isInhouseOjt)
                <button class="btn-add-moa" data-bs-toggle="modal" data-bs-target="#addMoaModal">
                    <i class="fa fa-plus-circle"></i> Add/Browse MOA
                </button>
            @else
                @if(isset($unlockRequest) && $unlockRequest->status === 'pending')
                    <button class="btn-add-moa" style="background: linear-gradient(135deg, #ca8a04 0%, #854d0e 100%); cursor: default;" disabled>
                        <i class="fa fa-clock"></i> Unlock Request Pending
                    </button>
                @else
                    <button class="btn-add-moa" style="background: linear-gradient(135deg, #475569 0%, #1e293b 100%);" onclick="openUnlockRequestModal('switch_external', true)">
                        <i class="fa fa-key"></i> Request MOA Unlock
                    </button>
                @endif
            @endif
        </div>

        @include('students.ojt-information-reminder')
        @if($isInhouseOjt)
            <div class="inhouse-active-banner">
                <div class="inhouse-active-left">
                    <div class="inhouse-active-icon">
                        <i class="fa fa-university"></i>
                    </div>
                    <div>
                        <div class="inhouse-active-title">School In-House OJT Mode Active</div>
                        <div class="inhouse-active-sub">
                            You are registered for internal campus OJT. External notarized MOA requirement is <strong>waived</strong>, and all requirement submission slots are unlocked!
                        </div>
                    </div>
                </div>
                @if(!empty($unlockRequest) && $unlockRequest->status === 'pending')
                    <button type="button" class="btn btn-inhouse-pending" disabled>
                        <i class="fa fa-clock me-1"></i> Switch Request Pending
                    </button>
                @else
                    <button type="button" class="btn btn-inhouse-switch" onclick="openUnlockRequestModal('switch_external', true)">
                        <i class="fa fa-paper-plane me-1"></i> Request Switch to External MOA
                    </button>
                @endif
            </div>
        @elseif(empty($isLocked) && count($companies) === 0)
            <div class="inhouse-prompt-card">
                <div class="inhouse-prompt-left">
                    <div class="inhouse-prompt-icon">
                        <i class="fa fa-university"></i>
                    </div>
                    <div class="inhouse-prompt-text">
                        <div class="inhouse-prompt-title">Doing OJT inside the School / Campus?</div>
                        <div class="inhouse-prompt-sub">If your OJT is internal within PUP / School, no external MOA is required.</div>
                    </div>
                </div>
                <button type="button" class="btn btn-declare-inhouse" data-bs-toggle="modal" data-bs-target="#confirmInhouseLockModal">
                    <i class="fa fa-check-circle me-1"></i> Declare School In-House OJT
                </button>
            </div>
        @endif

        @if(!empty($isLocked))
            <!-- Lock Alert Banner -->
            <div class="moa-lock-banner">
                <div class="moa-lock-left">
                    <div class="moa-lock-icon">
                        <i class="fa fa-lock"></i>
                    </div>
                    <div>
                        <div class="moa-lock-title">MOA Selection Locked</div>
                        <div class="moa-lock-sub">
                            Your account is locked to your selected company MOA. Browsing or linking to other companies is disabled.
                        </div>
                    </div>
                </div>
                <div>
                    @if(isset($unlockRequest) && $unlockRequest->status === 'pending')
                        <span class="moa-lock-pending">
                            <i class="fa fa-clock"></i> Request Pending Review
                        </span>
                    @else
                        <button type="button" class="btn btn-moa-lock-reset" data-bs-toggle="modal" data-bs-target="#requestUnlockModal">
                            <i class="fa fa-key"></i> Request MOA Reset / Change
                        </button>
                    @endif
                </div>
            </div>
        @endif

        <!-- Info Banner -->
        <div class="info-banner">
            <div class="info-banner-icon">
                <i class="fa fa-file-contract"></i>
            </div>
            <div class="info-banner-text">
                <h3>Notarized MOA Submission</h3>
                <p>Click <strong>Add/Browse MOA</strong> to browse available company MOAs or upload a new notarized MOA. Use <strong>View MOA</strong> to check the document, workplace address, and available contact details before applying. Only select <strong>Use This MOA</strong> once you have confirmed the correct company for your OJT.</p>
            </div>
        </div>

        <!-- MOA Table Card -->
        <div class="table-card">
            <div class="table-card-header">
                <div class="table-card-header-left">
                    <div class="header-icon"><i class="fa fa-building"></i></div>
                    <div>
                        <h2>Notarized MOA Records</h2>
                        <p>All submitted Memoranda of Agreement with partner companies</p>
                    </div>
                </div>
            </div>

            <div class="table-card-body moa-table-wrap">

                @if($companies->isEmpty())
                    <div class="empty-state">
                        <div class="empty-state-icon">
                            <i class="fa fa-file-contract"></i>
                        </div>
                        <h3>No MOA Submitted Yet</h3>
                        <p>Click "Add/Browse MOA" to explore available company MOAs or upload your company's notarized MOA.</p>
                    </div>
                @else
                <table id="moaTable" class="display" style="width:100%">
                    <thead>
                        <tr>
                            <th>Company</th>
                            <th>Contact No.</th>
                            <th>Email</th>
                            <th>School Year</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($companies as $company)
                        @php
                            $isOwner = $company->uploader_name === $user->full_name;
                            $latestRenewal = $company->latestRenewal;
                            $renewalCount = (int) ($company->renewals_count ?? 0);
                        @endphp
                        <tr>
                            <td>
                                <div class="company-cell">
                                    <div class="company-avatar">
                                        {{ strtoupper(substr($company->company_name, 0, 1)) }}
                                    </div>
                                    <div>
                                        <div class="company-name-text">{{ $company->company_name }}</div>
                                        <div class="company-sub">
                                            {{ $company->company_address }}
                                            @if(!$isOwner)
                                                <span style="display:inline-flex; align-items:center; gap:5px; margin-left:8px; padding:3px 8px; border-radius:999px; background:#eff6ff; color:#2563eb; font-size:11px; font-weight:700;">
                                                    <i class="fa fa-link"></i> Linked
                                                </span>
                                            @endif
                                        </div>
                                        @if($latestRenewal)
                                            <div class="company-sub" style="margin-top:4px; color:#047857; font-weight:700;">
                                                <i class="fa fa-sync-alt"></i>
                                                Renewed {{ $renewalCount }} {{ $renewalCount === 1 ? 'time' : 'times' }}
                                                &middot; {{ $latestRenewal->renewed_at->format('M d, Y') }}
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div style="display:flex; align-items:center; gap:6px; font-size:13px;">
                                    <i class="fa fa-phone" style="color:var(--red); font-size:11px;"></i>
                                    {{ $company->companyNo }}
                                </div>
                            </td>
                            <td>
                                <div style="display:flex; align-items:center; gap:6px; font-size:13px;">
                                    <i class="fa fa-envelope" style="color:var(--red); font-size:11px;"></i>
                                    {{ $company->company_email }}
                                </div>
                            </td>
                            <td>
                                <span class="year-badge">
                                    <i class="fa fa-calendar-alt"></i>
                                    {{ $company->school_year }}
                                </span>
                            </td>
                            <td>
                                <div class="actions-cell">
                                    <a href="{{ url('/moa/download', $company->file) }}" class="icon-action-btn btn-download" title="Download MOA" aria-label="Download MOA">
                                        <i class="fa fa-download"></i>
                                    </a>
                                    <button type="button"
                                        class="icon-action-btn btn-voucher"
                                        title="View Voucher"
                                        aria-label="View Voucher"
                                        onclick="openVoucherModal('{{ route('voucher', $company->id) }}')">
                                        <i class="fa fa-ticket-alt"></i>
                                    </button>
                                    <button type="button" class="icon-action-btn btn-print"
                                        title="Print PDF"
                                        aria-label="Print PDF"
                                        data-company-name="{{ $company->company_name }}"
                                        data-company-address="{{ $company->company_address }}"
                                        data-company-rep="{{ $company->company_rep }}"
                                        data-company-no="{{ $company->companyNo }}"
                                        data-company-email="{{ $company->company_email }}"
                                        onclick="openPdfPreview('{{ route('moa.file.preview', $company->id) }}', this.dataset)">
                                        <i class="fa fa-print"></i>
                                    </button>
                                    @if($renewalCount > 0)
                                        <button type="button" class="icon-action-btn btn-voucher"
                                            title="View Renewal History"
                                            aria-label="View Renewal History"
                                            onclick="openMoaRenewalHistory({{ $company->id }}, @js($company->company_name))">
                                            <i class="fa fa-history"></i>
                                        </button>
                                    @endif
                                    @php $companyHasEditUnlock = is_callable($hasApprovedEditUnlock) ? $hasApprovedEditUnlock($company->id) : !empty($hasApprovedEditUnlock); @endphp
                                    @if($isOwner && (empty($isLocked) || $companyHasEditUnlock))
                                        <button type="button"
                                            class="icon-action-btn btn-edit"
                                            title="Edit MOA Details"
                                            aria-label="Edit MOA Details"
                                            data-update-url="{{ route('student.moa.update', $company->id) }}"
                                            data-company-name="{{ e($company->company_name) }}"
                                            data-company-address="{{ e($company->company_address) }}"
                                            data-company-rep="{{ e($company->company_rep) }}"
                                            data-company-no="{{ e($company->companyNo) }}"
                                            data-company-email="{{ e($company->company_email) }}"
                                            data-school-year="{{ e($company->school_year) }}"
                                            data-date-notarized="{{ $company->date_notarized ? \Carbon\Carbon::parse($company->date_notarized)->format('Y-m-d') : '' }}"
                                            data-valid-until="{{ $company->valid_until ? \Carbon\Carbon::parse($company->valid_until)->format('Y-m-d') : '' }}"
                                            data-file-name="{{ e($company->file) }}"
                                            onclick="openEditMoaModal(this)">
                                            <i class="fa fa-edit"></i>
                                        </button>
                                    @endif
                                    @if(!empty($isLocked))
                                        @if(!empty($unlockRequest) && $unlockRequest->status === 'pending')
                                            <button type="button" class="icon-action-btn btn-unlock-pending" disabled title="Unlock Request Pending" aria-label="Unlock Request Pending">
                                                <i class="fa fa-clock"></i>
                                            </button>
                                        @else
                                            <button type="button" class="icon-action-btn btn-request-unlock"
                                                title="{{ $isOwner ? 'Request Edit / Remove' : 'Request Unlink' }}"
                                                aria-label="{{ $isOwner ? 'Request Edit / Remove' : 'Request Unlink' }}"
                                                onclick="openUnlockRequestModal('{{ $isOwner ? 'edit' : 'unlink' }}', {{ $isOwner ? 'true' : 'false' }})">
                                                <i class="fa fa-key"></i>
                                            </button>
                                        @endif
                                    @else
                                        <button type="button" class="icon-action-btn btn-remove"
                                            title="{{ $isOwner ? 'Remove MOA' : 'Unlink MOA' }}"
                                            aria-label="{{ $isOwner ? 'Remove MOA' : 'Unlink MOA' }}"
                                            onclick="confirmStudentRemove({{ $company->id }}, '{{ addslashes($company->company_name) }}', {{ $isOwner ? 'true' : 'false' }})">
                                            <i class="fa fa-trash"></i>
                                        </button>
                                        <form id="student-remove-form-{{ $company->id }}" action="{{ route('student.moa.remove', $company->id) }}" method="POST" style="display:none;">
                                            @csrf
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
                @endif

            </div>
        </div>

    </div>

    <!-- Footer -->
    <footer class="dashboard-footer" style="justify-content: center; flex-direction: column; align-items: center; text-align: center; gap: 6px;">
    <div style="display:flex; align-items:center; gap:8px;">
        <img src="{{ vasset('images/final-puptg_logo-ojtims_nbg.png') }}" class="footer-logo" alt="PUP">
        <span class="footer-copy">
            © 1998–2026 <span>Polytechnic University of the Philippines</span>
        </span>
    </div>
    <div class="footer-links">
        <a href="https://www.pup.edu.ph/" target="_blank">
            <i class="fa fa-external-link-alt" style="font-size:10px; margin-right:3px;"></i>
            PUP Website
        </a>
        <span class="divider">|</span>
        <a href="https://www.pup.edu.ph/terms/" target="_blank" rel="noopener noreferrer">Terms of Use</a>
        <span class="divider">|</span>
        <a href="https://www.pup.edu.ph/privacy/" target="_blank" rel="noopener noreferrer">Privacy Statement</a>
    </div>
</footer>

</div>

@php
    $schoolYearBase = now()->year;
    $schoolYearOptions = range($schoolYearBase - 5, $schoolYearBase + 5);
    $selectedCreateStartYear = old('school_year_start', $schoolYearBase);
    $selectedCreateEndYear = old('school_year_end', $selectedCreateStartYear + 1);
@endphp

<!-- =============== ADD MOA MODAL =============== -->
<div class="modal fade" id="addMoaModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fa fa-file-contract"></i> Add/Browse MOA
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <form id="linkExistingMoaForm" action="{{ route('student.moa.link') }}" method="POST" style="display:none;">
                @csrf
                <input type="hidden" name="company_id" id="linkExistingMoaCompanyId">
            </form>

            <form id="studentMoaForm" action="{{ url('/companyCreate') }}" method="post" enctype="multipart/form-data" data-moa-duplicate-check="{{ route('moa.duplicateCheck') }}" data-upload-validation data-upload-description="Checking the MOA PDF type, structure, size, and security requirements. Please keep this page open.">
                @csrf
                <div class="modal-body">

                    <div class="existing-moa-wrapper">
                        <div class="existing-moa-head">
                            <div class="existing-moa-icon">
                                <i class="fa fa-link"></i>
                            </div>
                            <div>
                                <div class="existing-moa-title">Use Existing MOA First</div>
                                <div class="existing-moa-desc">
                                    Search the company name below. If the notarized MOA is already in the system, you can link it to your account instead of uploading a duplicate file.
                                </div>
                            </div>
                        </div>

                        <input type="text" id="existingMoaSearch" class="modal-field-input" placeholder="Search company name...">

                        <div id="existingMoaList" class="existing-moa-list">
                            @forelse ($availableLinkableCompanies as $linkableCompany)
                                <div class="existing-moa-item" data-company-name="{{ strtolower($linkableCompany->company_name) }}">
                                    <div class="existing-moa-card">
                                        <div class="existing-moa-content">
                                            <div class="existing-moa-name">{{ $linkableCompany->company_name }}</div>
                                            <div class="existing-moa-addr">{{ $linkableCompany->company_address }}</div>
                                            <div class="existing-moa-badges">
                                                <span class="existing-moa-badge year">
                                                    <i class="fa fa-calendar-alt"></i> {{ $linkableCompany->school_year }}
                                                </span>
                                                @if(!empty($linkableCompany->course))
                                                    <span class="existing-moa-badge course">
                                                        <i class="fa fa-graduation-cap"></i> {{ $linkableCompany->course }}
                                                    </span>
                                                @endif
                                            </div>
                                        </div>
                                        <div class="existing-moa-buttons">
                                            <button type="button"
                                                class="btn-modal-close view-btn"
                                                data-company-name="{{ $linkableCompany->company_name }}"
                                                data-company-address="{{ $linkableCompany->company_address }}"
                                                data-company-rep="{{ $linkableCompany->company_rep }}"
                                                data-company-no="{{ $linkableCompany->companyNo }}"
                                                data-company-email="{{ $linkableCompany->company_email }}"
                                                data-url="{{ route('moa.file.preview', $linkableCompany->id) }}">
                                                <i class="fa fa-eye me-1"></i> View MOA
                                            </button>
                                            <button type="button"
                                                class="btn-modal-submit existing-moa-link-btn"
                                                data-company-id="{{ $linkableCompany->id }}">
                                                <i class="fa fa-link me-1"></i> Use This MOA
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            @empty
                                <div id="existingMoaEmptyState" class="existing-moa-empty">
                                    No existing MOA is available to link right now. You can continue with a new upload below.
                                </div>
                            @endforelse
                        </div>

                        @if ($availableLinkableCompanies->isNotEmpty())
                            <div id="existingMoaNoResults" style="display:none; margin-top:12px; padding:14px; border:1px dashed #f3b3b3; border-radius:12px; color:#6b7280; font-size:12.5px; background:#fff;">
                                No matching company found. You can continue with a new upload below.
                            </div>
                        @endif
                    </div>

                    <div style="display:flex; align-items:center; gap:10px; margin: 0 0 18px;">
                        <div style="flex:1; height:1px; background:#ececec;"></div>
                        <span style="font-size:11px; font-weight:800; color:#9ca3af; letter-spacing:0.12em;">OR UPLOAD A NEW MOA</span>
                        <div style="flex:1; height:1px; background:#ececec;"></div>
                    </div>

                    <!-- Two-column grid -->
                    <div class="moa-form-grid">

                        <!-- LEFT COLUMN (5 fields) -->
                        <div>
                            <label class="modal-field-label">
                                <i class="fa fa-building"></i> Company Name
                            </label>
                            <input class="modal-field-input" type="text" name="company_name"
                                placeholder="e.g. Acme Corporation" required>

                            <label class="modal-field-label">
                                <i class="fa fa-map-marker-alt"></i> Company Address
                            </label>
                            <input class="modal-field-input" type="text" name="company_address"
                                placeholder="e.g. 123 Main St, Manila" required>

                            <label class="modal-field-label">
                                <i class="fa fa-user-tie"></i> Company Representative
                            </label>
                            <input class="modal-field-input" type="text" name="company_rep"
                                placeholder="e.g. Juan dela Cruz" required>

                            <label class="modal-field-label">
                                <i class="fa fa-phone"></i> Company Number
                            </label>
                            <input class="modal-field-input" type="text" name="companyNo"
                                placeholder="e.g. 09XX-XXX-XXXX or N/A">

                            <label class="modal-field-label">
                                <i class="fa fa-envelope"></i> Company Email
                            </label>
                            <input class="modal-field-input" type="text" name="company_email"
                                placeholder="e.g. info@company.com" required>
                        </div>

                        <!-- RIGHT COLUMN (4 fields) -->
                        <div>
                            <label class="modal-field-label" style="display:flex; align-items:baseline; gap:8px; flex-wrap:wrap;">
                                <span><i class="fa fa-calendar-alt"></i> School Year</span>
                                <span style="font-size: 11.5px; color: #777; font-weight: 400;">
                                    Example: <strong>2025-2026</strong>.
                                </span>
                            </label>
                            <div class="school-year-row">
                                <select name="school_year_start" id="schoolYearStart" class="modal-field-input" required>
                                    @foreach ($schoolYearOptions as $year)
                                        <option value="{{ $year }}" {{ (string) $selectedCreateStartYear === (string) $year ? 'selected' : '' }}>
                                            {{ $year }}
                                        </option>
                                    @endforeach
                                </select>
                                <span class="sep">–</span>
                                <select name="school_year_end" id="schoolYearEnd" class="modal-field-input" required>
                                    <option value="{{ $selectedCreateEndYear }}" selected>{{ $selectedCreateEndYear }}</option>
                                </select>
                            </div>

                            <label class="modal-field-label" style="display:flex; align-items:baseline; gap:8px; flex-wrap:wrap;">
                                <span><i class="fa fa-calendar-check"></i> Date Notarized</span>
                                <span style="font-size: 11.5px; color: #777; font-weight: 400;">
                                    When MOA was notarized.
                                </span>
                            </label>
                            <input class="modal-field-input" type="date" name="date_notarized">

                            <label class="modal-field-label" style="display:flex; align-items:baseline; gap:8px; flex-wrap:wrap;">
                                <span><i class="fa fa-hourglass-end"></i> Validity Period</span>
                                <span style="font-size: 11.5px; color: #777; font-weight: 400;">
                                    MOA expiry date.
                                </span>
                            </label>
                            <input class="modal-field-input" type="date" name="valid_until" required>

                            <!-- Info notice card -->
                            <div style="
                                background: #fff5f5;
                                border: 1px solid #fecaca;
                                border-left: 3px solid var(--red);
                                border-radius: 10px;
                                padding: 10px 12px;
                                margin-top: 4px;
                            ">
                                <div style="font-size: 11.5px; font-weight: 700; color: var(--red); margin-bottom: 3px;">
                                    <i class="fa fa-info-circle"></i> Reminder
                                </div>
                                <div style="font-size: 11px; color: #666; line-height: 1.5;">
                                    Ensure MOA is properly <strong>notarized</strong>. Accepted: <strong>PDF only (max 30 MB)</strong>.
                                </div>
                            </div>
                        </div>

                    </div>

                    <!-- DIVIDER -->
                    <div style="height: 1px; background: #f0f0f0; margin: 16px 0 14px;"></div>

                    <!-- MOA DOCUMENT — full width below -->
                    <label class="modal-field-label" style="margin-bottom: 6px;">
                        <i class="fa fa-paperclip"></i> MOA Document
                    </label>
                    <div class="file-upload-zone" id="moaDropZone" style="margin-bottom: 0;">
                        <input type="file" name="file" id="moaFileInput" data-max-size-mb="30" accept=".pdf,application/pdf" required>
                        <i class="fa fa-cloud-upload-alt upload-icon"></i>
                        <p id="moaFileLabel">Click or drag your notarized MOA file here</p>
                        <span>Supported: PDF only | Max file size: 30 MB</span>
                        <div class="file-size-error" style="display:none; margin-top:6px; color:#b91c1c; font-size:12px; font-weight:600;"></div>
                    </div>

                </div>

                <div class="modal-footer">
                    <button type="button" class="btn-modal-close" data-bs-dismiss="modal">
                        <i class="fa fa-times me-1"></i> Cancel
                    </button>
                    <button type="submit" class="btn-modal-submit">
                        <i class="fa fa-paper-plane me-1"></i> Submit MOA
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- =============== EDIT MOA MODAL =============== -->
<div class="modal fade" id="editMoaModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fa fa-edit"></i> Edit Notarized MOA
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <form id="editMoaForm" method="post" enctype="multipart/form-data" data-upload-validation data-upload-description="Checking the replacement MOA PDF type, structure, size, and security requirements. Please keep this page open.">
                @csrf
                @method('PUT')
                <div class="modal-body">
                    <div class="moa-form-grid">
                        <!-- LEFT COLUMN (5 fields) -->
                        <div>
                            <label class="modal-field-label">
                                <i class="fa fa-building"></i> Company Name
                            </label>
                            <input class="modal-field-input" type="text" name="company_name" id="editCompanyName" required>

                            <label class="modal-field-label">
                                <i class="fa fa-map-marker-alt"></i> Company Address
                            </label>
                            <input class="modal-field-input" type="text" name="company_address" id="editCompanyAddress" required>

                            <label class="modal-field-label">
                                <i class="fa fa-user-tie"></i> Company Representative
                            </label>
                            <input class="modal-field-input" type="text" name="company_rep" id="editCompanyRep" required>

                            <label class="modal-field-label">
                                <i class="fa fa-phone"></i> Company Number
                            </label>
                            <input class="modal-field-input" type="text" name="companyNo" id="editCompanyNo" placeholder="e.g. 09XX-XXX-XXXX or N/A">

                            <label class="modal-field-label">
                                <i class="fa fa-envelope"></i> Company Email
                            </label>
                            <input class="modal-field-input" type="text" name="company_email" id="editCompanyEmail" required>
                        </div>

                        <!-- RIGHT COLUMN (4 fields) -->
                        <div>
                            <label class="modal-field-label" style="display:flex; align-items:baseline; gap:8px; flex-wrap:wrap;">
                                <span><i class="fa fa-calendar-alt"></i> School Year</span>
                                <span style="font-size: 11.5px; color: #777; font-weight: 400;">
                                    Example: <strong>2025-2026</strong>.
                                </span>
                            </label>
                            <div class="school-year-row">
                                <select name="school_year_start" id="editSchoolYearStart" class="modal-field-input" required>
                                    @foreach ($schoolYearOptions as $year)
                                        <option value="{{ $year }}">{{ $year }}</option>
                                    @endforeach
                                </select>
                                <span class="sep">–</span>
                                <select name="school_year_end" id="editSchoolYearEnd" class="modal-field-input" required></select>
                            </div>

                            <label class="modal-field-label" style="display:flex; align-items:baseline; gap:8px; flex-wrap:wrap;">
                                <span><i class="fa fa-calendar-check"></i> Date Notarized</span>
                                <span style="font-size: 11.5px; color: #777; font-weight: 400;">
                                    When MOA was notarized.
                                </span>
                            </label>
                            <input class="modal-field-input" type="date" name="date_notarized" id="editDateNotarized">

                            <label class="modal-field-label" style="display:flex; align-items:baseline; gap:8px; flex-wrap:wrap;">
                                <span><i class="fa fa-hourglass-end"></i> Validity Period</span>
                                <span style="font-size: 11.5px; color: #777; font-weight: 400;">
                                    MOA expiry date.
                                </span>
                            </label>
                            <input class="modal-field-input" type="date" name="valid_until" id="editValidUntil" required>

                            <div style="
                                background: #eff6ff;
                                border: 1px solid #bfdbfe;
                                border-left: 3px solid #2563eb;
                                border-radius: 10px;
                                padding: 10px 12px;
                                margin-top: 4px;
                            ">
                                <div style="font-size: 11.5px; font-weight: 700; color: #2563eb; margin-bottom: 3px;">
                                    <i class="fa fa-info-circle"></i> Optional PDF Replacement
                                </div>
                                <div style="font-size: 11px; color: #555; line-height: 1.5;" id="editMoaCurrentFile">
                                    Leave file empty to update company details only.
                                </div>
                            </div>
                        </div>
                    </div>

                    <div style="height: 1px; background: #f0f0f0; margin: 16px 0 14px;"></div>

                    <label class="modal-field-label" style="margin-bottom: 6px;">
                        <i class="fa fa-paperclip"></i> Replace MOA Document
                    </label>
                    <div class="file-upload-zone" id="editMoaDropZone" style="margin-bottom: 0;">
                        <input type="file" name="file" id="editMoaFileInput" data-max-size-mb="30" accept=".pdf,application/pdf">
                        <i class="fa fa-cloud-upload-alt upload-icon"></i>
                        <p id="editMoaFileLabel">Leave empty to keep the current notarized MOA PDF</p>
                        <span>Supported: PDF only | Max file size: 30 MB</span>
                        <div class="file-size-error" style="display:none; margin-top:6px; color:#b91c1c; font-size:12px; font-weight:600;"></div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn-modal-close" data-bs-dismiss="modal">
                        <i class="fa fa-times me-1"></i> Cancel
                    </button>
                    <button type="submit" class="btn-modal-submit">
                        <i class="fa fa-save me-1"></i> Save Changes
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- =============== VIEW / PRINT MODAL =============== -->
<div class="modal fade" id="viewModal" tabindex="-1" aria-hidden="true" aria-labelledby="moaPreviewTitle">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="moaPreviewTitle">
                    <i class="fa fa-building"></i> MOA &amp; Company Information
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body moa-preview-body">
                <section id="moaCompanyDetails" class="moa-company-details" aria-labelledby="moaCompanyName" hidden>
                    <h2 id="moaCompanyName"></h2>
                    <p class="moa-company-tip">Interested in applying? Check the workplace address and contact the company to ask about available OJT positions.</p>
                    <dl class="moa-company-grid">
                        <div><dt><i class="fa fa-map-marker-alt" aria-hidden="true"></i> Workplace address</dt><dd id="moaCompanyAddress"></dd></div>
                        <div><dt><i class="fa fa-user" aria-hidden="true"></i> Contact person / representative</dt><dd id="moaCompanyRep"></dd></div>
                        <div><dt><i class="fa fa-phone" aria-hidden="true"></i> Contact number</dt><dd id="moaCompanyNo"></dd></div>
                        <div><dt><i class="fa fa-envelope" aria-hidden="true"></i> Email address</dt><dd id="moaCompanyEmail"></dd></div>
                    </dl>
                    <p class="moa-company-note">Details are based on the company record. Confirm the work location, contact person, and application requirements directly with the company.</p>
                </section>
                <h2 class="moa-document-heading">Notarized MOA document</h2>
                <iframe id="viewIframe" title="Notarized MOA document"></iframe>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-modal-close" data-bs-dismiss="modal">
                    <i class="fa fa-times me-1"></i> Close
                </button>
                <button type="button" class="btn-modal-submit" onclick="printRegularPreview()">
                    <i class="fa fa-print me-1"></i> Print
                </button>
            </div>
        </div>
    </div>
</div>

<!-- =============== VOUCHER MODAL =============== -->
<div class="modal fade" id="voucherModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content" style="border-radius:16px; overflow:hidden; border:none; box-shadow:0 20px 60px rgba(0,0,0,0.25);">
            <div class="modal-header" style="background: linear-gradient(135deg, #7f0000 0%, #dc2626 100%); color:#fff; padding:14px 18px; border-bottom:none;">
                <h5 class="modal-title" style="font-size:15px; font-weight:700; color:#fff; display:flex; align-items:center; gap:8px; margin:0;">
                    <i class="fa fa-ticket-alt"></i> Voucher Preview
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" style="filter:brightness(0) invert(1); opacity:0.85;"></button>
            </div>
            <div class="modal-body" style="padding: 0; height: 75vh; min-height: 400px; background:#f8fafc;">
                <iframe id="voucherIframe" style="width:100%; height:100%; border:none; display:block;"></iframe>
            </div>
            <div class="modal-footer" style="padding:10px 16px; background:#fff; border-top:1px solid #f0f0f0;">
                <button type="button" class="btn-modal-close" data-bs-dismiss="modal">
                    <i class="fa fa-times me-1"></i> Close
                </button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script type="module" src="https://unpkg.com/ionicons@5.5.2/dist/ionicons/ionicons.esm.js"></script>
<script nomodule src="https://unpkg.com/ionicons@5.5.2/dist/ionicons/ionicons.js"></script>

<script>
    window.companiesConfig = {
        selectedCreateEndYear: @json($selectedCreateEndYear ?? null),
        showVoucherModal: @json(session('showVoucherModal'))
    };
</script>

<!-- =============== CONFIRM MOA LOCK MODAL =============== -->
<div class="modal fade" id="confirmMoaLockModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius: 16px; border: none; overflow: hidden; box-shadow: 0 10px 30px rgba(0,0,0,0.2);">
            <div class="modal-header" style="background: #fff5f5; border-bottom: 1px solid #fee2e2;">
                <h5 class="modal-title" style="color: var(--red); font-weight: 700; display: flex; align-items: center; gap: 8px; font-size: 16px;">
                    <i class="fa fa-exclamation-triangle"></i> Confirm MOA Lock
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" style="padding: 24px;">
                <p style="font-size: 14px; color: #374151; line-height: 1.6; margin-bottom: 14px;">
                    Are you sure you want to proceed with <strong id="confirmCompanyNameText" style="color:#111827;">this company</strong>?
                </p>
                <div style="background: #fff1f2; border: 1px solid #fecdd3; border-radius: 12px; padding: 14px; font-size: 13px; color: #9f1239; line-height: 1.5;">
                    <i class="fa fa-lock me-1"></i> <strong>Important:</strong> Once confirmed, your selection will be <strong>locked</strong>. You will not be able to browse or select other company MOAs without prior approval from your Internship Coordinator.
                </div>
            </div>
            <div class="modal-footer" style="background: #fafafa;">
                <button type="button" class="btn-modal-close" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn-modal-submit" id="btnConfirmLockSubmit">
                    <i class="fa fa-lock me-1"></i> Yes, Confirm & Lock Selection
                </button>
            </div>
        </div>
    </div>
</div>

<!-- =============== REQUEST UNLOCK MODAL =============== -->
<div class="modal fade" id="requestUnlockModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-unlock-content">
            <div class="modal-header modal-unlock-header">
                <div class="modal-unlock-header-left">
                    <div class="modal-unlock-icon">
                        <i class="fa fa-key"></i>
                    </div>
                    <div>
                        <h5 class="modal-title modal-unlock-title">
                            Request MOA Unlock
                        </h5>
                        <p class="modal-unlock-subtitle">Coordinator approval required</p>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form action="{{ route('student.moa.requestUnlock') }}" method="POST">
                @csrf
                <div class="modal-body modal-unlock-body">
                    <p class="modal-unlock-tip">
                        <i class="fa fa-info-circle me-1" style="color:#2563eb;"></i> Select your purpose and provide a clear explanation for your OJT Coordinator.
                    </p>

                    <label class="modal-field-label">
                        <i class="fa fa-tasks"></i> Request Purpose <span style="color:#ef4444;">*</span>
                    </label>
                    <select name="request_type" id="modalRequestType" class="modal-field-input" required>
                        <option value="edit">Edit MOA Details / Replace File</option>
                        <option value="unlink">Remove / Unlink MOA</option>
                        <option value="switch_external">Switch from In-House OJT to External MOA</option>
                    </select>

                    <label class="modal-field-label">
                        <i class="fa fa-comment-alt"></i> Reason for Request <span style="color:#ef4444;">*</span>
                    </label>
                    <textarea name="reason" rows="4" class="modal-field-input" style="width:100%; font-family: inherit; resize: vertical;" placeholder="e.g. Need to update company address / replacement PDF file..." required minlength="5"></textarea>
                </div>
                <div class="modal-footer modal-unlock-footer">
                    <button type="button" class="btn-modal-close" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-modal-submit btn-unlock-submit">
                        <i class="fa fa-paper-plane me-1"></i> Submit Request
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- =============== CONFIRM IN-HOUSE OJT LOCK MODAL =============== -->
<div class="modal fade" id="confirmInhouseLockModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-inhouse-content">
            <div class="modal-header modal-inhouse-header">
                <h5 class="modal-title modal-inhouse-title">
                    <i class="fa fa-university"></i> Confirm School In-House OJT
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form action="{{ route('student.moa.toggleInhouse') }}" method="POST">
                @csrf
                <input type="hidden" name="is_inhouse" value="1">
                <div class="modal-body modal-inhouse-body">
                    <p class="inhouse-modal-text">
                        Are you sure you want to register for <strong>School In-House OJT</strong>?
                    </p>
                    <div class="inhouse-modal-disclaimer">
                        <i class="fa fa-lock me-1"></i> <strong>Important Disclaimer:</strong> Once confirmed, your selection will be <strong>locked</strong> to School In-House OJT mode. You will not be able to upload or link to an external company MOA without prior unlock approval from your Internship Coordinator.
                    </div>
                </div>
                <div class="modal-footer modal-inhouse-footer">
                    <button type="button" class="btn-modal-close" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-modal-submit btn-inhouse-submit">
                        <i class="fa fa-lock me-1"></i> Yes, Confirm & Lock Selection
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<script src="{{ vasset('assets/js/upload-size-guard.js') }}"></script>
<script src="{{ vasset('assets/js/voice-input.js') }}"></script>

    @include('partials.moa-renewal-history')
    @include('partials.upload-validation')
    <script src="{{ vasset('js/components/moa-duplicate-check.js') }}"></script>
    <script src="{{ vasset('js/student/companies.js') }}?v={{ time() }}" defer></script>
@include('students.setup-tour')
@include('partials.mobile-table-details')
</body>
</html>
