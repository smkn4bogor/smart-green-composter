<x-admin-layout title="Kelola Cerita & Berita">
    <div x-data="{
            editModal: false,
            editItem: { id: null, title: '', category: '', location_label: '', excerpt: '', content: '', is_published: false },
            openEdit(el) {
                const data = JSON.parse(el.dataset.article);
                this.editItem = {
                    id: data.id,
                    title: data.title ?? '',
                    category: data.category ?? '',
                    location_label: data.location_label ?? '',
                    excerpt: data.excerpt ?? '',
                    content: data.content ?? '',
                    is_published: Boolean(data.is_published),
                };
                this.editModal = true;
            },
            closeEdit() {
                this.editModal = false;
            }
        }"
        @keydown.escape.window="closeEdit()">
        @if ($errors->any())
            <div class="mb-5 rounded-xl bg-rose-50 border border-rose-200 p-4 text-xs text-rose-800">
                <div class="font-bold mb-1">Gagal menyimpan cerita. Periksa kembali isian berikut:</div>
                <ul class="list-disc list-inside space-y-0.5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        <div class="mb-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h1 class="text-xl font-bold text-slate-900 tracking-tight">Kelola Cerita & Berita</h1>
                <p class="text-xs text-slate-500 mt-0.5">Publikasikan cerita lapangan, kabar teknologi, dan edukasi warga ke portal publik.</p>
            </div>
            <a href="{{ route('public.news') }}" target="_blank"
                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 transition">
                <span>Lihat Halaman Berita Publik</span>
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
                </svg>
            </a>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <!-- Form Tambah Cerita -->
            <div class="lg:col-span-1">
                <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-xs">
                    <h2 class="text-sm font-bold text-slate-900 mb-4 pb-3 border-b border-slate-100">Tulis Cerita / Berita Baru</h2>
                    <form method="POST" action="{{ route('admin.articles.store') }}" enctype="multipart/form-data" class="space-y-3.5">
                        @csrf
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Judul Cerita</label>
                            <input type="text" name="title" value="{{ old('title') }}" required
                                placeholder="Contoh: RT 03 Babakan Capai Reduksi 70%"
                                class="w-full px-3 py-2 text-xs rounded-lg border border-slate-200 focus:outline-none focus:ring-2 focus:ring-emerald-600/20 focus:border-emerald-600">
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Kategori</label>
                                <select name="category" required
                                    class="w-full px-3 py-2 text-xs rounded-lg border border-slate-200 bg-white focus:outline-none focus:ring-2 focus:ring-emerald-600/20 focus:border-emerald-600">
                                    @foreach ($categories as $cat)
                                        <option value="{{ $cat }}" @selected(old('category') === $cat)>{{ $cat }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Lokasi / Sumber</label>
                                <input type="text" name="location_label" value="{{ old('location_label') }}"
                                    placeholder="Kota Bogor"
                                    class="w-full px-3 py-2 text-xs rounded-lg border border-slate-200 focus:outline-none focus:ring-2 focus:ring-emerald-600/20 focus:border-emerald-600">
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Ringkasan Singkat (Opsional)</label>
                            <textarea name="excerpt" rows="2" placeholder="Ringkasan yang tampil di card berita..."
                                class="w-full px-3 py-2 text-xs rounded-lg border border-slate-200 focus:outline-none focus:ring-2 focus:ring-emerald-600/20 focus:border-emerald-600">{{ old('excerpt') }}</textarea>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Isi Cerita Lengkap</label>
                            <textarea name="content" rows="6" required placeholder="Tulis cerita lengkap kegiatan, dampak lingkungan, atau informasi operasional..."
                                class="w-full px-3 py-2 text-xs rounded-lg border border-slate-200 focus:outline-none focus:ring-2 focus:ring-emerald-600/20 focus:border-emerald-600">{{ old('content') }}</textarea>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Foto Sampul (Opsional, maks 2MB)</label>
                            <input type="file" name="cover_image" accept="image/*"
                                class="w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-slate-100 file:text-slate-700 hover:file:bg-slate-200">
                        </div>

                        <label class="flex items-center gap-2 text-xs text-slate-700 pt-1">
                            <input type="checkbox" name="is_published" value="1" checked class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-600">
                            <span>Langsung publikasikan ke portal warga</span>
                        </label>

                        <button type="submit"
                            class="w-full py-2.5 px-4 rounded-lg bg-[#16834A] hover:bg-[#105C38] text-white text-xs font-semibold transition">
                            Simpan Cerita
                        </button>
                    </form>
                </div>
            </div>

            <!-- Daftar Cerita -->
            <div class="lg:col-span-2 space-y-4">
                <!-- Filter Bar -->
                <form method="GET" action="{{ route('admin.articles.index') }}" class="bg-white rounded-xl border border-slate-200 p-4 shadow-xs grid grid-cols-1 sm:grid-cols-2 lg:flex lg:flex-wrap items-center gap-3">
                    <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari judul atau lokasi..."
                        class="w-full sm:col-span-2 lg:flex-1 lg:min-w-[180px] px-3 py-2 text-xs rounded-lg border border-slate-200 focus:outline-none focus:border-emerald-600">
                    <select name="category" class="w-full lg:w-auto px-3 py-2 text-xs rounded-lg border border-slate-200 bg-white">
                        <option value="">Semua Kategori</option>
                        @foreach ($categories as $cat)
                            <option value="{{ $cat }}" @selected(request('category') === $cat)>{{ $cat }}</option>
                        @endforeach
                    </select>
                    <select name="status" class="w-full lg:w-auto px-3 py-2 text-xs rounded-lg border border-slate-200 bg-white">
                        <option value="">Semua Status</option>
                        <option value="published" @selected(request('status') === 'published')>Dipublikasikan</option>
                        <option value="draft" @selected(request('status') === 'draft')>Draf</option>
                    </select>
                    <button type="submit" class="w-full sm:col-span-2 lg:w-auto px-4 py-2 rounded-lg bg-slate-900 text-white text-xs font-semibold hover:bg-slate-800 transition">
                        Filter
                    </button>
                </form>

                <!-- List -->
                <div class="bg-white rounded-xl border border-slate-200 shadow-xs divide-y divide-slate-100">
                    @forelse ($articles as $article)
                        <div class="p-4 flex flex-col sm:flex-row sm:items-start justify-between gap-4">
                            <div class="flex items-start gap-3.5 min-w-0">
                                @if ($article->cover_url)
                                    <img src="{{ $article->cover_url }}" alt="{{ $article->title }}" class="w-16 h-16 rounded-lg object-cover border border-slate-200 shrink-0">
                                @else
                                    <div class="w-16 h-16 rounded-lg bg-slate-100 border border-slate-200 flex items-center justify-center text-slate-400 shrink-0">
                                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z" />
                                        </svg>
                                    </div>
                                @endif
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2 text-[11px] mb-1">
                                        <span class="font-semibold text-[#16834A]">{{ $article->category }}</span>
                                        <span class="text-slate-300">&bull;</span>
                                        <span class="text-slate-500">{{ $article->location_label ?? 'ZeroWaste Green' }}</span>
                                        <span class="text-slate-300">&bull;</span>
                                        <span class="px-2 py-0.5 rounded text-[10px] font-semibold {{ $article->is_published ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-slate-100 text-slate-600 border border-slate-200' }}">
                                            {{ $article->is_published ? 'Terbit' : 'Draf' }}
                                        </span>
                                    </div>
                                    <h3 class="text-sm font-bold text-slate-900 leading-snug break-words">{{ $article->title }}</h3>
                                    <p class="text-xs text-slate-500 mt-1 line-clamp-2 break-words">{{ $article->excerpt }}</p>
                                    <div class="text-[11px] text-slate-400 mt-1.5 font-mono-numeric">
                                        {{ ($article->published_at ?? $article->created_at)->translatedFormat('d M Y') }}
                                    </div>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-2 shrink-0">
                                <a href="{{ route('public.news.show', $article->slug) }}" target="_blank"
                                    class="px-2.5 py-1.5 rounded-lg border border-slate-200 text-xs font-medium text-slate-600 hover:bg-slate-50 transition">
                                    Lihat
                                </a>
                                <button type="button"
                                    data-article="{{ json_encode([
                                        'id' => $article->id,
                                        'title' => $article->title,
                                        'category' => $article->category,
                                        'location_label' => $article->location_label,
                                        'excerpt' => $article->excerpt,
                                        'content' => $article->content,
                                        'is_published' => (bool) $article->is_published,
                                    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) }}"
                                    @click="openEdit($el)"
                                    class="px-2.5 py-1.5 rounded-lg border border-slate-200 text-xs font-semibold text-slate-700 hover:bg-slate-50 transition">
                                    Edit
                                </button>
                                <form method="POST" action="{{ route('admin.articles.destroy', $article->id) }}"
                                    onsubmit="return confirm('Hapus cerita ini secara permanen?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="px-2.5 py-1.5 rounded-lg border border-rose-200 text-xs font-semibold text-rose-600 hover:bg-rose-50 transition">
                                        Hapus
                                    </button>
                                </form>
                            </div>
                        </div>
                    @empty
                        <div class="p-8 text-center text-xs text-slate-500">
                            Belum ada cerita atau berita yang ditambahkan.
                        </div>
                    @endforelse
                </div>

                @if ($articles->hasPages())
                    <div>{{ $articles->links() }}</div>
                @endif
            </div>
        </div>

        <!-- Edit Modal -->
        <div x-show="editModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
            <div @click.away="closeEdit()" class="bg-white rounded-xl border border-slate-200 max-w-lg w-full p-5 shadow-lg max-h-[90vh] overflow-y-auto">
                <div class="flex items-center justify-between pb-3 mb-4 border-b border-slate-100">
                    <h3 class="text-sm font-bold text-slate-900">Edit Cerita / Berita</h3>
                    <button type="button" @click="closeEdit()" aria-label="Tutup modal" class="text-slate-400 hover:text-slate-700 text-lg leading-none cursor-pointer">&times;</button>
                </div>
                <form method="POST" :action="editItem.id ? '{{ url('/admin/cerita') }}/' + editItem.id : '#'" enctype="multipart/form-data" class="space-y-3.5">
                    @csrf
                    @method('PUT')
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Judul Cerita</label>
                        <input type="text" name="title" x-model="editItem.title" required
                            class="w-full px-3 py-2 text-xs rounded-lg border border-slate-200">
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Kategori</label>
                            <select name="category" x-model="editItem.category" required class="w-full px-3 py-2 text-xs rounded-lg border border-slate-200 bg-white">
                                @foreach ($categories as $cat)
                                    <option value="{{ $cat }}">{{ $cat }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Lokasi / Sumber</label>
                            <input type="text" name="location_label" x-model="editItem.location_label"
                                class="w-full px-3 py-2 text-xs rounded-lg border border-slate-200">
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Ringkasan</label>
                        <textarea name="excerpt" rows="2" x-model="editItem.excerpt"
                            class="w-full px-3 py-2 text-xs rounded-lg border border-slate-200"></textarea>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Isi Cerita</label>
                        <textarea name="content" rows="6" x-model="editItem.content" required
                            class="w-full px-3 py-2 text-xs rounded-lg border border-slate-200"></textarea>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Ganti Foto Sampul (Opsional)</label>
                        <input type="file" name="cover_image" accept="image/*" class="w-full text-xs text-slate-600">
                    </div>
                    <label class="flex items-center gap-2 text-xs text-slate-700">
                        <input type="checkbox" name="is_published" value="1" x-model="editItem.is_published" class="rounded border-slate-300 text-emerald-600">
                        <span>Publikasikan</span>
                    </label>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="closeEdit()" class="px-4 py-2 rounded-lg border border-slate-200 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer">Batal</button>
                        <button type="submit" class="px-4 py-2 rounded-lg bg-[#16834A] hover:bg-[#105C38] text-white text-xs font-semibold cursor-pointer">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-admin-layout>
