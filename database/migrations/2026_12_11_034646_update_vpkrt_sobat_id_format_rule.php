<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $profileId = DB::table('validation_profiles')
            ->where('slug', 'petugas-olah-vpkrt')
            ->value('id');

        DB::table('validation_rules')
            ->where('validation_profile_id', $profileId)
            ->where('column_name', 'SOBAT ID')
            ->where('validation_type', 'regex')
            ->update([
                'parameters' => json_encode(['pattern' => '/^[0-9]{12}$/D']),
                'error_message' => 'SOBAT ID harus terdiri tepat dari 12 digit angka.',
                'needs_confirmation' => false,
                'confirmation_note' => null,
                'is_active' => true,
                'rule_name' => 'Format SOBAT ID (12 digit)',
                'description' => 'SOBAT ID harus terdiri tepat dari 12 digit angka dan disimpan sebagai teks.',
                'updated_at' => now(),
            ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $profileId = DB::table('validation_profiles')
            ->where('slug', 'petugas-olah-vpkrt')
            ->value('id');

        DB::table('validation_rules')
            ->where('validation_profile_id', $profileId)
            ->where('column_name', 'SOBAT ID')
            ->where('validation_type', 'regex')
            ->update([
                'parameters' => json_encode(['pattern' => '']),
                'error_message' => 'SOBAT ID tidak sesuai format yang dikonfigurasi.',
                'needs_confirmation' => true,
                'confirmation_note' => 'Panjang dan format SOBAT ID perlu dikonfirmasi BPS.',
                'is_active' => false,
                'rule_name' => 'Format SOBAT ID',
                'description' => 'Atur panjang atau pola SOBAT ID setelah ketentuan dikonfirmasi.',
                'updated_at' => now(),
            ]);
    }
};
