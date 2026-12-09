@extends('layouts.admin')

@section('title', 'Service requests')

@section('content')
<section class="admin-board">
    <div class="admin-head">
        <div>
            <p class="eyebrow">Admin panel</p>
            <h1>Service requests</h1>
            <p class="admin-lead">Every booking sent from the website contact form.</p>
        </div>
    </div>

    @if (session('status_updated'))
        <p class="admin-banner">Request status updated.</p>
    @endif
    @if (session('request_deleted'))
        <p class="admin-banner">Request removed.</p>
    @endif

    <div class="admin-stats">
        <article><strong>{{ $counts['all'] }}</strong><span>Total</span></article>
        <article><strong>{{ $counts['new'] }}</strong><span>New</span></article>
        <article><strong>{{ $counts['contacted'] }}</strong><span>Contacted</span></article>
        <article><strong>{{ $counts['completed'] }}</strong><span>Completed</span></article>
    </div>

    <div class="admin-toolbar">
        <div class="admin-filters">
            @foreach (['' => 'All', 'new' => 'New', 'contacted' => 'Contacted', 'completed' => 'Completed'] as $value => $label)
                <a href="{{ route('admin.dashboard', array_filter(['status' => $value, 'q' => $search])) }}" class="{{ $status === $value ? 'is-active' : '' }}">{{ $label }}</a>
            @endforeach
        </div>
        <form method="get" action="{{ route('admin.dashboard') }}" class="admin-search">
            @if ($status !== '')
                <input type="hidden" name="status" value="{{ $status }}">
            @endif
            <input type="search" name="q" value="{{ $search }}" placeholder="Search name, phone, area">
            <button type="submit" class="btn btn-primary btn-sm">Search</button>
        </form>
    </div>

    @if ($requests->isEmpty())
        <div class="admin-card admin-empty">
            <h2>No requests yet</h2>
            <p>When a customer sends the booking form, the request will show up here.</p>
        </div>
    @else
        <div class="admin-table-wrap">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Received</th>
                        <th>Customer</th>
                        <th>Service</th>
                        <th>Area</th>
                        <th>Message</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($requests as $item)
                        <tr>
                            <td>{{ $item->created_at->timezone('Asia/Karachi')->format('d M Y, h:i A') }}</td>
                            <td>
                                <strong>{{ $item->name }}</strong>
                                <a href="{{ $item->telUrl() }}">{{ $item->phone }}</a>
                            </td>
                            <td>{{ $item->service }}</td>
                            <td>{{ $item->area }}</td>
                            <td class="admin-message">{{ $item->message ?: '—' }}</td>
                            <td><span class="status-pill status-{{ $item->status }}">{{ ucfirst($item->status) }}</span></td>
                            <td class="admin-actions">
                                <a class="btn btn-primary btn-sm" href="{{ $item->whatsappUrl() }}" target="_blank" rel="noopener">WhatsApp</a>
                                <a class="btn btn-ghost btn-sm" href="{{ $item->telUrl() }}">Call</a>
                                @foreach (['contacted' => 'Contacted', 'completed' => 'Completed', 'new' => 'New'] as $next => $label)
                                    @if ($item->status !== $next)
                                        <form method="post" action="{{ route('admin.requests.update', $item) }}">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="status" value="{{ $next }}">
                                            <button type="submit" class="btn btn-ghost btn-sm">{{ $label }}</button>
                                        </form>
                                    @endif
                                @endforeach
                                <form method="post" action="{{ route('admin.requests.destroy', $item) }}" onsubmit="return confirm('Remove this request?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-ghost btn-sm admin-delete">Delete</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if ($requests->hasPages())
            <div class="admin-pager">
                @if ($requests->onFirstPage())
                    <span class="btn btn-ghost btn-sm is-disabled">Previous</span>
                @else
                    <a class="btn btn-ghost btn-sm" href="{{ $requests->previousPageUrl() }}">Previous</a>
                @endif
                <span>Page {{ $requests->currentPage() }} of {{ $requests->lastPage() }}</span>
                @if ($requests->hasMorePages())
                    <a class="btn btn-ghost btn-sm" href="{{ $requests->nextPageUrl() }}">Next</a>
                @else
                    <span class="btn btn-ghost btn-sm is-disabled">Next</span>
                @endif
            </div>
        @endif
    @endif
</section>
@endsection
