<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ritases', function (Blueprint $table) {
            $table->string('sumber_muatan')->nullable()->after('satuan_volume');
            $table->uuid('pengiriman_id')->nullable()->after('sumber_muatan');

            $table->foreign('pengiriman_id')->references('id')->on('pengirimans')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ritases', function (Blueprint $table) {
            $table->dropForeign(['pengiriman_id']);
            $table->dropColumn(['sumber_muatan', 'pengiriman_id']);
        });
    }
};
