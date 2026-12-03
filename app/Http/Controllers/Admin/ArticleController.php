<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Services\Audit\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ArticleController extends Controller
{
    public function index(Request $request): View
    {
        if (! $request->user()->isMasterAdmin()) {
            abort(403);
        }

        $query = Article::with('author')->latest('published_at')->latest();

        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('excerpt', 'like', "%{$search}%")
                    ->orWhere('location_label', 'like', "%{$search}%");
            });
        }

        if ($request->filled('category')) {
            $query->where('category', $request->input('category'));
        }

        if ($request->filled('status')) {
            $query->where('is_published', $request->input('status') === 'published');
        }

        $articles = $query->paginate(10)->withQueryString();
        $categories = ['Cerita Komunitas', 'Teknologi IoT', 'Edukasi Warga', 'Pengumuman'];

        return view('admin.articles.index', compact('articles', 'categories'));
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        if (! $user->isMasterAdmin()) {
            abort(403);
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', 'max:80'],
            'location_label' => ['nullable', 'string', 'max:120'],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'content' => ['required', 'string', 'min:10'],
            'cover_image' => ['nullable', 'image', 'max:2048'],
            'is_published' => ['nullable', 'boolean'],
        ]);

        $slug = $this->generateUniqueSlug($validated['title']);
        $coverPath = null;
        if ($request->hasFile('cover_image')) {
            $coverPath = $request->file('cover_image')->store('articles', 'public');
        }

        $isPublished = $request->boolean('is_published', true);
        $excerpt = ! empty($validated['excerpt'])
            ? $validated['excerpt']
            : Str::limit(strip_tags($validated['content']), 160);

        $article = Article::create([
            'title' => $validated['title'],
            'slug' => $slug,
            'category' => $validated['category'],
            'location_label' => $validated['location_label'] ?: 'ZeroWaste Green',
            'excerpt' => $excerpt,
            'content' => $validated['content'],
            'cover_image' => $coverPath,
            'author_id' => $user->id,
            'is_published' => $isPublished,
            'published_at' => $isPublished ? now() : null,
        ]);

        AuditService::record(
            action: 'ARTICLE_CREATED',
            description: "Cerita/berita '{$article->title}' ditambahkan oleh {$user->name}.",
            category: 'CONTENT_MANAGEMENT',
            entityType: 'Article',
            entityId: $article->id
        );

        return back()->with('success', "Cerita '{$article->title}' berhasil disimpan.");
    }

    public function update(Request $request, Article $article): RedirectResponse
    {
        $user = $request->user();
        if (! $user->isMasterAdmin()) {
            abort(403);
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', 'max:80'],
            'location_label' => ['nullable', 'string', 'max:120'],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'content' => ['required', 'string', 'min:10'],
            'cover_image' => ['nullable', 'image', 'max:2048'],
            'is_published' => ['nullable', 'boolean'],
        ]);

        $coverPath = $article->cover_image;
        if ($request->hasFile('cover_image')) {
            if ($coverPath && ! Str::startsWith($coverPath, ['http://', 'https://'])) {
                Storage::disk('public')->delete($coverPath);
            }
            $coverPath = $request->file('cover_image')->store('articles', 'public');
        }

        $isPublished = $request->boolean('is_published');
        $slug = $article->title !== $validated['title']
            ? $this->generateUniqueSlug($validated['title'], $article->id)
            : $article->slug;

        $excerpt = ! empty($validated['excerpt'])
            ? $validated['excerpt']
            : Str::limit(strip_tags($validated['content']), 160);

        $article->update([
            'title' => $validated['title'],
            'slug' => $slug,
            'category' => $validated['category'],
            'location_label' => $validated['location_label'] ?: 'ZeroWaste Green',
            'excerpt' => $excerpt,
            'content' => $validated['content'],
            'cover_image' => $coverPath,
            'is_published' => $isPublished,
            'published_at' => $isPublished ? ($article->published_at ?? now()) : null,
        ]);

        AuditService::record(
            action: 'ARTICLE_UPDATED',
            description: "Cerita/berita '{$article->title}' diperbarui oleh {$user->name}.",
            category: 'CONTENT_MANAGEMENT',
            entityType: 'Article',
            entityId: $article->id
        );

        return back()->with('success', "Cerita '{$article->title}' berhasil diperbarui.");
    }

    public function destroy(Request $request, Article $article): RedirectResponse
    {
        $user = $request->user();
        if (! $user->isMasterAdmin()) {
            abort(403);
        }

        $title = $article->title;
        if ($article->cover_image && ! Str::startsWith($article->cover_image, ['http://', 'https://'])) {
            Storage::disk('public')->delete($article->cover_image);
        }

        $article->delete();

        AuditService::record(
            action: 'ARTICLE_DELETED',
            description: "Cerita/berita '{$title}' dihapus oleh {$user->name}.",
            category: 'CONTENT_MANAGEMENT'
        );

        return back()->with('success', "Cerita '{$title}' berhasil dihapus.");
    }

    private function generateUniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title) ?: 'cerita-komposter';
        $slug = $base;
        $counter = 2;

        while (
            Article::where('slug', $slug)
                ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }
}
