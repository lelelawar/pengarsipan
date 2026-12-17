@extends('layouts.app')

@section('title', 'Detail Arsip')

@push('styles')
    <style>
        .ringkasan-ai-output {
            overflow-wrap: anywhere;
        }
    </style>
@endpush

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4 no-print">
        <div>
            <h3 class="fw-bold mb-1">Detail Arsip</h3>
            <p class="text-muted mb-0">{{ $arsip->nomor_arsip }}</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('arsip.index') }}" class="btn btn-light border">
                <i class="bi bi-arrow-left me-1"></i> Kembali
            </a>

            <form action="{{ route($arsip->dipin ? 'arsip.unpin' : 'arsip.pin', $arsip) }}" method="POST" class="d-inline">
                @csrf
                @if($arsip->dipin)
                    @method('DELETE')
                    <button type="submit" class="btn btn-warning" title="Hapus dari Favorit">
                        <i class="bi bi-star-fill me-1"></i> Unpin
                    </button>
                @else
                    <button type="submit" class="btn btn-outline-warning" title="Pin ke Favorit">
                        <i class="bi bi-star me-1"></i> Pin ke Favorit
                    </button>
                @endif
            </form>

            @if($arsip->file_path)
                <a href="{{ route('arsip.download', $arsip) }}" class="btn btn-success">
                    <i class="bi bi-download me-1"></i> Unduh
                </a>
            @endif

            <button type="button" class="btn btn-outline-secondary" onclick="window.print()">
                <i class="bi bi-printer me-1"></i> Cetak
            </button>

            @can('update', $arsip)
                <a href="{{ route('arsip.edit', $arsip) }}" class="btn btn-primary">
                    <i class="bi bi-pencil me-1"></i> Edit
                </a>
            @endcan
        </div>
    </div>

    <div class="card card-soft">
        <div class="card-body">
            <h4 class="fw-bold mb-4">{{ $arsip->judul }}</h4>

            <dl class="row mb-0">
                <dt class="col-sm-3">Nomor Arsip</dt>
                <dd class="col-sm-9">{{ $arsip->nomor_arsip }}</dd>

                <dt class="col-sm-3">Kategori</dt>
                <dd class="col-sm-9"><x-kategori-badge :nama="$arsip->kategori->nama" /></dd>

                <dt class="col-sm-3">Tanggal Arsip</dt>
                <dd class="col-sm-9">{{ $arsip->tanggal_arsip->format('d F Y') }}</dd>

                <dt class="col-sm-3">Dibuat Oleh</dt>
                <dd class="col-sm-9">{{ $arsip->pembuat->nama ?? '-' }}</dd>

                <dt class="col-sm-3">Diunggah</dt>
                <dd class="col-sm-9">{{ $arsip->created_at->format('d F Y, H:i') }}</dd>

                <dt class="col-sm-3">Deskripsi</dt>
                <dd class="col-sm-9">{{ $arsip->deskripsi ?: '-' }}</dd>

                <dt class="col-sm-3">File</dt>
                <dd class="col-sm-9">
                    @if($arsip->file_path)
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="badge text-bg-light border fs-6 fw-medium">
                                <i class="bi {{ $arsip->ikon }} me-1" style="color: {{ $arsip->warna_ikon }}"></i>
                                {{ strtoupper($arsip->ekstensi) }}
                            </span>

                            <span class="no-print d-flex flex-wrap gap-2">
                                @if($arsip->bisa_pratinjau)
                                    <a href="{{ route('arsip.preview', $arsip) }}" target="_blank" class="btn btn-sm btn-outline-info">
                                        <i class="bi bi-box-arrow-up-right me-1"></i> Buka di tab baru
                                    </a>
                                @endif
                                <a href="{{ route('arsip.download', $arsip) }}" class="btn btn-sm btn-outline-success">
                                    <i class="bi bi-download me-1"></i> Unduh
                                </a>
                            </span>
                        </div>
                    @else
                        <span class="text-muted">Tidak ada file.</span>
                    @endif
                </dd>
            </dl>
        </div>
    </div>

    @if($arsip->jenis_file === 'pdf')
        <section class="card card-soft mt-3 no-print" aria-labelledby="ringkasanAiJudul">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
                    <div>
                        <h5 class="fw-bold mb-1" id="ringkasanAiJudul">Ringkasan Dokumen AI</h5>
                        <p class="text-muted mb-0">Buat ringkasan sementara dari teks PDF arsip ini.</p>
                    </div>
                    <i class="bi bi-stars fs-4 text-primary" aria-hidden="true"></i>
                </div>

                <div class="alert alert-warning mb-3" id="ringkasanAiPemberitahuan" role="note">
                    <i class="bi bi-shield-exclamation me-1" aria-hidden="true"></i>
                    Teks dokumen akan dikirim ke Google Gemini untuk diproses. File PDF tidak dikirim langsung.
                </div>

                <form id="ringkasanAiForm" action="{{ route('arsip.ringkasan-ai', $arsip) }}" method="POST">
                    @csrf
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" id="ringkasanAiPersetujuan" aria-describedby="ringkasanAiPemberitahuan">
                        <label class="form-check-label" for="ringkasanAiPersetujuan">
                            Saya setuju teks hasil ekstraksi dokumen ini dikirim ke Google Gemini untuk dibuatkan ringkasan.
                        </label>
                    </div>

                    <button type="submit" class="btn btn-primary btn-mobile-full" id="ringkasanAiTombol" disabled>
                        <i class="bi bi-stars me-1" aria-hidden="true"></i> Buat Ringkasan AI
                    </button>

                    <div class="small text-muted mt-2" id="ringkasanAiStatus" role="status" aria-live="polite">
                        Centang persetujuan untuk mengaktifkan tombol.
                    </div>
                </form>

                <div class="alert alert-info mt-3 mb-0" id="ringkasanAiMemuat" role="status" aria-live="polite" hidden>
                    <span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>
                    Sedang membuat ringkasan. Mohon tunggu.
                </div>

                <div class="alert alert-danger mt-3 mb-0" id="ringkasanAiError" role="alert" aria-live="assertive" hidden></div>

                <div class="border rounded bg-light p-3 mt-3" id="ringkasanAiHasil" aria-live="polite" hidden>
                    <h6 class="fw-semibold mb-2">Hasil Ringkasan</h6>
                    <div class="ringkasan-ai-output" id="ringkasanAiTeks"></div>
                </div>
            </div>
        </section>
    @endif

    @if($arsip->file_path)
        <div class="card card-soft mt-3 no-print">
            <div class="card-body">
                <h5 class="fw-bold mb-3">Pratinjau</h5>

                @if($arsip->jenis_file === 'pdf')
                    {{-- Laptop/tablet: PDF tertanam --}}
                    <iframe src="{{ route('arsip.preview', $arsip) }}"
                            class="w-100 border rounded d-none d-md-block"
                            style="height: 75vh;"
                            title="Pratinjau {{ $arsip->judul }}"></iframe>

                    {{-- HP: browser sering tidak bisa nampilin PDF di dalam halaman --}}
                    <div class="d-md-none text-center py-4 text-muted">
                        <i class="bi bi-file-earmark-pdf fs-1 d-block mb-2 text-danger"></i>
                        <div class="mb-3">Pratinjau tertanam tidak tersedia di layar kecil.</div>
                        <a href="{{ route('arsip.preview', $arsip) }}" target="_blank" class="btn btn-outline-info">
                            <i class="bi bi-box-arrow-up-right me-1"></i> Buka PDF
                        </a>
                    </div>

                @elseif($arsip->jenis_file === 'gambar')
                    <img src="{{ route('arsip.preview', $arsip) }}" alt="{{ $arsip->judul }}"
                         class="img-fluid rounded border d-block mx-auto" style="max-height: 75vh;">

                @else
                    {{-- Sisa file format lama (misal hasil tes sebelumnya) --}}
                    <div class="text-center py-4 text-muted">
                        <i class="bi {{ $arsip->ikon }} d-block mb-2" style="font-size: 3rem; color: {{ $arsip->warna_ikon }}"></i>
                        <div class="mb-3">Format {{ strtoupper($arsip->ekstensi) }} tidak bisa dipratinjau di browser. Silakan unduh untuk membukanya.</div>
                        <a href="{{ route('arsip.download', $arsip) }}" class="btn btn-success">
                            <i class="bi bi-download me-1"></i> Unduh File
                        </a>
                    </div>
                @endif
            </div>
        </div>
    @endif
