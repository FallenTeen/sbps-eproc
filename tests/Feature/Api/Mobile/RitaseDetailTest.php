<?php

use App\Domain\Fleet\Models\Armada;
use App\Domain\Fleet\Models\Ritase;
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
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function ritaseDetailDriver(string $nama): array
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
    $this->unit = UnitBisnis::factory()->create();
    $this->armada = Armada::factory()->create([
        'unit_bisnis_id' => $this->unit->id,
        'tipe_unit' => 'armada_jalan',
    ]);
    $this->driver = ritaseDetailDriver('Driver Ritase Detail');
    $this->ritase = Ritase::create([
        'armada_id' => $this->armada->id,
        'driver_karyawan_id' => $this->driver['karyawan']->id,
        'tanggal' => now()->toDateString(),
        'jumlah_rit' => 3,
        'tarif_per_rit_snapshot' => 150000,
        'kategori' => 'proyek',
        'material' => 'Batu Split',
        'status' => 'disetujui',
        'sumber_angka_resmi' => 'driver',
        'satuan_volume' => 'ritase',
    ]);
});

test('driver dapat membuka detail ritase miliknya beserta timeline', function () {
    $res = $this->withToken($this->driver['token'])
        ->withHeaders(mobileAuthHeaders())
        ->get('/api/mobile/armada/ritase/'.$this->ritase->id);

    $res->assertOk();
    expect($res->json('data.ritase.id'))->toBe($this->ritase->id);
    expect(collect($res->json('data.timeline'))->pluck('key')->all())->toBe([
        'diajukan',
        'diverifikasi_logistik',
        'diverifikasi_security',
        'disetujui',
        'ditagih',
    ]);
    expect($res->json('data.timeline.0.state'))->toBe('done');
    expect($res->json('data.timeline.3.badge'))->toBe('Disetujui');
});

test('detail ritase menolak driver lain', function () {
    $other = ritaseDetailDriver('Driver Lain');

    $this->withToken($other['token'])
        ->withHeaders(mobileAuthHeaders())
        ->get('/api/mobile/armada/ritase/'.$this->ritase->id)
        ->assertForbidden();
});

test('manager diizinkan membuka detail ritase', function () {
    $user = User::factory()->create(['is_active' => true]);
    $user->assignRole('Ketua Armada');
    $token = $user->createToken('mobile-test')->plainTextToken;

    $this->withToken($token)
        ->withHeaders(mobileAuthHeaders())
        ->get('/api/mobile/armada/ritase/'.$this->ritase->id)
        ->assertOk();
});

test('ritase legacy tanpa linkage produksi mengembalikan lima field null', function () {
    $res = $this->withToken($this->driver['token'])
        ->withHeaders(mobileAuthHeaders())
        ->get('/api/mobile/armada/ritase/'.$this->ritase->id);

    $res->assertOk();

    expect($res->json('data.ritase.sumber_muatan'))->toBeNull();
    expect($res->json('data.ritase.pengiriman_id'))->toBeNull();
    expect($res->json('data.ritase.selesai_produksi_pada'))->toBeNull();
    expect($res->json('data.ritase.nama_mesin'))->toBeNull();
    expect($res->json('data.ritase.nama_produk'))->toBeNull();
});

