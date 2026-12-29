@extends('admin.layouts.app')

@section('title', __('admin.qr.repair_title'))
@section('subtitle', __('admin.qr.repair_subtitle'))

@section('actions')
<a href="{{ route('admin.scans.index') }}" class="ui-btn ui-btn-ghost">{{ __('admin.cancel') }}</a>
@endsection

@section('content')
@if($rows->isEmpty())
    <div class="ui-empty">{{ __('admin.qr.repair_none') }}</div>
@else
    <div class="ui-card-static mb-4 p-4 text-sm">
        {{ __('admin.qr.repair_summary', ['scans' => $rows->count(), 'customer' => $rows->sum('customer_points'), 'merchant' => $rows->sum('merchant_points')]) }}
    </div>

    <div class="ui-card-static">
        <div class="ui-table-wrap">
            <table class="ui-table">
                <thead>
                    <tr>
                        <th>{{ __('admin.qr.serial') }}</th>
                        <th>{{ __('admin.orders.customer') }}</th>
                        <th>{{ __('admin.qr.pts_customer') }}</th>
                        <th>{{ __('admin.qr.repair_merchant') }}</th>
                        <th>{{ __('admin.qr.pts_merchant') }}</th>
                        <th>{{ __('admin.qr.repair_date') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($rows as $row)
                        <tr>
                            <td dir="ltr">{{ $row['scan']->qrCode?->serial_code }}</td>
                            <td>{{ $row['scan']->customer?->user?->full_name ?? '#'.$row['scan']->customer_id }}</td>
                            <td class="font-semibold">{{ $row['customer_points'] ? '+'.$row['customer_points'] : '—' }}</td>
                            <td>{{ $row['scan']->merchant?->business_name ?? '—' }}</td>
                            <td class="font-semibold">{{ $row['merchant_points'] ? '+'.$row['merchant_points'] : '—' }}</td>
                            <td dir="ltr">{{ $row['scan']->scanned_at?->format('Y-m-d H:i') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <form method="POST" action="{{ route('admin.scans.repair.run') }}" class="mt-4"
          onsubmit="if(!confirm(@js(__('admin.qr.repair_confirm')))) return false; this.querySelector('button').disabled = true;">
        @csrf
        {{-- Only what is listed above gets credited; one field keeps long lists under PHP's input limit --}}
        <input type="hidden" name="scan_ids" value="{{ $rows->pluck('scan.id')->implode(',') }}">
        <button class="ui-btn ui-btn-primary">{{ __('admin.qr.repair_run') }}</button>
    </form>
@endif
@endsection
