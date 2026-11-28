<?php

namespace App\Domain\Fleet\Models;

use App\Domain\Core\Models\Proyek;
use App\Domain\Core\Models\Titik;
use App\Domain\Finance\Models\InvoiceItem;
use App\Domain\HR\Models\Karyawan;
use App\Domain\Production\Models\Pengiriman;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Ritase extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'ritases';

    protected $fillable = [
        'armada_id',
        'driver_karyawan_id',
        'tanggal',
        'rute_tarif_id',
        'kategori',
        'material',
        'jumlah_rit',
        'satuan_volume',
        'sumber_muatan',
        'pengiriman_id',
        'jumlah_volume',
        'tarif_per_rit_snapshot',
        'nominal',
        'total_upah_rit',
        'sumber_angka_resmi',
        'wajib_jembatan_timbang',
        'ada_selisih',
        'proyek_id',
        'titik_id',
        'customer',
        'status',
        'selesai_pada',
        'catatan',
    ];

    protected $casts = [
        'tanggal' => 'date',
        'selesai_pada' => 'datetime',
        'jumlah_rit' => 'integer',
        'jumlah_volume' => 'float',
        'tarif_per_rit_snapshot' => 'float',
        'nominal' => 'float',
        'total_upah_rit' => 'float',
        'wajib_jembatan_timbang' => 'boolean',
        'ada_selisih' => 'boolean',
    ];

    public function getJumlahResmiAttribute(): float
    {
        if ($this->sumber_angka_resmi === 'logistik' && $this->verifikasiLogistik?->jumlah_verifikasi !== null) {
            return (float) $this->verifikasiLogistik->jumlah_verifikasi;
        }

        return (float) ($this->jumlah_volume ?: $this->jumlah_rit);
    }

    public function getTotalUpahRitAttribute(): float
    {
        // Kolom sudah berisi nilai efektif (dari RecordRitaseAction).
        return (float) ($this->attributes['total_upah_rit'] ?? 0);
    }

    // Relasi
    public function armada()
    {
        return $this->belongsTo(Armada::class);
    }

    public function driver()
    {
        return $this->belongsTo(Karyawan::class, 'driver_karyawan_id');
    }

    public function ruteTarif()
    {
        return $this->belongsTo(RuteTarif::class);
    }

    public function proyek()
    {
        return $this->belongsTo(Proyek::class);
    }

    public function titik()
    {
        return $this->belongsTo(Titik::class);
    }

    public function pengiriman(): BelongsTo
    {
        return $this->belongsTo(Pengiriman::class, 'pengiriman_id');
    }

    public function biayaLain()
    {
        return $this->hasMany(RitaseBiayaLain::class);
    }

    public function muatan()
    {
        return $this->hasOne(RitaseMuatan::class);
    }

    public function verifikasis()
    {
        return $this->hasMany(RitaseVerifikasi::class);
    }

    public function verifikasiLogistik()
    {
        return $this->hasOne(RitaseVerifikasi::class)
            ->where('tahap', 'logistik')
            ->orderByDesc('diverifikasi_pada')
            ->orderByDesc('created_at');
    }

    public function verifikasiSecurity()
    {
        return $this->hasOne(RitaseVerifikasi::class)
            ->where('tahap', 'security')
            ->orderByDesc('diverifikasi_pada')
            ->orderByDesc('created_at');
    }

    public function timbang()
    {
        return $this->hasOne(RitaseTimbang::class);
    }

    public function invoiceItems()
    {
        return $this->morphMany(InvoiceItem::class, 'referensi');
    }

    // Scope
    public function scopeDisetujui($query)
    {
        return $query->where('status', 'disetujui');
    }

    public function scopeDitagih($query)
    {
        return $query->where('status', 'ditagih');
    }

    public function scopeByDriver($query, $karyawanId)
    {
        return $query->where('driver_karyawan_id', $karyawanId);
    }

    public function scopeByArmada($query, $armadaId)
    {
        return $query->where('armada_id', $armadaId);
    }

    public function scopeByPeriode($query, $bulan, $tahun)
    {
        return $query->whereYear('tanggal', $tahun)->whereMonth('tanggal', $bulan);
    }
}
