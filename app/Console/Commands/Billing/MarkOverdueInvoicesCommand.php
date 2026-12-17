<?php

namespace App\Console\Commands\Billing;

use App\Jobs\billing\MarkOverdueInvoicesJob;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;


#[Signature('billing:mark-overdue
    {--fecha= : Fecha de referencia (Y-m-d), por defecto hoy}
    {--solo-sin-abonos : Ignora las facturas con pagos parciales}
    {--dry-run : Muestra las facturas sin modificarlas}
    {--queue : Envía el proceso a la cola}
')]
#[Description('Marca como vencidas las facturas con saldo al llegar la fecha de corte')]
class MarkOverdueInvoicesCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $date = $this->option('fecha');
        $dryRun = (bool)$this->option('dry-run');

        if ($date && !$dryRun && Carbon::createFromFormat('Y-m-d', $date)->startOfDay()->gt(Carbon::today())) {
            $this->error("Una fecha futura solo se permite con --dry-run");
            return self::FAILURE;
        }

        $job = new MarkOverdueInvoicesJob(
            date: $date,
            onlyWithoutPayments: (bool)$this->option('solo-sin-abonos'),
            dryRun: $dryRun,
        );

        //  El dry-run siempre corre en el momento para poder mostrar la tabla
        if ($this->option('queue') && !$dryRun) {
            dispatch($job);
            $this->info("Job despachado");
            return self::SUCCESS;
        }

        $results = app()->call([$job, 'handle']);

        if ($dryRun) {
            $this->table(['Factura', 'Cliente', 'Saldo'], $results['invoices']);
        }

        $this->info(count($results['invoices']) . ($dryRun ? ' facturas pasarían a vencidas' : ' facturas marcadas como vencidas'));

        return $results['errors'] === 0 ? self::SUCCESS : self::FAILURE;
    }

}