test('ritase terhubung pengiriman menampilkan linkage produksi', function () {
    $proyek = Proyek::factory()->internal()->create([
        'created_by' => $this->driver['user']->id,
        'unit_bisnis_id' => $this->unit->id,
    ]);
    $titik = Titik::factory()->create(['proyek_id' => $proyek->id]);

    $produk = Produk::factory()->split()->create([
        'nama' => 'Split Ritase Detail',
        'satuan_output' => 'ton',
        'unit_bisnis_id' => $this->unit->id,
    ]);

    $mesin = MesinProduksi::create([
        'unit_bisnis_id' => $this->unit->id,
        'nama' => 'Mesin AMP Ritase Detail',
        'jenis' => 'mixer_aspal',
        'kapasitas' => 50,
        'status' => 'aktif',
        'titik_id' => $titik->id,
        'produk_id' => $produk->id,
        'biaya_per_jam' => 500000,
    ]);

    $session = ProductionSession::create([
        'mesin_id' => $mesin->id,
        'titik_id' => $titik->id,
        'produk_id' => $produk->id,
        'operator_karyawan_id' => $this->driver['karyawan']->id,
        'mulai' => now()->subHours(6),
        'selesai' => now()->subHour(),
        'hasil_output' => 12.5,
        'status' => 'selesai',
    ]);

    $pengiriman = Pengiriman::create([
        'production_session_id' => $session->id,
        'driver_karyawan_id' => $this->driver['karyawan']->id,
        'tujuan_alamat' => 'Lokasi Proyek Ritase Detail',
        'waktu_muat' => now()->subHour(),
        'status' => 'dijadwalkan',
    ]);

    $ritase = Ritase::create([
        'armada_id' => $this->armada->id,
        'driver_karyawan_id' => $this->driver['karyawan']->id,
        'tanggal' => now()->toDateString(),
        'jumlah_rit' => 2,
        'tarif_per_rit_snapshot' => 150000,
        'kategori' => 'proyek',
        'material' => 'Batu Split',
        'sumber_muatan' => 'produksi',
        'pengiriman_id' => $pengiriman->id,
        'status' => 'disetujui',
        'sumber_angka_resmi' => 'driver',
        'satuan_volume' => 'ritase',
    ]);

    $detail = $this->withToken($this->driver['token'])
        ->withHeaders(mobileAuthHeaders())
        ->get('/api/mobile/armada/ritase/'.$ritase->id);

    $detail->assertOk();

    expect($detail->json('data.ritase.sumber_muatan'))->toBe('produksi');
    expect($detail->json('data.ritase.pengiriman_id'))->toBe($pengiriman->id);
    expect($detail->json('data.ritase.selesai_produksi_pada'))->toBe($session->selesai->toISOString());
    expect($detail->json('data.ritase.nama_mesin'))->toBe('Mesin AMP Ritase Detail');
    expect($detail->json('data.ritase.nama_produk'))->toBe('Split Ritase Detail');

    $list = $this->withToken($this->driver['token'])
        ->withHeaders(mobileAuthHeaders())
        ->get('/api/mobile/armada/ritase');

    $list->assertOk();

    $item = collect($list->json('data.items'))->firstWhere('id', $ritase->id);

    expect($item)->not->toBeNull();
    expect($item['sumber_muatan'])->toBe('produksi');
    expect($item['pengiriman_id'])->toBe($pengiriman->id);
    expect($item['selesai_produksi_pada'])->toBe($session->selesai->toISOString());
    expect($item['nama_mesin'])->toBe('Mesin AMP Ritase Detail');
    expect($item['nama_produk'])->toBe('Split Ritase Detail');
});

test('ritase manual tanpa pengiriman mengembalikan lima field linkage null', function () {
    $ritase = Ritase::create([
        'armada_id' => $this->armada->id,
        'driver_karyawan_id' => $this->driver['karyawan']->id,
        'tanggal' => now()->toDateString(),
        'jumlah_rit' => 2,
        'tarif_per_rit_snapshot' => 150000,
        'kategori' => 'proyek',
        'material' => 'Batu Split',
        'sumber_muatan' => 'manual',
        'status' => 'disetujui',
        'sumber_angka_resmi' => 'driver',
        'satuan_volume' => 'ritase',
    ]);

    $res = $this->withToken($this->driver['token'])
        ->withHeaders(mobileAuthHeaders())
        ->get('/api/mobile/armada/ritase/'.$ritase->id);

    $res->assertOk();

    expect($res->json('data.ritase.sumber_muatan'))->toBeNull();
    expect($res->json('data.ritase.pengiriman_id'))->toBeNull();
    expect($res->json('data.ritase.selesai_produksi_pada'))->toBeNull();
    expect($res->json('data.ritase.nama_mesin'))->toBeNull();
    expect($res->json('data.ritase.nama_produk'))->toBeNull();
});

test('field ringkasan detail konsisten dengan list', function () {
    $detail = $this->withToken($this->driver['token'])
        ->withHeaders(mobileAuthHeaders())
        ->get('/api/mobile/armada/ritase/'.$this->ritase->id);
    $list = $this->withToken($this->driver['token'])
        ->withHeaders(mobileAuthHeaders())
        ->get('/api/mobile/armada/ritase');

    $detail->assertOk();
    $list->assertOk();

    foreach (['armada_id', 'driver_nama', 'sumber_angka_resmi', 'satuan_volume'] as $field) {
        expect($detail->json("data.ritase.$field"))->not->toBeNull();
        expect($list->json("data.items.0.$field"))->not->toBeNull();
    }
});
