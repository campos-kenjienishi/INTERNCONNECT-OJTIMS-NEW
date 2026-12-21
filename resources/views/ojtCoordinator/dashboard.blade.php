<!DOCTYPE html>
    <html lang="en">
    <head>
    
        <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
        <meta charset="UTF-8">
        <meta http-equiv="X-UA-Compatible" content="IE=edge">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>InternConnect - Dashboard</title>
        <link rel="shortcut icon" href="{{ vasset('images/final-puptg_logo-ojtims_nbg.png') }}" type="image/png">
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.13.0/css/all.min.css">
        <link rel="stylesheet" href="//cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
        <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/css/bootstrap.min.css">
        <link rel="stylesheet" href="{{ vasset('css/dashboard-global.css') }}">
        <script>
            (function(){
                try {
                    if (localStorage.getItem('internconnect_sidebar_collapsed') === 'true' && window.innerWidth > 900) {
                        document.documentElement.classList.add('sidebar-is-collapsed');
                    }
                } catch(e){}
            })();
        </script>

    <link rel="stylesheet" href="{{ vasset('css/coordinator/dashboard.css') }}?v={{ time() }}">
    <link rel="stylesheet" href="{{ vasset('css/components/announcement-audience.css') }}">
    <link rel="stylesheet" href="{{ vasset('css/darkmode.css') }}?v={{ time() }}">
    <script src="{{ vasset('js/darkmode.js') }}"></script>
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

        <a href="{{ url('/accountinfo') }}" class="sidebar-user">
            <div class="user-avatar">
                @if(isset($data->profile_photo) && $data->profile_photo)
                    <img src="{{ asset('storage/' . $data->profile_photo) }}" alt="Profile">
                @else
                    <i class="fa fa-user-tie"></i>
                @endif
            </div>
            <div class="user-info">
                <span class="user-name">{{ $data->full_name }}</span>
                <span class="user-role">OJT Coordinator</span>
            </div>
        </a>

        <nav class="sidebar-nav">
            <a href="{{ url('/dashboard') }}" class="nav-item active">
                <span class="nav-icon"><i class="fa fa-home"></i></span>
                <span class="nav-label">Dashboard</span>
                <span class="tooltip-label">Dashboard</span>
            </a>
            <a href="{{ url('/studentLists') }}" class="nav-item">
                <span class="nav-icon"><i class="fa fa-users"></i></span>
                <span class="nav-label">Students</span>
                <span class="tooltip-label">Students</span>
            </a>
            <a href="{{ url('/professorTab') }}" class="nav-item">
                <span class="nav-icon"><i class="fa fa-chalkboard-teacher"></i></span>
                <span class="nav-label">Professors</span>
                <span class="tooltip-label">Professors</span>
            </a>
            <a href="{{ url('/uploadpage') }}" class="nav-item">
                <span class="nav-icon"><i class="fa fa-file-upload"></i></span>
                <span class="nav-label">Upload Templates</span>
                <span class="tooltip-label">Upload Templates</span>
            </a>
            <a href="{{ url('/maintenance') }}" class="nav-item">
                <span class="nav-icon"><i class="fa fa-cogs"></i></span>
                <span class="nav-label">Maintenance</span>
                <span class="tooltip-label">Maintenance</span>
            </a>
            <a href="{{ url('/MOA') }}" class="nav-item">
                <span class="nav-icon"><i class="fa fa-file-contract"></i></span>
                <span class="nav-label">MOA</span>
                <span class="tooltip-label">MOA</span>
            </a>
            <a href="{{ route('coordinator.completion-certificates.index') }}" class="nav-item">
                <span class="nav-icon"><i class="fa fa-certificate"></i></span>
                <span class="nav-label">COC Validation</span>
                <span class="tooltip-label">COC Validation</span>
            </a>
            <div class="nav-group-reports">
                <a href="{{ url('/reports') }}" class="nav-item nav-item-reports">
                    <span class="nav-icon"><i class="fa fa-chart-bar"></i></span>
                    <span class="nav-label">Reports</span>
                    <span class="tooltip-label">Reports</span>
                </a>
                <div class="nav-sub">
                    <a href="{{ url('/reports') }}" class="nav-sub-item">
                        <i class="fa fa-user-graduate"></i> Student OJT Info
                    </a>
                    <a href="{{ url('/reportsExpired') }}" class="nav-sub-item">
                        <i class="fa fa-file-contract"></i> MOA
                    </a>
                </div>
            </div>
            <a href="{{ url('/analytics') }}" class="nav-item">
                <span class="nav-icon"><i class="fa fa-chart-line"></i></span>
                <span class="nav-label">Analytics</span>
                <span class="tooltip-label">Analytics</span>
            </a>
            <a href="{{ url('/auditlog') }}" class="nav-item">
            <span class="nav-icon"><i class="fa fa-clipboard-list"></i></span>
            <span class="nav-label">Audit Log</span>
            <span class="tooltip-label">Audit Log</span>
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
                    <i class="fa fa-user-shield"></i>
                    OJT Coordinator
                </div>
            </div>
        </div>

        <!-- Page Content -->
        <div class="page-content">

            <!-- Page Header -->
            <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:20px; flex-wrap:wrap; gap:10px;">
                <h1 style="font-size:26px; font-weight:800; letter-spacing:-0.5px;">
                    Home <span style="color:var(--red);">Dashboard</span>
                </h1>
                <div style="display:flex; align-items:center; gap:12px; flex-wrap:wrap;">
                    <a href="{{ route('professor_home') }}" class="btn-switch-view">
                        <i class="fa fa-exchange-alt"></i>
                        Switch to Professor View
                    </a>
                </div>
            </div>

