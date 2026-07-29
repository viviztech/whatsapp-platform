<?php

use App\Exceptions\TemplateNotApprovedException;
use App\Models\MessageTemplate;
use App\Models\WhatsAppAccount;
use App\Services\WhatsAppCloudApiService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

test('submitTemplate posts to the waba endpoint and creates a local record', function () {
    $account = WhatsAppAccount::factory()->create();

    Http::fake([
        '*/message_templates' => Http::response([
            'id' => '123456789',
            'status' => 'PENDING',
            'category' => 'UTILITY',
        ]),
    ]);

    $components = [['type' => 'BODY', 'text' => 'Hello {{1}}']];

    $template = WhatsAppCloudApiService::for($account)->submitTemplate('order_confirmation', 'en_US', 'UTILITY', $components);

    expect($template->meta_template_id)->toBe('123456789');
    expect($template->status)->toBe('PENDING');
    expect($template->name)->toBe('order_confirmation');
    expect($template->components)->toBe($components);

    Http::assertSent(function (Request $request) use ($account) {
        return str_contains($request->url(), $account->waba_id.'/message_templates')
            && $request['name'] === 'order_confirmation'
            && $request['category'] === 'UTILITY';
    });
});

test('syncTemplates upserts templates returned by the graph api', function () {
    $account = WhatsAppAccount::factory()->create();

    Http::fake([
        '*/message_templates' => Http::response([
            'data' => [
                ['id' => '1', 'name' => 'order_confirmation', 'language' => 'en_US', 'category' => 'UTILITY', 'status' => 'APPROVED', 'components' => []],
                ['id' => '2', 'name' => 'shipping_update', 'language' => 'en_US', 'category' => 'UTILITY', 'status' => 'PENDING', 'components' => []],
            ],
        ]),
    ]);

    $synced = WhatsAppCloudApiService::for($account)->syncTemplates();

    expect($synced)->toHaveCount(2);
    expect(MessageTemplate::where('whatsapp_account_id', $account->id)->count())->toBe(2);

    $approved = MessageTemplate::where('name', 'order_confirmation')->first();
    expect($approved->status)->toBe('APPROVED');
});

test('sendTemplate throws when the template has never been submitted', function () {
    $account = WhatsAppAccount::factory()->create();

    Http::fake();

    expect(fn () => WhatsAppCloudApiService::for($account)->sendTemplate('15551234567', 'unknown_template', 'en_US'))
        ->toThrow(TemplateNotApprovedException::class);

    Http::assertNothingSent();
});

test('sendTemplate throws when the template is not approved', function () {
    $account = WhatsAppAccount::factory()->create();
    MessageTemplate::factory()->create([
        'whatsapp_account_id' => $account->id,
        'name' => 'order_confirmation',
        'language' => 'en_US',
        'status' => MessageTemplate::STATUS_REJECTED,
    ]);

    Http::fake();

    expect(fn () => WhatsAppCloudApiService::for($account)->sendTemplate('15551234567', 'order_confirmation', 'en_US'))
        ->toThrow(TemplateNotApprovedException::class);

    Http::assertNothingSent();
});

test('sendTemplate succeeds when the template is approved', function () {
    $account = WhatsAppAccount::factory()->create();
    MessageTemplate::factory()->approved()->create([
        'whatsapp_account_id' => $account->id,
        'name' => 'order_confirmation',
        'language' => 'en_US',
    ]);

    Http::fake([
        '*/messages' => Http::response(['messages' => [['id' => 'wamid.TPL1']]]),
    ]);

    $message = WhatsAppCloudApiService::for($account)->sendTemplate('15551234567', 'order_confirmation', 'en_US');

    expect($message->wamid)->toBe('wamid.TPL1');
    expect($message->template_name)->toBe('order_confirmation');
});
