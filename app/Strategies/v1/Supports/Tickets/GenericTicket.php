<?php

namespace App\Strategies\v1\Supports\Tickets;

use App\Contracts\v1\Supports\SupportTicketInterface;
use App\Models\Supports\SupportModel;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;

class GenericTicket implements SupportTicketInterface
{

    public function render(SupportModel $support): string
    {
        $support->loadMissing([
            'type',
            'client.mobile',
            'service.node',
            'service.equipment',
            'state',
            'district',
            'technician.user',
        ]);

        $pdf = Pdf::loadView('v1.management.pdf.supports.generic', [
            'data' => [
                'type' => (string)$support->type?->name,
                'ticket' => (string)$support->ticket_number,
                'client' => trim("{$support->client?->name} {$support->client?->surname}"),
                'node' => (string)$support->service?->node?->name,
                'equipment' => (string)$support->service?->equipment?->name,
                'latitude' => (string)$support->service?->latitude,
                'longitude' => (string)$support->service?->longitude,
                'state' => (string)$support->state?->name,
                'district' => (string)$support->district?->name,
                'address' => (string)$support->address,
                'description' => (string)$support->description,
                'technician' => (string)$support->technician?->user?->name,
                'mobile' => (string)$support->client?->mobile?->number,
                'year' => Carbon::today()->format('Y'),
                'solution' => (string)$support->solution,
            ],
        ])->setPaper('A4', 'portrait');

        return $pdf->output();
    }
}
