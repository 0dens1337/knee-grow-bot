<?php

namespace App\Models;

use App\Enums\NoteClef;
use App\Enums\NoteName;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Note extends Model
{
    protected $fillable = [
        'name',
        'clef',
        'image_path',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'name' => NoteName::class,
            'clef' => NoteClef::class,
            'is_active' => 'boolean',
        ];
    }

    public function getDisplayNameAttribute(): string
    {
        return $this->name?->label() ?? '';
    }

    public function getClefLabelAttribute(): string
    {
        return $this->clef?->label() ?? '';
    }

    public function imageAbsolutePath(): ?string
    {
        if (blank($this->image_path)) {
            return null;
        }

        return Storage::disk('public')->path($this->image_path);
    }
}
