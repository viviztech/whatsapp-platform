<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AutoReplyRule extends Model
{
    use BelongsToTenant, HasFactory;

    public const TYPE_WELCOME = 'welcome';

    public const TYPE_KEYWORD = 'keyword';

    protected $fillable = [
        'tenant_id',
        'whatsapp_account_id',
        'type',
        'keywords',
        'reply_body',
        'is_active',
        'priority',
    ];

    protected function casts(): array
    {
        return [
            'keywords' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function whatsAppAccount(): BelongsTo
    {
        return $this->belongsTo(WhatsAppAccount::class, 'whatsapp_account_id');
    }

    public function matchesKeyword(string $body): bool
    {
        $normalized = strtolower($body);

        return collect($this->keywords ?? [])
            ->filter(fn ($keyword) => $keyword !== '')
            ->contains(fn ($keyword) => str_contains($normalized, strtolower($keyword)));
    }

    public static function findMatch(WhatsAppAccount $account, Contact $contact, string $body): ?self
    {
        if ($contact->wasRecentlyCreated) {
            $welcome = static::query()
                ->where('whatsapp_account_id', $account->id)
                ->where('type', self::TYPE_WELCOME)
                ->where('is_active', true)
                ->first();

            if ($welcome) {
                return $welcome;
            }
        }

        return static::query()
            ->where('whatsapp_account_id', $account->id)
            ->where('type', self::TYPE_KEYWORD)
            ->where('is_active', true)
            ->orderBy('priority')
            ->get()
            ->first(fn (self $rule) => $rule->matchesKeyword($body));
    }
}
