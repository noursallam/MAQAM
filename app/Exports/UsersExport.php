<?php

namespace App\Exports;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class UsersExport implements FromQuery, WithHeadings, WithMapping, ShouldAutoSize
{
    public function __construct(
        private ?string $governorate = null,
        private ?int $merchantId = null,
        // The same search and "frozen" filter as the customers list, so the file matches the screen
        private ?string $search = null,
        private bool $frozenOnly = false,
    ) {}

    public function query(): Builder|EloquentBuilder|Relation
    {
        return Customer::query()
            ->with(['user.boundMerchant', 'rank'])
            ->when($this->governorate, fn ($q) => $q->whereHas('user', fn ($u) => $u->where('governorate', $this->governorate)))
            ->when($this->merchantId, fn ($q) => $q->whereHas('user', fn ($u) => $u->where('bound_merchant_id', $this->merchantId)))
            ->when($this->search, fn ($q, $term) => $q->whereHas('user', fn ($u) => $u->where(fn ($w) => $w
                ->where('full_name', 'like', "%{$term}%")
                ->orWhere('phone_number', 'like', "%{$term}%")
                ->orWhere('phone_number', \App\Support\Phone::normalizeOrKeep($term))
                ->orWhere('email', 'like', "%{$term}%"))))
            ->when($this->frozenOnly, fn ($q) => $q->whereHas('user', fn ($u) => $u->where('is_active', false)))
            ->latest()
            ->orderBy('id');
    }

    public function headings(): array
    {
        return ['الاسم', 'رقم الهاتف', 'المحافظة', 'المنطقة', 'التاجر', 'الرتبة', 'رصيد النقاط', 'إجمالي المكتسب', 'تاريخ التسجيل'];
    }

    public function map($customer): array
    {
        return [
            $customer->user?->full_name,
            $customer->user?->phone_number,
            $customer->user?->governorate,
            $customer->user?->area,
            $customer->user?->boundMerchant?->business_name,
            $customer->rank?->name_ar,
            $customer->points_balance,
            $customer->total_points_earned,
            $customer->created_at?->format('Y-m-d'),
        ];
    }
}