@endsection

@push('scripts')
    @if($arsip->jenis_file === 'pdf')
        <script>
            (function () {
                const form = document.getElementById('ringkasanAiForm');
                const persetujuan = document.getElementById('ringkasanAiPersetujuan');
                const tombol = document.getElementById('ringkasanAiTombol');
                const status = document.getElementById('ringkasanAiStatus');
                const memuat = document.getElementById('ringkasanAiMemuat');
                const error = document.getElementById('ringkasanAiError');
                const hasil = document.getElementById('ringkasanAiHasil');
                const teksHasil = document.getElementById('ringkasanAiTeks');
                let sedangMemproses = false;

                function aturStatus(pesan, kelas = 'small text-muted mt-2') {
                    status.className = kelas;
                    status.textContent = pesan;
                }

                function tambahkanTeksTerformat(elemen, teks) {
                    const polaTebal = /\*\*(.+?)\*\*/g;
                    let posisi = 0;
                    let cocok;

                    while ((cocok = polaTebal.exec(teks)) !== null) {
                        elemen.appendChild(document.createTextNode(teks.slice(posisi, cocok.index)));

                        const tebal = document.createElement('strong');
                        tebal.textContent = cocok[1];
                        elemen.appendChild(tebal);
                        posisi = polaTebal.lastIndex;
                    }

                    elemen.appendChild(document.createTextNode(teks.slice(posisi)));
                }

                function tampilkanRingkasan(markdown) {
                    teksHasil.replaceChildren();
                    let paragraf = null;
                    let daftar = null;

                    function tutupParagraf() {
                        paragraf = null;
                    }

                    function tutupDaftar() {
                        daftar = null;
                    }

                    markdown.split(/\r?\n/).forEach(function (baris) {
                        const isi = baris.trim();

                        if (isi === '') {
                            tutupParagraf();
                            tutupDaftar();
                            return;
                        }

                        const judul = isi.match(/^\*\*(.+?)\*\*$/);
                        if (judul) {
                            tutupParagraf();
                            tutupDaftar();
                            const subjudul = document.createElement('h6');
                            subjudul.className = 'fw-bold mt-3 mb-2';
                            subjudul.textContent = judul[1];
                            teksHasil.appendChild(subjudul);
                            return;
                        }

                        const butir = isi.match(/^[*-]\s+(.+)$/);
                        if (butir) {
                            tutupParagraf();
                            if (!daftar) {
                                daftar = document.createElement('ul');
                                daftar.className = 'ps-4 mb-3';
                                teksHasil.appendChild(daftar);
                            }

                            const item = document.createElement('li');
                            item.className = 'mb-1';
                            tambahkanTeksTerformat(item, butir[1]);
                            daftar.appendChild(item);
                            return;
                        }

                        tutupDaftar();
                        if (!paragraf) {
                            paragraf = document.createElement('p');
                            paragraf.className = 'mb-3';
                            teksHasil.appendChild(paragraf);
                        } else {
                            paragraf.appendChild(document.createElement('br'));
                        }

                        tambahkanTeksTerformat(paragraf, isi);
                    });
                }

                persetujuan.addEventListener('change', function () {
                    if (sedangMemproses) {
                        return;
                    }

                    tombol.disabled = !persetujuan.checked || sedangMemproses;
                    error.hidden = true;
                    error.textContent = '';
                    aturStatus(
                        persetujuan.checked
                            ? 'Persetujuan diberikan. Anda dapat membuat ringkasan AI.'
                            : 'Centang persetujuan untuk mengaktifkan tombol.'
                    );
                });

                form.addEventListener('submit', async function (event) {
                    event.preventDefault();
                    error.hidden = true;
                    error.textContent = '';

                    if (!persetujuan.checked || sedangMemproses) {
                        return;
                    }

                    sedangMemproses = true;
                    tombol.disabled = true;
                    persetujuan.disabled = true;
                    memuat.hidden = false;
                    hasil.hidden = true;
                    teksHasil.textContent = '';
                    aturStatus('Sedang membuat ringkasan dokumen...');

                    try {
                        const response = await fetch(form.action, {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: {
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': form.querySelector('input[name="_token"]').value
                            }
                        });
                        const data = await response.json();

                        if (!response.ok || data.success !== true || typeof data.summary !== 'string') {
                            error.textContent = typeof data.message === 'string'
                                ? data.message
                                : 'Ringkasan gagal dibuat. Silakan coba lagi nanti.';
                            error.hidden = false;
                            aturStatus('Ringkasan gagal dibuat.', 'small text-danger mt-2');
                            return;
                        }

                        tampilkanRingkasan(data.summary);
                        hasil.hidden = false;
                        aturStatus('Ringkasan berhasil dibuat.', 'small text-success mt-2');
                    } catch (e) {
                        error.textContent = 'Layanan ringkasan tidak dapat dihubungi. Periksa koneksi lalu coba lagi.';
                        error.hidden = false;
                        aturStatus('Ringkasan gagal dibuat.', 'small text-danger mt-2');
                    } finally {
                        sedangMemproses = false;
                        memuat.hidden = true;
                        persetujuan.checked = false;
                        persetujuan.disabled = false;
                        tombol.disabled = true;
                    }
                });
            })();
        </script>
    @endif
@endpush
