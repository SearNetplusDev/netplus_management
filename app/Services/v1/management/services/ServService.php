<?php

namespace App\Services\v1\management\services;

use App\DTOs\v1\management\services\ServiceDTO;
use App\Enums\v1\Supports\SupportStatus;
use App\Enums\v1\Supports\SupportType;
use App\Models\Clients\ClientModel;
use App\Models\Services\ServiceModel;
use App\Models\Supports\SupportModel;
use Illuminate\Support\Collection;

class ServService
{
    /**
     * Crea un nuevo registro de servicio a partir de un DTO.
     *
     * @param ServiceDTO $DTO
     * @return ServiceModel
     */
    public function create(ServiceDTO $DTO): ServiceModel
    {
        return ServiceModel::query()->create($DTO->toArray());
    }

    /**
     * Busca y retorna un servicio por su identificador.
     *
     * @param int $id
     * @return ServiceModel
     */
    public function read(int $id): ServiceModel
    {
        return ServiceModel::query()->find($id);
    }

    /**
     * Actualiza un modelo de servicio existente con los datos del DTO.
     *
     * @param ServiceModel $model
     * @param ServiceDTO $DTO
     * @return ServiceModel
     */
    public function update(ServiceModel $model, ServiceDTO $DTO): ServiceModel
    {
        $model->update($DTO->toArray());
        return $model;
    }

    /**
     * Obtiene un cliente junto con sus servicios y relaciones cargadas.
     *
     * Carga nodo, equipo, ubicación geográfica (estado, municipio, distrito) y el perfil de internet
     * de cada servicio.
     *
     * @param int $id
     * @return ClientModel
     */
    public function clientServices(int $id): ClientModel
    {
        return ClientModel::query()->with([
            'services.node:id,name',
            'services.equipment:id,name',
            'services.state:id,name',
            'services.municipality:id,name',
            'services.district:id,name',
            'services.internet.profile',
        ])->find($id);
    }

    /**
     * Obtiene una lista formateada de servicios activos de un cliente para mostrarlos en soportes.
     * Cada elemento se transforma en un arreglo con 'id' y 'name' ideal para selects o dropdowns en el frontend.
     *
     * @param int $id
     * @return Collection
     */
    public function supportList(int $id): Collection
    {
        $query = ServiceModel::query()
            ->where([
                ['client_id', $id],
                ['status_id', 1]
            ])
            ->get();

        return $query->map(function ($item) {
            return [
                'id' => $item->id,
                'name' => "{$item->id} - {$item->address}",
            ];
        });
    }

    /**
     * Recupera únicamente los campos de ubicación y dirección de un servicio.
     * Oculta el atributo 'status'.
     * @param int $id
     * @return ServiceModel
     */
    public function getAddress(int $id): ServiceModel
    {
        return ServiceModel::query()
            ->select(['state_id', 'municipality_id', 'district_id', 'address'])
            ->where('id', $id)
            ->first()
            ->makeHidden('status');
    }

    /**
     * Obtiene los 9 soportes finalizados más recientes de un servicio,
     * excluyendo venta de equipo y desinstalación.
     *
     * @param int $serviceId
     * @return Collection
     */
    public function getSupports(int $serviceId): Collection
    {
        return SupportModel::query()
            ->with(['type', 'technician.user:id,name'])
            ->where([
                ['service_id', $serviceId],
                ['status_id', SupportStatus::ENDED->value],
            ])
            ->whereNotIn('type_id', [
                SupportType::EQUIPMENT_SALE->value,
                SupportType::UNINSTALLATION->value
            ])
            ->orderByDesc('id')
            ->limit(9)
            ->get();
    }
}
