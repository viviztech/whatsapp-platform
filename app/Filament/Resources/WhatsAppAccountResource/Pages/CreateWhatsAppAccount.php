<?php

namespace App\Filament\Resources\WhatsAppAccountResource\Pages;

use App\Exceptions\WhatsAppCloudApiException;
use App\Filament\Resources\WhatsAppAccountResource;
use App\Services\WhatsAppCloudApiService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateWhatsAppAccount extends CreateRecord
{
    protected static string $resource = WhatsAppAccountResource::class;

    protected function afterCreate(): void
    {
        try {
            WhatsAppCloudApiService::for($this->record)->syncPhoneNumber();

            Notification::make()
                ->title('WhatsApp account created and verified')
                ->success()
                ->send();
        } catch (WhatsAppCloudApiException $e) {
            Notification::make()
                ->title('Account created, but verification failed')
                ->body($e->getMessage().' You can retry with "Sync from Meta" on the account.')
                ->warning()
                ->send();
        }
    }

    protected function getCreatedNotification(): ?Notification
    {
        return null;
    }
}
