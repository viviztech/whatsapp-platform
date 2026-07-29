<?php

namespace App\Services;

use App\Events\WhatsAppMessageUpdated;
use App\Exceptions\ContactOptedOutException;
use App\Exceptions\SessionWindowExpiredException;
use App\Exceptions\TemplateNotApprovedException;
use App\Exceptions\WhatsAppCloudApiException;
use App\Models\Contact;
use App\Models\MessageTemplate;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppMessage;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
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
        $this->assertNotOptedOut($to);
        $this->assertWithinSessionWindow($to);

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
        $this->assertNotOptedOut($to);
        $this->assertTemplateApproved($name, $languageCode);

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

        return $this->recordOutboundMessage($response, $to, 'template', null, $name);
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

    public function submitTemplate(string $name, string $languageCode, string $category, array $components): MessageTemplate
    {
        $response = $this->client()->post($this->wabaEndpoint('message_templates'), [
            'name' => $name,
            'language' => $languageCode,
            'category' => $category,
            'components' => $components,
        ]);

        $this->throwIfFailed($response, 'submitTemplate');

        $data = $response->json();

        return MessageTemplate::query()->updateOrCreate(
            ['whatsapp_account_id' => $this->account->id, 'name' => $name, 'language' => $languageCode],
            [
                'tenant_id' => $this->account->tenant_id,
                'meta_template_id' => $data['id'] ?? null,
                'category' => $data['category'] ?? $category,
                'status' => $data['status'] ?? MessageTemplate::STATUS_PENDING,
                'components' => $components,
            ],
        );
    }

    public function syncTemplates(): Collection
    {
        $response = $this->client()->get($this->wabaEndpoint('message_templates'));

        $this->throwIfFailed($response, 'syncTemplates');

        return collect($response->json('data', []))->map(function (array $template) {
            return MessageTemplate::query()->updateOrCreate(
                ['whatsapp_account_id' => $this->account->id, 'name' => $template['name'], 'language' => $template['language']],
                [
                    'tenant_id' => $this->account->tenant_id,
                    'meta_template_id' => $template['id'] ?? null,
                    'category' => $template['category'],
                    'status' => $template['status'] ?? MessageTemplate::STATUS_PENDING,
                    'components' => $template['components'] ?? [],
                ],
            );
        });
    }

    protected function assertNotOptedOut(string $to): void
    {
        if ($this->resolveContact($to)?->isOptedOut()) {
            throw ContactOptedOutException::fromContact($to);
        }
    }

    protected function resolveContact(string $to): ?Contact
    {
        return Contact::query()
            ->where('whatsapp_account_id', $this->account->id)
            ->where('wa_id', $to)
            ->first();
    }

    protected function assertWithinSessionWindow(string $to): void
    {
        $contact = $this->resolveContact($to);

        if (! $contact?->last_inbound_at || $contact->last_inbound_at->lt(now()->subHours(24))) {
            throw SessionWindowExpiredException::forContact($to, $contact?->last_inbound_at);
        }
    }

    protected function assertTemplateApproved(string $name, string $languageCode): void
    {
        $template = MessageTemplate::query()
            ->where('whatsapp_account_id', $this->account->id)
            ->where('name', $name)
            ->where('language', $languageCode)
            ->first();

        if (! $template) {
            throw TemplateNotApprovedException::notFound($name, $languageCode);
        }

        if (! $template->isApproved()) {
            throw TemplateNotApprovedException::notApproved($name, $languageCode, $template->status);
        }
    }

    protected function recordOutboundMessage(Response $response, string $to, string $type, ?string $body, ?string $templateName = null): WhatsAppMessage
    {
        $data = $response->json();
        $wamid = $data['messages'][0]['id'] ?? null;
        $contact = $this->resolveContact($to);

        $message = $this->account->messages()->create([
            'tenant_id' => $this->account->tenant_id,
            'contact_id' => $contact?->id,
            'wamid' => $wamid,
            'direction' => WhatsAppMessage::DIRECTION_OUTBOUND,
            'wa_id' => $to,
            'type' => $type,
            'status' => WhatsAppMessage::STATUS_SENT,
            'template_name' => $templateName,
            'body' => $body,
            'sent_at' => now(),
            'raw_payload' => $data,
        ]);

        $contact?->update(['last_message_at' => now()]);

        event(new WhatsAppMessageUpdated($message));

        return $message;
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

    protected function wabaEndpoint(string $path): string
    {
        return "{$this->account->waba_id}/{$path}";
    }

    protected function throwIfFailed(Response $response, string $context): void
    {
        if ($response->failed()) {
            throw WhatsAppCloudApiException::fromResponse($response->status(), $response->json() ?? []);
        }
    }
}
