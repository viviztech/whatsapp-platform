<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ContactResource\Pages\ListContacts;
use App\Models\AuditLog;
use App\Models\Contact;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ContactResource extends Resource
{
    protected static ?string $model = Contact::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static ?string $navigationLabel = 'Contacts';

    protected static ?string $modelLabel = 'contact';

    protected static ?string $pluralModelLabel = 'contacts';

    protected static ?string $slug = 'contacts';

    protected static ?string $recordTitleAttribute = 'name';

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Name')
                    ->searchable()
                    ->placeholder('—'),
                TextColumn::make('wa_id')
                    ->label('Phone number')
                    ->searchable()
                    ->copyable(),
                TextColumn::make('whatsAppAccount.display_name')
                    ->label('Account')
                    ->placeholder('—'),
                TextColumn::make('opted_out_at')
                    ->label('Status')
                    ->badge()
                    ->getStateUsing(fn (Contact $record): string => $record->isOptedOut() ? 'Opted out' : 'Subscribed')
                    ->color(fn (Contact $record): string => $record->isOptedOut() ? 'danger' : 'success'),
                TextColumn::make('opt_out_source')
                    ->label('Opt-out source')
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
                TernaryFilter::make('opted_out')
                    ->label('Opt-out status')
                    ->placeholder('All contacts')
                    ->trueLabel('Opted out')
                    ->falseLabel('Subscribed')
                    ->queries(
                        fn (Builder $query) => $query->whereNotNull('opted_out_at'),
                        fn (Builder $query) => $query->whereNull('opted_out_at'),
                    ),
            ])
            ->recordActions([
                Action::make('optOut')
                    ->label('Opt out')
                    ->icon('heroicon-o-no-symbol')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (Contact $record): bool => ! $record->isOptedOut())
                    ->action(function (Contact $record): void {
                        $record->optOut('manual');

                        AuditLog::record('contact.opted_out', $record, "Manually opted out {$record->wa_id}");

                        Notification::make()
                            ->title('Contact opted out')
                            ->success()
                            ->send();
                    }),
                Action::make('optIn')
                    ->label('Opt in')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (Contact $record): bool => $record->isOptedOut())
                    ->action(function (Contact $record): void {
                        $record->optIn();

                        AuditLog::record('contact.opted_in', $record, "Manually opted in {$record->wa_id}");

                        Notification::make()
                            ->title('Contact opted back in')
                            ->success()
                            ->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListContacts::route('/'),
        ];
    }
}
