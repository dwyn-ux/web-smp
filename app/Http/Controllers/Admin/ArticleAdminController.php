<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\Tag;
use App\Services\AiService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ArticleAdminController extends Controller
{
    public function index()
    {
        $articles = Article::orderByPublishDate()->paginate(10);
        return view('admin.articles.index', compact('articles'));
    }

    public function create(AiService $ai)
    {
        $aiDefaultProvider = $ai->getSettings()['default_provider'] ?? 'gemini';
        $aiRefArticles = Article::where('published', true)
            ->orderByPublishDate()
            ->limit(100)
            ->get(['id', 'title']);

        return view('admin.articles.create', compact('aiDefaultProvider', 'aiRefArticles'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'title' => 'required|string|max:300',
            'excerpt' => 'nullable|string|max:500',
            'content' => 'required|string',
            'image' => 'nullable|image|max:10240',
            'tags' => 'nullable|string',
            'status' => 'nullable|in:published,draft',
            'published_at' => 'nullable|date',
        ]);

        $imagePath = null;
        if ($request->hasFile('image')) {
            $imagePath = $request->file('image')->store('articles', 'uploads');
        }

        $slug = Str::slug($request->title);
        $originalSlug = $slug;
        $counter = 1;
        while (Article::where('slug', $slug)->exists()) {
            $slug = $originalSlug . '-' . $counter++;
        }

        $isPublished = $request->input('status', 'published') === 'published';
        $publishedAt = $request->filled('published_at')
            ? Carbon::parse($request->input('published_at'))
            : ($isPublished ? now() : null);

        $payload = [
            'title' => $request->title,
            'slug' => $slug,
            'content' => $request->content,
            'image' => $imagePath,
            'published' => $isPublished,
        ];
        if (Article::hasPublishColumns()) {
            $payload['excerpt'] = $request->input('excerpt') ?: null;
            $payload['published_at'] = $publishedAt;
        }

        $article = Article::create($payload);

        $this->syncTags($article, (string) $request->input('tags', ''));

        $msg = $isPublished ? 'Artikel berhasil dipublikasikan.' : 'Artikel disimpan sebagai draft.';
        return redirect()->route('admin.articles.index')->with('success', $msg);
    }

    public function uploadImage(Request $request)
    {
        if ($request->hasFile('file')) {
            $path = $request->file('file')->store('articles/content', 'uploads');
            return response()->json(['location' => '/uploads/' . $path]);
        }

        return response()->json(['error' => 'File tidak ditemukan.'], 422);
    }

    public function generate(Request $request, AiService $ai)
    {
        $result = $ai->generateArticle([
            'provider' => $request->input('provider', 'openai'),
            'topic' => $request->input('topic', $request->input('prompt', '')),
            'tone' => $request->input('tone', 'informatif dan hangat'),
            'ref_text' => $request->input('ref_text', ''),
            'ref_artikel_id' => $request->input('ref_artikel_id', 0),
            'ref_file' => $request->file('ref_file'),
            'ref_foto' => $request->file('ref_foto', []),
            'custom_url' => $request->input('custom_url', $request->input('endpoint', '')),
            'custom_key' => $request->input('custom_key', $request->input('api_key', '')),
            'custom_model' => $request->input('custom_model', $request->input('model', '')),
        ]);

        if (! ($result['ok'] ?? false)) {
            return response()->json(['error' => $result['error'] ?? 'Gagal menghasilkan konten.'], $result['status'] ?? 500);
        }

        $article = $result['article'];

        return response()->json([
            'title' => $article['title'],
            'excerpt' => $article['excerpt'],
            'content' => $article['content'],
            'tags' => $article['tags'],
            'article' => $article,
            'warning' => $result['warning'] ?? null,
        ]);
    }

    public function edit($id, AiService $ai)
    {
        $article = Article::findOrFail($id);
        $aiDefaultProvider = $ai->getSettings()['default_provider'] ?? 'gemini';
        $aiRefArticles = Article::where('published', true)
            ->where('id', '!=', $article->id)
            ->orderByPublishDate()
            ->limit(100)
            ->get(['id', 'title']);

        return view('admin.articles.edit', compact('article', 'aiDefaultProvider', 'aiRefArticles'));
    }

    public function update(Request $request, $id)
    {
        $article = Article::findOrFail($id);

        $request->validate([
            'title' => 'required|string|max:300',
            'excerpt' => 'nullable|string|max:500',
            'content' => 'required|string',
            'image' => 'nullable|image|max:10240',
            'tags' => 'nullable|string',
            'status' => 'nullable|in:published,draft',
            'published_at' => 'nullable|date',
        ]);

        $imagePath = $article->image;
        if ($request->hasFile('image')) {
            $imagePath = $request->file('image')->store('articles', 'uploads');
        }

        $slug = Str::slug($request->title);
        if ($slug !== $article->slug) {
            $originalSlug = $slug;
            $counter = 1;
            while (Article::where('slug', $slug)->where('id', '!=', $article->id)->exists()) {
                $slug = $originalSlug . '-' . $counter++;
            }
        }

        $isPublished = $request->has('status')
            ? $request->input('status') === 'published'
            : (bool) $article->published;

        $publishedAt = $request->filled('published_at')
            ? Carbon::parse($request->input('published_at'))
            : ($isPublished ? ($article->published_at ?? $article->created_at ?? now()) : $article->published_at);

        $payload = [
            'title' => $request->title,
            'slug' => $slug,
            'content' => $request->content,
            'image' => $imagePath,
            'published' => $isPublished,
        ];
        if (Article::hasPublishColumns()) {
            $payload['excerpt'] = $request->input('excerpt') ?: null;
            $payload['published_at'] = $publishedAt;
        }

        $article->update($payload);

        $this->syncTags($article, (string) $request->input('tags', ''));

        return redirect()->route('admin.articles.index')->with('success', 'Artikel berhasil diperbarui.');
    }

    public function destroy($id)
    {
        Article::findOrFail($id)->delete();
        return back();
    }

    private function syncTags(Article $article, string $rawTags): void
    {
        $names = array_filter(array_map('trim', explode(',', $rawTags)));
        if (! $names) {
            $article->tags()->sync([]);
            return;
        }

        $tagIds = [];
        foreach (array_unique($names) as $name) {
            $tagIds[] = Tag::firstOrCreate(['name' => mb_substr($name, 0, 50)])->id;
        }
        $article->tags()->sync($tagIds);
    }
}
