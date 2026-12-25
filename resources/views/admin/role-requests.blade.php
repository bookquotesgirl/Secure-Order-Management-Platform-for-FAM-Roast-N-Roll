<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Role-change requests | FAM Roast N' Roll</title>
    <link rel="stylesheet" href="{{ asset('css/style.css') }}">
    <link rel="stylesheet" href="{{ asset('css/mfa.css') }}">
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}">
</head>
<body>
<main class="admin-wrap">
    <h1>Role-change requests</h1>
    <p><a href="{{ url('/') }}">Home</a></p>

    @if (session('status'))
        <p class="mfa-notice" role="status">{{ session('status') }}</p>
    @endif

    @if ($errors->any())
        <div class="mfa-error" role="alert">
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @can('create', \App\Models\RoleChangeRequest::class)
        <section class="admin-card">
            <h2>New request</h2>
            <form method="POST" action="{{ route('role-requests.store') }}">
                @csrf
                <label for="target_email">User's email</label>
                <input id="target_email" name="target_email" type="email" required value="{{ old('target_email') }}">

                <label for="role_id">New role</label>
                <select id="role_id" name="role_id" required>
                    @foreach ($roles as $role)
                        @if (! $isManager || in_array($role->name, ['customer', 'order_staff'], true))
                            <option value="{{ $role->id }}" @selected(old('role_id') == $role->id)>{{ $role->name }}</option>
                        @endif
                    @endforeach
                </select>

                @unless ($isManager)
                    <label for="branch_id">Branch (for branch roles)</label>
                    <select id="branch_id" name="branch_id">
                        <option value="">None</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}" @selected(old('branch_id') == $branch->id)>{{ $branch->name }}</option>
                        @endforeach
                    </select>
                @endunless

                <label for="justification">Why is this change needed?</label>
                <textarea id="justification" name="justification" rows="3" required minlength="10" maxlength="500">{{ old('justification') }}</textarea>

                <button type="submit" class="mfa-button">Submit for approval</button>
            </form>
        </section>
    @endcan

    <section class="admin-card">
        <h2>Requests</h2>
        <table class="admin-table">
            <thead>
            <tr><th>#</th><th>User</th><th>Change</th><th>Requested by</th><th>Status</th><th>Decision</th></tr>
            </thead>
            <tbody>
            @forelse ($requests as $r)
                <tr>
                    <td>{{ $r->id }}</td>
                    <td>{{ $r->target?->email }}</td>
                    <td>
                        {{ $r->fromRole?->name }} to {{ $r->toRole?->name }}
                        @if ($r->toBranch) ({{ $r->toBranch->name }}) @endif
                        <br><small>{{ $r->justification }}</small>
                    </td>
                    <td>{{ $r->requester?->email }}</td>
                    <td>{{ $r->status }}</td>
                    <td>
                        @can('approve', $r)
                            <form method="POST" action="{{ route('role-requests.approve', $r) }}">
                                @csrf
                                <input type="text" name="note" maxlength="500" placeholder="Note (optional)">
                                <button type="submit">Approve</button>
                                <button type="submit" formaction="{{ route('role-requests.reject', $r) }}">Reject</button>
                            </form>
                        @elseif ($r->isPending())
                            <small>Waiting for another administrator</small>
                        @else
                            {{ $r->approver?->email }} {{ $r->decided_at?->format('Y-m-d H:i') }}
                            @if ($r->decision_note)<br><small>{{ $r->decision_note }}</small>@endif
                        @endcan
                    </td>
                </tr>
            @empty
                <tr><td colspan="6">No requests yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>
</main>
</body>
</html>
