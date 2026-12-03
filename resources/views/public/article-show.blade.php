<x-public-layout :title="$article->title . ' — Smart Green Composter'">

    <section class="bg-white py-8 sm:py-12 border-b border-[#E6EBE7]">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex flex-wrap items-center gap-2 text-xs text-[#68756D] mb-4 sm:mb-6">
                <a href="{{ route('public.home') }}" class="hover:text-[#16834A]">Beranda</a>
                <span>/</span>
                <a href="{{ route('public.news') }}" class="hover:text-[#16834A]">Berita &amp; Cerita</a>
                <span>/</span>
                <span class="text-[#17251D] font-medium truncate">{{ $article->category }}</span>
            </div>

            <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-[#16834A] mb-2">
                {{ $article->category }}
            </p>
            <h1 class="text-2xl sm:text-4xl font-extrabold text-[#17251D] tracking-tight leading-tight break-words">
                {{ $article->title }}
            </h1>

            <div class="mt-4 flex flex-wrap items-center gap-3 text-xs text-[#68756D]">
                <span class="font-mono-numeric">{{ ($article->published_at ?? $article->created_at)->translatedFormat('d F Y') }}</span>
                <span>&bull;</span>
                <span>{{ $article->location_label ?? 'ZeroWaste Green' }}</span>
                @if ($article->author)
                    <span>&bull;</span>
                    <span>Oleh {{ $article->author->name }}</span>
                @endif
            </div>
        </div>
    </section>

    <section class="py-8 sm:py-12 bg-[#F7F9F7]">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8">
            <article class="bg-white rounded-lg border border-[#E6EBE7] overflow-hidden">
                @if ($article->cover_url)
                    <img src="{{ $article->cover_url }}" alt="{{ $article->title }}" class="w-full max-h-[260px] sm:max-h-[420px] object-cover border-b border-[#E6EBE7]">
                @endif

                <div class="p-4 sm:p-8 space-y-4 text-sm text-[#17251D] leading-relaxed break-words">
                    @if ($article->excerpt)
                        <p class="text-sm sm:text-base font-medium text-[#68756D] pb-4 border-b border-[#E6EBE7] break-words">
                            {{ $article->excerpt }}
                        </p>
                    @endif

                    <div class="space-y-4 break-words">
                        {!! nl2br(e($article->content)) !!}
                    </div>
                </div>
            </article>

            <div class="mt-6">
                <a href="{{ route('public.news') }}" class="inline-flex items-center gap-1.5 text-xs font-semibold text-[#16834A] hover:text-[#105C38]">
                    &larr; Kembali ke Semua Berita &amp; Cerita
                </a>
            </div>

            @if ($relatedArticles->isNotEmpty())
                <div class="mt-12 pt-8 border-t border-[#E6EBE7]">
                    <h2 class="text-sm font-bold text-[#17251D] mb-4">Cerita Lainnya</h2>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        @foreach ($relatedArticles as $rel)
                            <a href="{{ route('public.news.show', $rel->slug) }}" class="bg-white rounded-lg border border-[#E6EBE7] p-4 hover:border-[#16834A]/50 transition block">
                                <div class="text-[10px] font-semibold text-[#16834A] mb-1">{{ $rel->category }}</div>
                                <div class="text-xs font-bold text-[#17251D] leading-snug line-clamp-2">{{ $rel->title }}</div>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </section>

</x-public-layout>
