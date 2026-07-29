<?php

namespace App\Filament\Resources;

use App\Exceptions\WhatsAppCloudApiException;
use App\Filament\Resources\WhatsAppAccountResource\Pages\CreateWhatsAppAccount;
use App\Filament\Resources\WhatsAppAccountResource\Pages\EditWhatsAppAccount;
use App\Filament\Resources\WhatsAppAccountResource\Pages\ListWhatsAppAccounts;
use App\Models\WhatsAppAccount;
use App\Services\WhatsAppCloudApiService;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class WhatsAppAccountResource extends Resource
{
    protected static ?string $model = WhatsAppAccount::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-device-phone-mobile';

    protected static ?string $navigationLabel = 'WhatsApp Accounts';

    protected static ?string $modelLabel = 'WhatsApp account';

    protected static ?string $pluralModelLabel = 'WhatsApp accounts';

    protected static ?string $slug = 'whatsapp-accounts';

    protected static ?string $recordTitleAttribute = 'display_name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Connection')
                ->schema([
                    TextInput::make('display_name')
                        ->label('Display name')
                        ->maxLength(255),
                    Grid::make(2)
                        ->schema([
                            TextInput::make('phone_number_id')
                                ->label('Phone number ID')
                                ->required()
                                ->maxLength(255)
                                ->unique(ignoreRecord: true),
                            TextInput::make('waba_id')
                                ->label('WhatsApp Business Account ID')
                                ->required()
                                ->maxLength(255),
                        ]),
                    Toggle::make('is_active')
                        ->label('Active')
                        ->default(true),
                ]),
            Section::make('Credentials')
                ->description('Encrypted at rest. Leave blank when editing to keep the existing value.')
                ->schema([
                    TextInput::make('access_token')
                        ->label('Access token')
                        ->password()
                        ->revealable(false)
                        ->required(fn (string $operation): bool => $operation === 'create')
                        ->dehydrated(fn (?string $state): bool => filled($state))
                        ->maxLength(65535),
                    TextInput::make('app_secret')
                        ->label('App secret')
                        ->password()
                        ->revealable(false)
                        ->required(fn (string $operation): bool => $operation === 'create')
                        ->dehydrated(fn (?string $state): bool => filled($state))
                        ->maxLength(65535),
                    TextInput::make('webhook_verify_token')
                        ->label('Webhook verify token')
                        ->password()
                        ->revealable(false)
                        ->required(fn (string $operation): bool => $operation === 'create')
                        ->dehydrated(fn (?string $state): bool => filled($state))
                        ->maxLength(255),
                ]),
            Section::make('Meta sync status')
                ->description('Populated by "Sync from Meta" — not user-editable.')
                ->schema([
                    Grid::make(3)
                        ->schema([
                            TextInput::make('display_phone_number')
                                ->label('Display phone number')
                                ->disabled(),
                            TextInput::make('quality_rating')
                                ->label('Quality rating')
                                ->disabled(),
                            TextInput::make('messaging_tier')
                                ->label('Messaging tier')
                                ->disabled(),
                        ]),
                    TextInput::make('last_synced_at')
                        ->label('Last synced')
                        ->disabled()
                        ->formatStateUsing(fn ($state) => $state?->format('Y-m-d H:i:s') ?? 'Never'),
                ])
                ->visibleOn('edit'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('display_name')
                    ->label('Name')
                    ->searchable()
                    ->sortable()
                    ->placeholder('—'),
                TextColumn::make('phone_number_id')
                    ->label('Phone number ID')
                    ->searchable()
                    ->copyable(),
                TextColumn::make('display_phone_number')
                    ->label('Phone number')
                    ->placeholder('Not synced'),
                TextColumn::make('quality_rating')
                    ->label('Quality')
                    ->badge()
                    ->color(fn (?string $state): string => match ($state) {
                        'GREEN' => 'success',
                        'YELLOW' => 'warning',
                        'RED' => 'danger',
                        default => 'gray',
                    })
                    ->placeholder('Unknown'),
                TextColumn::make('messaging_tier')
                    ->label('Tier')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_active')
                    ->label('Active')
                    ->boolean(),
                TextColumn::make('last_synced_at')
                    ->label('Last synced')
                    ->dateTime()
                    ->since()
                    ->placeholder('Never')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Created')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TernaryFilter::make('is_active')
                    ->label('Active'),
                SelectFilter::make('quality_rating')
                    ->label('Quality rating')
                    ->options([
                        'GREEN' => 'Green',
                        'YELLOW' => 'Yellow',
                        'RED' => 'Red',
                    ]),
            ])
            ->recordActions([
                Action::make('sync')
                    ->label('Sync from Meta')
                    ->icon('heroicon-o-arrow-path')
                    ->color('gray')
                    ->action(function (WhatsAppAccount $record): void {
                        try {
                            WhatsAppCloudApiService::for($record)->syncPhoneNumber();

                            Notification::make()
                                ->title('Synced from Meta')
                                ->success()
                                ->send();
                        } catch (WhatsAppCloudApiException $e) {
                            Notification::make()
                                ->title('Sync failed')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                DeleteBulkAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListWhatsAppAccounts::route('/'),
            'create' => CreateWhatsAppAccount::route('/create'),
            'edit' => EditWhatsAppAccount::route('/{record}/edit'),
        ];
    }
}
