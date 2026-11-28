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
use Illuminate\Support\Facades\File;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function pengirimanSelesaiProduksiSource(string $page): string
{
    return str_replace("\r\n", "\n", File::get(resource_path("js/Pages/Production/Pengiriman/{$page}.jsx")));
}

beforeEach(function () {
    $this->owner = User::factory()->create(['is_active' => true]);
    $this->owner->assignRole('Owner');
    $this->actingAs($this->owner);

    $proyek = Proyek::factory()->internal()->create(['created_by' => $this->owner->id]);
    $titik = Titik::factory()->create(['proyek_id' => $proyek->id]);

    $operatorUser = User::factory()->create(['is_active' => true]);
    $operator = Karyawan::create([
        'user_id' => $operatorUser->id,
        'nama' => 'Operator Selesai Produksi',
        'tipe' => 'borongan_rit',
        'jabatan' => 'Operator',
        'status' => 'aktif',
    ]);

    $produk = Produk::factory()->split()->create([
        'nama' => 'Split Selesai Produksi',
        'satuan_output' => 'ton',
    ]);

    $mesin = MesinProduksi::create([
        'unit_bisnis_id' => UnitBisnis::factory()->create()->id,
        'nama' => 'Mesin AMP Selesai Produksi',
        'jenis' => 'mixer_aspal',
        'kapasitas' => 50,
        'status' => 'aktif',
        'titik_id' => $titik->id,
        'produk_id' => $produk->id,
        'biaya_per_jam' => 500000,
    ]);

    $this->session = ProductionSession::create([
        'mesin_id' => $mesin->id,
        'titik_id' => $titik->id,
        'produk_id' => $produk->id,
        'operator_karyawan_id' => $operator->id,
        'mulai' => Carbon::parse('2026-11-27 02:00:00'),
        'selesai' => Carbon::parse('2026-11-27 08:15:00'),
        'hasil_output' => 12.5,
        'status' => 'selesai',
    ]);

    $this->pengiriman = Pengiriman::create([
        'production_session_id' => $this->session->id,
        'tujuan_alamat' => 'Lokasi Selesai Produksi',
        'waktu_muat' => Carbon::parse('2026-11-27 09:00:00'),
        'status' => 'dijadwalkan',
    ]);
});

test('halaman index menampilkan kolom selesai diproduksi dari session.selesai', function () {
    $this->get(route('production.pengiriman.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Production/Pengiriman/Index')
            ->where('pengirimen.data.0.session.selesai', fn ($value) => is_string($value) && str_contains($value, '2026-11-27')));

    $source = pengirimanSelesaiProduksiSource('Index');

    expect($source)
        ->toContain('Selesai Diproduksi')
        ->toContain('formatTanggal(p.session?.selesai)');
});

test('halaman detail menampilkan baris selesai diproduksi dari session.selesai', function () {
    $this->get(route('production.pengiriman.show', $this->pengiriman))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Production/Pengiriman/Show')
            ->where('pengiriman.session.selesai', fn ($value) => is_string($value) && str_contains($value, '2026-11-27')));

    $source = pengirimanSelesaiProduksiSource('Show');

    expect($source)
        ->toContain('Selesai Diproduksi')
        ->toContain('formatTanggal(pengiriman.session?.selesai)');
});

test('sesi tanpa waktu selesai tetap dirender dash tanpa error', function () {
    $this->session->update(['selesai' => null, 'status' => 'berjalan']);

    $this->get(route('production.pengiriman.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Production/Pengiriman/Index')
            ->where('pengirimen.data.0.session.selesai', null));

    $this->get(route('production.pengiriman.show', $this->pengiriman))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Production/Pengiriman/Show')
            ->where('pengiriman.session.selesai', null));

    // Helper kerja sama-sama mengembalikan dash untuk nilai null.
    expect(pengirimanSelesaiProduksiSource('Index'))
        ->toContain('formatTanggal(p.session?.selesai)');
    expect(pengirimanSelesaiProduksiSource('Show'))
        ->toContain('formatTanggal(pengiriman.session?.selesai)');
});
