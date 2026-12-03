<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** CCTV-15 (spec v1.3): punto crítico opcional del caso, de la lista del componente o escrito con «Otro». */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('casos_cctv', function (Blueprint $table) {
            $table->foreignId('punto_critico_id')->nullable()->constrained('puntos_criticos')->nullOnDelete();
            $table->string('punto_critico_otro')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('casos_cctv', function (Blueprint $table) {
            $table->dropConstrainedForeignId('punto_critico_id');
            $table->dropColumn('punto_critico_otro');
        });
    }
};
