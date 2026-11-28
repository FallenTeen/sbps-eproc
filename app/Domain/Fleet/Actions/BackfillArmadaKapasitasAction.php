<?php

namespace App\Domain\Fleet\Actions;

use Illuminate\Support\Facades\DB;

/**
 * Backfill best-effort kapasitas terstruktur dari kolom legacy `armadas.kapasitas`.
 *
 * Hanya teks yang persis "angka + satuan" (mis. "8 m3", "25 ton") yang dipetakan;
 * teks lain (mis. "Excavator PC200", "100 ton/jam", string kosong) dibiarkan apa
 * adanya dengan `kapasitas_nilai`/`kapasitas_satuan` tetap null.
 */
class BackfillArmadaKapasitasAction
{
    private const PATTERN = '/^([0-9]+(?:[.,][0-9]+)?)\s*(ton|m3|m³)\s*$/iu';

    public function execute(): int
    {
        $updated = 0;

        DB::table('armadas')
            ->whereNull('kapasitas_nilai')
            ->whereNotNull('kapasitas')
            ->chunkById(200, function ($armadas) use (&$updated) {
                foreach ($armadas as $armada) {
                    $legacy = trim((string) $armada->kapasitas);

                    if ($legacy === '' || ! preg_match(self::PATTERN, $legacy, $matches)) {
                        continue;
                    }

                    $nilai = (float) str_replace(',', '.', $matches[1]);
                    $satuan = mb_strtolower($matches[2]) === 'ton' ? 'ton' : 'm3';

                    DB::table('armadas')
                        ->where('id', $armada->id)
                        ->update([
                            'kapasitas_nilai' => $nilai,
                            'kapasitas_satuan' => $satuan,
                        ]);

                    $updated++;
                }
            });

        return $updated;
    }
}
