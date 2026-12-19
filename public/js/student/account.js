/* Student Scripts */

    const SIDEBAR_COLLAPSED_KEY = 'internconnect_sidebar_collapsed';
    const sidebar     = document.getElementById('sidebar');
    const mainContent = document.getElementById('mainContent');
    const menuToggle  = document.getElementById('menuToggle');
    const overlay     = document.getElementById('sidebarOverlay');

    // Restore persisted desktop sidebar state
    if (localStorage.getItem(SIDEBAR_COLLAPSED_KEY) === 'true' && window.innerWidth > 900) {
        if (sidebar) sidebar.classList.add('collapsed');
        if (mainContent) mainContent.classList.add('expanded');
        document.documentElement.classList.add('sidebar-is-collapsed');
    }

    if (menuToggle) {
        menuToggle.addEventListener('click', function () {
            const isMobile = window.innerWidth <= 900;
            if (isMobile) {
                if (sidebar) sidebar.classList.toggle('mobile-open');
                if (overlay) overlay.classList.toggle('active');
            } else {
                sidebar.classList.toggle('collapsed');
                mainContent.classList.toggle('expanded');
                const isCollapsed = sidebar.classList.contains('collapsed');
                localStorage.setItem(SIDEBAR_COLLAPSED_KEY, isCollapsed ? 'true' : 'false');
                if (isCollapsed) {
                    document.documentElement.classList.add('sidebar-is-collapsed');
                } else {
                    document.documentElement.classList.remove('sidebar-is-collapsed');
                }
            }
        });
    }

    if (overlay) {
        overlay.addEventListener('click', function () {
            if (sidebar) sidebar.classList.remove('mobile-open');
            overlay.classList.remove('active');
        });
    }

    // Password toggles
    function setupToggle(toggleId, inputId) {
        const toggle = document.getElementById(toggleId);
        const input  = document.getElementById(inputId);
        if (!toggle || !input) return;

        toggle.addEventListener('click', function () {
            const isHidden = input.type === 'password';
            input.type = isHidden ? 'text' : 'password';
            this.classList.toggle('fa-eye');
            this.classList.toggle('fa-eye-slash');
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        setupToggle('toggleCurrent', 'current_password');
        setupToggle('toggleNew',     'new_password');
        setupToggle('toggleConfirm', 'confirm_password');

        const currentPasswordInput = document.getElementById('current_password');
        const newPasswordInput = document.getElementById('new_password');
        const confirmPasswordInput = document.getElementById('confirm_password');
        const updatePasswordButton = document.getElementById('updatePasswordButton');
        const passwordForm = document.querySelector('#changePasswordModal form');
        const currentPasswordBubble = document.getElementById('currentPasswordBubble');
        const newPasswordBubble = document.getElementById('newPasswordBubble');
        const confirmPasswordBubble = document.getElementById('confirmPasswordBubble');
        const verifyCurrentUrl = passwordForm ? passwordForm.dataset.verifyCurrentUrl : '';
        let currentPasswordState = 'idle';
        let verifyCurrentPasswordTimer = null;
        let verifyCurrentPasswordSequence = 0;

        function isNewPasswordValid(value) {
            return /^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[!@#$%^&*])[A-Za-z\d!@#$%^&*]{8,}$/.test(value);
        }

        function getNewPasswordUnmetRules(value) {
            const unmetRules = [];

            if (value.length < 8) {
                unmetRules.push('Use at least 8 characters.');
            }
            if (!/[A-Z]/.test(value)) {
                unmetRules.push('Add an uppercase letter.');
            }
            if (!/[a-z]/.test(value)) {
                unmetRules.push('Add a lowercase letter.');
            }
            if (!/\d/.test(value)) {
                unmetRules.push('Add a number.');
            }
            if (!/[!@#$%^&*]/.test(value)) {
                unmetRules.push('Add one symbol: ! @ # $ % ^ & *.');
            }
            if (/[^A-Za-z\d!@#$%^&*]/.test(value)) {
                unmetRules.push('Use only these symbols: ! @ # $ % ^ & *.');
            }

            return unmetRules;
        }

        function showBubble(bubble, messages) {
            if (!bubble) {
                return;
            }

            if (!messages.length) {
                bubble.innerHTML = '';
                bubble.classList.remove('active');
                return;
            }

            bubble.innerHTML = messages.map(function (message) {
                return '<div>' + message + '</div>';
            }).join('');
            bubble.classList.add('active');
        }

        function verifyCurrentPassword() {
            if (!currentPasswordInput || !verifyCurrentUrl) {
                return;
            }

            const currentPassword = currentPasswordInput.value.trim();

            if (!currentPassword.length) {
                currentPasswordState = 'idle';
                showBubble(currentPasswordBubble, []);
                syncPasswordModalState();
                return;
            }

            currentPasswordState = 'checking';
            syncPasswordModalState();

            const requestSequence = ++verifyCurrentPasswordSequence;

            fetch(verifyCurrentUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''),
                },
                body: JSON.stringify({
                    current_password: currentPassword,
                }),
            })
            .then(function (response) {
                if (!response.ok) {
                    throw new Error('Verification failed.');
                }

                return response.json();
            })
            .then(function (data) {
                if (requestSequence !== verifyCurrentPasswordSequence) {
                    return;
                }

                currentPasswordState = data.valid ? 'valid' : 'invalid';
                showBubble(currentPasswordBubble, data.valid ? [] : [data.message || 'Current password is incorrect.']);
                syncPasswordModalState();
            })
            .catch(function () {
                if (requestSequence !== verifyCurrentPasswordSequence) {
                    return;
                }

                currentPasswordState = 'idle';
                showBubble(currentPasswordBubble, ['We could not verify the current password right now.']);
                syncPasswordModalState();
            });
        }

        function queueCurrentPasswordVerification() {
            if (verifyCurrentPasswordTimer) {
                clearTimeout(verifyCurrentPasswordTimer);
            }

            verifyCurrentPasswordTimer = setTimeout(verifyCurrentPassword, 350);
        }

        function syncPasswordModalState() {
            if (!currentPasswordInput || !newPasswordInput || !confirmPasswordInput || !updatePasswordButton) {
                return;
            }

            const currentPassword = currentPasswordInput.value.trim();
            const newPassword = newPasswordInput.value.trim();
            const confirmPassword = confirmPasswordInput.value.trim();

            const isCurrentPasswordPresent = currentPassword.length > 0;
            const isCurrentPasswordValid = currentPasswordState === 'valid';
            const unmetRules = getNewPasswordUnmetRules(newPassword);
            const hasValidNewPassword = newPassword.length > 0 && unmetRules.length === 0 && isNewPasswordValid(newPassword);
            const isConfirmPasswordMatching = newPassword === confirmPassword && confirmPassword.length > 0;
            const canSubmit = isCurrentPasswordValid && hasValidNewPassword && isConfirmPasswordMatching;

            updatePasswordButton.disabled = !canSubmit;

            if (!isCurrentPasswordPresent) {
                showBubble(currentPasswordBubble, []);
            } else if (currentPasswordState === 'checking') {
                showBubble(currentPasswordBubble, ['Checking current password...']);
            }

            showBubble(newPasswordBubble, newPassword.length > 0 && !hasValidNewPassword ? unmetRules : []);
            showBubble(confirmPasswordBubble, confirmPassword.length > 0 && !isConfirmPasswordMatching ? ['Confirmation password must match the new password.'] : []);
        }

        [currentPasswordInput, newPasswordInput, confirmPasswordInput].forEach(function (input) {
            if (!input) return;
            input.addEventListener('input', syncPasswordModalState);
        });

        if (currentPasswordInput) {
            currentPasswordInput.addEventListener('input', function () {
                currentPasswordState = currentPasswordInput.value.trim().length ? 'checking' : 'idle';
                queueCurrentPasswordVerification();
            });
            currentPasswordInput.addEventListener('blur', verifyCurrentPassword);
        }

        syncPasswordModalState();
    });


    document.addEventListener('DOMContentLoaded', function () {
        var alertHelper = window.SyncAlert || {
            confirm: function(o) { return Swal.fire({ title: o.title, text: o.subtitle, icon: 'question', showCancelButton: true, showDenyButton: false }); },
            loading: function(o) { return Swal.fire({ title: o.title, text: o.subtitle, allowOutsideClick: false, showConfirmButton: false, showDenyButton: false }); },
            success: function(o) { return Swal.fire({ title: o.title, icon: 'success', showDenyButton: false }); },
            error: function(o) { return Swal.fire({ title: o.title, text: o.message, icon: 'error', showDenyButton: false }); },
            notice: function(o) { return Swal.fire({ title: o.title, text: o.message, icon: 'warning', showDenyButton: false }); }
        };

        // Sync from GuiSIS Handler
        $('#btnSyncGuidance').on('click', function(e) {
            e.preventDefault();

            alertHelper.confirm({
                system: 'guisis',
                title: 'Sync Profile & Academic Period?',
                subtitle: 'Fetch your personal details from GuiSIS and apply the default academic period from InternConnect Maintenance.',
                bullets: [
                    'Checks your program against the official PUPTAS-backed list',
                    'Synchronizes Birthdate, Contact Number, and Home Address',
                    'Updates academic year and semester to the coordinator’s open default period in Maintenance; existing class assignments are not transferred'
                ],
                note: 'Safe Operation: Your existing application files and submissions remain safe.',
                confirmBtnText: 'Yes, Sync My Profile'
            }).then((result) => {
                if (result.isConfirmed) {
                    alertHelper.loading({
                        system: 'guisis',
                        title: 'Connecting to GuiSIS...',
                        subtitle: 'Checking GuiSIS details and the default academic period in Maintenance...',
                        cautionText: 'Please keep this tab open while your profile details are updating.'
                    });

                    $.ajaxSetup({
                        headers: {
                            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                        }
                    });

                    $.ajax({
                        url: (window.studentAccountConfig?.syncGuidanceUrl || '/student/sync-guidance'),
                        type: "POST",
                        data: {
                            _token: $('meta[name="csrf-token"]').attr('content')
                        },
                        success: function(res) {
                            if (res.success) {
                                var d = res.data || {};
                                var changed = d.changed_fields || [];
                                var unchanged = d.unchanged_fields || [];
                                var skipped = d.skipped_fields || [];
                                var escapeText = function(value) { return $('<div>').text(String(value ?? '')).html(); };
                                var syncedList = [];
                                [[changed, 'Updated'], [unchanged, 'Unchanged'], [skipped, 'Skipped']].forEach(function(group) {
                                    group[0].forEach(function(field) {
                                        syncedList.push({ label: escapeText(group[1] + ' — ' + field.label), value: escapeText(field.value + (field.source ? ' (' + field.source + ')' : '')) });
                                    });
                                });

                                alertHelper.success({
                                    system: 'guisis',
                                    title: changed.length ? 'Profile Updated' : 'Sync Checked — No Changes',
                                    subtitle: res.message || 'Your verified student details were synchronized from GuiSIS.',
                                    stats: [
                                        { label: 'Fields Updated', value: changed.length, colorClass: 'text-success', iconType: 'success', icon: 'fa-check-circle' },
                                        { label: 'Data Sources', value: 'GuiSIS + Maintenance', colorClass: 'text-primary', iconType: 'primary', icon: 'fa-university' }
                                    ],
                                    syncedDetails: syncedList,
                                    detailsTitle: 'Profile & Academic Period Sync Results',
                                    detailsCountLabel: 'fields checked',
                                    confirmBtnText: 'Done & Refresh'
                                }).then((result) => {
                                    if (result?.isConfirmed) location.reload();
                                });
                            } else {
                                alertHelper.notice({
                                    system: 'guisis',
                                    title: 'Sync Notice',
                                    message: res.message || 'Unable to sync profile details from Guidance System.'
                                });
                            }
                        },
                        error: function(xhr) {
                            var errMsg = (xhr.responseJSON && xhr.responseJSON.message)
                                ? xhr.responseJSON.message
                                : 'Error connecting to Guidance System (GuiSIS). Please try again.';
                            alertHelper.error({
                                title: 'GuiSIS Sync Failed',
                                message: errMsg
                            });
                        }
                    });
                }
            });
        });
    });

