<?php

namespace App\Models;

use App\Exceptions\CampaignLaunchException;
use App\Jobs\SendCampaignMessage;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Bus\Batch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Bus;

class Campaign extends Model
{
    use BelongsToTenant, HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_SENDING = 'sending';

    public const STATUS_COMPLETED = 'completed';

    protected $fillable = [
        'tenant_id',
        'whatsapp_account_id',
        'message_template_id',
        'name',
        'components',
        'status',
        'batch_id',
        'total_recipients',
        'sent_count',
        'failed_count',
        'started_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'components' => 'array',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function whatsAppAccount(): BelongsTo
    {
        return $this->belongsTo(WhatsAppAccount::class, 'whatsapp_account_id');
    }

    public function messageTemplate(): BelongsTo
    {
        return $this->belongsTo(MessageTemplate::class);
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(CampaignRecipient::class);
    }

    public function launch(): void
    {
        if ($this->status !== self::STATUS_DRAFT) {
            throw CampaignLaunchException::notDraft();
        }

        if ($this->messageTemplate->whatsapp_account_id !== $this->whatsapp_account_id) {
            throw CampaignLaunchException::templateBelongsToDifferentAccount();
        }

        if (! $this->messageTemplate->isApproved()) {
            throw CampaignLaunchException::templateNotApproved();
        }

        $contacts = Contact::query()
            ->where('whatsapp_account_id', $this->whatsapp_account_id)
            ->whereNull('opted_out_at')
            ->get();

        $recipients = $this->recipients()->createMany(
            $contacts->map(fn (Contact $contact) => ['contact_id' => $contact->id])->all(),
        );

        $this->update([
            'status' => self::STATUS_SENDING,
            'total_recipients' => $contacts->count(),
            'started_at' => now(),
        ]);

        $campaignId = $this->id;

        $jobs = $recipients->map(fn (CampaignRecipient $recipient) => new SendCampaignMessage($recipient->id))->all();

        $batch = Bus::batch($jobs)
            ->onQueue('broadcasts')
            ->finally(function (Batch $batch) use ($campaignId) {
                Campaign::query()->whereKey($campaignId)->update([
                    'status' => self::STATUS_COMPLETED,
                    'completed_at' => now(),
                ]);
            })
            ->dispatch();

        $this->update(['batch_id' => $batch->id]);
    }
}
