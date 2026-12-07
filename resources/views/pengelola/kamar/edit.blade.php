@extends('layouts.dashboard')

@section('title', 'Edit Data Kamar')

@section('content')
<div class="mb-4">
    <a href="{{ route('pengelola.kamar.index') }}" class="text-decoration-none small text-muted">
        <i class="bi bi-arrow-left me-1"></i> Kembali ke Daftar Kamar
    </a>
    <h3 class="fw-bold text-secondary mt-1 mb-0">Edit Data: {{ $kamar->nomor_kamar }}</h3>
</div>

<div class="row g-4 justify-content-center">
    <div class="col-lg-8">
        <div class="card-griya p-4 p-md-5">
            <form action="{{ route('pengelola.kamar.update', $kamar->id) }}" method="POST" enctype="multipart/form-data">
                @csrf
                @method('PUT')
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-secondary">Nomor / Nama Kamar</label>
                        <input type="text" name="nomor_kamar" class="form-control @error('nomor_kamar') is-invalid @enderror" value="{{ old('nomor_kamar', $kamar->nomor_kamar) }}" required>
                        @error('nomor_kamar')
                            <div class="text-danger small mt-1">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-secondary">Tipe Kamar</label>
                        <select name="tipe_kamar_id" class="form-select" required>
                            @foreach($tipeKamars as $tipe)
                                <option value="{{ $tipe->id }}" {{ old('tipe_kamar_id', $kamar->tipe_kamar_id) == $tipe->id ? 'selected' : '' }}>
                                    {{ $tipe->nama_tipe }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold text-secondary">Posisi Lantai</label>
                        <input type="number" name="lantai" class="form-control" value="{{ old('lantai', $kamar->lantai) }}" min="1" max="10" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold text-secondary">Tarif Sewa (Rp / Bulan)</label>
                        <input type="number" name="harga" class="form-control" value="{{ old('harga', $kamar->harga) }}" min="0" step="10000" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold text-secondary">Status</label>
                        <select name="status" class="form-select" required>
                            <option value="Tersedia" {{ old('status', $kamar->status) == 'Tersedia' ? 'selected' : '' }}>Tersedia</option>
                            <option value="Sedang Diproses" {{ old('status', $kamar->status) == 'Sedang Diproses' ? 'selected' : '' }}>Sedang Diproses</option>
                            <option value="Terisi" {{ old('status', $kamar->status) == 'Terisi' ? 'selected' : '' }}>Terisi</option>
                            <option value="Tidak tersedia" {{ old('status', $kamar->status) == 'Tidak tersedia' ? 'selected' : '' }}>Tidak Tersedia</option>
                        </select>
                        @if($kamar->sewas()->where('status', 'Aktif')->exists())
                            <small class="text-danger d-block mt-1">
                                <i class="bi bi-info-circle me-1"></i>Kamar ini memiliki sewa aktif. Status tidak dapat diubah ke Tersedia.
                            </small>
                        @endif
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold text-secondary">Fasilitas Kamar (Pisahkan dengan koma)</label>
                    <textarea name="fasilitas" rows="2" class="form-control">{{ old('fasilitas', $kamar->fasilitas) }}</textarea>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold text-secondary">Deskripsi Kamar</label>
                    <textarea name="deskripsi" rows="3" class="form-control">{{ old('deskripsi', $kamar->deskripsi) }}</textarea>
                </div>

                <div class="mb-4">
                    <label class="form-label small fw-semibold text-secondary">Ganti Foto Utama Kamar (Opsional)</label>
                    <input type="file" name="foto" class="form-control" accept="image/*">
                    @if($kamar->foto)
                        <div class="mt-2">
                            <small class="text-muted d-block mb-1">Foto utama saat ini:</small>
                            <img src="{{ $kamar->foto_url }}" alt="Preview" class="rounded" style="width: 100px; height: 70px; object-fit: cover;">
                        </div>
                    @endif
                </div>

                <div class="mb-4">
                    <label class="form-label small fw-semibold text-secondary">Tambah Foto Galeri Kamar (Opsional)</label>
                    <input type="file" id="gallery-files" name="fotos[]" class="form-control" accept="image/jpeg,image/png" multiple>
                    <small class="text-muted">Jumlah foto tidak dibatasi. Format JPEG/PNG, maksimal 3 MB per foto.</small>
                    @if($kamar->galleryImages->isNotEmpty())
                        <small class="text-muted d-block mt-3 mb-2">Foto galeri tersimpan (tekan × untuk memilih foto yang akan dihapus):</small>
                        <div class="d-flex flex-wrap gap-3 mb-3">
                            @foreach($kamar->galleryImages as $galleryImage)
                                @php($isSelectedForDeletion = in_array($galleryImage->id, (array) old('hapus_fotos', []), true))
                                <div class="position-relative border rounded p-1 {{ $isSelectedForDeletion ? 'border-danger opacity-50' : '' }}" data-existing-gallery-card>
                                    <img src="{{ $galleryImage->foto_url }}" alt="Foto galeri kamar {{ $loop->iteration }}" class="rounded" style="width: 120px; height: 90px; object-fit: cover;">
                                    <input type="checkbox" name="hapus_fotos[]" value="{{ $galleryImage->id }}" class="d-none" data-gallery-delete @checked($isSelectedForDeletion)>
                                    <button type="button" class="btn btn-danger btn-sm position-absolute top-0 end-0 rounded-circle p-0 d-flex align-items-center justify-content-center" style="width: 26px; height: 26px; transform: translate(35%, -35%);" aria-label="Pilih foto galeri {{ $loop->iteration }} untuk dihapus" aria-pressed="{{ $isSelectedForDeletion ? 'true' : 'false' }}" data-gallery-delete-toggle>
                                        <i class="bi bi-x-lg"></i>
                                    </button>
                                    <span class="position-absolute bottom-0 start-0 badge bg-danger m-1" data-gallery-delete-status @unless($isSelectedForDeletion) hidden @endunless>Dipilih untuk dihapus</span>
                                </div>
                            @endforeach
                        </div>
                    @endif
                    <div id="gallery-preview" class="d-flex flex-wrap gap-3" aria-live="polite"></div>
                </div>

                <button type="submit" class="btn btn-primary-griya w-100 py-3 fw-semibold">
                    <i class="bi bi-check-circle me-2"></i> Perbarui Data Kamar
                </button>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    document.querySelectorAll('[data-gallery-delete-toggle]').forEach((button) => {
        button.addEventListener('click', () => {
            const card = button.closest('[data-existing-gallery-card]');
            const checkbox = card.querySelector('[data-gallery-delete]');
            const isSelected = !checkbox.checked;

            checkbox.checked = isSelected;
            button.setAttribute('aria-pressed', String(isSelected));
            button.setAttribute(
                'aria-label',
                isSelected ? 'Batalkan penghapusan foto galeri' : 'Pilih foto galeri untuk dihapus'
            );
            card.classList.toggle('border-danger', isSelected);
            card.classList.toggle('opacity-50', isSelected);
            card.querySelector('[data-gallery-delete-status]').hidden = !isSelected;
        });
    });

    const galleryFilesInput = document.getElementById('gallery-files');
    const galleryPreview = document.getElementById('gallery-preview');
    let galleryPreviewUrls = [];

    galleryFilesInput.addEventListener('change', () => {
        galleryPreviewUrls.forEach((url) => URL.revokeObjectURL(url));
        galleryPreviewUrls = [];
        galleryPreview.replaceChildren();

        Array.from(galleryFilesInput.files).forEach((file) => {
            const imageUrl = URL.createObjectURL(file);
            galleryPreviewUrls.push(imageUrl);

            const previewImage = document.createElement('img');
            previewImage.src = imageUrl;
            previewImage.alt = `Preview ${file.name}`;
            previewImage.className = 'rounded border';
            previewImage.style.width = '120px';
            previewImage.style.height = '90px';
            previewImage.style.objectFit = 'cover';
            galleryPreview.append(previewImage);
        });
    });
</script>
@endpush
