<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhatsAppMessage extends Model
{
    use BelongsToTenant, HasFactory;

    public const DIRECTION_INBOUND = 'inbound';

    public const DIRECTION_OUTBOUND = 'outbound';

    public const STATUS_PENDING = 'pending';

    public const STATUS_SENT = 'sent';

    public const STATUS_DELIVERED = 'delivered';

    public const STATUS_READ = 'read';

    public const STATUS_FAILED = 'failed';

    public const STATUS_RECEIVED = 'received';

    /** Rank used to prevent an out-of-order/redelivered status webhook from regressing a message's status. */
    public const STATUS_RANK = [
        self::STATUS_PENDING => 0,
        self::STATUS_SENT => 1,
        self::STATUS_DELIVERED => 2,
        self::STATUS_READ => 3,
        self::STATUS_FAILED => 4,
    ];

    protected $table = 'whatsapp_messages';

    protected $fillable = [
        'tenant_id',
        'whatsapp_account_id',
        'contact_id',
        'wamid',
        'direction',
        'wa_id',
        'type',
        'status',
        'template_name',
        'body',
        'media_id',
        'error_code',
        'error_title',
        'error_message',
        'sent_at',
        'delivered_at',
        'read_at',
        'failed_at',
        'raw_payload',
    ];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
            'read_at' => 'datetime',
            'failed_at' => 'datetime',
            'raw_payload' => 'array',
        ];
    }

    public function whatsAppAccount(): BelongsTo
    {
        return $this->belongsTo(WhatsAppAccount::class, 'whatsapp_account_id');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }
}
