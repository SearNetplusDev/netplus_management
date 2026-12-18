<?php

namespace App\Services\v1\management\billing\background;

use App\Enums\v1\General\BillingStatus;
use App\Enums\v1\General\CommonStatus;
use App\Models\Billing\InvoiceModel;
use App\Services\v1\network\MikrotikInternetService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

class OverdueServiceCutService
{
    /**
     * Procesa el corte de los servicios morosos.
     * Solo se cortan los servicios que aparecen en los ítems de las facturas vencidas (sin prórroga activa),
     * de modo que un cliente con varios servicios no pierde los que están solventes.
     * Agrupa los servicios a cortar por servidor de autenticación para abrir una única conexión Mikrotik por
     * servidor en lugar de por servicio.
     *
     * @param bool $dryRun
     * @return void
     */
    public function cutOverdueClients(bool $dryRun = false): void
    {
        Log::channel('cut-service')->info("Iniciando corte de servicios morosos", ['dryRun' => $dryRun]);

        $serversToCut = [];

        InvoiceModel::query()
            ->with([
                'items' => fn($q) => $q
                    ->where('status_id', CommonStatus::ACTIVE->value)
                    ->whereNotNull('service_id'),
                'items.service' => fn($q) => $q->where('status_id', CommonStatus::ACTIVE->value),
                'items.service.internet.profile',
                'items.service.node.auth_server',
            ])
            ->where('billing_status_id', BillingStatus::OVERDUE->value)
            ->where('status_id', CommonStatus::ACTIVE->value)
            ->whereDoesntHave('extensions', function ($q) {
                $q->where('status_id', CommonStatus::ACTIVE->value)
                    ->whereDate('extended_due_date', '>=', Carbon::now());
            })
            ->chunkById(50, function ($invoices) use (&$serversToCut) {
                foreach ($invoices as $invoice) {
                    foreach ($invoice->items as $item) {
                        $service = $item->service;

                        //  Servicio inactivo/eliminado: no hay nada que cortar
                        if (!$service) continue;

                        $credentials = $service->internet;

                        if (!$credentials) {
                            Log::channel('cut-service')
                                ->error("Credenciales no encontradas para el servicio {$service->id}", [
                                    'client_id' => $invoice->client_id,
                                    'invoice_id' => $invoice->id,
                                ]);
                            continue;
                        }

                        /**
                         * El servicio apunta a un nodo; el router Mikrotik es el servidor de autenticación del nodo
                         * (nodo.server_id) no el ID del nodo.
                         * auth_server ya viene filtrado por estado activo
                         */
                        $authServer = $service->node?->auth_server;

                        if (!$authServer) {
                            Log::channel('cut-service')
                                ->error("El nodo no tiene un servidor de autenticación activo para el servicio {$service->id}", [
                                    'client_id' => $invoice->client_id,
                                    'invoice_id' => $invoice->id,
                                    'node_id' => $service->node_id,
                                    'server_id' => $service->node?->server_id,
                                ]);
                            continue;
                        }

                        $serversToCut[$authServer->id]['server'] ??= $authServer->toArray();

                        /**
                         * Indexando por service_id: si el mismo servicio aparece en más de una factura
                         * vencida (o en varios ítems), no se duplica
                         */
                        $serversToCut[$authServer->id]['services'][$service->id] = [
                            'client_id' => $invoice->client_id,
                            'node_id' => $service->node_id,
                            'user' => $credentials->user,
                            'debt_profile' => $credentials->profile?->debt_profile,
                        ];
                    }
                }
            });

        $totalServices = array_sum(array_map(fn($s) => count($s['services']), $serversToCut));

        if ($dryRun) {
            Log::channel('cut-service')->info("Dry-run: se cortarían los servicios", [
                'total_services' => $totalServices,
                'total_servidores' => count($serversToCut),
                'servicios_por_servidor' => array_map(fn($s) => array_keys($s['services']), $serversToCut),
            ]);
            return;
        }

        foreach ($serversToCut as $serverId => $data) {
            $this->cutServicesOnServer(
                serverId: (int)$serverId,
                server: $data['server'],
                services: $data['services']
            );

            Log::channel('cut-service')->info("Finalizando corte de servicios morosos", [
                'total_services' => $totalServices,
                'total_servidores' => count($serversToCut),
            ]);
        }
    }

    /**
     * Corta todos los servicios de un mismo servidor Mikrotik en una sola conexión.
     *
     * @param int $serverId
     * @param array $server
     * @param array $services
     * @return void
     */
    private function cutServicesOnServer(int $serverId, array $server, array $services): void
    {
        $updates = [];

        foreach ($services as $serviceId => $data) {
            if (!$data['user']) {
                Log::channel('cut-service')
                    ->error("Usuario PPPoE vacío para servicio {$serviceId}, se omite", [
                        'client_id' => $data['client_id'],
                        'server_id' => $serverId,
                    ]);
                continue;
            }

            if (!$data['debt_profile']) {
                Log::channel('cut-service')
                    ->error("El perfil no tiene debt_profile configurado para servicio {$serviceId}, se omite", [
                        'client_id' => $data['client_id'],
                        'server_id' => $serverId,
                    ]);
                continue;
            }

            $updates[] = [
                'name' => $data['user'],
                'data' => ['profile' => $data['debt_profile']],
            ];
        }

        if (empty($updates)) return;

        try {
            $mikrotikInternetService = app(MikrotikInternetService::class);

            //  disconnectActive: cierra la sesión PPPoE activa para que el cliente reconecte por el perfil de deuda
            $results = $mikrotikInternetService->updateMultipleUsers(
                server: $server,
                updates: $updates,
                disconnectActive: true,
            );

            foreach ($results as $username => $result) {
                if (!($result['OK'] ?? false)) {
                    Log::channel('cut-service')
                        ->error("Error cortando servicio por morosidad", [
                            'server_id' => $serverId,
                            'pppoe_user' => $username,
                            'error' => $result['error'] ?? 'desconocido',
                            'raw_result' => $result
                        ]);
                }
            }
        } catch (Throwable $e) {
            Log::channel('cut-service')
                ->error("Error al conectar con el servidor Mikrotik para el corte masivo", [
                    'server_id' => $serverId,
                    'servicios' => array_keys($services),
                    'error' => $e->getMessage(),
                ]);
        }
    }
}
