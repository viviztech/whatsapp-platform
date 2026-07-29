<?php

namespace App\Events;

use App\Models\WhatsAppMessage;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class WhatsAppMessageUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public WhatsAppMessage $message) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        $channels = [
            new PrivateChannel("whatsapp-account.{$this->message->whatsapp_account_id}.inbox"),
        ];

        if ($this->message->contact_id) {
            $channels[] = new PrivateChannel("conversation.{$this->message->contact_id}");
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'message.updated';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'id' => $this->message->id,
            'contact_id' => $this->message->contact_id,
            'whatsapp_account_id' => $this->message->whatsapp_account_id,
            'direction' => $this->message->direction,
            'type' => $this->message->type,
            'status' => $this->message->status,
            'body' => $this->message->body,
            'template_name' => $this->message->template_name,
            'wa_id' => $this->message->wa_id,
            'created_at' => $this->message->created_at?->toIso8601String(),
            'sent_at' => $this->message->sent_at?->toIso8601String(),
            'delivered_at' => $this->message->delivered_at?->toIso8601String(),
            'read_at' => $this->message->read_at?->toIso8601String(),
            'failed_at' => $this->message->failed_at?->toIso8601String(),
        ];
    }
}
