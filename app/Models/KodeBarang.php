<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class KodeBarang extends Model
{
    use LogsActivity;

    protected $table = 'kode_barang';

    protected $guarded = [];

    /**
     * Katalog yang relevan untuk satu tahun anggaran:
     * baris bertahun sama + entri manual sekolah (tahun null).
     *
     * @param  Builder<KodeBarang>  $query
     * @return Builder<KodeBarang>
     */
    public function scopeUntukTahun(Builder $query, ?int $tahun): Builder
    {
        if ($tahun === null) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($tahun) {
            $q->where('tahun', $tahun)->orWhereNull('tahun');
        });
    }

    /**
     * Harga acuan yang dipakai sebagai pembanding KONTROL.
     * ARKAS sering mengisi harga_barang = 0 untuk buku dan hanya mengisi
     * batas atas (HET), sehingga batas atas dipakai sebagai cadangan.
     */
    public function getAcuanEfektifAttribute(): float
    {
        $acuan = (float) $this->harga_acuan;

        if ($acuan > 0) {
            return $acuan;
        }

        return (float) $this->harga_max;
    }
}
