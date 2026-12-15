<?php

namespace App\Enums\v1\Supports;

/**
 * Define los tipos de solicitudes de soporte y servicios
 * que pueden registrarse en el sistema.
 *
 * Cada tipo determina los requisitos adicionales de la solicitud, como
 * información contractual, servicio asociado, precio y posibilidad
 * de registrar solicitudes duplicadas.
 */
enum SupportType: int
{
    /**
     * Instalación de servicio de internet.
     */
    case INTERNET_INSTALLATION = 1;
    /**
     * Instalación de servicio de internet con iptv.
     */
    case IPTV_INSTALLATION = 2;
    /**
     * Atención de incidencias o solicitudes de soporte de internet.
     */
    case INTERNET_SUPPORT = 3;
    /**
     * Atención de incidencias o solicitudes de soporte de iptv.
     */
    case IPTV_SUPPORT = 4;
    /**
     * Solicitudes de cambio de domicilio del servicio contratado.
     */
    case CHANGE_ADDRESS = 5;
    /**
     * Renovación de un contrato de servicio de internet.
     */
    case INTERNET_RENEWAL = 6;
    /**
     * Renovación de un contrato de internet junto con iptv.
     */
    case IPTV_RENEWAL = 7;
    /**
     * Solicitud de desinstalación de un servicio.
     */
    case UNINSTALLATION = 8;
    /**
     * Solicitud relacionada con la venta de equipos.
     */
    case EQUIPMENT_SALE = 9;

    /**
     * Obtiene el nombre descriptivo del tipo de solicitud.
     *
     * @return string Nombre legible del tipo de soporte.
     */
    public function getName(): string
    {
        return match ($this) {
            self::INTERNET_INSTALLATION => 'Instalación de internet',
            self::IPTV_INSTALLATION => 'Instalación de internet + IPTV',
            self::INTERNET_SUPPORT => 'Soporte de internet',
            self::IPTV_SUPPORT => 'Soporte de IPTV',
            self::CHANGE_ADDRESS => 'Cambio de domicilio',
            self::INTERNET_RENEWAL => 'Renovación de internet',
            self::IPTV_RENEWAL => 'Renovación de internet + IPTV',
            self::UNINSTALLATION => 'Desinstalación',
            self::EQUIPMENT_SALE => 'Venta de equipo',
        };
    }

    /**
     * Determina si el tipo de solicitud requiere información contractual.
     * Aplica para instalaciones y renovaciones de servicios.
     *
     * @return bool True si requiere información contractual; false en caso contrario.
     */
    public function requiresContractDetails(): bool
    {
        return match ($this) {
            self::INTERNET_INSTALLATION,
            self::IPTV_INSTALLATION,
            self::INTERNET_RENEWAL,
            self::IPTV_RENEWAL => true,
            default => false,
        };
    }

    /**
     * Determina si la solicitud debe estar asociada a un servicio existente.
     * Aplica para soportes, cambios de domicilio, renovaciones, desinstalaciones y ventas de equipos.
     *
     * @return bool True si requiere un servicio asociado; false caso contrario.
     */
    public function requiresService(): bool
    {
        return match ($this) {
            self::INTERNET_SUPPORT,
            self::IPTV_SUPPORT,
            self::CHANGE_ADDRESS,
            self::INTERNET_RENEWAL,
            self::IPTV_RENEWAL,
            self::UNINSTALLATION,
            self::EQUIPMENT_SALE => true,
            default => false,
        };
    }

    /**
     * Identifica si el tipo de solicitud corresponde a una instalación.
     *
     * @return bool True si corresponde a una instalación; false en caso contrario.
     */
    public function isInstallation(): bool
    {
        return match ($this) {
            self::INTERNET_INSTALLATION,
            self::IPTV_INSTALLATION => true,
            default => false,
        };
    }

    /**
     * Determina si se permite registrar solicitudes duplicadas para este tipo de soporte.
     *
     * @return bool True si permite duplicados; false en caso contrario.
     */
    public function allowsDuplicates(): bool
    {
        return match ($this) {
            self::INTERNET_INSTALLATION,
            self::IPTV_INSTALLATION,
            self::INTERNET_RENEWAL,
            self::IPTV_RENEWAL,
            self::EQUIPMENT_SALE => true,
            default => false,
        };
    }

    /**
     * Obtiene todos los valores enteros definidos en el enum.
     *
     * @return array<int, int> Lista de valores asociados a los casos del enum.
     */
    public static function getValues(): array
    {
        return array_map(fn($case) => $case->value, self::cases());
    }

    /**
     * Obtiene los identificadores de los tipos de instalación.
     *
     * @return array<int, int> Valores correspondientes a instalaciones de internet e IPTV.
     */
    public static function getInstallationTypes(): array
    {
        return [
            self::INTERNET_INSTALLATION->value,
            self::IPTV_INSTALLATION->value,
        ];
    }

    /**
     * Determina si el tipo de solicitud requiere establecer un precio.
     * Aplica para instalaciones y renovaciones de servicios.
     *
     * @return bool True si requiere un precio; false en caso contrario.
     */
    public function requiresPrice(): bool
    {
        return match ($this) {
            self::INTERNET_INSTALLATION,
            self::IPTV_INSTALLATION,
            self::INTERNET_RENEWAL,
            self::IPTV_RENEWAL => true,
            default => false,
        };
    }
}
