<?php

namespace App\Http\Controllers\v1\management\supports;

use App\Enums\v1\Supports\SupportStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\v1\Management\Supports\SupportRequest;
use App\Http\Requests\v1\Management\Supports\UpdateSupportRequest;
use App\Http\Resources\v1\management\supports\SupportResource;
use App\Models\Supports\SupportModel;
use App\Services\v1\management\DataViewerService;
use App\Services\v1\management\supports\SupportService;
use Illuminate\Http\Response;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class SupportsController extends Controller
{
    /**
     * Obtiene un listado filtrado, ordenado y paginado de soportes técnicos.
     * Carga las relaciones principales para listados y aplica filtros dinámicos por estado,
     * sucursal, tipo, ubicación geográfica, usuario y técnico, filtrando por defecto
     * los estados activos (`SupportsStatus::getActiveStatuses()`).
     *
     * @param Request $request Petición HTTP con parámetros de búsqueda, filtros, orden y paginación.
     * @param DataViewerService $dataViewer Servicio encargado de aplicar filtros, ordenamiento y paginación.
     * @return JsonResponse Respuesta JSON con los datos paginados de soportes.
     */
    public function data(Request $request, DataViewerService $dataViewer): JsonResponse
    {
        $query = SupportModel::query()
            ->with([
                'type:id,name,badge_color',
                'client:id,name,surname',
                'client.client_type:id,name',
                'branch:id,name',
                'technician.user:id,name',
                'state:id,name',
                'municipality:id,name',
                'district:id,name',
                'user:id,name',
                'status:id,name,badge_color',
                'details',
                'survey'
            ]);

        return $dataViewer->handle($request, $query, [
            'status' => fn($q, $data) => $q->whereIn('status_id', $data),
            'branch' => fn($q, $data) => $q->whereIn('branch_id', $data),
            'type' => fn($q, $data) => $q->whereIn('type_id', $data),
            'state' => fn($q, $data) => $q->whereIn('state_id', $data),
            'municipality' => fn($q, $data) => $q->whereIn('municipality_id', $data),
            'district' => fn($q, $data) => $q->whereIn('district_id', $data),
            'user' => fn($q, $data) => $q->whereIn('user_id', $data),
            'technician' => fn($q, $data) => $q->whereIn('technician_id', $data),
        ], 'id', 'desc', [
            'column' => 'status_id',
            'values' => SupportStatus::getActiveStatuses(),
        ]);
    }

    /**
     * Crea un nuevo soporte técnico a partir de los datos validados de la petición.
     *
     * @param SupportRequest $request Petición validada con los datos del soporte.
     * @param SupportService $service Servicio de lógica de negocios del soporte.
     * @return JsonResponse Respuesta JSON con indicador (`saved`) y recurso del soporte creado.
     * @throws \Throwable Sí ocurre un error durante la creación o validación en el servicio.
     */
    public function store(SupportRequest $request, SupportService $service): JsonResponse
    {
        $support = $service->create($request->toDTO());

        return response()->json([
            'saved' => (bool)$support,
            'support' => new SupportResource($support),
        ]);
    }

    /**
     * Obtiene el detalle de un soporte técnico específico mediante el parámetro `id` de la petición.
     *
     * @param Request $request Petición HTTP que debe incluir el parámetro `id` del soporte.
     * @param SupportService $service Servicio de lógica de negocio de soportes.
     * @return JsonResponse Respuesta JSON con el recurso del soporte solicitado.
     */
    public function read(Request $request, SupportService $service): JsonResponse
    {
        return response()->json([
            'support' => new SupportResource($service->read($request->input('id'))),
        ]);
    }

    /**
     * Actualiza un soporte técnico existente.
     *
     * @param SupportRequest $request Petición validada con los datos actualizados del soporte.
     * @param SupportModel $id Modelo del soporte resuelto por Route Model Binding.
     * @param SupportService $service Servicio de lógica de negocios de soportes.
     * @return JsonResponse Respuesta JSON con indicador de guardado (`saved`) y recurso del soporte actualizado.
     */
    public function update(SupportRequest $request, SupportModel $id, SupportService $service): JsonResponse
    {
        $support = $service->update($id, $request->toDTO());

        return response()->json([
            'saved' => (bool)$support,
            'support' => new SupportResource($support),
        ]);
    }

    /**
     * Genera y devuelve en línea el ticket de soporte en formato PDF.
     * Carga las relaciones necesarias de sucursal, cliente (documentación, contrato y residencia),
     * contrato, ubicación, detalles y tipo antes de renderizar el documento binario.
     *
     * @param int $id Identificador único del soporte técnico.
     * @param SupportService $service Servicio encargado de renderizar el ticket.
     * @return Response Respuesta HTTP con el contenido binario del PDF (`application/pdf`)
     */
    public function print(int $id, SupportService $service): Response
    {
        $support = SupportModel::query()
            ->with([
                'branch.state:id,name',
                'branch.municipality:id,name',
                'branch.district:id,name',
                'client.dui',
                'client.nit',
                'client.passport',
                'client.residence',
                'client.mobile',
                'client.reference',
                'contract',
                'state',
                'municipality',
                'district',
                'details',
                'type',
            ])
            ->findOrFail($id);
        $pdfBinary = $service->printTicket($support);

        return response($pdfBinary, 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="ticket.pdf"');
    }

    /**
     * Obtiene los registros de auditoría o actividad (logs) asociados a un soporte.
     *
     * @param Request $request Petición HTTP que contiene el parámetro `id` del soporte.
     * @param SupportService $service Servicio de lógica de negocio de soportes.
     * @return JsonResponse Respuesta JSON con los logs formateados mediante `SupportResource`.
     */
    public function logs(Request $request, SupportService $service): JsonResponse
    {
        $log = $service->getLogs($request->input('id'));

        return response()->json([
            'logs' => new SupportResource($log),
        ]);
    }
}
