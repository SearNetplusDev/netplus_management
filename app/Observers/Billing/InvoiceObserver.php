<?php

namespace App\Observers\Billing;

use App\Models\Billing\InvoiceModel;
use App\Services\v1\management\billing\background\ClientFinancialStatusService;
use App\Services\v1\management\billing\background\InvoiceStatusService;

class InvoiceObserver
{
    public function __construct(
        private ClientFinancialStatusService $financialStatusService,
        private InvoiceStatusService         $invoiceStatusService,
    )
    {
    }

    /***
     * Cuando se crea la factura asigna su estado inicial según el período
     * y actualiza el estado financiero del cliente
     * @param InvoiceModel $invoice
     * @return void
     */
    public function created(InvoiceModel $invoice): void
    {
        $invoice->loadMissing('period');

        // Si el estado cambia, el evento updated se encarga del estado financiero
        if (!$this->invoiceStatusService->updateInvoiceStatusByPeriod($invoice)) {
            $this->financialStatusService->updateClientFinancialStatus($invoice->client_id, updateInvoiceStatuses: false);
        }
    }

    /**
     * Actualiza estado financiero cuando se actualiza una factura.
     * Un cambio de montos (pago, recálculo) solo ajusta el estado por saldo;
     * las transiciones por fecha (pendiente → vencida) son del proceso programado.
     * @param InvoiceModel $invoice
     * @return void
     */
    public function updated(InvoiceModel $invoice): void
    {
        if (!$invoice->wasChanged(['paid_amount', 'balance_due', 'billing_status_id'])) {
            return;
        }

        if ($invoice->wasChanged(['paid_amount', 'balance_due'])) {
            // Se guarda en silencio para no volver a disparar este observer
            $this->invoiceStatusService->updateInvoiceStatusByBalance($invoice);
        }

        $this->financialStatusService->updateClientFinancialStatus($invoice->client_id, updateInvoiceStatuses: false);
    }

    /***
     * Actualiza estado financiero cuando se elimina una factura
     * @param InvoiceModel $invoice
     * @return void
     */
    public function deleted(InvoiceModel $invoice): void
    {
        $this->financialStatusService->updateClientFinancialStatus($invoice->client_id, updateInvoiceStatuses: false);
    }
}
