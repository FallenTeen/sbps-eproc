<?php

use App\Domain\Core\Models\UnitBisnis;
use App\Domain\Fleet\Actions\BackfillArmadaKapasitasAction;
use App\Domain\Fleet\Models\Armada;
use App\Domain\HR\Models\Karyawan;
use App\Models\User;
use Database\Seeders\FleetDataSeeder;
use Database\Seeders\MobileArmadaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('menyimpan kapasitas_nilai dan kapasitas_satuan terstruktur', function () {
    $unit = UnitBisnis::factory()->gcs()->create();

    $armada = Armada::factory()->for($unit)->create([
        'kode_unit' => 'KAP-STRUK-01',
        'plat_nomor' => 'B 1001 KAP',
        'kapasitas' => '8.5 m3',
        'kapasitas_nilai' => 8.5,
        'kapasitas_satuan' => 'm3',
    ]);

    $this->assertDatabaseHas('armadas', [
        'id' => $armada->id,
        'kapasitas_nilai' => 8.5,
        'kapasitas_satuan' => 'm3',
    ]);

    $armada->refresh();

    expect((float) $armada->kapasitas_nilai)->toBe(8.5)
        ->and($armada->kapasitas_satuan)->toBe('m3');
});

test('kapasitas_satuan wajib bila kapasitas_nilai diisi saat update', function () {
    $unit = UnitBisnis::factory()->gcs()->create();

    $armada = Armada::factory()->for($unit)->create([
        'tipe_unit' => 'armada_jalan',
        'plat_nomor' => 'B 2002 KAP',
        'kode_unit' => 'KAP-STRUK-02',
        'model_tarif' => 'ritase',
    ]);

    $owner = User::factory()->create(['is_active' => true]);
    $owner->assignRole('Owner');

    $payload = fn (array $overrides = []): array => array_merge([
        'plat_nomor' => $armada->plat_nomor,
        'kode_unit' => $armada->kode_unit,
        'jenis' => $armada->jenis,
        'tipe_unit' => $armada->tipe_unit,
        'model_tarif' => $armada->model_tarif,
        'tahun' => $armada->tahun,
        'kapasitas' => $armada->kapasitas,
        'titik_id' => $armada->titik_id,
        'status' => $armada->status,
        'tanggal_mulai_pakai' => $armada->tanggal_mulai_pakai?->toDateString(),
    ], $overrides);
    // Nilai ada tapi satuan tidak dikirim -> wajib error pada kapasitas_satuan.
    $this->actingAs($owner)
        ->put(route('fleet.armada.update', $armada), $payload(['kapasitas_nilai' => '5']))
        ->assertSessionHasErrors('kapasitas_satuan');
    // Pasangan lengkap -> valid dan tersimpan.
    $this->actingAs($owner)
        ->put(route('fleet.armada.update', $armada), $payload([
            'kapasitas_nilai' => '5',
            'kapasitas_satuan' => 'ton',
        ]))
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('armadas', [
        'id' => $armada->id,
        'kapasitas_nilai' => 5,
        'kapasitas_satuan' => 'ton',
    ]);
});

test('backfill action memetakan kapasitas legacy yang dapat diparsing', function () {
    $unit = UnitBisnis::factory()->gcs()->create();

    $parsed = [
        ['kode_unit' => 'BF-01', 'kapasitas' => '8 m3', 'nilai' => 8, 'satuan' => 'm3'],
        ['kode_unit' => 'BF-02', 'kapasitas' => '25 ton', 'nilai' => 25, 'satuan' => 'ton'],
        ['kode_unit' => 'BF-03', 'kapasitas' => '7 m3', 'nilai' => 7, 'satuan' => 'm3'],
    ];

    foreach ($parsed as $row) {
        Armada::factory()->for($unit)->create([
            'kode_unit' => $row['kode_unit'],
            'plat_nomor' => null,
            'kapasitas' => $row['kapasitas'],
        ]);
    }

    $untouched = [
        ['kode_unit' => 'BF-04', 'kapasitas' => 'Excavator PC200'],
        ['kode_unit' => 'BF-05', 'kapasitas' => '100 ton/jam'],
        ['kode_unit' => 'BF-06', 'kapasitas' => ''],
    ];

    foreach ($untouched as $row) {
        Armada::factory()->for($unit)->create([
            'kode_unit' => $row['kode_unit'],
            'plat_nomor' => null,
            'kapasitas' => $row['kapasitas'],
        ]);
    }

    $count = app(BackfillArmadaKapasitasAction::class)->execute();

    expect($count)->toBe(3);

    foreach ($parsed as $row) {
        $this->assertDatabaseHas('armadas', [
            'kode_unit' => $row['kode_unit'],
            'kapasitas_nilai' => $row['nilai'],
            'kapasitas_satuan' => $row['satuan'],
        ]);
    }

    foreach ($untouched as $row) {
        $this->assertDatabaseHas('armadas', [
            'kode_unit' => $row['kode_unit'],
            'kapasitas_nilai' => null,
            'kapasitas_satuan' => null,
        ]);
    }
});

test('seeder armada numerik mengisi pasangan baru dan FleetDataSeeder tetap null', function () {
    UnitBisnis::factory()->gcs()->create();
    UnitBisnis::factory()->cbp()->create();
    $driverUser = User::factory()->create([
        'email' => 'test.driver.armada@dummy.com',
        'is_active' => true,
    ]);
    User::factory()->create([
        'email' => 'test.owner@dummy.com',
        'is_active' => true,
    ]);

    Karyawan::create([
        'user_id' => $driverUser->id,
        'nama' => 'Eko Driver Armada',
        'tipe' => 'borongan_rit',
        'jabatan' => 'Driver Dump Truck',
        'status' => 'aktif',
    ]);

    $this->seed(MobileArmadaDemoSeeder::class);

    $this->assertDatabaseHas('armadas', [
        'plat_nomor' => 'B 9999 TEST',
        'kapasitas_nilai' => 8,
        'kapasitas_satuan' => 'm3',
    ]);
    $this->assertDatabaseHas('armadas', [
        'plat_nomor' => 'B 9998 TEST',
        'kapasitas_nilai' => 7,
        'kapasitas_satuan' => 'm3',
    ]);
    $this->assertDatabaseHas('armadas', [
        'plat_nomor' => 'B 9997 TEST',
        'kapasitas_nilai' => null,
        'kapasitas_satuan' => null,
    ]);

    $this->seed(FleetDataSeeder::class);

    $this->assertDatabaseHas('armadas', [
        'kode_unit' => 'DT 01',
        'kapasitas_nilai' => null,
        'kapasitas_satuan' => null,
    ]);
});
