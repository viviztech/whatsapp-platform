<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AutoReplyRuleResource\Pages\CreateAutoReplyRule;
use App\Filament\Resources\AutoReplyRuleResource\Pages\EditAutoReplyRule;
use App\Filament\Resources\AutoReplyRuleResource\Pages\ListAutoReplyRules;
use App\Models\AutoReplyRule;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class AutoReplyRuleResource extends Resource
{
    protected static ?string $model = AutoReplyRule::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-bolt';

    protected static ?string $navigationLabel = 'Auto-Replies';

    protected static ?string $modelLabel = 'auto-reply rule';

    protected static ?string $pluralModelLabel = 'auto-reply rules';

    protected static ?string $slug = 'auto-reply-rules';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('whatsapp_account_id')
                ->label('WhatsApp account')
                ->relationship('whatsAppAccount', 'display_name')
                ->required(),
            Select::make('type')
                ->label('Trigger')
                ->options([
                    AutoReplyRule::TYPE_WELCOME => 'Welcome message (first message from a new contact)',
                    AutoReplyRule::TYPE_KEYWORD => 'Keyword match',
                ])
                ->required()
                ->live(),
            TextInput::make('keywords')
                ->label('Keywords')
                ->helperText('Comma-separated. The reply fires if the inbound message contains any of these words (case-insensitive).')
                ->visible(fn (Get $get): bool => $get('type') === AutoReplyRule::TYPE_KEYWORD)
                ->required(fn (Get $get): bool => $get('type') === AutoReplyRule::TYPE_KEYWORD)
                ->afterStateHydrated(function (TextInput $component, $state) {
                    $component->state(is_array($state) ? implode(', ', $state) : $state);
                })
                ->dehydrateStateUsing(fn (?string $state) => collect(explode(',', (string) $state))
                    ->map(fn ($keyword) => trim($keyword))
                    ->filter()
                    ->values()
                    ->all()),
            Textarea::make('reply_body')
                ->label('Reply message')
                ->required()
                ->rows(4),
            Toggle::make('is_active')
                ->label('Active')
                ->default(true),
            TextInput::make('priority')
                ->label('Priority')
                ->numeric()
                ->default(0)
                ->required()
                ->helperText('Lower numbers are checked first. Only relevant for keyword rules.')
                ->visible(fn (Get $get): bool => $get('type') === AutoReplyRule::TYPE_KEYWORD),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('whatsAppAccount.display_name')
                    ->label('Account')
                    ->placeholder('—'),
                TextColumn::make('type')
                    ->label('Trigger')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        AutoReplyRule::TYPE_WELCOME => 'Welcome',
                        AutoReplyRule::TYPE_KEYWORD => 'Keyword',
                        default => $state,
                    })
                    ->color(fn (string $state): string => $state === AutoReplyRule::TYPE_WELCOME ? 'info' : 'gray'),
                TextColumn::make('keywords')
                    ->label('Keywords')
                    ->formatStateUsing(fn (?array $state): string => $state ? implode(', ', $state) : '—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('reply_body')
                    ->label('Reply')
                    ->limit(60),
                ToggleColumn::make('is_active')
                    ->label('Active'),
                TextColumn::make('priority')
                    ->label('Priority')
                    ->sortable(),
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
                SelectFilter::make('type')
                    ->options([
                        AutoReplyRule::TYPE_WELCOME => 'Welcome',
                        AutoReplyRule::TYPE_KEYWORD => 'Keyword',
                    ]),
            ])
            ->recordActions([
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
            'index' => ListAutoReplyRules::route('/'),
            'create' => CreateAutoReplyRule::route('/create'),
            'edit' => EditAutoReplyRule::route('/{record}/edit'),
        ];
    }
}
