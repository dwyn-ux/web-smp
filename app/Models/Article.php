<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class Article extends Model
{
    protected $fillable = ['title', 'slug', 'excerpt', 'content', 'image', 'published', 'published_at'];

    protected $casts = [
        'published' => 'boolean',
        'published_at' => 'datetime',
    ];

    public function tags()
    {
        return $this->belongsToMany(Tag::class);
    }

    public static function hasPublishColumns(): bool
    {
        try {
            if (Cache::get('articles.has_publish_columns') === true) {
                return true;
            }

            if (! Schema::hasColumn('articles', 'published_at')) {
                Schema::table('articles', function (Blueprint $table) {
                    if (! Schema::hasColumn('articles', 'excerpt')) {
                        $table->text('excerpt')->nullable()->after('slug');
                    }
                    if (! Schema::hasColumn('articles', 'published_at')) {
                        $table->timestamp('published_at')->nullable()->after('published');
                    }
                });
            }

            if (Schema::hasColumn('articles', 'published_at')) {
                Cache::forever('articles.has_publish_columns', true);
                return true;
            }
        } catch (\Throwable) {
            return false;
        }

        return false;
    }

    public function scopeOrderByPublishDate(Builder $query): Builder
    {
        if (static::hasPublishColumns()) {
            return $query->orderByRaw('COALESCE(published_at, created_at) DESC')->latest('id');
        }

        return $query->latest('id');
    }

    public function getImageUrlAttribute()
    {
        $path = trim(str_replace('\\', '/', $this->image ?? ''), '/');

        if (! $path) {
            return null;
        }

        if (Str::startsWith($path, ['http://', 'https://'])) {
            return $path;
        }

        // Bersihkan prefix storage/ (legacy) atau uploads/
        foreach (['storage/', 'uploads/'] as $prefix) {
            if (Str::startsWith($path, $prefix)) {
                $path = Str::after($path, $prefix);
                break;
            }
        }

        return asset('uploads/' . $path);
    }
}
