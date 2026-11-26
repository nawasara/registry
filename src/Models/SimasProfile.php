<?php

namespace Nawasara\Registry\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Data kepegawaian SIMAS Hebat untuk satu NIP, terlepas dari ada tidaknya akun
 * Nawasara. Lihat migrasi create_nawasara_registry_simas_profiles_table.
 */
class SimasProfile extends Model
{
    public const STATUS_OK = 'ok';

    public const STATUS_NOT_FOUND = 'not_found';

    public const STATUS_ERROR = 'error';

    protected $table = 'nawasara_registry_simas_profiles';

    protected $fillable = [
        'nip', 'nama', 'nama_jabatan', 'jenis_jabatan', 'jenis_kepegawaian',
        'skpd', 'unit', 'simas_opd_id', 'status', 'error', 'source',
        'synced_at', 'checked_at',
    ];

    protected $casts = [
        'synced_at' => 'datetime',
        'checked_at' => 'datetime',
    ];

    public function simasOpd(): BelongsTo
    {
        return $this->belongsTo(Opd::class, 'simas_opd_id');
    }
}
