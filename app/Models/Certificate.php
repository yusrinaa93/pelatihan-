<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class Certificate extends Model
{
    use HasFactory;

    protected $table = 'sertifikat';

    /**
     * Kolom yang boleh diisi secara massal.
     */
    protected $fillable = [
        'user_id',
        'judul',
        'nomor_sertifikat',
        'pelatihan_id',
    ];

    /**
     * Relasi "belongsTo":
     * Sertifikat ini DIMILIKI OLEH satu User.
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function pelatihan()
    {
        return $this->belongsTo(Course::class, 'pelatihan_id');
    }

    // Backward-compat alias
    public function course()
    {
        return $this->pelatihan();
    }

    // Backward-compat property aliases (jaga integrasi lama)
    public function getSerialNumberAttribute()
    {
        return $this->nomor_sertifikat;
    }

    public function getPhoneOnCertificateAttribute()
    {
        return $this->user?->nomor_wa;
    }

    public function getNameOnCertificateAttribute()
    {
        return $this->user?->name;
    }

    public function getTtlOnCertificateAttribute()
    {
        if (!$this->user) {
            return null;
        }

        // tanggal_lahir tersimpan sebagai string (tidak di-cast), jadi parse dulu
        $tempat = trim((string) $this->user->tempat_lahir);
        $tgl = $this->user->tanggal_lahir ? Carbon::parse($this->user->tanggal_lahir)->format('d-m-Y') : '';

        return trim($tempat . ($tempat && $tgl ? ', ' : '') . $tgl);
    }
}
