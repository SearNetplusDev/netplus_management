<?php

namespace App\DTOs\v1\management\supports;

use Carbon\Carbon;
use Spatie\LaravelData\Attributes\Validation\Date;
use Spatie\LaravelData\Attributes\Validation\IntegerType;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\Numeric;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Attributes\Validation\Required;

/**
 * Objeto de transferencia de datos (DTO) inmutable para el transporte y validación
 * de la información de un soporte técnico entre capas.
 *
 * Extiende `Spatie\LaravelData\Data` para soportar atributos de validación y normaliza
 * automáticamente cadenas de texto clave (`description`, `address`, `solution`, `comments`)
 * recortando espacios y convirtiendo a minúsculas en UTF-8 durante su construcción.
 */
class SupportDTO extends Data
{
    public readonly ?string $description;
    public readonly string $address;
    public readonly ?string $solution;
    public readonly ?string $comments;

    public function __construct(
        #[Required, IntegerType]
        public readonly int     $type_id,

        #[Required, StringType]
        public readonly string  $ticket_number,

        #[Required, IntegerType]
        public readonly int     $client_id,

        #[Nullable, IntegerType]
        public readonly ?int    $service_id,

        #[Required, IntegerType]
        public readonly int     $branch_id,

        #[Required, Date]
        public readonly Carbon  $creation_date,

        #[Nullable, Date]
        public readonly ?Carbon $due_date,

        #[Nullable, StringType]
        ?string                 $description,

        #[Nullable, IntegerType]
        public readonly ?int    $technician_id,

        #[Required, IntegerType]
        public readonly int     $state_id,

        #[Required, IntegerType]
        public readonly int     $municipality_id,

        #[Required, IntegerType]
        public readonly int     $district_id,

        #[Required, StringType]
        string                  $address,

        #[Nullable, Date]
        public readonly ?Carbon $closed_at,

        #[Nullable, StringType]
        ?string                 $solution,

        #[Nullable, StringType]
        ?string                 $comments,

        #[Required, IntegerType]
        public readonly int     $user_id,

        #[Required, IntegerType]
        public readonly int     $status_id,

        #[Nullable, IntegerType]
        public readonly ?int    $breached_sla,

        #[Nullable, IntegerType]
        public readonly ?int    $resolution_time,

        /***
         *  Datos para Soportes Detalles
         ***/
        #[Nullable, IntegerType]
        public readonly ?int    $internet_profile_id,

        #[Nullable, IntegerType]
        public readonly ?int    $node_id,

        #[Nullable, IntegerType]
        public readonly ?int    $equipment_id,

        /***************
         *  Datos para Contrato
         ***************/
        #[Nullable, Date]
        public readonly ?Carbon $contract_date,

        #[Nullable, Date]
        public readonly ?Carbon $contract_end_date,

        /**
         * Datos para precios
         */
        #[Nullable, IntegerType]
        public readonly ?int    $price_id = null,

        #[Nullable, Numeric]
        public readonly ?float  $price = null,

        /**
         * Datos para señal
         */
        #[Nullable, StringType]
        public readonly ?string $signal = null,
    )
    {
        $this->description = $description !== null ? mb_strtolower(trim($description), 'UTF-8') : null;
        $this->address = mb_strtolower(trim($address), 'UTF-8');
        $this->solution = $solution !== null ? mb_strtolower(trim($solution), 'UTF-8') : null;
        $this->comments = $comments !== null ? mb_strtolower(trim($comments), 'UTF-8') : null;
    }
}