<!-- Red welcome banner, no date inside -->
<div class="welcome-banner">
    <div class="welcome-text">
        <h2>Welcome to your coordinator dashboard</h2>
        <p>
            For first-time users, please watch these how-to videos to get familiar with the coordinator workflow.
        </p>
        <div class="welcome-actions">
            <a href="https://www.youtube.com/playlist?list=PLyMOKHLwy4fOPcBDkY_buk3Ol98a91zWW" target="_blank" rel="noopener noreferrer" class="welcome-video-btn">
                <i class="fab fa-youtube"></i>
                How To Videos
            </a>
        </div>
    </div>
    <div class="welcome-icon">
        <i class="fa fa-user-shield"></i>
    </div>
</div>

            <!-- Stats Row -->
            <div class="stats-row">
                <a href="{{ url('/studentLists') }}" class="stat-card">
                    <div class="stat-card-left">
                        <div class="stat-num">{{ $roleCount }}</div>
                        <div class="stat-name">Total Students</div>
                        <div class="stat-change up">
                            <i class="fa fa-users" style="font-size:10px;"></i> Enrolled
                        </div>
                    </div>
                    <div class="stat-icon-box red">
                        <i class="fa fa-users"></i>
                    </div>
                </a>

                <a href="{{ url('/professorTab') }}" class="stat-card">
                    <div class="stat-card-left">
                        <div class="stat-num">{{ $roleCountP }}</div>
                        <div class="stat-name">Total Professors</div>
                        <div class="stat-change blue">
                            <i class="fa fa-chalkboard-teacher" style="font-size:10px;"></i> Active
                        </div>
                    </div>
                    <div class="stat-icon-box blue">
                        <i class="fa fa-chalkboard-teacher"></i>
                    </div>
                </a>

                <a href="{{ url('/uploadpage') }}" class="stat-card">
                    <div class="stat-card-left">
                        <div class="stat-num">{{ $fileCount }}</div>
                        <div class="stat-name">Uploaded Templates</div>
                        <div class="stat-change amber">
                            <i class="fa fa-file" style="font-size:10px;"></i> Available
                        </div>
                    </div>
                    <div class="stat-icon-box green">
                        <i class="fa fa-file-upload"></i>
                    </div>
                </a>
            </div>

            @if(!empty($dashboardInsights))
                <div data-ai-insight-card class="bud-ai-insight-card">
                    <div class="bud-ai-header">
                        <div class="bud-ai-brand">
                            <div class="bud-ai-avatar">
                                <i class="fa fa-paw" style="color:#d97706; font-size:18px;"></i>
                                <span class="bud-ai-avatar-pulse"></span>
                            </div>
                            <div class="bud-ai-title-wrap">
                                <h2>Bud AI Intelligence <span>• Coordinator Daily Brief</span></h2>
                                <p>Automated institutional summary, pending action bottlenecks, and key recommendations</p>
                            </div>
                        </div>
                        @php
                            $dashboardAiSource = $dashboardInsights['source'] ?? 'fallback';
                            $dashboardAiLabel = $dashboardAiSource === 'gemini'
                                ? 'Gemini AI'
                                : ($dashboardAiSource === 'openai' ? 'OpenAI' : 'Internal insight');
                        @endphp
                        <div class="bud-ai-actions">
                            <button type="button" data-ai-insight-button data-ai-context="dashboardAiContext" data-ai-endpoint="{{ route('reports.ai.insight') }}" data-ai-token="{{ csrf_token() }}" class="bud-generate-btn">
                                <i class="fa fa-magic"></i> Generate AI Insight
                            </button>
                            <div class="bud-source-badge" data-ai-badge-wrap>
                                <i class="fa fa-brain"></i> <span data-ai-badge>{{ $dashboardAiLabel }}</span>
                            </div>
                        </div>
                    </div>
                    <div data-ai-result-panel class="bud-ai-body" style="display:none;">
                        <div data-ai-status style="display:none; margin-bottom:12px; font-size:12px; font-weight:700; color:#059669;"></div>
                        <div data-ai-summary-card class="bud-ai-summary-card">
                            <p data-ai-summary style="margin:0; line-height:1.7;">{{ $dashboardInsights['summary'] ?? 'No dashboard insight available.' }}</p>
                        </div>

                        <div data-ai-pillars-grid class="bud-pillars-grid">
                            <div class="bud-pillar highlights">
                                <div class="bud-pillar-title"><i class="fa fa-chart-line"></i> Key Trends & Findings</div>
                                <ul data-ai-findings class="bud-pillar-list">
                                    @forelse(($dashboardInsights['key_findings'] ?? []) as $item)
                                        <li>{{ $item }}</li>
                                    @empty
                                        <li>No key findings available.</li>
                                    @endforelse
                                </ul>
                            </div>
                            <div class="bud-pillar watchouts">
                                <div class="bud-pillar-title"><i class="fa fa-exclamation-triangle"></i> Watchouts & Risks</div>
                                <ul data-ai-watchouts class="bud-pillar-list">
                                    @forelse(($dashboardInsights['watchouts'] ?? []) as $item)
                                        <li>{{ $item }}</li>
                                    @empty
                                        <li>No major watchouts detected.</li>
                                    @endforelse
                                </ul>
                            </div>
                            <div class="bud-pillar actions">
                                <div class="bud-pillar-title"><i class="fa fa-tasks"></i> Recommended Actions</div>
                                <ul data-ai-actions class="bud-pillar-list">
                                    @forelse(($dashboardInsights['recommendations'] ?? []) as $item)
                                        <li>{{ $item }}</li>
                                    @empty
                                        <li>No actions suggested.</li>
                                    @endforelse
                                </ul>
                            </div>
                        </div>

                        @php
                            $dashboardPromptSuggestions = [
                                ['label' => 'Priorities', 'question' => 'What should we prioritize today based on this dashboard?'],
                                ['label' => 'Risk', 'question' => 'What risks does this dashboard show and why?'],
                                ['label' => 'Action plan', 'question' => 'Create a short coordinator action plan from this dashboard.'],
                            ];

                            if (($pendingStudents ?? 0) > 0) {
                                $dashboardPromptSuggestions[] = ['label' => 'Pending students', 'question' => 'How should we handle the pending student accounts shown here?'];
                            }

                            if (($pendingRequirements ?? 0) > 0) {
                                $dashboardPromptSuggestions[] = ['label' => 'Pending files', 'question' => 'What should we do about the pending requirement files?'];
                            }

                            if (($expiredMoaCount ?? 0) > 0) {
                                $dashboardPromptSuggestions[] = ['label' => 'MOA renewals', 'question' => 'What should be done about the expired MOA records?'];
                            }
                        @endphp

                        <div style="margin-top:18px; border-top:1px solid #f0f0f0; padding-top:16px;">
                            <div style="display:flex; align-items:flex-start; justify-content:space-between; gap:12px; flex-wrap:wrap; margin-bottom:12px;">
                                <div>
                                    <div style="font-size:13px; font-weight:800; color:#1f2937;">Ask AI about this dashboard</div>
                                    <div style="font-size:12px; color:#888; margin-top:2px;">Click a suggested prompt to ask instantly, or type your own question and press Ask.</div>
                                </div>
                                <div style="display:grid; gap:7px;">
                                    <div style="font-size:11px; font-weight:800; color:#991b1b; text-transform:uppercase; letter-spacing:.6px;">Suggested prompts</div>
                                    <div style="display:flex; gap:8px; flex-wrap:wrap;">
                                        @foreach($dashboardPromptSuggestions as $suggestion)
                                            <button type="button" class="dashboard-ai-quick-question" data-question="{{ $suggestion['question'] }}" style="display:inline-flex; align-items:center; gap:7px; border:1.5px solid #fecaca; background:#fff; color:#991b1b; border-radius:9px; padding:9px 12px; font-family:'Poppins',sans-serif; font-size:12px; font-weight:800; cursor:pointer; box-shadow:0 2px 8px rgba(220,38,38,0.08);"><i class="fa fa-bolt" style="width:18px; height:18px; border-radius:6px; background:#fee2e2; display:inline-flex; align-items:center; justify-content:center; font-size:10px; color:#dc2626;"></i>{{ $suggestion['label'] }}</button>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                            <div style="display:grid; grid-template-columns:minmax(0, 1fr) auto; gap:10px; align-items:start;">
                                <div class="voice-mic-host" style="position:relative; width:100%;">
                                    <textarea id="dashboardAiQuestionInput" rows="3" placeholder="Ask about pending approvals, files, placements, MOAs, or next actions..." style="width:100%; min-height:82px; border:1px solid #e5e7eb; border-radius:12px; padding:12px 44px 12px 14px; font-family:'Poppins',sans-serif; font-size:13px; resize:vertical;"></textarea>
                                </div>
                                <button type="button" id="dashboardAskAiBtn" style="height:44px; border:none; border-radius:12px; padding:0 18px; background:linear-gradient(135deg, #10b981 0%, #059669 100%); color:#fff; font-family:'Poppins',sans-serif; font-size:13px; font-weight:800; cursor:pointer; display:inline-flex; align-items:center; gap:8px; box-shadow:0 3px 10px rgba(16,185,129,0.25);"><i class="fa fa-paper-plane"></i> Ask</button>
                            </div>
                            <div id="dashboardAiAskStatus" style="display:none; margin-top:10px; font-size:12px; color:#777;"></div>
                            <div id="dashboardAiAnswer" style="display:none; margin-top:12px; background:#fff7f7; border:1px solid #fecaca; border-radius:12px; padding:14px;">
                                <div style="font-size:12px; font-weight:800; color:#b91c1c; margin-bottom:8px;">AI Answer</div>
                                <p id="dashboardAiAnswerText" style="margin:0; color:#374151; line-height:1.7; font-size:13px;"></p>
                                <div id="dashboardAiNextStepsWrap" style="display:none; margin-top:10px;">
                                    <div style="font-size:12px; font-weight:800; color:#b91c1c; margin-bottom:6px;">Next Steps</div>
                                    <ul id="dashboardAiNextSteps" style="margin:0; padding-left:18px; color:#374151; line-height:1.6; font-size:13px;"></ul>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            @endif

            <!-- Live Academic Chrono & Calendar Hub -->
            <div class="chrono-calendar-hub">
                <!-- Left Pane: Live Time & Date Station -->
                <div class="chrono-station-pane">
                    <div class="chrono-pane-top">
                        <div class="chrono-tag-pill">
                            <i class="fa fa-clock"></i>
                            <span>Philippine Standard Time</span>
                            <span class="chrono-utc-tag">UTC+8</span>
                        </div>
                        <div class="chrono-live-chip">
                            <span class="chrono-pulse-core"></span>
                            <span>LIVE</span>
                        </div>
                    </div>

                    <div class="chrono-digit-display">
                        <!-- Left: Moving Clock Design -->
                        <div class="chrono-moving-clock-wrap">
                            <div class="chrono-analog-clock" id="chronoMovingClock">
                                <div class="clock-dial-marks" id="chronoDialMarks"></div>
                                <div class="chrono-hand chrono-hour-hand" id="chronoHourHand"></div>
                                <div class="chrono-hand chrono-min-hand" id="chronoMinHand"></div>
                                <div class="chrono-hand chrono-sec-hand" id="chronoSecHand"></div>
                                <div class="chrono-clock-pivot"></div>
                            </div>
                        </div>

                        <!-- Right: Hours, Minutes, Seconds Digits -->
                        <div class="chrono-digits-pod-group">
                            <div class="chrono-digit-pod">
                                <span class="pod-val" id="dashHours">--</span>
                                <span class="pod-lbl">Hours</span>
                            </div>
                            <span class="chrono-digit-sep">:</span>
                            <div class="chrono-digit-pod">
                                <span class="pod-val" id="dashMins">--</span>
                                <span class="pod-lbl">Minutes</span>
                            </div>
                            <span class="chrono-digit-sep">:</span>
                            <div class="chrono-digit-pod chrono-sec-pod">
                                <span class="pod-val" id="dashSecs">--</span>
                                <span class="pod-lbl">Seconds</span>
                            </div>
                            <div class="chrono-ampm-badge" id="dashAmPm">--</div>
                        </div>
                    </div>

                    <div class="chrono-date-strip">
                        <div class="chrono-date-icon-wrap">
                            <i class="fa fa-calendar-check"></i>
                        </div>
                        <div class="chrono-date-meta">
                            <span class="chrono-day-name" id="dashDayName">Loading...</span>
                            <span class="chrono-full-date" id="dashFullDate">Loading date...</span>
                        </div>
                    </div>

                    <div class="chrono-pane-footer">
                        <div class="chrono-greeting-wrap">
                            <span class="chrono-greeting-icon" id="dashGreetingIcon"><i class="fa fa-sun"></i></span>
                            <span class="chrono-greeting-msg" id="dashGreetingMsg">Good day</span>
                            @if(!empty($data->full_name))
                                <span class="chrono-greeting-user">, {{ $data->full_name }}</span>
                            @endif
                        </div>
                        <div class="chrono-sync-pill">
                            <i class="fa fa-shield-alt"></i> Official Academic Clock
                        </div>
                    </div>
                </div>

                <!-- Vertical Divider -->
                <div class="chrono-hub-divider"></div>

                <!-- Right Pane: Interactive Academic Calendar -->
                <div class="chrono-calendar-pane">
                    <div class="cal-pane-header">
                        <div class="cal-pane-title-group">
                            <div class="cal-header-icon-box">
                                <i class="fa fa-calendar-alt"></i>
                            </div>
                            <div>
                                <span class="cal-kicker-label">Academic Calendar</span>
                                <h3 class="cal-current-month" id="dashCalMonthLabel">Loading...</h3>
                            </div>
                        </div>
                        <div class="cal-nav-group">
                            <button type="button" class="cal-nav-arrow-btn" id="dashCalPrev" title="Previous Month" aria-label="Previous Month">
                                <i class="fa fa-chevron-left"></i>
                            </button>
                            <button type="button" class="cal-nav-today-btn" id="dashCalToday" title="Jump to Today">
                                Today
                            </button>
                            <button type="button" class="cal-nav-arrow-btn" id="dashCalNext" title="Next Month" aria-label="Next Month">
                                <i class="fa fa-chevron-right"></i>
                            </button>
                        </div>
                    </div>

                    <div class="cal-pane-grid-wrap">
                        <div class="cal-grid-weekdays">
                            <span>Sun</span>
                            <span>Mon</span>
                            <span>Tue</span>
                            <span>Wed</span>
                            <span>Thu</span>
                            <span>Fri</span>
                            <span>Sat</span>
                        </div>
                        <div class="cal-grid-days" id="dashCalGrid">
                            <!-- Populated dynamically by JS -->
                        </div>
                    </div>

                    <div class="cal-pane-footer">
                        <div class="cal-legend-item">
                            <span class="legend-circle legend-today"></span> Today
                        </div>
                        <div class="cal-legend-item">
                            <span class="legend-circle legend-selected"></span> Selected: <strong id="dashCalSelectedLabel">Loading...</strong>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Dashboard Grid -->
            <div class="dashboard-grid">

                <!-- ===== LEFT: Create Announcement ===== -->
                <div class="panel-card">
                    <div class="panel-card-header">
                        <div class="panel-header-icon">
                            <i class="fa fa-bullhorn"></i>
                        </div>
                        <div>
                            <h2>Create Announcement</h2>
                            <p>Reach selected students and OJT professors</p>
                        </div>
                    </div>

                    <form method="POST" action="{{ url('/announcements') }}" id="targetedAnnouncementForm" data-feedback="off">
                        @csrf
                        <div class="panel-card-body">

                            <div class="field-group">
                                <label class="field-label" for="title">
                                    <i class="fa fa-heading"></i> Announcement Title
                                </label>
                                <input class="field-input" type="text" id="title" name="title"
                                    placeholder="e.g. OJT Orientation Schedule"
                                    value="{{ old('title') }}" maxlength="255" required>
                            </div>

                            <div class="field-group">
                                <label class="field-label" for="content">
                                    <i class="fa fa-align-left"></i> Content
                                </label>
                                <textarea class="field-input" id="content" name="content"
                                        rows="5"
                                        placeholder="Write your announcement message here..."
                                        maxlength="20000" required>{{ old('content') }}</textarea>
                            </div>

                            @include('partials.announcement-audience')

                        </div>

                        <div class="panel-card-footer">
                            <button type="submit" class="btn-submit" @disabled(!$announcementOptions['ready'])>
                                <i class="fa fa-paper-plane"></i> Preview and Publish
                            </button>
                        </div>
                    </form>
                </div>

                <!-- ===== RIGHT: InternConnect AI Assistant ===== -->
                <x-dashboard-ai-hero :role="'coordinator'" />

            </div>

            @include('partials.announcement-designations')

            <div class="panel-card" style="margin-top:22px;">
                <div class="panel-card-header">
                    <div class="panel-header-icon">
                        <i class="fa fa-list"></i>
                    </div>
                    <div>
                        <h2>My Announcements</h2>
                        <p>Review or delete announcements you posted</p>
                    </div>
                    <div class="announcement-toolbar">
                        <select id="coordinatorAnnouncementSort" class="announcement-sort-select" aria-label="Sort announcements by date">
                            <option value="desc" selected>Newest first</option>
                            <option value="asc">Oldest first</option>
                        </select>
                    </div>
                </div>
                <div class="panel-card-body announcement-table-wrap" style="padding:0;">
                    <table id="coordinatorAnnouncementTable" class="announcement-manage-table">
                        <colgroup>
                            <col style="width:42%;">
                            <col style="width:18%;">
                            <col style="width:24%;">
                            <col style="width:16%;">
                        </colgroup>
                        <thead>
                            <tr>
                                <th>Title</th>
                                <th>Audience</th>
                                <th>Posted</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach(($announcements ?? []) as $announcement)
                                <tr>
                                    <td class="announcement-title-cell">
                                        <strong>{{ $announcement->title }}</strong>
                                        <span>{{ Str::limit($announcement->content, 90) }}</span>
                                        @if($announcement->email_payload)
                                            <div class="announcement-email-status">
                                                <strong><i class="fa fa-envelope"></i> Email notifications</strong>
                                                @foreach(['queued' => 'Queued', 'sending' => 'Processing', 'sent' => 'Sent', 'captured' => 'Captured (test)', 'failed' => 'Failed', 'skipped' => 'Skipped', 'uncertain' => 'Needs review'] as $status => $label)
                                                    @if(($announcement->email_summary[$status] ?? 0) > 0)
                                                        <small>{{ $label }}: {{ $announcement->email_summary[$status] }}</small>
                                                    @endif
                                                @endforeach
                                                <small>Sent means mail-service acceptance, not guaranteed inbox delivery or a read receipt. Refresh to update counts.</small>
                                                @if(($announcement->email_summary['uncertain'] ?? 0) > 0)
                                                    <small>Some delivery results are unknown. Review the mail provider's records before considering another email; these are not retried automatically.</small>
                                                @endif
                                            </div>
                                        @endif
                                    </td>
                                    <td>{{ $announcement->audience_label }}
                                        @if($announcement->targeting)
                                            <span class="announcement-recipient-summary">{{ implode(', ', $announcement->targeting['programs'] ?? []) ?: 'All Programs' }}</span>
                                            <span class="announcement-recipient-summary">{{ $announcement->targeting['school_year'] ?: 'All School Years' }} · {{ $announcement->targeting['semester'] ?: 'All Semesters' }}</span>
                                            <span class="announcement-recipient-summary">{{ $announcement->targeting['student_count'] }} students · {{ $announcement->targeting['professor_count'] }} professors</span>
                                        @endif
                                    </td>
                                    <td data-order="{{ \Carbon\Carbon::parse($announcement->created_at)->timestamp }}">
                                        {{ \Carbon\Carbon::parse($announcement->created_at)->format('M d, Y h:i A') }}
                                    </td>
                                    <td>
                                        <button type="button"
                                                class="btn-edit-announcement"
                                                data-bs-toggle="modal"
                                                data-bs-target="#editAnnouncementModal"
                                                data-announcement-id="{{ $announcement->id }}"
                                                data-announcement-title="{{ e($announcement->title) }}"
                                                data-announcement-content="{{ e($announcement->content) }}"
                                                data-announcement-action="{{ route('announcements.update', $announcement->id) }}">
                                            <i class="fa fa-pen"></i> Edit
                                        </button>
                                        <form method="POST" action="{{ route('announcements.destroy', $announcement->id) }}" class="delete-announcement-form" data-announcement-title="{{ e($announcement->title) }}" style="display:inline;">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn-delete-announcement">
                                                <i class="fa fa-trash"></i> Delete
                                            </button>
                                        </form>
                                        @if(($announcement->email_summary['failed'] ?? 0) > 0)
                                            <form method="POST" action="{{ route('announcements.emails.retry', $announcement->id) }}" class="retry-announcement-email-form">
                                                @csrf
                                                <button type="submit" class="announcement-email-retry"><i class="fa fa-redo"></i> Retry failed emails</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="modal fade" id="editAnnouncementModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">
                            <i class="fa fa-pen"></i> Edit Announcement
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <form id="editAnnouncementForm" method="POST" action="">
                        @csrf
                        @method('PUT')
                        <div class="modal-body">
                            <p class="announcement-audience-hint">Editing changes the message only. The original recipients stay unchanged. To reach a different audience, create a new announcement.</p>
                            <label class="field-label">
                                <i class="fa fa-heading"></i> Announcement Title
                            </label>
                            <input class="field-input" type="text" name="title" id="editAnnouncementTitle" required>

                            <label class="field-label">
                                <i class="fa fa-align-left"></i> Content
                            </label>
                            <textarea class="field-input" name="content" id="editAnnouncementContent" rows="6" required></textarea>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn-modal-close" data-bs-dismiss="modal">
                                <i class="fa fa-times me-1"></i> Cancel
                            </button>
                            <button type="submit" class="btn-submit">
                                <i class="fa fa-save"></i> Update Announcement
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

