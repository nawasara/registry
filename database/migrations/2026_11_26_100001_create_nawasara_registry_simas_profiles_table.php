<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Direktori data kepegawaian SIMAS Hebat untuk SEMUA ASN, dikunci per NIP.
 *
 * Berbeda dari `nawasara_registry_employees`, yang hanya memuat pemilik akun
 * Nawasara (41 orang per 26 November 2026). Panel GO perlu jabatan seluruh
 * pegawai (11.832 akun di Keycloak), sementara baru 1.064 yang pernah login
 * sejak authenticator mulai menarik SIMAS.
 *
 * Diisi tiga jalan:
 *   - slow  SlowSimasSyncJob, satu NIP per menit (SIMAS tak punya endpoint daftar)
 *   - sso   disalin dari atribut simas_* Keycloak, tanpa memanggil SIMAS
 *   - login/manual/pic  ikut tertulis setiap kali EmployeeSyncService menulis
 *
 * Tabel internal: id bigint, tidak pernah keluar ke URL (AGENTS.md §10a).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nawasara_registry_simas_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('nip', 32)->unique();

            $table->string('nama')->nullable();
            $table->string('nama_jabatan')->nullable();
            $table->string('jenis_jabatan', 64)->nullable();
            $table->string('jenis_kepegawaian', 32)->nullable();
            $table->string('skpd')->nullable();
            $table->string('unit')->nullable();
            $table->foreignId('simas_opd_id')->nullable()
                ->constrained('nawasara_registry_opd')->nullOnDelete();

            // ok | not_found | error
            $table->string('status', 16);
            $table->string('error')->nullable();
            // slow | sso | login | manual | pic
            $table->string('source', 16);

            // Kapan SIMAS terakhir MENGONFIRMASI datanya (status ok).
            $table->timestamp('synced_at')->nullable();
            // Kapan terakhir dicoba, berhasil atau tidak. Antrean memakai ini.
            $table->timestamp('checked_at')->nullable();

            $table->timestamps();

            $table->index('status');
            $table->index('checked_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nawasara_registry_simas_profiles');
    }
};
