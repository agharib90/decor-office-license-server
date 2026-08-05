@extends('layouts.vendor')

@section('title', 'License transfers')

@section('content')
    <div class="page-heading">
        <div>
            <h1>License transfer requests</h1>
            <p>Review replacement-device evidence before moving commercial authority.</p>
        </div>
    </div>

    <div class="card table-wrap">
        <table>
            <thead><tr><th>Transfer</th><th>Customer / license</th><th>Old device</th><th>New device</th><th>Status</th><th>Requested</th></tr></thead>
            <tbody>
            @forelse ($transfers as $transfer)
                <tr>
                    <td><a class="code" href="{{ route('vendor.transfers.show', $transfer) }}">{{ $transfer->transfer_id }}</a></td>
                    <td>{{ $transfer->license->customer->name }}<div class="code muted">{{ $transfer->license->license_id }}</div></td>
                    <td class="code">{{ $transfer->oldInstallation->installation_id }}</td>
                    <td class="code">{{ $transfer->newInstallation->installation_id }}</td>
                    <td><span class="badge badge-trial">{{ $transfer->status }}</span></td>
                    <td>{{ $transfer->requested_at?->format('Y-m-d H:i') }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="empty">No transfer requests.</td></tr>
            @endforelse
            </tbody>
        </table>
        {{ $transfers->links() }}
    </div>
@endsection
