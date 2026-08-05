@extends('layouts.vendor')

@section('title', 'Transfer review')

@section('content')
    <div class="page-heading">
        <div><h1>Transfer review</h1><p class="code">{{ $transfer->transfer_id }}</p></div>
        <a class="button button-secondary" href="{{ route('vendor.transfers.index') }}">Back</a>
    </div>

    <div class="grid grid-2">
        <section class="card card-body">
            <h2>Authority and devices</h2>
            <dl class="details-list">
                <div><dt>Status</dt><dd>{{ $transfer->status }}</dd></div>
                <div><dt>License model</dt><dd>{{ $transfer->license->license_model }}</dd></div>
                <div><dt>Old installation</dt><dd class="code">{{ $transfer->oldInstallation->installation_id }} ({{ $transfer->oldInstallation->status }})</dd></div>
                <div><dt>New installation</dt><dd class="code">{{ $transfer->newInstallation->installation_id }} ({{ $transfer->newInstallation->status }})</dd></div>
                <div><dt>Expires</dt><dd>{{ $transfer->expires_at?->toIso8601String() }}</dd></div>
                <div><dt>Correlation</dt><dd class="code">{{ $transfer->audit_correlation_id }}</dd></div>
            </dl>
        </section>
        <section class="card card-body">
            <h2>Restore evidence</h2>
            <pre class="code">{{ json_encode($transfer->evidence, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
        </section>
    </div>

    @if ($transfer->status === 'identity_verified')
        @if ($transfer->license->license_model === 'perpetual')
            <div class="notice">Warning: the old perpetual offline file cannot be remotely recalled. Approval blocks future renewal/reissue and marks the old installation transferred, but does not promise immediate revocation.</div>
        @endif
        <div class="grid grid-2" style="margin-top: 18px">
            <form class="card card-body" method="POST" action="{{ route('vendor.transfers.approve', $transfer) }}">
                @csrf
                <h2>Approve transfer</h2>
                <div class="field"><label>Current password</label><input type="password" name="current_password" required autocomplete="current-password"></div>
                @if ($transfer->license->license_model === 'perpetual')
                    <label class="checkbox-item"><input type="checkbox" name="acknowledge_offline_limitation" value="1" required><span>I acknowledge that the old offline artifact cannot be remotely recalled.</span></label>
                @endif
                <button class="button button-primary" type="submit">Approve atomically</button>
            </form>
            <form class="card card-body" method="POST" action="{{ route('vendor.transfers.reject', $transfer) }}">
                @csrf
                <h2>Reject transfer</h2>
                <div class="field"><label>Reason</label><textarea name="reason" required></textarea></div>
                <div class="field"><label>Current password</label><input type="password" name="current_password" required autocomplete="current-password"></div>
                <button class="button button-secondary" type="submit">Reject</button>
            </form>
        </div>
    @endif
@endsection
