<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 3B ekipman görünümü (2026-12-22): bulgunun ekipmanda işaretlendiği parçalar, 3B modeldeki parça anahtarları (ör. ["zincir"]).
// component (tesisat bileşeni) ayrı kalır.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pk_findings', function (Blueprint $table) {
            $table->json('parts')->nullable()->after('component');
        });
    }

    public function down(): void
    {
        Schema::table('pk_findings', function (Blueprint $table) {
            $table->dropColumn('parts');
        });
    }
};
