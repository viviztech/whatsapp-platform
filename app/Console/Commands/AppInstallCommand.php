<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;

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
            $this->components->warn(
                'WhatsApp Cloud API credential setup is not available yet — it ships with Module 2 '
                . '(the WhatsAppCloudApiService and whatsapp_accounts table). Re-run this command, '
                . 'or use the in-panel WhatsApp settings page, once that module is built.'
            );
        }

        Artisan::call('optimize:clear');

        $this->components->info('Installation complete. Sign in at ' . rtrim(config('app.url'), '/') . '/app');

        return self::SUCCESS;
    }
}
