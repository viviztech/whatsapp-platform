<?php

namespace App\Filament\Pages;

use App\Services\SettingsService;
use Filament\Actions\Action;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;

class ManageSettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected string $view = 'filament.pages.manage-settings';

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationLabel = 'Settings';

    protected static ?int $navigationSort = 100;

    /**
     * @var array<string, mixed>
     */
    public ?array $data = [];

    public function mount(): void
    {
        $settings = app(SettingsService::class);

        $this->form->fill([
            'brand.product_name' => $settings->get('brand.product_name'),
            'brand.logo_light' => $settings->get('brand.logo_light'),
            'brand.logo_dark' => $settings->get('brand.logo_dark'),
            'brand.favicon' => $settings->get('brand.favicon'),
            'brand.color_primary' => $settings->get('brand.color_primary'),
            'brand.color_secondary' => $settings->get('brand.color_secondary'),
            'brand.login_background' => $settings->get('brand.login_background'),
            'brand.footer_text' => $settings->get('brand.footer_text'),
            'mail.from_name' => $settings->get('mail.from_name'),
            'mail.from_address' => $settings->get('mail.from_address'),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make('Settings')
                    ->tabs([
                        Tab::make('Branding')
                            ->schema([
                                TextInput::make('brand.product_name')
                                    ->label('Product name')
                                    ->required(),
                                Grid::make(2)
                                    ->schema([
                                        FileUpload::make('brand.logo_light')
                                            ->label('Logo (light backgrounds)')
                                            ->image()
                                            ->directory('branding'),
                                        FileUpload::make('brand.logo_dark')
                                            ->label('Logo (dark backgrounds)')
                                            ->image()
                                            ->directory('branding'),
                                    ]),
                                FileUpload::make('brand.favicon')
                                    ->label('Favicon')
                                    ->image()
                                    ->directory('branding'),
                                FileUpload::make('brand.login_background')
                                    ->label('Login page background')
                                    ->image()
                                    ->directory('branding'),
                                Grid::make(2)
                                    ->schema([
                                        ColorPicker::make('brand.color_primary')
                                            ->label('Primary color'),
                                        ColorPicker::make('brand.color_secondary')
                                            ->label('Secondary color'),
                                    ]),
                                Textarea::make('brand.footer_text')
                                    ->label('Footer text')
                                    ->rows(2),
                            ]),
                        Tab::make('Email')
                            ->schema([
                                TextInput::make('mail.from_name')
                                    ->label('Sender name'),
                                TextInput::make('mail.from_address')
                                    ->label('Sender address')
                                    ->email(),
                            ]),
                    ]),
            ])
            ->statePath('data');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('save')
                ->label('Save settings')
                ->action('save'),
        ];
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $settingsService = app(SettingsService::class);

        foreach ($data as $key => $value) {
            $settingsService->set($key, $value);
        }

        Notification::make()
            ->title('Settings saved')
            ->success()
            ->send();
    }
}
