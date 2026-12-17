<?php

namespace App\Jobs\billing;

use App\Enums\v1\General\BillingStatus;
use App\Enums\v1\General\CommonStatus;
use App\Models\Billing\InvoiceModel;
use App\Services\v1\management\billing\background\ClientFinancialStatusService;
use App\Services\v1\management\billing\background\InvoiceStatusService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

class MarkOverdueInvoicesJob implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public int $tries = 3;
    public int $timeout = 600;
    public int $backoff = 60;
    public int $uniqueFor = 900;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public ?string $date = null,
        public bool    $onlyWithoutPayments = false,
        public bool    $dryRun = false,
    )
    {
    }

    /**
     * Ejecuta el Job para marcar como vencidas las facturas.
     *
     * @param InvoiceStatusService $invoiceStatusService
     * @param ClientFinancialStatusService $financialStatusService
     * @return array
     */
    public function handle(
        InvoiceStatusService         $invoiceStatusService,
        ClientFinancialStatusService $financialStatusService,
    ): array
    {
        // Sin fecha explícita se usa el día en que se ejecuta el job.
        $date = $this->date
            ? Carbon::createFromFormat('Y-m-d', $this->date)->startOfDay()
            : Carbon::today();

        $results = [
            'invoices' => [],
            'errors' => 0,
        ];

        InvoiceModel::query()
            ->with(['period', 'extensions'])
            ->where('status_id', CommonStatus::ACTIVE->value)
            ->whereIn('billing_status_id', [
                BillingStatus::ISSUED->value,
                BillingStatus::PENDING->value,
                BillingStatus::PARTIALLY_PAID->value,
            ])
            ->where('balance_due', '>', 0)
            ->when($this->onlyWithoutPayments, fn($q) => $q->where('paid_amount', '<=', 0))
            ->whereHas('period', fn($q) => $q->whereDate('cutoff_date', '<=', $date))
            ->chunkById(100, function ($invoices) use (
                $invoiceStatusService,
                $financialStatusService,
                $date,
                &$results
            ) {
                $clientIds = [];

                foreach ($invoices as $invoice) {
                    try {
                        //  Descarta las que tienen prórroga vigente
                        if (!$invoiceStatusService->isOverdue(invoice: $invoice, referenceDate: $date)) continue;

                        if (!$this->dryRun) {
                            $invoiceStatusService->updateInvoiceStatusByPeriod(
                                invoice: $invoice,
                                referenceDate: $date,
                                quiet: true
                            );
                            $clientIds[$invoice->client_id] = $invoice->client_id;
                        }

                        $results['invoices'][] = [$invoice->id, $invoice->client_id, $invoice->balance_due];
                    } catch (\Throwable $e) {
                        $results['errors']++;

                        Log::channel('invoices')->error("Error venciendo la factura {$invoice->id}", [
                            'error' => $e->getMessage(),
                        ]);
                    }
                }

                //  Se recalcula por bloque: si el job falla a medias, lo ya procesado queda consistente
                if ($clientIds) {
                    $update = $financialStatusService->updateMultipleClients(
                        clientIds: array_values($clientIds),
                        updateInvoiceStatuses: false
                    );

                    foreach ($update['errors'] as $error) {
                        $results['errors']++;

                        Log::channel('invoices')->error($error);
                    }
                }
            });

        Log::channel('invoices')->info("Vencimiento por fecha de corte", [
            'fecha' => $date->toDateString(),
            'dryRun' => $this->dryRun,
            'facturas' => count($results['invoices']),
            'errores' => $results['errors'],
        ]);

        return $results;
    }

    /**
     * Si el job Falla.
     *
     * @param Throwable $e
     * @return void
     */
    public function failed(Throwable $e): void
    {
        Log::channel('invoices')->error("Falló el job de vencimiento de facturas", [
            'error' => $e?->getMessage(),
        ]);
    }
}
