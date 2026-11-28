<?php

use App\Domain\Core\Models\Proyek;
use App\Domain\Core\Models\Titik;
use App\Domain\Core\Models\UnitBisnis;
use App\Domain\Fleet\Models\Armada;
use App\Domain\Fleet\Models\ArmadaDriver;
use App\Domain\Fleet\Models\Ritase;
use App\Domain\HR\Models\Karyawan;
use App\Domain\Procurement\Models\StokMutasi;
use App\Domain\Production\Models\MesinProduksi;
use App\Domain\Production\Models\Pengiriman;
use App\Domain\Production\Models\ProductionSession;
use App\Domain\Production\Models\Produk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $this->unit = UnitBisnis::factory()->create();
    $this->proyek = Proyek::factory()->for($this->unit)->internal()->create();
    $this->titik = Titik::factory()->create(['proyek_id' => $this->proyek->id]);

    $this->produk = Produk::factory()->create([
        'unit_bisnis_id' => $this->unit->id,
    ]);
    $this->mesin = MesinProduksi::create([
        'unit_bisnis_id' => $this->unit->id,
        'nama' => 'Batching Plant Sumber Muatan',
        'jenis' => 'mixer_beton',
        'kapasitas' => '60',
        'status' => 'aktif',
    ]);
    $this->sesiProduksi = ProductionSession::create([
        'mesin_id' => $this->mesin->id,
        'titik_id' => $this->titik->id,
        'produk_id' => $this->produk->id,
        'operator_karyawan_id' => Karyawan::factory()->create()->id,
        'mulai' => now()->subHour(),
        'selesai' => now(),
        'hasil_output' => 10,
        'status' => 'selesai',
    ]);

    // Driver pemilik armada.
    $this->user = User::factory()->create(['is_active' => true]);
    $this->driver = Karyawan::create([
        'user_id' => $this->user->id,
        'nama' => 'Driver Sumber Muatan',
        'tipe' => 'borongan_rit',
        'jabatan' => 'Driver',
        'status' => 'aktif',
    ]);
    $this->token = $this->user->createToken('mobile-test')->plainTextToken;

    $this->armada = Armada::factory()->for($this->unit)->dumpTruck()->create();
    ArmadaDriver::create([
        'armada_id' => $this->armada->id,
        'karyawan_id' => $this->driver->id,
        'tanggal_mulai' => now()->toDateString(),
        'status' => 'aktif',
    ]);

    $this->pengiriman = Pengiriman::create([
        'production_session_id' => $this->sesiProduksi->id,
        'armada_id' => $this->armada->id,
        'driver_karyawan_id' => $this->driver->id,
        'tujuan_alamat' => 'Proyek Gedung A',
        'waktu_muat' => now()->addMinutes(30),
        'status' => 'dijadwalkan',
    ]);
});

function ritaseSumberMuatanPayload($test, array $overrides = []): array
{
    return array_merge([
        'armada_id' => $test->armada->id,
        'tanggal' => now()->toDateString(),
        'jumlah_rit' => 2,
        'satuan_volume' => 'ritase',
        'tarif_per_rit_snapshot' => 100_000,
    ], $overrides);
}

function kirimRitaseSumberMuatan($test, array $payload)
{
    return $test->withToken($test->token)
        ->withHeaders(mobileIdemHeaders())
        ->postJson('/api/mobile/armada/ritase/input', $payload);
}

// (a) sumber_muatan + pengiriman_id valid tersimpan.
test('produksi dengan pengiriman valid menyimpan sumber_muatan dan pengiriman_id', function () {
    $res = kirimRitaseSumberMuatan($this, ritaseSumberMuatanPayload($this, [
        'sumber_muatan' => 'produksi',
        'pengiriman_id' => $this->pengiriman->id,
    ]));

    $res->assertOk();

    $ritase = Ritase::find($res->json('data.id'));
    expect($ritase)->not->toBeNull();
    expect($ritase->sumber_muatan)->toBe('produksi');
    expect($ritase->pengiriman_id)->toBe($this->pengiriman->id);
});

// (a2) alias muatan_* dipersisten ke ritase & ritase_muatan.
test('muatan_jumlah dan muatan_satuan dipersisten ke data muatan driver', function () {
    $res = kirimRitaseSumberMuatan($this, ritaseSumberMuatanPayload($this, [
        'sumber_muatan' => 'produksi',
        'pengiriman_id' => $this->pengiriman->id,
        'muatan_jumlah' => 8.5,
        'muatan_satuan' => 'm3',
    ]));

    $res->assertOk();

    $ritase = Ritase::find($res->json('data.id'));
    expect($ritase->jumlah_volume)->toBe(8.5);
    expect($ritase->muatan->jumlah_driver)->toBe(8.5);
    expect($ritase->muatan->satuan)->toBe('m3');
});

// (a3) muatan_satuan tanpa jumlah tidak boleh mengganti satuan_volume.
test('muatan_satuan tanpa muatan_jumlah tidak mengubah satuan ritase manual', function () {
    $res = kirimRitaseSumberMuatan($this, ritaseSumberMuatanPayload($this, [
        'jumlah_rit' => 3,
        'satuan_volume' => 'ritase',
        'muatan_satuan' => 'ton',
    ]));

    $res->assertOk();

    $ritase = Ritase::find($res->json('data.id'));
    expect($ritase->jumlah_volume)->toBeNull();
    expect($ritase->muatan->jumlah_driver)->toBe(3.0);
    expect($ritase->muatan->satuan)->toBe('ritase');
});

