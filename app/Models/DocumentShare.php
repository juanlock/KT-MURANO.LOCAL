<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A transfer of the Document Archive (2026-12-23): a SEND (documents to people by link) or a REQUEST (a link for people
 * to upload files into a folder). See App\Services\DocumentTransfers.
 */
class DocumentShare extends Model
{
    use \App\Models\Concerns\BelongsToActingCompany;
    use SoftDeletes;

    protected $table = 'document_shares';

    protected $guarded = ['id'];

    protected $hidden = ['password_hash', 'token'];

    protected $casts = [
        'require_verification' => 'boolean',
        'notify_owner' => 'boolean',
        'expires_at' => 'datetime',
        'revoked_at' => 'datetime',
        'last_activity_at' => 'datetime',
    ];

    public function items()
    {
        return $this->hasMany(DocumentShareItem::class, 'share_id');
    }

    public function recipientList(): array
    {
        $list = json_decode((string) $this->recipients, true);

        return is_array($list) ? array_values(array_filter($list)) : [];
    }

    /** active | expired | revoked | used_up */
    public function status(): string
    {
        if ($this->revoked_at) {
            return 'revoked';
        }
        if ($this->expires_at && $this->expires_at->isPast()) {
            return 'expired';
        }
        if ($this->kind === 'send' && $this->max_downloads && $this->download_count >= $this->max_downloads) {
            return 'used_up';
        }
        if ($this->kind === 'request' && $this->max_files && $this->upload_count >= $this->max_files) {
            return 'used_up';
        }

        return 'active';
    }
}
