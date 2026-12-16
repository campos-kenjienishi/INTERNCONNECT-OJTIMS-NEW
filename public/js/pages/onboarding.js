/* Onboarding Scripts */

    function showOnboardingStep(stepNumber) {
        for (let currentStep = 1; currentStep <= 3; currentStep++) {
            const active = currentStep === stepNumber;
            const done = currentStep < stepNumber;
            document.getElementById('step' + currentStep).classList.toggle('active', active);
            const dot = document.getElementById('dot' + currentStep);
            dot.classList.toggle('active', active);
            dot.classList.toggle('done', done);
            dot.innerHTML = done ? '<i class="fa fa-check" aria-hidden="true"></i>' : String(currentStep);
            const label = document.getElementById('label' + currentStep);
            label.classList.toggle('active', active);
            label.classList.toggle('done', done);
            if (currentStep < 3) {
                document.getElementById('line' + currentStep).classList.toggle('done', done);
            }
        }
        document.body.scrollLeft = 0;
        document.documentElement.scrollLeft = 0;
        window.scrollTo({ top: 0, left: 0, behavior: 'smooth' });
    }

    function goToStep2() {
        document.getElementById('confirm-information').checked = false;
        showOnboardingStep(2);
        if ($.fn.select2) $('select').trigger('change.select2');
    }

    function goToStep1() {
        document.getElementById('confirm-information').checked = false;
        showOnboardingStep(1);
    }

    function validateAcademicInformation() {
        const fields = document.querySelectorAll('#step2 [required]');
        for (const field of fields) {
            if (field.checkValidity()) continue;
            showOnboardingStep(2);
            if (field.tagName === 'SELECT' && $.fn.select2) {
                $(field).select2('open');
            } else {
                field.reportValidity();
            }
            return false;
        }
        return true;
    }

    function goToReview() {
        if (!validateAcademicInformation()) return;
        const form = document.getElementById('onboardForm');
        const values = {};
        for (const name of ['first-name', 'middle-name', 'last-name', 'email']) {
            values[name] = document.getElementById('onboarding-' + name).value;
        }
        for (const name of ['studentNum', 'course', 'semester', 'year_and_section']) {
            values[name] = form.elements.namedItem(name).value;
        }
        values['academic-year'] = form.elements.namedItem('academic_year_start').value + ' – ' + form.elements.namedItem('academic_year_end').value;
        document.querySelectorAll('[data-review]').forEach(element => {
            element.textContent = values[element.dataset.review] || 'Not provided';
        });
        document.getElementById('confirm-information').checked = false;
        showOnboardingStep(3);
        showReviewPage(1);
    }

    function showReviewPage(pageNumber) {
        const personalPage = pageNumber === 1;
        document.getElementById('review-personal').hidden = !personalPage;
        document.getElementById('review-academic').hidden = personalPage;
        document.getElementById('review-progress').textContent = personalPage
            ? 'Review page 1 of 2 — Personal information'
            : 'Review page 2 of 2 — Academic information';
        document.getElementById('confirm-information').checked = false;
        window.scrollTo({ top: 0, left: 0, behavior: 'smooth' });
        document.getElementById('review-title').focus({ preventScroll: true });
    }

    $(document).ready(function() {
        const form = document.getElementById('onboardForm');
        form.addEventListener('submit', function(event) {
            if (!document.getElementById('step3').classList.contains('active')) {
                event.preventDefault();
                goToReview();
                return;
            }
            if (document.getElementById('review-academic').hidden) {
                event.preventDefault();
                showReviewPage(2);
                return;
            }
            if (!validateAcademicInformation() || !document.getElementById('confirm-information').reportValidity()) {
                event.preventDefault();
                return;
            }
            document.getElementById('complete-registration').disabled = true;
        });
        $('#academic_year_start').on('change', function() {
            const startYear = Number(this.value);
            const endYear = startYear ? String(startYear + 1) : '';
            $('#academic_year_end').val(endYear);
            $('#academic_year_end_display').val(endYear);
            if ($.fn.select2) $('#academic_year_end_display').trigger('change.select2');
        });
        if ($.fn.select2) {
            $('select[name="course"]').select2({
                placeholder: 'Select Program...',
                width: '100%'
            });
            $('select[name="semester"]').select2({
                placeholder: 'Select Semester...',
                allowClear: true,
                minimumResultsForSearch: Infinity,
                width: '100%'
            });
            $('select[name="academic_year_start"]').select2({
                placeholder: 'Start Year',
                allowClear: true,
                minimumResultsForSearch: Infinity,
                width: '100%'
            });
            $('#academic_year_end_display').select2({
                placeholder: 'End Year',
                minimumResultsForSearch: Infinity,
                width: '100%',
                disabled: true
            });

            // Set search input placeholder when dropdown opens
            $(document).on('select2:open', function(e) {
                var searchField = document.querySelector('.select2-container--open .select2-search__field');
                if (searchField) {
                    var selectName = $(e.target).attr('name') || '';
                    if (selectName.indexOf('course') !== -1) {
                        searchField.setAttribute('placeholder', 'Search program name...');
                    } else {
                        searchField.setAttribute('placeholder', 'Type to search...');
                    }
                    searchField.focus();
                }
            });
        }
    });
