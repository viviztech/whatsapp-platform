<?php

namespace App\Filament\Resources;

use App\Exceptions\CampaignLaunchException;
use App\Exceptions\TemplateNotApprovedException;
use App\Filament\Resources\CampaignResource\Pages\CreateCampaign;
use App\Filament\Resources\CampaignResource\Pages\EditCampaign;
use App\Filament\Resources\CampaignResource\Pages\ListCampaigns;
use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\MessageTemplate;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class CampaignResource extends Resource
{
    protected static ?string $model = Campaign::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-megaphone';

    protected static ?string $navigationLabel = 'Campaigns';

    protected static ?string $modelLabel = 'campaign';

    protected static ?string $pluralModelLabel = 'campaigns';

    protected static ?string $slug = 'campaigns';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Campaign')
                ->schema([
                    TextInput::make('name')
                        ->label('Name')
                        ->required()
                        ->maxLength(255),
                    Select::make('whatsapp_account_id')
                        ->label('WhatsApp account')
                        ->relationship('whatsAppAccount', 'display_name')
                        ->required()
                        ->live(),
                    Select::make('message_template_id')
                        ->label('Template')
                        ->options(function (Get $get) {
                            $accountId = $get('whatsapp_account_id');

                            if (! $accountId) {
                                return [];
                            }

                            return MessageTemplate::query()
                                ->where('whatsapp_account_id', $accountId)
                                ->where('status', MessageTemplate::STATUS_APPROVED)
                                ->pluck('name', 'id');
                        })
                        ->helperText('Only approved templates for the selected account are shown.')
                        ->required(),
                    Textarea::make('components')
                        ->label('Template components (JSON)')
                        ->helperText('The same component values (header/body/button parameters) sent to every recipient. Leave as [] for a template with no variables.')
                        ->default([])
                        ->rule('json')
                        ->afterStateHydrated(function (Textarea $component, $state) {
                            $component->state(json_encode($state ?? [], JSON_PRETTY_PRINT));
                        })
                        ->dehydrateStateUsing(fn (?string $state) => json_decode((string) $state, true) ?? [])
                        ->rows(6),
                ])
                ->disabled(fn (?Campaign $record): bool => $record !== null && $record->status !== Campaign::STATUS_DRAFT),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('whatsAppAccount.display_name')
                    ->label('Account')
                    ->placeholder('—'),
                TextColumn::make('messageTemplate.name')
                    ->label('Template')
                    ->placeholder('—'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        Campaign::STATUS_DRAFT => 'gray',
                        Campaign::STATUS_SENDING => 'warning',
                        Campaign::STATUS_COMPLETED => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('total_recipients')
                    ->label('Recipients')
                    ->sortable(),
                TextColumn::make('sent_count')
                    ->label('Sent')
                    ->sortable(),
                TextColumn::make('failed_count')
                    ->label('Failed')
                    ->sortable(),
                TextColumn::make('started_at')
                    ->label('Started')
                    ->dateTime()
                    ->since()
                    ->placeholder('Not started')
                    ->sortable(),
                TextColumn::make('completed_at')
                    ->label('Completed')
                    ->dateTime()
                    ->since()
                    ->placeholder('—')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        Campaign::STATUS_DRAFT => 'Draft',
                        Campaign::STATUS_SENDING => 'Sending',
                        Campaign::STATUS_COMPLETED => 'Completed',
                    ]),
            ])
            ->recordActions([
                Action::make('launch')
                    ->label('Launch')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('primary')
                    ->requiresConfirmation()
                    ->visible(fn (Campaign $record): bool => $record->status === Campaign::STATUS_DRAFT)
                    ->action(function (Campaign $record): void {
                        try {
                            $record->launch();

                            AuditLog::record(
                                'campaign.launched',
                                $record,
                                "Launched campaign \"{$record->name}\" to {$record->total_recipients} recipients",
                            );

                            Notification::make()
                                ->title('Campaign launched')
                                ->success()
                                ->send();
                        } catch (CampaignLaunchException|TemplateNotApprovedException $e) {
                            Notification::make()
                                ->title('Could not launch campaign')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
                EditAction::make(),
                DeleteAction::make()
                    ->visible(fn (Campaign $record): bool => $record->status === Campaign::STATUS_DRAFT),
            ])
            ->toolbarActions([
                DeleteBulkAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCampaigns::route('/'),
            'create' => CreateCampaign::route('/create'),
            'edit' => EditCampaign::route('/{record}/edit'),
        ];
    }
}
