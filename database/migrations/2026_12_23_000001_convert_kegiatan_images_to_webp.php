<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        for ($number = 1; $number <= 6; $number++) {
            DB::table('Kegiatan')->where('foto', 'like', '%/kegiatan/kegiatan-'.$number.'.png%')
                ->update(['foto' => DB::raw("REPLACE(foto, '/kegiatan/kegiatan-{$number}.png', '/kegiatan/kegiatan-{$number}.webp')")]);
        }
    }

    public function down(): void
    {
        for ($number = 1; $number <= 6; $number++) {
            DB::table('Kegiatan')->where('foto', 'like', '%/kegiatan/kegiatan-'.$number.'.webp%')
                ->update(['foto' => DB::raw("REPLACE(foto, '/kegiatan/kegiatan-{$number}.webp', '/kegiatan/kegiatan-{$number}.png')")]);
        }
    }
};
