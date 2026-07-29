<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WhatsAppAccount extends Model
{
    use BelongsToTenant, HasFactory;

    protected $table = 'whatsapp_accounts';

    protected $fillable = [
        'tenant_id',
        'phone_number_id',
        'waba_id',
        'access_token',
        'app_secret',
        'webhook_verify_token',
        'display_name',
        'display_phone_number',
        'quality_rating',
        'messaging_tier',
        'is_active',
        'last_synced_at',
    ];

    protected $hidden = [
        'access_token',
        'app_secret',
        'webhook_verify_token',
    ];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'app_secret' => 'encrypted',
            'webhook_verify_token' => 'encrypted',
            'is_active' => 'boolean',
            'last_synced_at' => 'datetime',
        ];
    }

    public function messages(): HasMany
    {
        return $this->hasMany(WhatsAppMessage::class, 'whatsapp_account_id');
    }

    public function webhookLogs(): HasMany
    {
        return $this->hasMany(WhatsAppWebhookLog::class, 'whatsapp_account_id');
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class, 'whatsapp_account_id');
    }

    public function messageTemplates(): HasMany
    {
        return $this->hasMany(MessageTemplate::class, 'whatsapp_account_id');
    }

    public function autoReplyRules(): HasMany
    {
        return $this->hasMany(AutoReplyRule::class, 'whatsapp_account_id');
    }
}
