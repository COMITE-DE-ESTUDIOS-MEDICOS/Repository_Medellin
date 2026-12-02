<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DOC-26 v1.3 (plan D13): la causa de fallecimiento de una ficha «Fallecida». Va en la tabla
 * sensible 1 a 1 de la ficha, no en usuarios_hc: la lista, la búsqueda e Ingresos y egresos
 * leen usuarios_hc con todas sus columnas y nunca deben cargarla. Sin carga de datos (PA-35):
 * las fichas fallecidas de hoy quedan en NULL («No informada»).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usuario_hc_caracterizaciones', function (Blueprint $table) {
            $table->string('causa_fallecimiento', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('usuario_hc_caracterizaciones', function (Blueprint $table) {
            $table->dropColumn('causa_fallecimiento');
        });
    }
};
