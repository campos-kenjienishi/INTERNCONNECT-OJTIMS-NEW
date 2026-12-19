<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>InternConnect — OJT Completion Review</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="{{ vasset('css/dashboard-global.css') }}">
    <link rel="stylesheet" href="{{ vasset('css/components/academic-settings.css') }}">
    <link rel="stylesheet" href="{{ vasset('css/components/ojt-lifecycle.css') }}">
</head>
<body>
<main class="ojt-lifecycle-page">
    <header class="ojt-lifecycle-heading"><div><h1>OJT Completion Review</h1><p>Coordinator confirmation is required. Students can still log in after OJT completion.</p></div><a class="btn btn-outline-secondary" href="{{ url('/maintenance') }}">Back to Maintenance</a></header>
    @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    @if(!$ready)
        <div class="alert alert-warning">Apply the OJT lifecycle migration first. No student status or access has been changed.</div>
    @elseif(!$period)
        <div class="alert alert-warning">Set one open default school year and semester in Maintenance before reviewing completion.</div>
    @else
        <div class="alert alert-info">Current period: <strong>{{ $period->label }}</strong>. Completion uses each student's saved OJT period, not the academic year last applied by profile sync. Pending, rejected, and missing COCs remain ongoing.</div>
        <form method="POST" action="{{ route('ojt-completion.complete') }}">
            @csrf
            <input type="hidden" name="academic_period_id" value="{{ $period->id }}">
            <div class="ojt-lifecycle-table"><table class="table align-middle"><thead><tr><th>Select</th><th>Student</th><th>OJT Period</th><th>Review</th></tr></thead><tbody>
            @forelse($students as $student)
                @php($review = $reviews[$student->id])
                <tr>
                    <td>@if($review['eligible'])<input type="checkbox" name="student_ids[]" value="{{ $student->id }}" aria-label="Mark {{ $student->full_name }} OJT completed">@else<span class="text-secondary">Keep ongoing</span>@endif</td>
                    <td><strong>{{ $student->full_name ?: 'Student account unavailable' }}</strong><small class="d-block">{{ $student->studentNum }}</small></td>
                    <td>{{ $student->ojt_period_start && $student->ojt_period_end ? $student->ojt_period_start . '–' . $student->ojt_period_end : 'Unknown' }}<small class="d-block">{{ $student->ojt_semester ?: 'Semester not recorded' }}</small></td>
                    <td><span class="badge {{ $review['eligible'] ? 'text-bg-success' : 'text-bg-warning' }}">{{ $review['eligible'] ? 'Eligible for confirmation' : 'Needs review / ongoing' }}</span><p class="mt-2 mb-0">{{ $review['reason'] }}</p></td>
                </tr>
            @empty<tr><td colspan="4">No ongoing student records to review.</td></tr>@endforelse
            </tbody></table></div>
            <div class="ojt-lifecycle-confirm"><label><input type="checkbox" name="confirmed" value="1" required> I reviewed the selected students and confirm that all OJT obligations are complete. Their account access, documents, and history must remain available.</label><button class="btn btn-danger" type="submit">Mark Selected OJT Completed</button></div>
        </form>
        {{ $students->links('pagination::bootstrap-5') }}
    @endif
</main>
</body>
</html>
