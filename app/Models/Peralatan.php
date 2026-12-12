<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

#[Fillable(['kategori_peralatan_id', 'nama', 'slug', 'merek', 'deskripsi', 'spesifikasi', 'harga_per_hari', 'deposit', 'gambar', 'unggulan', 'aktif'])]
class Peralatan extends Model
{
    protected $table = 'peralatan';

    protected function casts(): array
    {
        return [
            'spesifikasi' => 'array',
            'harga_per_hari' => 'decimal:2',
            'deposit' => 'decimal:2',
            'unggulan' => 'boolean',
            'aktif' => 'boolean',
        ];
    }

    public function kategori(): BelongsTo
    {
        return $this->belongsTo(KategoriPeralatan::class, 'kategori_peralatan_id');
    }

    public function units(): HasMany
    {
        return $this->hasMany(UnitPeralatan::class);
    }

    public function itemSewa(): HasMany
    {
        return $this->hasMany(ItemSewa::class);
    }

    public function gambarUrl(): ?string
    {
        if (! $this->gambar) {
            return null;
        }

        if (str_starts_with($this->gambar, 'equipment/')) {
            return Storage::disk('public')->exists($this->gambar)
                ? Storage::disk('public')->url($this->gambar)
                : null;
        }

        return is_file(public_path($this->gambar))
            ? asset($this->gambar)
            : null;
    }
}
