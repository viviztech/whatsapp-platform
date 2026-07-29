<?php

namespace App\Filament\Pages;

use App\Exceptions\ContactOptedOutException;
use App\Exceptions\SessionWindowExpiredException;
use App\Models\Contact;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppMessage;
use App\Services\WhatsAppCloudApiService;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;

class Inbox extends Page
{
    protected string $view = 'filament.pages.inbox';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static ?string $navigationLabel = 'Inbox';

    protected static ?int $navigationSort = 10;

    public ?int $accountId = null;

    public string $statusFilter = Contact::STATUS_OPEN;

    public string $assignedFilter = 'all';

    public ?int $selectedContactId = null;

    public string $replyBody = '';

    public function mount(): void
    {
        $this->accountId = WhatsAppAccount::query()->where('is_active', true)->value('id');
    }

    #[Computed]
    public function accounts(): Collection
    {
        return WhatsAppAccount::query()
            ->where('is_active', true)
            ->get(['id', 'display_name', 'display_phone_number']);
    }

    #[Computed]
    public function conversations(): Collection
    {
        if (! $this->accountId) {
            return collect();
        }

        return Contact::query()
            ->where('whatsapp_account_id', $this->accountId)
            ->when($this->statusFilter !== 'all', fn ($query) => $query->where('status', $this->statusFilter))
            ->when($this->assignedFilter === 'mine', fn ($query) => $query->where('assigned_user_id', auth()->id()))
            ->when($this->assignedFilter === 'unassigned', fn ($query) => $query->whereNull('assigned_user_id'))
            ->with('assignedUser')
            ->orderByDesc('last_message_at')
            ->get();
    }

    #[Computed]
    public function selectedContact(): ?Contact
    {
        return $this->selectedContactId
            ? Contact::query()->with('whatsAppAccount')->find($this->selectedContactId)
            : null;
    }

    #[Computed]
    public function messages(): Collection
    {
        if (! $this->selectedContactId) {
            return collect();
        }

        return WhatsAppMessage::query()
            ->where('contact_id', $this->selectedContactId)
            ->orderBy('created_at')
            ->get();
    }

    public function updatedAccountId(): void
    {
        $this->selectedContactId = null;
    }

    public function selectConversation(int $contactId): void
    {
        $this->selectedContactId = $contactId;
        $this->replyBody = '';
    }

    public function assignToMe(int $contactId): void
    {
        Contact::query()->find($contactId)?->assignTo(auth()->user());
    }

    public function unassign(int $contactId): void
    {
        Contact::query()->find($contactId)?->unassign();
    }

    public function closeConversation(int $contactId): void
    {
        Contact::query()->find($contactId)?->close();
    }

    public function reopenConversation(int $contactId): void
    {
        Contact::query()->find($contactId)?->reopen();
    }

    public function sendReply(): void
    {
        $contact = $this->selectedContact;

        if (! $contact || trim($this->replyBody) === '') {
            return;
        }

        try {
            WhatsAppCloudApiService::for($contact->whatsAppAccount)->sendText($contact->wa_id, $this->replyBody);

            $this->replyBody = '';

            Notification::make()
                ->title('Reply sent')
                ->success()
                ->send();
        } catch (ContactOptedOutException|SessionWindowExpiredException $e) {
            Notification::make()
                ->title('Could not send reply')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }
    }

    /**
     * @return array<string, string>
     */
    protected function getListeners(): array
    {
        $listeners = [];

        if ($this->accountId) {
            $listeners["echo-private:whatsapp-account.{$this->accountId}.inbox,.message.updated"] = 'onAccountMessageUpdated';
        }

        if ($this->selectedContactId) {
            $listeners["echo-private:conversation.{$this->selectedContactId},.message.updated"] = 'onConversationMessageUpdated';
        }

        return $listeners;
    }

    public function onAccountMessageUpdated(): void
    {
        unset($this->conversations);
    }

    public function onConversationMessageUpdated(): void
    {
        unset($this->messages);
    }
}
