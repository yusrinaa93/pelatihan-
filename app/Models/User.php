<?php

namespace App\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class User extends Authenticatable implements FilamentUser
{
    use HasFactory, Notifiable;

    /**
     * Atribut yang dapat diisi secara massal.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'is_admin',
        'avatar_path',
        'tempat_lahir',
        'tanggal_lahir',
        'nomor_wa',
        'alamat',
        'nik',
        'provinsi',
        'kabupaten',
        'kecamatan',
        'kodepos',
        // Bank disimpan di tabel terpisah: rekening_bank
        'profile_completed', // Menandakan apakah profil sudah lengkap
    ];

    /**
     * Atribut yang harus disembunyikan saat serialisasi.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Mengatur tipe data atribut secara otomatis.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_admin' => 'boolean', // Memastikan is_admin selalu true/false
        ];
    }
    public function certificates()
    {   
    // Asumsi 1 user bisa punya banyak sertifikat
        return $this->hasMany(Certificate::class);
    }
    public function rekeningBank()
    {
        return $this->hasOne(RekeningBank::class, 'user_id');
    }

    // --- Backward-compatibility: expose bank_* attributes via rekeningBank ---

    public function getBankNameAttribute(): ?string
    {
        return $this->rekeningBank?->nama_bank;
    }

    public function getBankAccountNameAttribute(): ?string
    {
        return $this->rekeningBank?->nama_rekening;
    }

    public function getBankAccountNumberAttribute(): ?string
    {
        return $this->rekeningBank?->nomor_rekening;
    }

    public function setBankNameAttribute($value): void
    {
        $this->setBankField('nama_bank', $value);
    }

    public function setBankAccountNameAttribute($value): void
    {
        $this->setBankField('nama_rekening', $value);
    }

    public function setBankAccountNumberAttribute($value): void
    {
        $this->setBankField('nomor_rekening', $value);
    }

    private function setBankField(string $field, $value): void
    {
        // Jika user belum tersimpan (belum punya id), simpan sementara di memori.
        // Setelah user tersimpan, caller perlu set ulang / update rekening_bank.
        if (!$this->exists) {
            // no-op (hindari menulis ke kolom users yang sudah dihapus)
            return;
        }

        // Karena kolom rekening_bank bersifat NOT NULL, updateOrCreate harus selalu
        // menyertakan nilai untuk kolom-kolom wajib ketika record belum ada.
        $current = $this->rekeningBank;

        $payload = [
            'nama_bank' => $current?->nama_bank ?? '',
            'nama_rekening' => $current?->nama_rekening ?? '',
            'nomor_rekening' => $current?->nomor_rekening ?? '',
            $field => (string) ($value ?? ''),
        ];

        RekeningBank::updateOrCreate(['user_id' => $this->id], $payload);

        // Pastikan relasi model up-to-date
        $this->unsetRelation('rekeningBank');
    }

    /**
     * Fungsi yang dibutuhkan oleh Filament untuk memeriksa
     * apakah seorang pengguna boleh mengakses panel admin.
     *
     * @param Panel $panel
     * @return bool
     */
    public function canAccessPanel(Panel $panel): bool
    {
        // Izinkan akses hanya jika pengguna memiliki is_admin = true.
        // (bool) memastikan nilai NULL atau 0 akan menjadi false.
        return (bool) $this->is_admin;
    }

    /** Cache avatar_url per request (exists() di S3 = 1 request HTTP). */
    private ?array $avatarUrlCache = null;

    public function getAvatarUrlAttribute(): string
    {
        $key = (string) $this->avatar_path . '|' . $this->name;

        if ($this->avatarUrlCache === null || $this->avatarUrlCache[0] !== $key) {
            $this->avatarUrlCache = [$key, $this->resolveAvatarUrl()];
        }

        return $this->avatarUrlCache[1];
    }

    private function resolveAvatarUrl(): string
    {
        if ($this->avatar_path && Storage::disk('public')->exists($this->avatar_path)) {
            return Storage::disk('public')->url($this->avatar_path);
        }

        $name = trim($this->name) !== '' ? $this->name : 'User';
        $initial = Str::upper(Str::substr($name, 0, 1));

        $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="128" height="128" viewBox="0 0 128 128">
    <rect width="128" height="128" rx="64" fill="#059669"/>
    <text x="50%" y="50%" text-anchor="middle" dominant-baseline="central"
          font-family="Inter, Arial, sans-serif" font-size="64" fill="#ffffff">{$initial}</text>
</svg>
SVG;

        $encodedSvg = base64_encode($svg);

        return "data:image/svg+xml;base64,{$encodedSvg}";
    }
}