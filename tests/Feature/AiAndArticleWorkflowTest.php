<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiAndArticleWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_and_save_ai_model_settings(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('admin.ai.index'))
            ->assertOk()
            ->assertSee('Model AI per Provider');

        $response = $this->actingAs($user)->post(route('admin.ai.update'), [
            'action' => 'simpan',
            'model_openai' => 'gpt-4o-mini',
            'model_deepseek' => 'deepseek-chat',
            'model_openrouter' => 'muse-ember-1.1-free',
            'model_gemini' => 'gemini-2.5-flash',
            'default_provider' => 'gemini',
            'fallback' => "particle-ai/particle-1:free\ngoogle/gemma-4-31b-it:free",
        ]);

        $response->assertRedirect(route('admin.ai.index'));
        $this->assertSame('meta/muse-ember-1.1:free', Setting::get('ai_openrouter_model'));
        $this->assertSame('gemini', Setting::get('ai_default_provider'));
    }

    public function test_admin_can_store_article_with_excerpt_backdate_draft_and_tags(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('admin.articles.store'), [
            'title' => 'Kegiatan Lomba Tahfidz',
            'excerpt' => 'Ringkasan lomba tahfidz tingkat SMP.',
            'content' => '<p>Acara berlangsung meriah.</p>',
            'published_at' => '2026-11-10T08:30',
            'status' => 'draft',
            'tags' => 'Tahfidz, Prestasi',
        ]);

        $response->assertRedirect(route('admin.articles.index'));

        $article = Article::where('title', 'Kegiatan Lomba Tahfidz')->firstOrFail();
        $this->assertFalse($article->published);
        $this->assertSame('Ringkasan lomba tahfidz tingkat SMP.', $article->excerpt);
        $this->assertSame('2026-11-10 08:30', $article->published_at->format('Y-m-d H:i'));
        $this->assertEqualsCanonicalizing(['Tahfidz', 'Prestasi'], $article->tags->pluck('name')->all());
    }

    public function test_ai_article_generator_supports_reference_text_and_returns_structured_article(): void
    {
        $user = User::factory()->create();
        config(['services.openai.key' => 'test-openai-key']);

        Http::fake([
            'api.openai.com/*' => Http::response([
                'choices' => [[
                    'message' => [
                        'content' => json_encode([
                            'judul' => 'Wisuda Tahfidz SMP',
                            'ringkasan' => 'Sebanyak 50 siswa mengikuti wisuda tahfidz.',
                            'isi' => '<p>Sebanyak 50 siswa mengikuti wisuda tahfidz di aula sekolah.</p>',
                            'tags' => 'Tahfidz, Sekolah',
                        ]),
                    ],
                    'finish_reason' => 'stop',
                ]],
            ], 200),
        ]);

        $response = $this->actingAs($user)->post(route('admin.articles.generate'), [
            'provider' => 'openai',
            'topic' => '',
            'tone' => 'informatif dan hangat',
            'ref_text' => 'Wisuda tahfidz diikuti 50 siswa di aula sekolah.',
        ]);

        $response->assertOk()
            ->assertJsonPath('article.title', 'Wisuda Tahfidz SMP')
            ->assertJsonPath('article.excerpt', 'Sebanyak 50 siswa mengikuti wisuda tahfidz.')
            ->assertJsonPath('article.tags', 'Tahfidz, Sekolah');
    }
}
