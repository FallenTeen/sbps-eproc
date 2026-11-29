<?php

use App\Domain\Core\Models\Proyek;
use App\Domain\Core\Models\Titik;
use App\Domain\Core\Models\UnitBisnis;
use App\Domain\HR\Models\Karyawan;
use App\Domain\Production\Models\MesinProduksi;
use App\Domain\Production\Models\Pengiriman;
use App\Domain\Production\Models\ProductionSession;
use App\Domain\Production\Models\Produk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function pengirimanSiapMuatDriver(string $nama): array
{
    $user = User::factory()->create(['is_active' => true]);
    $karyawan = Karyawan::create([
        'user_id' => $user->id,
        'nama' => $nama,
        'tipe' => 'borongan_rit',
        'jabatan' => 'Driver',
        'status' => 'aktif',
    ]);

    return [
        'user' => $user,
        'karyawan' => $karyawan,
        'token' => $user->createToken('mobile-test')->plainTextToken,
    ];
}

beforeEach(function () {
    $this->driver = pengirimanSiapMuatDriver('Driver Siap Muat');
    $this->otherDriver = pengirimanSiapMuatDriver('Driver Lain Siap Muat');

    $this->proyek = Proyek::factory()->internal()->create(['created_by' => $this->driver['user']->id]);
    $this->titik = Titik::factory()->create(['proyek_id' => $this->proyek->id]);

    $this->produk = Produk::factory()->split()->create([
        'nama' => 'Split Siap Muat',
        'satuan_output' => 'ton',
    ]);

    $this->mesin = MesinProduksi::create([
        'unit_bisnis_id' => UnitBisnis::factory()->create()->id,
        'nama' => 'Mesin AMP Siap Muat',
        'jenis' => 'mixer_aspal',
        'kapasitas' => 50,
        'status' => 'aktif',
        'titik_id' => $this->titik->id,
        'produk_id' => $this->produk->id,
        'biaya_per_jam' => 500000,
    ]);

    $this->session = ProductionSession::create([
        'mesin_id' => $this->mesin->id,
        'titik_id' => $this->titik->id,
        'produk_id' => $this->produk->id,
        'operator_karyawan_id' => $this->driver['karyawan']->id,
        'mulai' => Carbon::parse('2026-11-27 02:00:00'),
        'selesai' => Carbon::parse('2026-11-27 08:15:00'),
        'hasil_output' => 12.5,
        'status' => 'selesai',
    ]);
});

test('driver hanya melihat pengiriman dijadwalkan miliknya siap dimuat', function () {
    $siap = Pengiriman::create([
        'production_session_id' => $this->session->id,
        'driver_karyawan_id' => $this->driver['karyawan']->id,
        'tujuan_alamat' => 'Lokasi Proyek Siap Muat',
        'waktu_muat' => Carbon::parse('2026-11-27 09:00:00'),
        'status' => 'dijadwalkan',
    ]);

    // Milik driver lain - harus absen.
    Pengiriman::create([
        'production_session_id' => $this->session->id,
        'driver_karyawan_id' => $this->otherDriver['karyawan']->id,
        'tujuan_alamat' => 'Lokasi Milik Driver Lain',
        'waktu_muat' => Carbon::parse('2026-11-27 09:30:00'),
        'status' => 'dijadwalkan',
    ]);

    // Status bukan dijadwalkan - harus absen.
    Pengiriman::create([
        'production_session_id' => $this->session->id,
        'driver_karyawan_id' => $this->driver['karyawan']->id,
        'tujuan_alamat' => 'Lokasi Sudah Dalam Perjalanan',
        'waktu_muat' => Carbon::parse('2026-11-27 08:00:00'),
        'status' => 'dalam_perjalanan',
    ]);

    $response = $this->withToken($this->driver['token'])
        ->withHeaders(mobileAuthHeaders())
        ->getJson('/api/mobile/armada/pengiriman-siap-muat');

    $response->assertOk()
        ->assertJsonCount(1, 'data.pengiriman');

    $item = $response->json('data.pengiriman.0');

    expect($item['id'])->toBe($siap->id);
    expect($item['status'])->toBe('dijadwalkan');
    expect($item['tujuan_alamat'])->toBe('Lokasi Proyek Siap Muat');
    expect($item['produk']['nama'])->toBe('Split Siap Muat');
    expect($item['produk']['satuan_output'])->toBe('ton');
    expect($item['mesin']['nama'])->toBe('Mesin AMP Siap Muat');
    expect(array_key_exists('kode', $item['mesin']))->toBeTrue();
    expect((float) $item['hasil_output'])->toBe(12.5);
    expect($item['satuan_output'])->toBe('ton');
    expect($item['proyek'])->toBe($this->proyek->nama);
    expect($item['titik'])->toBe($this->titik->nama);
    expect($item['selesai_produksi_pada'])->toBe($this->session->selesai->toIso8601String());

    expect(array_keys($item))->toEqualCanonicalizing([
        'id', 'waktu_muat', 'tujuan_alamat', 'status', 'produk', 'mesin',
        'hasil_output', 'satuan_output', 'selesai_produksi_pada', 'proyek', 'titik',
    ]);
});
