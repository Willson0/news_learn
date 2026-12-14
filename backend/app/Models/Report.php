<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Report extends Model
{
    protected $fillable = [
        'instrument_id', 'created_by', 'title', 'description', 'body',
        'badge', 'status', 'published_at',
        'chart_url', 'cover_path', 'cover_name', 'html_path', 'html_name',
    ];

    protected $casts = [
        'published_at' => 'date',
        'notified_at' => 'datetime',
    ];

    public function publicationStatus(): BelongsTo
    {
        return $this->belongsTo(ReportStatus::class, 'status', 'key');
    }

    public function scopeVisible($query)
    {
        return $query->whereHas('publicationStatus', fn ($status) => $status->where('visible', true));
    }

    public function instrument(): BelongsTo
    {
        return $this->belongsTo(Instrument::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function chat(): HasOne
    {
        return $this->hasOne(Chat::class);
    }
}
