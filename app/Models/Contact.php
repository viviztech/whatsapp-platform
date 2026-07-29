<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Contact extends Model
{
    use BelongsToTenant, HasFactory;

    public const OPT_OUT_KEYWORDS = ['stop', 'unsubscribe', 'opt out', 'optout', 'cancel'];

    protected $fillable = [
        'tenant_id',
        'whatsapp_account_id',
        'wa_id',
        'name',
        'opted_out_at',
        'opt_out_source',
    ];

    protected function casts(): array
    {
        return [
            'opted_out_at' => 'datetime',
        ];
    }

    public function whatsAppAccount(): BelongsTo
    {
        return $this->belongsTo(WhatsAppAccount::class, 'whatsapp_account_id');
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
