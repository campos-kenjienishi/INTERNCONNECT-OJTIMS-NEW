@if($remindOjtInformation ?? false)
@once
<link rel="stylesheet" href="{{ vasset('css/student/ojt-information-reminder.css') }}">
<aside class="ojt-information-reminder" role="note" aria-labelledby="ojtInformationReminderTitle">
    <div class="ojt-information-reminder-icon"><i class="fa fa-info-circle" aria-hidden="true"></i></div>
    <div class="ojt-information-reminder-copy">
        <h2 id="ojtInformationReminderTitle">Remember to complete your OJT information</h2>
        <p>You have uploaded or selected an MOA, but your company name or workplace address is still missing from OJT Information. Before you start OJT, save your actual company, address, department, role, schedule, and supervisor details so your professor has the correct placement information.</p>
        <p class="ojt-information-reminder-hint">This is only a reminder. You can continue browsing and using the system.</p>
    </div>
    <a href="{{ url('/student/ojtinfo') }}" class="ojt-information-reminder-action"><i class="fa fa-edit" aria-hidden="true"></i> Update OJT information</a>
</aside>
@endonce
@endif
