<?php

namespace App\Http\Controllers;

use App\Models\Article;

class ArticleController extends Controller
{
    public function index()
    {
        $articles = Article::where('published', true)
            ->orderByRaw('COALESCE(published_at, created_at) DESC')
            ->latest('id')
            ->paginate(9);
        return view('artikel.index', compact('articles'));
    }

    public function show($slug)
    {
        $article = Article::where('slug', $slug)->firstOrFail();
        return view('artikel.show', compact('article'));
    }
}
