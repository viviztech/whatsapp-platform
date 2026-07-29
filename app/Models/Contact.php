<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Contact extends Model
{
    use BelongsToTenant, HasFactory;

    public const OPT_OUT_KEYWORDS = ['stop', 'unsubscribe', 'opt out', 'optout', 'cancel'];

    public const STATUS_OPEN = 'open';

    public const STATUS_CLOSED = 'closed';

    protected $fillable = [
        'tenant_id',
        'whatsapp_account_id',
        'wa_id',
        'name',
        'assigned_user_id',
        'status',
        'last_message_at',
        'last_inbound_at',
        'opted_out_at',
        'opt_out_source',
    ];

    protected function casts(): array
    {
        return [
            'opted_out_at' => 'datetime',
            'last_message_at' => 'datetime',
            'last_inbound_at' => 'datetime',
        ];
    }

    public function whatsAppAccount(): BelongsTo
    {
        return $this->belongsTo(WhatsAppAccount::class, 'whatsapp_account_id');
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(WhatsAppMessage::class, 'contact_id');
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }

    public function assignTo(User $user): void
    {
        $this->update(['assigned_user_id' => $user->id]);
    }

    public function unassign(): void
    {
        $this->update(['assigned_user_id' => null]);
    }

    public function close(): void
    {
        $this->update(['status' => self::STATUS_CLOSED]);
    }

    public function reopen(): void
    {
        $this->update(['status' => self::STATUS_OPEN]);
    }

    public function isOptedOut(): bool
    {
        return filled($this->opted_out_at);
    }

    public function optOut(string $source): void
    {
        $this->update([
            'opted_out_at' => now(),
            'opt_out_source' => $source,
        ]);
    }

    public function optIn(): void
    {
        $this->update([
            'opted_out_at' => null,
            'opt_out_source' => null,
        ]);
    }

    public static function matchesOptOutKeyword(string $body): bool
    {
        $normalized = strtolower(rtrim(trim($body), '.!? '));

        return in_array($normalized, self::OPT_OUT_KEYWORDS, true);
    }
}
