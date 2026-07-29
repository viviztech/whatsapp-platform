<?php

namespace App\Filament\Resources\MessageTemplateResource\Pages;

use App\Exceptions\WhatsAppCloudApiException;
use App\Filament\Resources\MessageTemplateResource;
use App\Models\WhatsAppAccount;
use App\Services\WhatsAppCloudApiService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateMessageTemplate extends CreateRecord
{
    protected static string $resource = MessageTemplateResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $account = WhatsAppAccount::findOrFail($data['whatsapp_account_id']);

        try {
            return WhatsAppCloudApiService::for($account)->submitTemplate(
                $data['name'],
                $data['language'],
                $data['category'],
                $data['components'] ?? [],
            );
        } catch (WhatsAppCloudApiException $e) {
            Notification::make()
                ->title('Could not submit template')
                ->body($e->getMessage())
                ->danger()
                ->send();

            $this->halt(shouldRollbackDatabaseTransaction: true);
        }
    }
}
