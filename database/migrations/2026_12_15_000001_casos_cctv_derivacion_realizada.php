<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** CCTV-18 (spec v1.5): ¿se hizo la derivación? Nulo = sin respuesta («—»). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('casos_cctv', function (Blueprint $table) {
            $table->boolean('derivacion_realizada')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('casos_cctv', function (Blueprint $table) {
            $table->dropColumn('derivacion_realizada');
        });
    }
};