<footer class="dashboard-footer" style="justify-content: center; flex-direction: column; align-items: center; text-align: center; gap: 6px;">
    <div style="display:flex; align-items:center; gap:8px;">
        <img src="{{ vasset('images/final-puptg_logo-ojtims_nbg.png') }}" class="footer-logo" alt="PUP">
        <span class="footer-copy">
            &copy; 1998&ndash;2026 <span>Polytechnic University of the Philippines</span>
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

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/js/bootstrap.bundle.min.js"></script>
    <script src="//cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script type="module" src="https://unpkg.com/ionicons@5.5.2/dist/ionicons/ionicons.esm.js"></script>
    <script nomodule src="https://unpkg.com/ionicons@5.5.2/dist/ionicons/ionicons.js"></script>

    <script>
        window.dashboardAiContext = {
            report_type: 'coordinator_dashboard',
            metrics: {
                total_records: @json($roleCount ?? 0),
                professors: @json($roleCountP ?? 0),
                uploaded_templates: @json($fileCount ?? 0),
                announcements: @json(isset($announcements) ? $announcements->count() : 0),
                approved_students: @json($approvedStudents ?? 0),
                pending_students: @json($pendingStudents ?? 0),
                pending_files: @json($pendingRequirements ?? 0),
                total_companies: @json($partnerCompanies ?? 0),
                records_with_ojt: @json($placedStudents ?? 0),
                missing_ojt: @json($unplacedStudents ?? 0),
                expired_moa: @json($expiredMoaCount ?? 0)
            },
            insight: @json($dashboardInsights ?? null),
            askUrl: @json(route('reports.ai.ask')),
            csrfToken: @json(csrf_token())
        };
    </script>
    <script src="{{ vasset('js/coordinator/dashboard.js') }}?v={{ time() }}"></script>
    <script src="{{ vasset('js/coordinator/announcement-audience.js') }}"></script>
    <script src="{{ vasset('js/sidebar-persist.js') }}"></script>
    <script src="{{ vasset('js/ai-insight-controls.js') }}"></script>
    <script src="{{ vasset('assets/js/voice-input.js') }}"></script>
    @include('partials.password-setup-modal')
    @include('students.terms_modal')
    <script src="{{ vasset('js/mobile-utils.js') }}"></script>
@include('partials.mobile-table-details')
</body>
    </html>
