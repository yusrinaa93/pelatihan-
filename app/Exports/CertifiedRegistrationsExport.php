<?php

namespace App\Exports;

use App\Models\Certificate;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class CertifiedRegistrationsExport implements FromCollection, WithHeadings, WithMapping
{
    private int $rowNumber = 0;

    public function __construct(
        protected ?int $courseId = null,
    ) {}

    public function collection(): Collection
    {
        return Certificate::query()
            // rekeningBank ikut di-eager-load agar kolom bank tidak query per baris
            ->with(['user.rekeningBank', 'pelatihan'])
            ->when($this->courseId, fn ($q) => $q->where('pelatihan_id', $this->courseId))
            ->latest('sertifikat.created_at')
            ->get();
    }

    public function headings(): array
    {
        return [
            'No.',
            'NIK Pendamping',
            'Nama',
            'Tempat Lahir',
            'Tgl. Lahir (yyyy-MM-dd)',
            'Alamat',
            'Provinsi',
            'Kabupaten',
            'Kecamatan',
            'KodePos',
            'No. HP',
            'Email',
            'Bank',
            'No. Rekening',
            'Nama Rekening',
        ];
    }

    /**
     * @param  Certificate  $row
     */
    public function map($row): array
    {
        $user = $row->user;
        $bank = $user?->rekeningBank;

        return [
            ++$this->rowNumber,
            $user?->nik,
            $user?->name,
            $user?->tempat_lahir,
            $this->formatDate($user?->tanggal_lahir),
            $user?->alamat,
            $user?->provinsi,
            $user?->kabupaten,
            $user?->kecamatan,
            $user?->kodepos,
            $user?->nomor_wa,
            $user?->email,
            $bank?->nama_bank,
            $bank?->nomor_rekening,
            $bank?->nama_rekening,
        ];
    }

    /**
     * tanggal_lahir tersimpan sebagai string (tidak di-cast), jadi parse dulu.
     */
    private function formatDate(mixed $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        try {
            return Carbon::parse($value)->format('Y-m-d');
        } catch (\Throwable) {
            return (string) $value;
        }
    }
}
