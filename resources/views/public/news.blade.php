<x-public-layout title="Berita &amp; Informasi — Smart Green Composter">

    <!-- Header Section -->
    <section class="bg-white py-10 sm:py-14 border-b border-[#E6EBE7]">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 text-center">
            <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-[#16834A] mb-3">
                Kabar &amp; Cerita Lapangan
            </p>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-[#17251D] tracking-tight">
                Berita &amp; Informasi Lingkungan
            </h1>
            <p class="mt-3 text-sm text-[#68756D] max-w-xl mx-auto leading-relaxed">
                Perkembangan implementasi Smart Green Composter di tingkat komunitas RT/RW serta edukasi pemilahan sampah organik.
            </p>

            <!-- Category Filter -->
            <div class="mt-6 flex flex-wrap items-center justify-center gap-2">
                <a href="{{ route('public.news') }}"
                    class="px-3 py-1.5 rounded-md text-xs font-semibold border transition {{ ! request('category') ? 'bg-[#16834A] text-white border-[#16834A]' : 'bg-white text-[#68756D] border-[#E6EBE7] hover:border-[#16834A]/50' }}">
                    Semua
                </a>
                @foreach ($categories as $cat)
                    <a href="{{ route('public.news', ['category' => $cat]) }}"
                        class="px-3 py-1.5 rounded-md text-xs font-semibold border transition {{ request('category') === $cat ? 'bg-[#16834A] text-white border-[#16834A]' : 'bg-white text-[#68756D] border-[#E6EBE7] hover:border-[#16834A]/50' }}">
                        {{ $cat }}
                    </a>
                @endforeach
            </div>
        </div>
    </section>

    <!-- News Articles -->
    <section class="py-10 sm:py-14 bg-[#F7F9F7]">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5 sm:gap-6">
                @forelse ($articles as $article)
                    <article class="bg-white rounded-lg border border-[#E6EBE7] overflow-hidden hover:border-[#16834A]/50 transition flex flex-col min-w-0">
                        @if ($article->cover_url)
                            <img src="{{ $article->cover_url }}" alt="{{ $article->title }}" class="w-full h-44 object-cover border-b border-[#E6EBE7]">
                        @else
                            <div class="h-44 bg-[#EAF5EE]/60 border-b border-[#E6EBE7] flex items-center justify-center text-[#16834A]/50">
                                <svg class="w-10 h-10" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z" />
                                </svg>
                            </div>
                        @endif
                        <div class="p-4 sm:p-5 flex-1 flex flex-col justify-between min-w-0">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2 text-[11px] text-[#68756D] mb-2 font-mono-numeric">
                                    <span>{{ ($article->published_at ?? $article->created_at)->translatedFormat('d M Y') }}</span>
                                    <span>&bull;</span>
                                    <span class="text-[#16834A] font-semibold">{{ $article->category }}</span>
                                </div>
                                <h2 class="text-sm font-bold text-[#17251D] mb-2 leading-snug break-words">
                                    <a href="{{ route('public.news.show', $article->slug) }}" class="hover:text-[#16834A] transition">
                                        {{ $article->title }}
                                    </a>
                                </h2>
                                <p class="text-xs text-[#68756D] leading-relaxed line-clamp-3 break-words">
                                    {{ $article->excerpt }}
                                </p>
                            </div>
                            <div class="mt-4 pt-3 border-t border-[#E6EBE7] flex items-center justify-between text-xs">
                                <span class="text-[#68756D] text-[11px]">{{ $article->location_label ?? 'ZeroWaste Green' }}</span>
                                <a href="{{ route('public.news.show', $article->slug) }}" class="text-[#16834A] hover:text-[#105C38] font-semibold">
                                    Baca Selengkapnya &rarr;
                                </a>
                            </div>
                        </div>
                    </article>
                @empty
                    <div class="md:col-span-3 bg-white rounded-lg border border-[#E6EBE7] p-10 text-center text-xs text-[#68756D]">
                        Belum ada cerita atau berita pada kategori ini.
                    </div>
                @endforelse
            </div>

            @if ($articles->hasPages())
                <div class="mt-8">{{ $articles->links() }}</div>
            @endif
        </div>
    </section>

</x-public-layout>
