<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DocumentShareItem extends Model
{
    protected $table = 'document_share_items';

    protected $guarded = ['id'];

    public function document()
    {
        return $this->belongsTo(Document::class, 'document_id')->withoutGlobalScopes();
    }
}
