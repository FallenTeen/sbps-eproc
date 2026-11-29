<?php

use App\Domain\Fleet\Actions\BackfillArmadaKapasitasAction;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('armadas', function (Blueprint $table) {
            $table->decimal('kapasitas_nilai', 10, 2)->nullable()->after('kapasitas');
            $table->string('kapasitas_satuan')->nullable()->after('kapasitas_nilai');
        });

        app(BackfillArmadaKapasitasAction::class)->execute();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('armadas', function (Blueprint $table) {
            $table->dropColumn(['kapasitas_nilai', 'kapasitas_satuan']);
        });
    }
};
