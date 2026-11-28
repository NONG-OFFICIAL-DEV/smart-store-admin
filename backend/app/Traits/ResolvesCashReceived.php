<?php

namespace App\Traits;

use Illuminate\Http\Request;

/**
 * Splits a cash payment into the physical amounts the cashier actually
 * counted at the till, per currency — a map (`{"USD": 5.00, "KHR": 5000}`)
 * instead of one base-currency number ("cash_tendered") that the receipt
 * then had to fabricate a second currency line for. Only USD/KHR are
 * meaningful today (every other part of this app — exchange rate,
 * tenant currency setting, print templates — is hardcoded to this pair),
 * but the map shape means a future currency is a new key, not a new
 * column/migration. A caller with neither received_usd/received_khr (an
 * older client, or a non-cash payment method) falls back to treating
 * `cash_tendered` as entirely in the tenant's base currency.
 */
trait ResolvesCashReceived
{
    /**
     * @return array{0: array<string, float>, 1: float} [receivedAmounts, receivedBase]
     *   receivedBase is the total received converted into the tenant's base
     *   currency — compare it against the order total, or derive change
     *   from it (`max(0, round($receivedBase - $totalAmount, 2))`, only for
     *   payment_method === 'cash' — other methods have no "change").
     */
    protected function resolveCashReceived(Request $request, float $exchangeRate, string $baseCurrency, float $totalAmount): array
    {
        return $this->splitCashReceived(
            $request->filled('received_usd') ? (float) $request->received_usd : null,
            $request->filled('received_khr') ? (float) $request->received_khr : null,
            $request->filled('cash_tendered') ? (float) $request->cash_tendered : null,
            $exchangeRate,
            $baseCurrency,
            $totalAmount
        );
    }

    /** Same as resolveCashReceived(), for a plain validated array (e.g. TableSessionService::paySession(), which has no Request). */
    protected function resolveCashReceivedFromArray(array $paymentData, float $exchangeRate, string $baseCurrency, float $totalAmount): array
    {
        return $this->splitCashReceived(
            isset($paymentData['received_usd']) ? (float) $paymentData['received_usd'] : null,
            isset($paymentData['received_khr']) ? (float) $paymentData['received_khr'] : null,
            isset($paymentData['cash_tendered']) ? (float) $paymentData['cash_tendered'] : null,
            $exchangeRate,
            $baseCurrency,
            $totalAmount
        );
    }

    private function splitCashReceived(?float $receivedUsd, ?float $receivedKhr, ?float $legacyCashTendered, float $exchangeRate, string $baseCurrency, float $totalAmount): array
    {
        if ($receivedUsd === null && $receivedKhr === null) {
            $legacyTendered = $legacyCashTendered ?? $totalAmount;
            $receivedUsd = $baseCurrency === 'USD' ? $legacyTendered : 0.0;
            $receivedKhr = $baseCurrency === 'KHR' ? $legacyTendered : 0.0;
        } else {
            $receivedUsd ??= 0.0;
            $receivedKhr ??= 0.0;
        }

        $receivedBase = $baseCurrency === 'KHR'
            ? $receivedKhr + ($receivedUsd * $exchangeRate)
            : $receivedUsd + ($receivedKhr / $exchangeRate);

        $receivedAmounts = array_filter(
            ['USD' => $receivedUsd, 'KHR' => $receivedKhr],
            fn($amount) => $amount > 0
        );

        return [$receivedAmounts, $receivedBase];
    }
}
