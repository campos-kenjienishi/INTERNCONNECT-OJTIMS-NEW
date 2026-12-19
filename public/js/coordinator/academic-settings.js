(function () {
    function initialize() {
        const start = document.getElementById('current-period-start');
        const end = document.getElementById('current-period-end');
        if (!start || !end) return;
        const updateEnd = function () {
            const year = Number(start.value);
            end.value = start.value && Number.isInteger(year) ? String(year + 1) : '';
        };
        start.addEventListener('input', updateEnd);
        updateEnd();
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialize);
    } else {
        initialize();
    }
})();
