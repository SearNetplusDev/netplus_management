<?php

namespace App\Services\v1\management\billing\background;

use App\Enums\v1\General\BillingStatus;
use App\Enums\v1\General\CommonStatus;
use App\Models\Billing\InvoiceModel;
use Carbon\Carbon;

class InvoiceStatusService
{
    /***
     * Actualiza el estado de una factura basándose en su período y balance.
     * Uso: proceso programado o creación de la factura.
     *
     * @param InvoiceModel $invoice
     * @param Carbon|null $referenceDate
     * @param bool $quiet <<true: guarda sin disparar eventos del modelo>>
     * @return bool
     */
    public function updateInvoiceStatusByPeriod(
        InvoiceModel $invoice,
        ?Carbon      $referenceDate = null,
        bool         $quiet = false,
    ): bool
    {
        if ((int)$invoice->billing_status_id === BillingStatus::CANCELED->value) return false;

        $referenceDate = $referenceDate ?? Carbon::today();

        $newStatus = (float)$invoice->balance_due <= 0
            ? BillingStatus::PAID->value
            : $this->resolveStatusByDate($invoice, $referenceDate);

        return $this->applyStatus($invoice, $newStatus, $quiet);
    }

    /***
     * Ajusta el estado de una factura solo según su saldo, sin escalar por fecha.
     * Uso: pagos, anulación de pagos y recálculos de montos.
     * @param InvoiceModel $invoice
     * @return bool
     */
    public function updateInvoiceStatusByBalance(InvoiceModel $invoice): bool
    {
        $current = (int)$invoice->billing_status_id;

        if ($current === BillingStatus::CANCELED->value) return false;

        if ((float)$invoice->balance_due <= 0) {
            $newStatus = BillingStatus::PAID->value;
        } elseif ($current === BillingStatus::OVERDUE->value) {
            // Sigue con saldo: continúa vencida
            $newStatus = BillingStatus::OVERDUE->value;
        } elseif ((float)$invoice->paid_amount > 0) {
            $newStatus = BillingStatus::PARTIALLY_PAID->value;
        } elseif (in_array($current, [BillingStatus::PAID->value, BillingStatus::PARTIALLY_PAID->value], true)) {
            // Estaba pagada y vuelve a tener saldo sin abonos: se reevalúa por fecha
            $invoice->loadMissing('period');
            $newStatus = $this->resolveStatusByDate($invoice, Carbon::today()) ?? BillingStatus::ISSUED->value;
        } else {
            // Emitida o pendiente: conserva su estado
            $newStatus = $current;
        }

        return $this->applyStatus($invoice, $newStatus, quiet: true);
    }

    /**
     * Indica si una factura con saldo ya debe considerarse vencida.
     * Una prórroga activa reemplaza la fecha de corte del período.
     *
     * @param InvoiceModel $invoice
     * @param Carbon $referenceDate
     * @return bool
     */
    public function isOverdue(InvoiceModel $invoice, Carbon $referenceDate): bool
    {
        if ((float)$invoice->balance_due <= 0) return false;

        $invoice->loadMissing(['period', 'extensions']);
        $reference = $referenceDate->copy()->startOfDay();
        $extendedDate = $invoice->extensions
            ->where('status_id', CommonStatus::ACTIVE->value)
            ->max('extended_due_date');

        //  Con prórroga: vence el día siguiente de la fecha prórroga
        if ($extendedDate) {
            return $reference->gt(Carbon::parse($extendedDate)->startOfDay());
        }

        $cutoffDate = $invoice->period?->cutoff_date;

        //  Sin prórroga: vence el mismo día de corte
        return $cutoffDate && $reference->gte(Carbon::parse($cutoffDate)->startOfDay());
    }

    /***
     * Determina el estado de una factura con saldo según las fechas del período.
     *
     * @param InvoiceModel $invoice
     * @param Carbon $referenceDate
     * @return int|null
     */
    private function resolveStatusByDate(InvoiceModel $invoice, Carbon $referenceDate): ?int
    {
        $period = $invoice->period;

        if (!$period) return null;
        if ($this->isOverdue(invoice: $invoice, referenceDate: $referenceDate)) return BillingStatus::OVERDUE->value;
        if ((float)$invoice->paid_amount > 0) return BillingStatus::PARTIALLY_PAID->value;

        $periodStart = Carbon::parse($period->period_start)->startOfDay();

        if ($referenceDate->copy()->startOfDay()->lt($periodStart)) return BillingStatus::ISSUED->value;

        return BillingStatus::PENDING->value;
    }

    /***
     * Aplica el nuevo estado si es distinto al actual
     * @param InvoiceModel $invoice
     * @param int|null $newStatus
     * @param bool $quiet
     * @return bool
     */
    private function applyStatus(InvoiceModel $invoice, ?int $newStatus, bool $quiet): bool
    {
        if ($newStatus === null || (int)$invoice->billing_status_id === $newStatus) return false;

        $invoice->billing_status_id = $newStatus;
        $quiet ? $invoice->saveQuietly() : $invoice->save();

        return true;
    }

    /***
     * Actualiza los estados de las facturas según las fechas del período
     * @param int|null $periodId <<Si se proporciona, solo actualiza el período>>
     * @return array
     */
    public function updateInvoiceStatuses(?int $periodId = null): array
    {
        $results = [
            'updated' => 0,
            'total' => 0,
            'errors' => []
        ];

        $query = InvoiceModel::query()
            ->with(['period', 'extensions'])
            ->where('status_id', CommonStatus::ACTIVE->value)
            ->whereIn('billing_status_id', [
                BillingStatus::ISSUED->value,
                BillingStatus::PENDING->value,
                BillingStatus::OVERDUE->value,
                BillingStatus::PARTIALLY_PAID->value,
            ]);

        if ($periodId) $query->where('billing_period_id', $periodId);

        $invoices = $query->get();
        $results['total'] = $invoices->count();
        $today = Carbon::today();

        foreach ($invoices as $invoice) {
            try {
                if ($this->updateInvoiceStatusByPeriod(invoice: $invoice, referenceDate: $today)) $results['updated']++;
            } catch (\Exception $e) {
                $results['errors'][] = "Factura {$invoice->id}: {$e->getMessage()}";
            }
        }

        return $results;
    }

    /***
     * Actualiza el estado de una factura específica
     * @param int $invoiceId
     * @return bool
     */
    public function updateSingleInvoiceStatus(int $invoiceId): bool
    {
        $invoice = InvoiceModel::query()->with('period')->findOrFail($invoiceId);

        return $this->updateInvoiceStatusByPeriod($invoice);
    }

    /***
     * Actualiza estados de facturas de un período específico.
     *
     * @param int $periodId
     * @return array
     */
    public function updatePeriodInvoices(int $periodId): array
    {
        return $this->updateInvoiceStatuses($periodId);
    }

    /***
     * Actualiza los estados de múltiple facturas
     * @param array $invoiceIds
     * @return array
     */
    public function updateMultipleInvoices(array $invoiceIds): array
    {
        $results = [
            'updated' => 0,
            'total' => count($invoiceIds),
            'errors' => [],
        ];

        $invoices = InvoiceModel::query()
            ->with('period')
            ->whereIn('id', $invoiceIds)
            ->get();

        foreach ($invoices as $invoice) {
            try {
                if ($this->updateInvoiceStatusByPeriod($invoice)) $results['updated']++;
            } catch (\Exception $e) {
                $results['errors'][] = "Factura {$invoice->id}: {$e->getMessage()}";
            }
        }
        return $results;
    }
}
