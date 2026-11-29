<?php

use App\Domain\Core\Models\UnitBisnis;
use App\Domain\Fleet\Models\Armada;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $this->unit = UnitBisnis::factory()->gcs()->create();
    $this->owner = User::factory()->create(['is_active' => true]);
    $this->owner->assignRole('Owner');
    $this->actingAs($this->owner);
});

function armadaKapasitasUiSource(string $page): string
{
    return str_replace("\r\n", "\n", File::get(resource_path("js/Pages/Fleet/Armada/{$page}.jsx")));
}

test('form create menyediakan field kapasitas_nilai dan kapasitas_satuan dengan default kosong', function () {
    $this->get(route('fleet.armada.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Fleet/Armada/Create')
            ->where('formDefaults.kapasitas', null)
            ->where('formDefaults.kapasitas_nilai', null)
            ->where('formDefaults.kapasitas_satuan', null));

    $source = armadaKapasitasUiSource('Create');

    expect($source)
        ->toContain('kapasitas_nilai:')
        ->toContain('kapasitas_satuan:')
        ->toContain('"kapasitas_nilai"')
        ->toContain('"kapasitas_satuan"')
        ->toContain('value="ton"')
        ->toContain('value="m3"');
});

test('form edit memuat nilai kapasitas terstruktur pada formDefaults dan merender fieldnya', function () {
    $armada = Armada::factory()->for($this->unit)->create([
        'kode_unit' => 'KAP-UI-EDIT',
        'plat_nomor' => 'B 7001 UI',
        'kapasitas' => '8 m3',
        'kapasitas_nilai' => 8,
        'kapasitas_satuan' => 'm3',
    ]);

    $this->get(route('fleet.armada.edit', $armada))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Fleet/Armada/Edit')
            ->where('formDefaults.kapasitas', '8 m3')
            ->where('formDefaults.kapasitas_nilai', 8)
            ->where('formDefaults.kapasitas_satuan', 'm3'));

    $source = armadaKapasitasUiSource('Edit');

    expect($source)
        ->toContain('kapasitas_nilai')
        ->toContain('kapasitas_satuan')
        ->toContain('"kapasitas_nilai"')
        ->toContain('"kapasitas_satuan"');
});

test('halaman detail menampilkan 8 m³ saat nilai terstruktur tersedia', function () {
    $armada = Armada::factory()->for($this->unit)->create([
        'kode_unit' => 'KAP-UI-SHOW-1',
        'plat_nomor' => 'B 7002 UI',
        'kapasitas' => 'teks legacy',
        'kapasitas_nilai' => 8,
        'kapasitas_satuan' => 'm3',
    ]);

    $this->get(route('fleet.armada.show', $armada))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Fleet/Armada/Show')
            ->where('armada.kapasitas_nilai', fn ($value) => (float) $value === 8.0)
            ->where('armada.kapasitas_satuan', 'm3'));

    $source = armadaKapasitasUiSource('Show');

    expect($source)
        ->toContain('Number(armada.kapasitas_nilai)')
        ->toContain('armada.kapasitas_satuan === "m3" ? "m³"')
        ->toContain('armada.kapasitas || "-"');
});

test('halaman detail memakai teks legacy lalu dash saat nilai terstruktur null', function () {
    $legacy = Armada::factory()->for($this->unit)->create([
        'kode_unit' => 'KAP-UI-SHOW-2',
        'plat_nomor' => 'B 7003 UI',
        'kapasitas' => 'Excavator PC200',
        'kapasitas_nilai' => null,
        'kapasitas_satuan' => null,
    ]);

    $this->get(route('fleet.armada.show', $legacy))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Fleet/Armada/Show')
            ->where('armada.kapasitas_nilai', null)
            ->where('armada.kapasitas_satuan', null)
            ->where('armada.kapasitas', 'Excavator PC200'));

    $kosong = Armada::factory()->for($this->unit)->create([
        'kode_unit' => 'KAP-UI-SHOW-3',
        'plat_nomor' => 'B 7004 UI',
        'kapasitas' => null,
        'kapasitas_nilai' => null,
        'kapasitas_satuan' => null,
    ]);

    $this->get(route('fleet.armada.show', $kosong))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Fleet/Armada/Show')
            ->where('armada.kapasitas', null));
});
