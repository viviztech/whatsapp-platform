<?php

namespace App\Services;

use App\Exceptions\WhatsAppCloudApiException;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppMessage;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class WhatsAppCloudApiService
{
    public function __construct(protected WhatsAppAccount $account) {}

    public static function for(WhatsAppAccount $account): static
    {
        return new static($account);
    }

    public function sendText(string $to, string $body, bool $previewUrl = false): WhatsAppMessage
    {
        $response = $this->client()->post($this->endpoint('messages'), [
            'messaging_product' => 'whatsapp',
            'to' => $to,
            'type' => 'text',
            'text' => [
                'body' => $body,
                'preview_url' => $previewUrl,
            ],
        ]);

        $this->throwIfFailed($response, 'sendText');

        return $this->recordOutboundMessage($response, $to, 'text', $body);
    }

    public function sendTemplate(string $to, string $name, string $languageCode, array $components = []): WhatsAppMessage
    {
        $response = $this->client()->post($this->endpoint('messages'), [
            'messaging_product' => 'whatsapp',
            'to' => $to,
            'type' => 'template',
            'template' => [
                'name' => $name,
                'language' => ['code' => $languageCode],
                'components' => $components,
            ],
        ]);

        $this->throwIfFailed($response, 'sendTemplate');

        $message = $this->recordOutboundMessage($response, $to, 'template', null);
        $message->update(['template_name' => $name]);

        return $message;
    }

    public function markAsRead(string $wamid): bool
    {
        $response = $this->client()->post($this->endpoint('messages'), [
            'messaging_product' => 'whatsapp',
            'status' => 'read',
            'message_id' => $wamid,
        ]);

        $this->throwIfFailed($response, 'markAsRead');

        return $response->successful();
    }

    public function syncPhoneNumber(): WhatsAppAccount
    {
        $response = $this->client()->get($this->endpoint(null), [
            'fields' => 'display_phone_number,quality_rating,messaging_tier',
        ]);

        $this->throwIfFailed($response, 'syncPhoneNumber');

        $data = $response->json();

        $this->account->update([
            'display_phone_number' => $data['display_phone_number'] ?? $this->account->display_phone_number,
            'quality_rating' => $data['quality_rating'] ?? $this->account->quality_rating,
            'messaging_tier' => $data['messaging_tier'] ?? $this->account->messaging_tier,
            'last_synced_at' => now(),
        ]);

        return $this->account->fresh();
    }

    protected function recordOutboundMessage(Response $response, string $to, string $type, ?string $body): WhatsAppMessage
    {
        $data = $response->json();
        $wamid = $data['messages'][0]['id'] ?? null;

        return $this->account->messages()->create([
            'tenant_id' => $this->account->tenant_id,
            'wamid' => $wamid,
            'direction' => WhatsAppMessage::DIRECTION_OUTBOUND,
            'wa_id' => $to,
            'type' => $type,
            'status' => WhatsAppMessage::STATUS_SENT,
            'body' => $body,
            'sent_at' => now(),
            'raw_payload' => $data,
        ]);
    }

    protected function client()
    {
        return Http::baseUrl($this->baseUrl())
            ->withToken($this->account->access_token)
            ->acceptJson();
    }

    protected function baseUrl(): string
    {
        return sprintf(
            '%s/%s',
            rtrim(config('services.whatsapp.graph_base_url'), '/'),
            config('services.whatsapp.api_version'),
        );
    }

    protected function endpoint(?string $path): string
    {
        $segments = array_filter([$this->account->phone_number_id, $path]);

        return implode('/', $segments);
    }

    protected function throwIfFailed(Response $response, string $context): void
    {
        if ($response->failed()) {
            throw WhatsAppCloudApiException::fromResponse($response->status(), $response->json() ?? []);
        }
    }
}
