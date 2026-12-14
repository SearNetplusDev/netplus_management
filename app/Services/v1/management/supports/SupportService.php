<?php

namespace App\Services\v1\management\supports;

use App\DTOs\v1\management\supports\SupportDTO;
use App\Enums\v1\Supports\SupportStatus;
use App\Enums\v1\Supports\SupportType;
use App\Models\Supports\LogModel;
use App\Models\Supports\SupportModel;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SupportService
{
    /**
     * Crea un nuevo registro de soporte técnico.
     * Verifica si el tipo de soporte permite duplicados activos para el mismo cliente,
     * genera un número de ticket único de forma segura ante concurrencia y delega la creación
     * a la estrategia correspondiente.
     *
     * @param SupportDTO $DTO Objeto de transferencia con los datos del soporte a crear.
     * @return SupportModel Instancia del soporte recién creado.
     * @throws \Throwable Sí ocurre algún error durante la transacción en la base de datos.
     */
    public function create(SupportDTO $DTO): SupportModel
    {
        $type = SupportType::from((int)$DTO->type_id);

        return DB::transaction(function () use ($DTO, $type) {
            //  Si el tipo de soportes no permite duplicados, validar
            if (!$type->allowsDuplicates()) {
                $exists = SupportModel::query()
                    ->where('client_id', $DTO->client_id)
                    ->whereIn('status_id', SupportStatus::getActiveStatuses())
                    ->exists();

                if ($exists) {
                    throw ValidationException::withMessages([
                        'client' => 'Este cliente ya tiene un soporte activo.'
                    ]);
                }
            }

            $ticket = $this->createTicketNumber($DTO->type_id);

            //  Buscando estrategia correcta
            $strategy = SupportFactory::make((int)$DTO->type_id);
            return $strategy->handle($DTO->toArray(), $ticket);
        });
    }

    /**
     * Obtiene el detalle de un soporte técnico por su ID junto con sus relaciones principales.
     *
     * @param int $id Identificador único del soporte.
     * @return SupportModel Modelo del soporte con cliente, servicio, detalles y contrato cargados.
     */
    public function read(int $id): SupportModel
    {
        return SupportModel::query()
            ->with(['client', 'service', 'details', 'contract'])
            ->findOrFail($id);
    }

    /**
     * Actualiza un soporte técnico existente utilizando su estrategia correspondiente.
     * Si el nuevo estado corresponde al cierre, registra la fecha de cierre, solución
     * y comentarios, calcula el tiempo de resolución en microsegundos y evalúa su se cumplió el SLA.
     *
     * @param SupportModel $model Instancia del soporte a actualizar.
     * @param SupportDTO $DTO Objeto de transferencia con los datos actualizados.
     * @return SupportModel Instancia del soporte actualizado.
     */
    public function update(SupportModel $model, SupportDTO $DTO): SupportModel
    {
        $strategy = SupportFactory::make((int)$DTO->type_id);
        $support = $strategy->update($model, $DTO->toArray());

        //  Si el soporte se está cerrando
        if ((int)$DTO->status_id === SupportStatus::ENDED->value) {
            $closedAt = Carbon::now();
            $support->closed_at = $closedAt;
            $support->solution = $DTO->solution ?? $support->solution;
            $support->comments = $DTO->comment ?? $support->comments;

            //  Calculando tiempo de resolución
            if ($support->creation_date) {
                $dueDate = Carbon::parse($support->due_date);
                $closedAt = Carbon::parse($support->closed_at);
                $support->resolution_time = $closedAt->diffInMicroseconds($dueDate);

                //  Verificando SLA
                if ($support->due_date && $closedAt->greaterThan($dueDate)) {
                    $support->breached_sla = true;
                } else {
                    $support->breached_sla = false;
                }
            }
            $support->save();
        }
        return $support;
    }

    /**
     * Renderiza la representación imprimible o visual de un ticket de soporte.
     *
     * @param SupportModel $support Instancia del soporte del cual se generará el ticket.
     * @return string Contenido renderizado del ticket (HTML, vista o plantilla según la estrategia).
     */
    public function printTicket(SupportModel $support): string
    {
        $strategy = TicketFactory::make((int)$support->type_id);
        return $strategy->render($support);
    }

    /**
     * Obtiene el historial de registros (logs) asociados a un soporte técnico.
     *
     * @param int $id Identificador único del soporte.
     * @return array { ticket: string|null, collection: Collection<int, LogModel>}
     * Arreglo asociativo con el número de ticket y la colección de logs con el usuario relacionado.
     */
    public function getLogs(int $id): array
    {
        $query = LogModel::query()
            ->with(['user:id,name'])
            ->where('support_id', $id)
            ->get();

        return [
            'ticket' => $query->first()?->support?->ticket_number,
            'collection' => $query,
        ];
    }

    /**
     * Genera un número de ticket correlativo y único por prefijo y año en curso.
     * Utiliza `pg_advisory_xact_lock` en PostgreSQL para evitar condiciones de carrera (race conditions)
     * cuando dos peticiones intentan generar un ticket del mismo tipo simultáneamente. Incluye registros
     * eliminados lógicamente (`withTrashed`) para evitar reutilizar correlativos.
     *
     * @param int $type Identificador numérico del tipo de soporte
     * @return string Código de ticket formateado (Ej. `NETPLUS-INI-2026-00001`)
     * @throws \UnhandledMatchError Si el valor de `$type` no está contemplado en el `match`.
     */
    private function createTicketNumber(int $type): string
    {
        $prefix = match ($type) {
            1 => 'NETPLUS-INI-',
            2 => 'NETPLUS-INE-',
            3 => 'NETPLUS-SPI-',
            4 => 'NETPLUS-SPE-',
            5 => 'NETPLUS-CDO-',
            6 => 'NETPLUS-RNI-',
            7 => 'NETPLUS-RNE-',
            8 => 'NETPLUS-DES-',
            9 => 'NETPLUS-VEQ-',
        };

        $prefix .= Carbon::today()->format('Y') . '-';

        //  Evita que dos peticiones simultáneas obtengan el mismo número
        DB::connection('pgsql')->select('SELECT pg_advisory_xact_lock(hashtext(?))', [$prefix]);

        //  Se busca por prefijo y no por type_id, porque el tipo puede cambiar al editar
        $last = SupportModel::query()
            ->withTrashed()
            ->where('ticket_number', 'ILIKE', '%' . $prefix . '%')
            ->selectRaw("MAX(CAST(SUBSTRING(ticket_number FROM '[0-9]+$') AS INTEGER)) AS last_number")
            ->value('last_number');

        return $prefix . str_pad((string)((int)$last + 1), 5, '0', STR_PAD_LEFT);
    }
}
