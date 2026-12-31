<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** DOC-37 (CLI-02): quién creó el componente y borrado lógico (solo para los creados por error). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('componentes', function (Blueprint $table) {
            $table->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('componentes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('creado_por');
            $table->dropSoftDeletes();
        });
    }
};
