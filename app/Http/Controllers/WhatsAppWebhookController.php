<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessWhatsAppWebhook;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppWebhookLog;
use App\Support\WhatsAppSignatureVerifier;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class WhatsAppWebhookController extends Controller
{
    public function verify(Request $request): Response
    {
        $mode = $request->query('hub_mode', $request->query('hub.mode'));
        $token = $request->query('hub_verify_token', $request->query('hub.verify_token'));
        $challenge = $request->query('hub_challenge', $request->query('hub.challenge'));

        if ($mode !== 'subscribe' || ! $this->tokenIsKnown($token)) {
            return response('Forbidden', 403);
        }

        return response((string) $challenge, 200);
    }

    public function receive(Request $request, WhatsAppSignatureVerifier $verifier): Response
    {
        $payload = (array) $request->json()->all();

        $phoneNumberId = data_get($payload, 'entry.0.changes.0.value.metadata.phone_number_id');

        $account = $phoneNumberId
            ? WhatsAppAccount::query()->where('phone_number_id', $phoneNumberId)->first()
            : null;

        $signatureValid = $verifier->verify(
            $request->getContent(),
            $request->header('X-Hub-Signature-256', ''),
            $account?->app_secret ?? config('services.whatsapp.app_secret'),
        );

        $log = WhatsAppWebhookLog::create([
            'whatsapp_account_id' => $account?->id,
            'payload' => $payload,
            'signature_valid' => $signatureValid,
        ]);

        if ($signatureValid) {
            ProcessWhatsAppWebhook::dispatch($log->id)->onQueue('webhooks');
        }

        return response('EVENT_RECEIVED', 200);
    }

    protected function tokenIsKnown(?string $token): bool
    {
        if (! $token) {
            return false;
        }

        if (hash_equals((string) config('services.whatsapp.webhook_verify_token'), $token)) {
            return true;
        }

        // webhook_verify_token is stored encrypted (non-deterministic ciphertext), so it can't be
        // matched in a WHERE clause — compare the decrypted value for each active account instead.
        return WhatsAppAccount::query()
            ->where('is_active', true)
            ->get(['id', 'webhook_verify_token'])
            ->contains(fn (WhatsAppAccount $account) => hash_equals((string) $account->webhook_verify_token, $token));
    }
}
