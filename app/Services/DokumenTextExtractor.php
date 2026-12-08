<?php

namespace App\Services;

use App\Models\Arsip;
use RuntimeException;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;
use Throwable;
use Illuminate\Support\Facades\Storage;

class DokumenTextExtractor
{
    private const UKURAN_MAKSIMUM_BYTE = 10 * 1024 * 1024;
    private const PANJANG_TEKS_MAKSIMUM = 30000;
    private const BATAS_DEKOMPRESI_BYTE = 64 * 1024 * 1024;

    /**
     * Ekstrak teks dari PDF arsip yang sudah diotorisasi oleh pemanggil.
     *
     * Teks hasil ekstraksi adalah konten tidak tepercaya dan belum dikirim ke layanan luar.
     */
    public function ekstrak(Arsip $arsip): string
    {
        if ($arsip->jenis_file !== 'pdf') {
            throw new RuntimeException('Ekstraksi teks saat ini hanya mendukung file PDF.');
        }

        $path = $arsip->file_path;
        if (!$path) {
            throw new RuntimeException('File arsip tidak ditemukan.');
        }

        try {
            $disk = Storage::disk($arsip->diskArsip());
            $ada = $disk->exists($path);
        } catch (Throwable $e) {
            throw new RuntimeException('File arsip gagal diperiksa pada penyimpanan.', previous: $e);
        }

        if (!$ada) {
            throw new RuntimeException('File arsip tidak ditemukan pada penyimpanan.');
        }

        try {
            $ukuran = $disk->size($path);
        } catch (Throwable $e) {
            throw new RuntimeException('Ukuran file PDF gagal diperiksa.', previous: $e);
        }

        if ($ukuran > self::UKURAN_MAKSIMUM_BYTE) {
            throw new RuntimeException('Ukuran file PDF melebihi batas 10 MB.');
        }

        try {
            $konten = $disk->get($path);
        } catch (Throwable $e) {
            throw new RuntimeException('File arsip gagal dibaca dari penyimpanan.', previous: $e);
        }

        if (!is_string($konten) || $konten === '') {
            throw new RuntimeException('File PDF kosong atau tidak dapat dibaca.');
        }

        // Ukur ulang data yang benar-benar dibaca untuk mengantisipasi perubahan ukuran saat proses berjalan.
        if (strlen($konten) > self::UKURAN_MAKSIMUM_BYTE) {
            throw new RuntimeException('Ukuran file PDF melebihi batas 10 MB.');
        }

        try {
            $konfigurasi = new Config();
            $konfigurasi->setDecodeMemoryLimit(self::BATAS_DEKOMPRESI_BYTE);
            $konfigurasi->setRetainImageContent(false);

            $dokumen = (new Parser([], $konfigurasi))->parseContent($konten);
            $teks = trim($dokumen->getText());
        } catch (Throwable $e) {
            throw new RuntimeException('PDF rusak, terkunci, atau gagal diproses.', previous: $e);
        }

        if ($teks === '') {
            throw new RuntimeException('PDF tidak memiliki teks yang dapat diekstrak. PDF hasil scan belum didukung.');
        }

        if (mb_strlen($teks, 'UTF-8') > self::PANJANG_TEKS_MAKSIMUM) {
            throw new RuntimeException('Teks PDF melebihi batas 30.000 karakter untuk proses ringkasan.');
        }

        return $teks;
    }
}
