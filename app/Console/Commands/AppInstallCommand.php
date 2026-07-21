<?php

namespace App\Console\Commands;

use App\Exceptions\WhatsAppCloudApiException;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Services\SettingsService;
use App\Services\WhatsAppCloudApiService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

class AppInstallCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:install';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Install this white-label WhatsApp platform deployment: branding, admin user, and (once configured) WhatsApp Cloud API credentials';

    /**
     * Execute the console command.
     */
    public function handle(SettingsService $settings): int
    {
        $this->components->info('Setting up this deployment.');

        $this->call('migrate', ['--force' => true]);

        $this->components->info('Branding');

        $productName = text(
            label: 'Product name',
            default: config('app.name'),
            required: true,
        );

        $primaryColor = text(
            label: 'Primary brand color (hex)',
            default: '#f59e0b',
            required: true,
        );

        $secondaryColor = text(
            label: 'Secondary brand color (hex)',
            default: '#6366f1',
            required: true,
        );

        $footerText = text(
            label: 'Footer text (optional)',
        );

        $mailFromName = text(
            label: 'Email sender name',
            default: $productName,
            required: true,
        );

        $mailFromAddress = text(
            label: 'Email sender address',
            default: config('mail.from.address'),
            required: true,
        );

        $settings->set('brand.product_name', $productName);
        $settings->set('brand.color_primary', $primaryColor);
        $settings->set('brand.color_secondary', $secondaryColor);
        $settings->set('brand.footer_text', $footerText ?: null);
        $settings->set('mail.from_name', $mailFromName);
        $settings->set('mail.from_address', $mailFromAddress);

        $this->components->info('Admin user');

        $adminName = text(label: 'Admin name', required: true);
        $adminEmail = text(label: 'Admin email', required: true);
        $adminPassword = password(label: 'Admin password', required: true);

        $admin = User::query()->updateOrCreate(
            ['email' => $adminEmail],
            [
                'name' => $adminName,
                'password' => Hash::make($adminPassword),
                'email_verified_at' => now(),
            ],
        );

        $this->components->info("Admin user [{$admin->email}] ready. They will be prompted to set up an authenticator app on first login (2FA is required for this panel).");

        if (confirm('Connect a WhatsApp Cloud API account now?', default: false)) {
            $this->connectWhatsAppAccount();
        }

        Artisan::call('optimize:clear');

        $this->components->info('Installation complete. Sign in at '.rtrim(config('app.url'), '/').'/app');

        return self::SUCCESS;
    }

    protected function connectWhatsAppAccount(): void
    {
        $this->components->info('WhatsApp Cloud API');

        $phoneNumberId = text(label: 'Phone number ID', required: true);
        $wabaId = text(label: 'WhatsApp Business Account ID', required: true);
        $accessToken = password(label: 'Permanent access token', required: true);
        $appSecret = password(label: 'App secret', required: true);
        $webhookVerifyToken = text(
            label: 'Webhook verify token',
            default: config('services.whatsapp.webhook_verify_token') ?: Str::random(32),
            required: true,
        );

        $account = WhatsAppAccount::create([
            'phone_number_id' => $phoneNumberId,
            'waba_id' => $wabaId,
            'access_token' => $accessToken,
            'app_secret' => $appSecret,
            'webhook_verify_token' => $webhookVerifyToken,
            'is_active' => true,
        ]);

        try {
            WhatsAppCloudApiService::for($account)->syncPhoneNumber();

            $this->components->info("WhatsApp account [{$account->fresh()->display_phone_number}] connected and verified.");
        } catch (WhatsAppCloudApiException $e) {
            $account->delete();

            $this->components->error("Could not verify WhatsApp credentials: {$e->getMessage()}");
            $this->components->warn('You can re-run `php artisan app:install` to try again, or configure it later.');
        }
    }
}
