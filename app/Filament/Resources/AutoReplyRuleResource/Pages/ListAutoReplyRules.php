<?php

namespace App\Filament\Resources\AutoReplyRuleResource\Pages;

use App\Filament\Resources\AutoReplyRuleResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListAutoReplyRules extends ListRecords
{
    protected static string $resource = AutoReplyRuleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
