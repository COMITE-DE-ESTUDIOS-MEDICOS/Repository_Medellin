<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** DOC-33: por qué se cerró un caso sin pasar por el enlace (CCTV-14). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('casos_cctv', function (Blueprint $table) {
            $table->text('motivo_cierre_sin_enlace')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('casos_cctv', function (Blueprint $table) {
            $table->dropColumn('motivo_cierre_sin_enlace');
        });
    }
};
