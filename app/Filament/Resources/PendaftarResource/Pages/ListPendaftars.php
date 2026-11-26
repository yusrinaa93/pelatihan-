<?php

namespace App\Filament\Resources\PendaftarResource\Pages;

use App\Filament\Actions\ExportCertifiedRegistrationsAction;
use App\Filament\Resources\PendaftarResource;
use Filament\Resources\Pages\ListRecords;

class ListPendaftars extends ListRecords
{
    protected static string $resource = PendaftarResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ExportCertifiedRegistrationsAction::make(),
        ];
    }
}
