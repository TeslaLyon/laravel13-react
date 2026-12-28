<?php

namespace App\Filament\Resources\LiveReplayResource\Pages;

use App\Filament\Resources\LiveReplayResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListLiveReplays extends ListRecords
{
    protected static string $resource = LiveReplayResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}
