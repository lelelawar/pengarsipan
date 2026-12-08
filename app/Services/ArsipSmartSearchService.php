<?php

namespace App\Services;

use JsonException;
use RuntimeException;

class ArsipSmartSearchService
{
    private const PERIODE_DIIZINKAN = ['bulan_ini', 'tahun_ini'];
    private const JENIS_DIIZINKAN = ['pdf', 'gambar'];
    private const BULAN_DIIZINKAN = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12];
    private const TAHUN_MINIMUM = 1800;
    private const TAHUN_MAKSIMUM = 2100;

    public function __construct(private GeminiService $gemini)
    {
    }

    /**
     * Ubah kalimat pencarian menjadi parameter terbatas tanpa mengirim data arsip.
     *
     * @return array{keywords: array<int, string>, hari: ?int, bulan: ?int, tahun: ?int, periode: ?string, kategori: ?string, jenis: ?string}
     */
    public function pahami(string $kalimat): array
    {
        $prompt = <<<PROMPT
Anda membantu memahami pencarian arsip. Gunakan hanya kalimat pencarian pengguna berikut untuk mengisi parameter pencarian.
Jangan mengarang hari, bulan, tahun, kategori, atau jenis yang tidak disebutkan pengguna.
Keluarkan hanya satu objek JSON valid tanpa markdown dengan struktur persis:
{"keywords":["maksimal lima kata/frasa substantif"],"hari":null,"bulan":null,"tahun":null,"periode":null,"kategori":null,"jenis":null}
keywords harus berupa array berisi maksimal lima kata/frasa substantif untuk mencari judul atau nomor arsip.
Kenali nama bulan Bahasa Indonesia: Januari=1, Februari=2, Maret=3, April=4, Mei=5, Juni=6,
Juli=7, Agustus=8, September=9, Oktober=10, November=11, Desember=12.
Isi hari hanya jika pengguna menyebut hari dan bulan kalender; hari tanpa bulan harus null.
Contoh: "3 November 2026" menjadi hari=3, bulan=11, tahun=2026; "3 November" menjadi hari=3, bulan=11, tahun=null.
"November 2026" menjadi hari=null, bulan=11, tahun=2026; "November" menjadi hari=null, bulan=11, tahun=null.
Jika pengguna menyebut bulan tertentu, isi bulan dengan angkanya. Jika menyebut tahun, isi tahun dengan angka empat digit.
Tahun harus berupa angka antara 1800 dan 2100.
Jangan masukkan informasi tanggal, hari, bulan, atau tahun ke keywords.
Jangan masukkan kata umum "arsip" sebagai keyword jika tidak membantu membedakan arsip.
Jika pengguna menyebut "bulan ini", periode hanya boleh "bulan_ini"; jika menyebut "tahun ini", gunakan "tahun_ini".
Jangan isi periode relatif jika pengguna menyebut bulan atau tahun kalender eksplisit.
periode hanya boleh "bulan_ini", "tahun_ini", atau null. kategori adalah nama kategori yang disebut atau null.
jenis hanya boleh "pdf", "gambar", atau null. Gunakan null untuk parameter yang tidak disebut.

Kalimat pencarian pengguna:
{$kalimat}
PROMPT;

        try {
            $hasil = json_decode($this->gemini->generateContent($prompt), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RuntimeException('Respons pencarian AI tidak valid.', previous: $e);
        }

        $kunciWajib = ['keywords', 'hari', 'bulan', 'tahun', 'periode', 'kategori', 'jenis'];
        if (!is_array($hasil)
            || count($hasil) !== count($kunciWajib)
            || array_diff($kunciWajib, array_keys($hasil)) !== []) {
            throw new RuntimeException('Respons pencarian AI tidak valid.');
        }

        if (!is_array($hasil['keywords']) || !array_is_list($hasil['keywords']) || count($hasil['keywords']) > 5) {
            throw new RuntimeException('Respons pencarian AI tidak valid.');
        }

        $keywords = [];
        foreach ($hasil['keywords'] as $kata) {
            if (!is_string($kata) || trim($kata) === '' || mb_strlen($kata) > 80) {
                throw new RuntimeException('Respons pencarian AI tidak valid.');
            }

            $keywords[] = trim($kata);
        }

        $hari = $hasil['hari'];
        if ($hari !== null && (!is_int($hari) || $hari < 1 || $hari > 31)) {
            throw new RuntimeException('Respons pencarian AI tidak valid.');
        }

        $bulan = $hasil['bulan'];
        if ($bulan !== null && (!is_int($bulan) || !in_array($bulan, self::BULAN_DIIZINKAN, true))) {
            throw new RuntimeException('Respons pencarian AI tidak valid.');
        }

        $tahun = $hasil['tahun'];
        if ($tahun !== null && (!is_int($tahun) || $tahun < self::TAHUN_MINIMUM || $tahun > self::TAHUN_MAKSIMUM)) {
            throw new RuntimeException('Respons pencarian AI tidak valid.');
        }

        if ($hari !== null && ($bulan === null || !checkdate($bulan, $hari, $tahun ?? 2000))) {
            throw new RuntimeException('Respons pencarian AI berisi tanggal yang tidak valid.');
        }

        $kategori = $hasil['kategori'];
        if ($kategori !== null && (!is_string($kategori) || mb_strlen($kategori) > 100)) {
            throw new RuntimeException('Respons pencarian AI tidak valid.');
        }

        $periode = $hasil['periode'];
        if ($periode !== null && !in_array($periode, self::PERIODE_DIIZINKAN, true)) {
            throw new RuntimeException('Respons pencarian AI tidak valid.');
        }

        $jenis = $hasil['jenis'];
        if ($jenis !== null && !in_array($jenis, self::JENIS_DIIZINKAN, true)) {
            throw new RuntimeException('Respons pencarian AI tidak valid.');
        }

        // Tanggal kalender eksplisit lebih spesifik daripada periode relatif.
        if ($hari !== null || $bulan !== null || $tahun !== null) {
            $periode = null;
        }

        if ($keywords === [] && $hari === null && $bulan === null && $tahun === null && $kategori === null && $periode === null && $jenis === null) {
            throw new RuntimeException('Respons pencarian AI tidak memuat kriteria pencarian.');
        }

        return [
            'keywords' => $keywords,
            'hari' => $hari,
            'bulan' => $bulan,
            'tahun' => $tahun,
            'kategori' => $kategori,
            'periode' => $periode,
            'jenis' => $jenis,
        ];
    }
}
