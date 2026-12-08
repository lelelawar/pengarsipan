<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Arsip;
use App\Models\Kategori;
use App\Services\ArsipSummaryService;
use App\Services\ArsipSmartSearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ArsipController extends Controller
{
    private const MIME_PRATINJAU = [
        'pdf'  => 'application/pdf',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'gif'  => 'image/gif',
        'webp' => 'image/webp',
    ];

    public function index(Request $request)
    {
        $this->authorize('viewAny', Arsip::class);

        $parameterCerdas = $request->validate([
            'smart_query' => ['nullable', 'string', 'max:500'],
            'smart_keywords' => ['sometimes', 'array', 'max:5'],
            'smart_keywords.*' => ['required', 'string', 'max:80'],
            'smart_hari' => ['nullable', 'integer', 'between:1,31'],
            'smart_bulan' => ['nullable', 'integer', 'between:1,12'],
            'smart_tahun' => ['nullable', 'integer', 'between:1800,2100'],
            'smart_kategori' => ['nullable', 'string', 'max:100'],
            'smart_periode' => ['nullable', Rule::in(['bulan_ini', 'tahun_ini'])],
            'smart_jenis' => ['nullable', Rule::in(array_keys(Arsip::JENIS))],
        ], [
            'smart_query.max' => 'Kalimat pencarian maksimal 500 karakter.',
            'smart_keywords.*.max' => 'Kata kunci pencarian maksimal 80 karakter.',
        ]);

        if (($parameterCerdas['smart_hari'] ?? null) !== null
            && (($parameterCerdas['smart_bulan'] ?? null) === null
                || !checkdate(
                    (int) $parameterCerdas['smart_bulan'],
                    (int) $parameterCerdas['smart_hari'],
                    (int) ($parameterCerdas['smart_tahun'] ?? 2000)
                ))) {
            throw ValidationException::withMessages([
                'smart_hari' => 'Tanggal pencarian AI tidak valid.',
            ]);
        }

        $arsips = Arsip::with(['kategori', 'pembuat'])
            ->withExists(['dipinOleh as dipin' => fn ($query) => $query->where('users.id', auth()->id())])
            ->when($request->q, function ($query, $cari) {
                $query->where(function ($w) use ($cari) {
                    $w->where('judul', 'like', "%{$cari}%")
                      ->orWhere('nomor_arsip', 'like', "%{$cari}%");
                });
            })
            ->when($parameterCerdas['smart_keywords'] ?? [], function ($query, $kataKunci) {
                $query->where(function ($cocok) use ($kataKunci) {
                    foreach ($kataKunci as $kata) {
                        $cocok->orWhere('judul', 'like', "%{$kata}%")
                            ->orWhere('nomor_arsip', 'like', "%{$kata}%")
                            ->orWhereHas('kategori', fn ($kategori) => $kategori
                                ->where('nama', 'like', "%{$kata}%"));
                    }
                });
            })
            ->when(($parameterCerdas['smart_hari'] ?? null) !== null, function ($query) use ($parameterCerdas) {
                if (($parameterCerdas['smart_tahun'] ?? null) !== null) {
                    $query->whereDate('tanggal_arsip', sprintf(
                        '%04d-%02d-%02d',
                        $parameterCerdas['smart_tahun'],
                        $parameterCerdas['smart_bulan'],
                        $parameterCerdas['smart_hari']
                    ));
                } else {
                    $query->whereMonth('tanggal_arsip', $parameterCerdas['smart_bulan'])
                        ->whereDay('tanggal_arsip', $parameterCerdas['smart_hari']);
                }
            })
            ->when(
                ($parameterCerdas['smart_hari'] ?? null) === null
                    && ($parameterCerdas['smart_bulan'] ?? null) !== null,
                function ($query) use ($parameterCerdas) {
                    $query->whereMonth('tanggal_arsip', $parameterCerdas['smart_bulan']);

                    if (($parameterCerdas['smart_tahun'] ?? null) !== null) {
                        $query->whereYear('tanggal_arsip', $parameterCerdas['smart_tahun']);
                    }
                }
            )
            ->when(
                ($parameterCerdas['smart_hari'] ?? null) === null
                    && ($parameterCerdas['smart_bulan'] ?? null) === null
                    && ($parameterCerdas['smart_tahun'] ?? null) !== null,
                fn ($query) => $query->whereYear('tanggal_arsip', $parameterCerdas['smart_tahun'])
            )
            ->when($parameterCerdas['smart_kategori'] ?? null, fn ($query, $kategori) => $query
                ->whereHas('kategori', fn ($relasi) => $relasi->where('nama', 'like', "%{$kategori}%")))
            ->when(
                ($parameterCerdas['smart_bulan'] ?? null) === null
                    && ($parameterCerdas['smart_hari'] ?? null) === null
                    && ($parameterCerdas['smart_tahun'] ?? null) === null
                    ? ($parameterCerdas['smart_periode'] ?? null)
                    : null,
                function ($query, $periode) {
                    $query->whereYear('tanggal_arsip', now()->year);

                    if ($periode === 'bulan_ini') {
                        $query->whereMonth('tanggal_arsip', now()->month);
                    }
                }
            )
            ->when($parameterCerdas['smart_jenis'] ?? null, fn ($query, $jenis) => $query->jenis($jenis))
            ->when($request->kategori_id, fn ($query, $id) => $query->where('kategori_id', $id))
            ->when($request->jenis, fn ($query, $jenis) => $query->jenis($jenis))
            ->when($request->periode === 'bulan_ini', fn ($query) => $query
                ->whereYear('created_at', now()->year)
                ->whereMonth('created_at', now()->month))
            ->when($request->periode === 'tahun_ini', fn ($query) => $query
                ->whereYear('created_at', now()->year))
            ->when(($parameterCerdas['smart_hari'] ?? null) !== null, fn ($query) => $query
                ->orderByDesc('tanggal_arsip'))
            ->latest() // terbaru diunggah di atas
            ->paginate(10)
            ->withQueryString();

        $kategoris = Kategori::orderBy('nama')->get();
        $pencarianCerdas = $parameterCerdas['smart_query'] ?? null;

        return view('arsip.index', compact('arsips', 'kategoris', 'pencarianCerdas'));
    }

    public function pencarianCerdas(Request $request, ArsipSmartSearchService $pencarian): \Illuminate\Http\RedirectResponse
    {
        $this->authorize('viewAny', Arsip::class);

        $data = $request->validate([
            'kalimat' => ['required', 'string', 'max:500'],
        ], [
            'kalimat.required' => 'Kalimat pencarian wajib diisi.',
            'kalimat.max' => 'Kalimat pencarian maksimal 500 karakter.',
        ]);

        try {
            $parameter = $pencarian->pahami($data['kalimat']);
        } catch (\Throwable $e) {
            report($e);

            return back()->withInput()->with('error', 'Pencarian AI sedang tidak tersedia. Coba lagi beberapa saat.');
        }

        return redirect()->route('arsip.index', [
            'smart_query' => $data['kalimat'],
            'smart_keywords' => $parameter['keywords'],
            'smart_hari' => $parameter['hari'],
            'smart_bulan' => $parameter['bulan'],
            'smart_tahun' => $parameter['tahun'],
            'smart_kategori' => $parameter['kategori'],
            'smart_periode' => $parameter['periode'],
            'smart_jenis' => $parameter['jenis'],
        ]);
    }

    public function create()
    {
        $this->authorize('create', Arsip::class);

        $kategoris = Kategori::orderBy('nama')->get();

        return view('arsip.create', compact('kategoris'));
    }

    public function store(Request $request)
    {
        $this->authorize('create', Arsip::class);

        $data = $request->validate([
            'nomor_arsip'   => ['required', 'string', 'max:100', 'unique:arsips,nomor_arsip'],
            'judul'         => ['required', 'string', 'max:255'],
            'kategori_id'   => ['required', 'exists:kategoris,id'],
            'tanggal_arsip' => ['required', 'date'],
            'deskripsi'     => ['nullable', 'string'],
            'file'          => $this->aturanFile(true),
        ], $this->pesanFile());

        $data['file_path']  = $this->simpanFile($request->file('file'));
        $data['file_disk']  = 'arsip_private';
        $data['created_by'] = auth()->id();
        unset($data['file']);

        try {
            $arsip = DB::transaction(fn () => Arsip::create($data));
        } catch (\Throwable $e) {
            try {
                Storage::disk('arsip_private')->delete($data['file_path']);
            } catch (\Throwable $cleanupError) {
                report($cleanupError);
            }
            throw $e;
        }

        ActivityLog::catat('tambah', "Menambah arsip {$arsip->nomor_arsip} - {$arsip->judul}");

        return redirect()->route('arsip.show', $arsip)->with('success', 'Arsip berhasil ditambahkan.');
    }

    public function show(Arsip $arsip)
    {
        $this->authorize('view', $arsip);

        $arsip->load(['kategori', 'pembuat']);
        $arsip->setAttribute(
            'dipin',
            $arsip->dipinOleh()->where('users.id', auth()->id())->exists()
        );

        return view('arsip.show', compact('arsip'));
    }

    public function ringkasanAi(Arsip $arsip, ArsipSummaryService $ringkasan): JsonResponse
    {
        $this->authorize('view', $arsip);

        try {
            return response()->json([
                'success' => true,
                'summary' => $ringkasan->buatRingkasan($arsip),
            ]);
        } catch (\Throwable $e) {
            $pesan = $e->getMessage();

            if ($this->pesanEkstraksiAman($pesan)) {
                return response()->json([
                    'success' => false,
                    'message' => $pesan,
                ], 422);
            }

            if (str_starts_with($pesan, 'Gemini gagal membuat ringkasan.')
                || str_starts_with($pesan, 'Gemini tidak memberikan ringkasan.')) {
                return response()->json([
                    'success' => false,
                    'message' => $pesan,
                ], 503);
            }

            return response()->json([
                'success' => false,
                'message' => 'Ringkasan dokumen gagal dibuat. Silakan coba lagi nanti.',
            ], 500);
        }
    }

    public function edit(Arsip $arsip)
    {
        $this->authorize('update', $arsip);

        $kategoris = Kategori::orderBy('nama')->get();

        return view('arsip.edit', compact('arsip', 'kategoris'));
    }

    public function update(Request $request, Arsip $arsip)
    {
        $this->authorize('update', $arsip);

        $data = $request->validate([
            'nomor_arsip'   => ['required', 'string', 'max:100', Rule::unique('arsips', 'nomor_arsip')->ignore($arsip->id)],
            'judul'         => ['required', 'string', 'max:255'],
            'kategori_id'   => ['required', 'exists:kategoris,id'],
            'tanggal_arsip' => ['required', 'date'],
            'deskripsi'     => ['nullable', 'string'],
            'file'          => $this->aturanFile(false),
        ], $this->pesanFile());

        $fileBaru = null;
        $diskLama = $arsip->diskArsip();
        $pathLama = $arsip->file_path;

        if ($request->hasFile('file')) {
            $fileBaru = $this->simpanFile($request->file('file'));
            $data['file_path'] = $fileBaru;
            $data['file_disk'] = 'arsip_private';
        }
        unset($data['file']);

        try {
            DB::transaction(function () use ($arsip, $data) {
                if (!$arsip->update($data)) {
                    throw new \RuntimeException('Perubahan arsip tidak berhasil disimpan.');
                }
            });
        } catch (\Throwable $e) {
            if ($fileBaru) {
                try {
                    Storage::disk('arsip_private')->delete($fileBaru);
                } catch (\Throwable $cleanupError) {
                    report($cleanupError);
                }
            }
            throw $e;
        }

        // File lama baru dibuang setelah transaksi database berhasil.
        if ($fileBaru && $pathLama) {
            try {
                if (!Storage::disk($diskLama)->delete($pathLama)) {
                    \Illuminate\Support\Facades\Log::warning('File lama arsip gagal dibersihkan setelah penggantian.', [
                        'arsip_id' => $arsip->id,
                        'file_disk' => $diskLama,
                        'file_path' => $pathLama,
                    ]);
                }
            } catch (\Throwable $e) {
                report($e); // File lama tertinggal sebagai orphan, tetapi record baru tetap aman.
            }
        }

        ActivityLog::catat('edit', "Mengubah arsip {$arsip->nomor_arsip} - {$arsip->judul}");

        return redirect()->route('arsip.show', $arsip)->with('success', 'Arsip berhasil diperbarui.');
    }

    public function destroy(Arsip $arsip)
    {
        $this->authorize('delete', $arsip);

        $arsip->delete(); // soft delete, file tetap disimpan di storage

        ActivityLog::catat('hapus', "Menghapus arsip {$arsip->nomor_arsip} - {$arsip->judul}");

        return redirect()->route('arsip.index')->with('success', 'Arsip berhasil dihapus.');
    }

    /**
     * Buka file di browser (PDF dan gambar).
     */
    public function preview(Arsip $arsip)
    {
        $this->authorize('view', $arsip);
        $this->pastikanFileAda($arsip);

        abort_unless($arsip->bisa_pratinjau, 404, 'Format file ini tidak bisa dipratinjau. Silakan unduh.');

        return Storage::disk($arsip->diskArsip())->response(
            $arsip->file_path,
            $this->namaFile($arsip),
            [
                'Content-Type'           => self::MIME_PRATINJAU[$arsip->ekstensi] ?? 'application/octet-stream',
                'X-Content-Type-Options' => 'nosniff',
            ],
            'inline'
        );
    }

    /**
     * Unduh file dengan nama yang rapi.
     */
    public function download(Arsip $arsip)
    {
        $this->authorize('view', $arsip);
        $this->pastikanFileAda($arsip);

        return Storage::disk($arsip->diskArsip())->download(
            $arsip->file_path,
            $this->namaFile($arsip),
            ['X-Content-Type-Options' => 'nosniff']
        );
    }

    // ---------- Helper ----------

    private function aturanFile(bool $wajib): array
    {
        return [
            $wajib ? 'required' : 'nullable',
            'file',
            'max:10240', // 10 MB
            function ($atribut, $nilai, $gagal) {
                $ekstensi = strtolower($nilai->getClientOriginalExtension());

                if (!in_array($ekstensi, Arsip::semuaEkstensi(), true)) {
                    $gagal('Format file tidak didukung. Gunakan PDF atau gambar (JPG, PNG, GIF, WEBP).');
                }
            },
        ];
    }

    private function pesanEkstraksiAman(string $pesan): bool
    {
        foreach ([
            'Ekstraksi teks saat ini hanya mendukung file PDF.',
            'File arsip tidak ditemukan.',
            'File arsip tidak ditemukan pada penyimpanan.',
            'File arsip gagal diperiksa pada penyimpanan.',
            'Ukuran file PDF gagal diperiksa.',
            'Ukuran file PDF melebihi batas 10 MB.',
            'File arsip gagal dibaca dari penyimpanan.',
            'File PDF kosong atau tidak dapat dibaca.',
            'PDF rusak, terkunci, atau gagal diproses.',
            'PDF tidak memiliki teks yang dapat diekstrak.',
            'Teks PDF melebihi batas 30.000 karakter untuk proses ringkasan.',
        ] as $pesanAman) {
            if (str_starts_with($pesan, $pesanAman)) {
                return true;
            }
        }

        return false;
    }

    private function pesanFile(): array
    {
        return [
            'file.required' => 'File arsip wajib diupload.',
            'file.max'      => 'Ukuran file maksimal 10 MB.',
            'file.uploaded' => 'Upload gagal. Cek ukuran file (maks 10 MB) dan coba lagi.',
            'nomor_arsip.unique' => 'Nomor arsip sudah dipakai (bisa jadi oleh arsip yang ada di Sampah).',
        ];
    }

    // Nama di server diacak (UUID), ekstensi diambil dari daftar yang sudah divalidasi
    private function simpanFile(UploadedFile $file): string
    {
        $ekstensi = strtolower($file->getClientOriginalExtension());
        $path = 'arsip/' . Str::uuid() . '.' . $ekstensi;

        try {
            $tersimpan = $file->storeAs('arsip', basename($path), 'arsip_private');
            if (!$tersimpan) {
                throw new \RuntimeException('File arsip gagal disimpan ke penyimpanan privat.');
            }
        } catch (\Throwable $e) {
            Storage::disk('arsip_private')->delete($path);
            throw $e;
        }

        return $tersimpan;
    }

    private function pastikanFileAda(Arsip $arsip): void
    {
        abort_unless(
            $arsip->file_path && Storage::disk($arsip->diskArsip())->exists($arsip->file_path),
            404,
            'File arsip tidak ditemukan.'
        );
    }

    // Contoh hasil: ars-2026-001-surat-undangan-rapat.pdf
    private function namaFile(Arsip $arsip): string
    {
        return Str::slug($arsip->nomor_arsip . ' ' . $arsip->judul) . '.' . $arsip->ekstensi;
    }
}
