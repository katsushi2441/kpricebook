<?php

namespace App\Filament\Resources\Makers\Pages;

use App\Filament\Resources\Makers\MakerResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListMakers extends ListRecords
{
    protected static string $resource = MakerResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('メーカーを足す')];
    }
}
