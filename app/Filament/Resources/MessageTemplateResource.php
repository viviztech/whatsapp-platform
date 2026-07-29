<?php

namespace App\Filament\Resources;

use App\Filament\Resources\MessageTemplateResource\Pages\CreateMessageTemplate;
use App\Filament\Resources\MessageTemplateResource\Pages\ListMessageTemplates;
use App\Models\MessageTemplate;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class MessageTemplateResource extends Resource
{
    protected static ?string $model = MessageTemplate::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $navigationLabel = 'Templates';

    protected static ?string $modelLabel = 'template';

    protected static ?string $pluralModelLabel = 'templates';

    protected static ?string $slug = 'templates';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('whatsapp_account_id')
                ->label('WhatsApp account')
                ->relationship('whatsAppAccount', 'display_name')
                ->required(),
            TextInput::make('name')
                ->label('Name')
                ->required()
                ->maxLength(255),
            TextInput::make('language')
                ->label('Language')
                ->default('en_US')
                ->required()
                ->maxLength(35),
            Select::make('category')
                ->label('Category')
                ->options([
                    'MARKETING' => 'Marketing',
                    'UTILITY' => 'Utility',
                    'AUTHENTICATION' => 'Authentication',
                ])
                ->required(),
            Textarea::make('components')
                ->label('Components (JSON)')
                ->helperText('The template\'s header/body/footer/button definition, per Meta\'s template schema.')
                ->default([])
                ->rule('json')
                ->afterStateHydrated(function (Textarea $component, $state) {
                    $component->state(json_encode($state ?? [], JSON_PRETTY_PRINT));
                })
                ->dehydrateStateUsing(fn (?string $state) => json_decode((string) $state, true) ?? [])
                ->rows(6),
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
                TextColumn::make('language')
                    ->label('Language'),
                TextColumn::make('category')
                    ->label('Category'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        MessageTemplate::STATUS_APPROVED => 'success',
                        MessageTemplate::STATUS_REJECTED => 'danger',
                        MessageTemplate::STATUS_PENDING, MessageTemplate::STATUS_PAUSED => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('rejected_reason')
                    ->label('Rejection reason')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->label('Created')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('whatsapp_account_id')
                    ->label('Account')
                    ->relationship('whatsAppAccount', 'display_name'),
                SelectFilter::make('status')
                    ->options([
                        MessageTemplate::STATUS_PENDING => 'Pending',
                        MessageTemplate::STATUS_APPROVED => 'Approved',
                        MessageTemplate::STATUS_REJECTED => 'Rejected',
                        MessageTemplate::STATUS_PAUSED => 'Paused',
                        MessageTemplate::STATUS_DISABLED => 'Disabled',
                    ]),
            ])
            ->recordActions([
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMessageTemplates::route('/'),
            'create' => CreateMessageTemplate::route('/create'),
        ];
    }
}
