<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Instrument extends Model
{
    protected $fillable = ['key', 'label', 'category', 'position', 'icon_path'];

    public function iconUrl(): ?string
    {
        if (! $this->icon_path) {
            return null;
        }

        return route('instrument.icon', ['instrument' => $this->id, 'v' => basename($this->icon_path)]);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(Report::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }
}
