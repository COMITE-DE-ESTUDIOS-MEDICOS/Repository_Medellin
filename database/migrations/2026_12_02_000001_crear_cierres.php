<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DOC-30 (plan D1): un cierre de periodo por sede y mes, una fila por versión.
 * Sin SoftDeletes: nada se borra (constitución IV). El estado del periodo no se
 * guarda: está Cerrado si hay una versión con reabierto_en nulo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cierres', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dependencia_id')->constrained('dependencias')->cascadeOnDelete();
            $table->foreignId('componente_id')->constrained('componentes')->restrictOnDelete();
            $table->foreignId('sede_id')->constrained('sedes')->restrictOnDelete();
            // 'AAAA-MM': texto, se compara igual en SQLite y en MySQL.
            $table->char('periodo', 7);
            $table->unsignedInteger('version');
            $table->string('ruta');
            $table->unsignedBigInteger('tamano');
            $table->foreignId('cerrado_por')->nullable()->constrained('users')->nullOnDelete();

            $table->foreignId('reabierto_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reabierto_en')->nullable();
            $table->text('motivo_reapertura')->nullable();

            // Sin valores del cambio (spec §5); la estadía va sin FK.
            $table->timestamp('desactualizado_en')->nullable();
            $table->string('desactualizado_accion', 30)->nullable();
            $table->unsignedBigInteger('desactualizado_estadia_id')->nullable();
            $table->timestamps();

            // La garantía de «un solo cierre» ante dos cierres a la vez (CA-13).
            $table->unique(['sede_id', 'periodo', 'version']);
            $table->index(['dependencia_id', 'componente_id', 'periodo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cierres');
    }
};