// (a4) kombinasi sumber/pengiriman yang saling bertentangan ditolak.
test('produksi tanpa pengiriman ditolak 422', function () {
    kirimRitaseSumberMuatan($this, ritaseSumberMuatanPayload($this, [
        'sumber_muatan' => 'produksi',
    ]))->assertStatus(422);

    expect(Ritase::count())->toBe(0);
});

test('manual dengan pengiriman ditolak 422', function () {
    kirimRitaseSumberMuatan($this, ritaseSumberMuatanPayload($this, [
        'sumber_muatan' => 'manual',
        'pengiriman_id' => $this->pengiriman->id,
    ]))->assertStatus(422);

    expect(Ritase::count())->toBe(0);
});

test('pengiriman tanpa sumber_muatan dinormalisasi sebagai produksi', function () {
    kirimRitaseSumberMuatan($this, ritaseSumberMuatanPayload($this, [
        'pengiriman_id' => $this->pengiriman->id,
    ]))->assertOk();

    $ritase = Ritase::where('pengiriman_id', $this->pengiriman->id)->firstOrFail();
    expect($ritase->sumber_muatan)->toBe('produksi');
});

// (b) satu pengiriman boleh dipakai banyak ritase; status pengiriman tidak berubah.
test('dua ritase dengan pengiriman_id sama tersimpan dan status pengiriman tetap dijadwalkan', function () {
    $first = kirimRitaseSumberMuatan($this, ritaseSumberMuatanPayload($this, [
        'sumber_muatan' => 'produksi',
        'pengiriman_id' => $this->pengiriman->id,
    ]));
    $second = kirimRitaseSumberMuatan($this, ritaseSumberMuatanPayload($this, [
        'sumber_muatan' => 'produksi',
        'pengiriman_id' => $this->pengiriman->id,
    ]));

    $first->assertOk();
    $second->assertOk();

    expect(Ritase::where('pengiriman_id', $this->pengiriman->id)->count())->toBe(2);
    expect($this->pengiriman->fresh()->status)->toBe('dijadwalkan');
});

// (c) mobile tidak menulis stok_mutasi.
test('pencatatan ritase tidak mengubah jumlah stok_mutasi', function () {
    $sebelum = StokMutasi::count();

    kirimRitaseSumberMuatan($this, ritaseSumberMuatanPayload($this, [
        'sumber_muatan' => 'produksi',
        'pengiriman_id' => $this->pengiriman->id,
    ]))->assertOk();

    expect(StokMutasi::count())->toBe($sebelum);
});

// (d) payload legacy tetap valid; armada pengiriman yang berbeda tetap disimpan.
test('payload legacy tanpa field baru tetap valid dan armada pengiriman berbeda tetap disimpan', function () {
    $legacy = kirimRitaseSumberMuatan($this, ritaseSumberMuatanPayload($this));
    $legacy->assertOk();

    $ritaseLegacy = Ritase::find($legacy->json('data.id'));
    expect($ritaseLegacy->sumber_muatan)->toBeNull();
    expect($ritaseLegacy->pengiriman_id)->toBeNull();

    $armadaLain = Armada::factory()->for($this->unit)->dumpTruck()->create();
    $pengirimanArmadaLain = Pengiriman::create([
        'production_session_id' => $this->sesiProduksi->id,
        'armada_id' => $armadaLain->id,
        'driver_karyawan_id' => $this->driver->id,
        'tujuan_alamat' => 'Proyek Gedung B',
        'waktu_muat' => now()->addMinutes(30),
        'status' => 'dijadwalkan',
    ]);

    $res = kirimRitaseSumberMuatan($this, ritaseSumberMuatanPayload($this, [
        'sumber_muatan' => 'produksi',
        'pengiriman_id' => $pengirimanArmadaLain->id,
    ]));
    $res->assertOk();

    $ritase = Ritase::find($res->json('data.id'));
    expect($ritase->pengiriman_id)->toBe($pengirimanArmadaLain->id);
});

// (e) pengiriman milik driver lain atau berstatus bukan dijadwalkan ditolak 403.
test('pengiriman milik driver lain atau yang sudah tidak dijadwalkan ditolak 403', function () {
    $driverLain = Karyawan::create([
        'nama' => 'Driver Lain Sumber Muatan',
        'tipe' => 'borongan_rit',
        'jabatan' => 'Driver',
        'status' => 'aktif',
    ]);
    $pengirimanLain = Pengiriman::create([
        'production_session_id' => $this->sesiProduksi->id,
        'armada_id' => $this->armada->id,
        'driver_karyawan_id' => $driverLain->id,
        'tujuan_alamat' => 'Proyek Gedung C',
        'waktu_muat' => now()->addMinutes(30),
        'status' => 'dijadwalkan',
    ]);

    // Pemilik berbeda.
    kirimRitaseSumberMuatan($this, ritaseSumberMuatanPayload($this, [
        'sumber_muatan' => 'produksi',
        'pengiriman_id' => $pengirimanLain->id,
    ]))->assertForbidden();

    // Status sudah tidak siap dimuat.
    $this->pengiriman->update(['status' => 'dalam_perjalanan']);
    kirimRitaseSumberMuatan($this, ritaseSumberMuatanPayload($this, [
        'sumber_muatan' => 'produksi',
        'pengiriman_id' => $this->pengiriman->id,
    ]))->assertForbidden();

    expect(Ritase::whereIn('pengiriman_id', [$pengirimanLain->id, $this->pengiriman->id])->count())->toBe(0);
});
