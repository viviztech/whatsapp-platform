<?php

namespace App\Filament\Resources\MessageTemplateResource\Pages;

use App\Exceptions\WhatsAppCloudApiException;
use App\Filament\Resources\MessageTemplateResource;
use App\Models\WhatsAppAccount;
use App\Services\WhatsAppCloudApiService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListMessageTemplates extends ListRecords
{
    protected static string $resource = MessageTemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('syncFromMeta')
                ->label('Sync from Meta')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->form([
                    Select::make('whatsapp_account_id')
                        ->label('WhatsApp account')
                        ->options(fn () => WhatsAppAccount::query()->pluck('display_name', 'id'))
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $account = WhatsAppAccount::findOrFail($data['whatsapp_account_id']);

                    try {
                        $synced = WhatsAppCloudApiService::for($account)->syncTemplates();

                        Notification::make()
                            ->title("Synced {$synced->count()} templates from Meta")
                            ->success()
                            ->send();
                    } catch (WhatsAppCloudApiException $e) {
                        Notification::make()
                            ->title('Sync failed')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
            CreateAction::make(),
        ];
    }
}
