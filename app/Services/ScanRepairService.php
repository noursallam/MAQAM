<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\PointsTransaction;
use App\Models\QrScan;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Finds scans that were saved with no points and credits what the code's prize category gives.
 * A side that already has points is never touched, so running it twice changes nothing.
 */
class ScanRepairService
{
    /**
     * What repair() would credit. Read only.
     *
     * @return Collection<int, array{scan: QrScan, customer_points: int, merchant_points: int}>
     */
    public function pending(): Collection
    {
        return QrScan::with(['customer.user', 'merchant', 'qrCode.categoryPrize', 'transactions'])
            ->where(fn ($q) => $q->where('points_awarded_customer', 0)
                ->orWhere(fn ($m) => $m->whereNotNull('merchant_id')->where('points_awarded_merchant', 0)))
            ->orderBy('id')
            ->get()
            ->map(fn (QrScan $scan) => $this->missing($scan))
            ->filter(fn (array $row) => $row['customer_points'] > 0 || $row['merchant_points'] > 0)
            ->values();
    }

    /**
     * Credit the scans the admin saw in the preview.
     *
     * @param  array<int, int>  $scanIds
     * @return array{scans: int, customer_points: int, merchant_points: int}
     */
    public function repair(array $scanIds): array
    {
        $done = ['scans' => 0, 'customer_points' => 0, 'merchant_points' => 0];

        foreach ($scanIds as $id) {
            $row = DB::transaction(function () use ($id) {
                $scan = QrScan::with(['qrCode.categoryPrize', 'transactions'])->lockForUpdate()->find($id);
                if (! $scan) {
                    return null;
                }

                $row = $this->missing($scan);

                if ($row['customer_points'] > 0) {
                    $customer = Customer::query()->lockForUpdate()->findOrFail($scan->customer_id);
                    $customer->points_balance += $row['customer_points'];
                    $customer->total_points_earned += $row['customer_points'];
                    $customer->save();
                    app(RankService::class)->promoteIfEarned($customer);

                    PointsTransaction::create([
                        'customer_id' => $customer->id,
                        'merchant_id' => $scan->merchant_id,
                        'qr_scan_id' => $scan->id,
                        'type' => 'earn',
                        'amount' => $row['customer_points'],
                        'description' => 'تصليح نقاط مسح QR — '.$scan->qrCode->serial_code,
                        'balance_after' => $customer->points_balance,
                        'transaction_date' => now(),
                    ]);

                    $scan->points_awarded_customer = $row['customer_points'];
                }

                if ($row['merchant_points'] > 0) {
                    $scan->points_awarded_merchant = $row['merchant_points'];
                }

                $scan->save();

                return $row;
            });

            if ($row && ($row['customer_points'] > 0 || $row['merchant_points'] > 0)) {
                $done['scans']++;
                $done['customer_points'] += $row['customer_points'];
                $done['merchant_points'] += $row['merchant_points'];
            }
        }

        return $done;
    }

    /**
     * @return array{scan: QrScan, customer_points: int, merchant_points: int}
     */
    private function missing(QrScan $scan): array
    {
        $code = $scan->qrCode;
        $customerPoints = 0;
        $merchantPoints = 0;

        if ((int) $scan->points_awarded_customer === 0 && $scan->transactions->where('amount', '>', 0)->isEmpty()) {
            // The code's own value first; codes saved with 0 fall back to their category
            $customerPoints = (int) ($code?->points_awarded ?: $code?->categoryPrize?->points_value);
        }

        if ($scan->merchant_id && (int) $scan->points_awarded_merchant === 0) {
            $pointsForCalculation = $customerPoints > 0
                ? $customerPoints
                : (int) ($scan->points_awarded_customer
                         ?: $code?->points_awarded
                         ?: $code?->categoryPrize?->points_value);
            $merchantPoints = (int) round($pointsForCalculation * 0.10);
        }

        return ['scan' => $scan, 'customer_points' => $customerPoints, 'merchant_points' => $merchantPoints];
    }
}
