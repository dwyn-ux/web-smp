<?php

namespace App\Services;

use App\Models\Article;
use App\Models\Setting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AiService
{
    public function providers(): array
    {
        return [
            'openai' => [
                'label' => 'OpenAI',
                'key_env' => 'OPENAI_API_KEY',
                'model_env' => 'OPENAI_MODEL',
                'model_bawaan' => 'gpt-4.1-mini',
                'url' => rtrim((string) config('services.openai.base_uri', 'https://api.openai.com'), '/') . '/v1/chat/completions',
            ],
            'deepseek' => [
                'label' => 'DeepSeek',
                'key_env' => 'DEEPSEEK_API_KEY',
                'model_env' => 'DEEPSEEK_MODEL',
                'model_bawaan' => 'deepseek-chat',
                'url' => rtrim((string) config('services.deepseek.base_uri', 'https://api.deepseek.com'), '/') . '/chat/completions',
            ],
            'openrouter' => [
                'label' => 'OpenRouter',
                'key_env' => 'OPENROUTER_API_KEY',
                'model_env' => 'OPENROUTER_MODEL',
                'model_bawaan' => 'particle-ai/particle-1:free',
                'url' => rtrim((string) config('services.openrouter.base_uri', 'https://openrouter.ai/api'), '/') . '/v1/chat/completions',
            ],
            'gemini' => [
                'label' => 'Gemini',
                'key_env' => 'GEMINI_API_KEY',
                'model_env' => 'GEMINI_MODEL',
                'model_bawaan' => 'gemini-2.5-flash',
                'url' => rtrim((string) config('services.gemini.base_uri', 'https://generativelanguage.googleapis.com'), '/') . '/v1beta/models/',
            ],
        ];
    }

    public function defaultFallbacks(): array
    {
        return [
            'particle-ai/particle-1:free',
            'nvidia/nemotron-3.5-lightning:free',
            'google/gemma-4-31b-it:free',
            'google/gemma-4-26b-a4b-it:free',
        ];
    }

    public function sanitizeModel(string $model): string
    {
        $model = trim($model);
        if ($model === '' || mb_strlen($model) > 100 || ! preg_match('/^[A-Za-z0-9._\-:\/]+$/', $model)) {
            return '';
        }

        return $model;
    }

    public function canonicalModel(string $model): string
    {
        $aliases = [
            'muse-ember-1.1-free' => 'meta/muse-ember-1.1:free',
            'muse-ember-free' => 'meta/muse-ember-1.1:free',
            'muse-ember-1.1' => 'meta/muse-ember-1.1:free',
            'opencode/muse-ember-1.1-free' => 'meta/muse-ember-1.1:free',
            'opencode/muse-ember-1.1' => 'meta/muse-ember-1.1:free',
            'meta/muse-ember-1.1' => 'meta/muse-ember-1.1:free',
        ];

        return $aliases[strtolower(trim($model))] ?? $model;
    }

    public function openRouterModels(string $primary, array $fallback): array
    {
        $list = [];
        foreach (array_merge([$primary], $fallback) as $model) {
            $m = $this->sanitizeModel($this->canonicalModel((string) $model));
            if ($m !== '' && ! in_array($m, $list, true)) {
                $list[] = $m;
            }
            if (count($list) >= 3) {
                break;
            }
        }

        return $list;
    }

    public function parseFallbacks(string $raw): array
    {
        $list = [];
        foreach (preg_split('/\r?\n/', $raw) ?: [] as $line) {
            $m = $this->sanitizeModel($this->canonicalModel($line));
            if ($m !== '' && ! in_array($m, $list, true)) {
                $list[] = $m;
            }
        }

        return array_slice($list, 0, 10);
    }

    public function getSettings(): array
    {
        $models = [];
        $sumber = [];
        $adminModels = [];

        foreach ($this->providers() as $code => $meta) {
            $admin = $this->sanitizeModel($this->canonicalModel((string) Setting::get("ai_{$code}_model", '')));
            $adminModels[$code] = $admin;
            $envRaw = (string) env($meta['model_env'], config("services.{$code}.model", ''));
            $env = $this->sanitizeModel($this->canonicalModel($envRaw));

            if ($admin !== '') {
                $models[$code] = $admin;
                $sumber[$code] = 'admin';
            } elseif ($env !== '') {
                $models[$code] = $env;
                $sumber[$code] = 'env';
            } else {
                $models[$code] = $meta['model_bawaan'];
                $sumber[$code] = 'bawaan';
            }
        }

        if ($models['openrouter'] === 'minimax/minimax-m3:free') {
            $models['openrouter'] = 'particle-ai/particle-1:free';
        }

        $defaultProvider = (string) Setting::get('ai_default_provider', 'openrouter');
        if (! isset($this->providers()[$defaultProvider])) {
            $defaultProvider = 'openrouter';
        }

        $fallbackRaw = trim((string) Setting::get('ai_openrouter_fallbacks', ''));
        $fallback = $fallbackRaw !== '' ? $this->parseFallbacks($fallbackRaw) : $this->defaultFallbacks();

        return [
            'models' => $models,
            'admin_models' => $adminModels,
            'sumber' => $sumber,
            'default_provider' => $defaultProvider,
            'fallback' => $fallback,
        ];
    }

    public function keyConfigured(string $provider): bool
    {
        return trim((string) config("services.{$provider}.key", '')) !== '';
    }

    public function saveSettings(array $input): array
    {
        $errors = [];
        $rows = [];

        foreach ($this->providers() as $code => $meta) {
            $raw = $this->canonicalModel(trim((string) ($input['model_' . $code] ?? '')));
            if ($raw !== '' && $this->sanitizeModel($raw) === '') {
                $errors[] = 'Model ' . $meta['label'] . ' tidak valid (maks 100 karakter, hanya huruf, angka, dan tanda ._-/:).';
                continue;
            }
            $rows["ai_{$code}_model"] = $raw;
        }

        $defaultProvider = (string) ($input['default_provider'] ?? '');
        if (! isset($this->providers()[$defaultProvider])) {
            $errors[] = 'Provider bawaan tidak dikenal.';
            $defaultProvider = 'openrouter';
        }
        $rows['ai_default_provider'] = $defaultProvider;

        $fallbackRaw = (string) ($input['fallback'] ?? '');
        $fallback = $this->parseFallbacks($fallbackRaw);
        $lineCount = count(array_filter(array_map('trim', preg_split('/\r?\n/', $fallbackRaw) ?: [])));
        if ($lineCount > count($fallback)) {
            $errors[] = 'Sebagian baris fallback OpenRouter tidak valid dan dilewati (maks 100 karakter per baris).';
        }
        $rows['ai_openrouter_fallbacks'] = implode("\n", $fallback);

        if ($errors) {
            return $errors;
        }

        foreach ($rows as $key => $value) {
            Setting::set($key, $value);
        }

        return [];
    }

    public function testOne(string $provider, string $model, array $fallback = []): array
    {
        $meta = $this->providers()[$provider] ?? null;
        $base = [
            'provider' => $provider,
            'label' => $meta['label'] ?? ucfirst($provider),
            'model' => $model,
            'ok' => false,
            'http' => 0,
            'durasi_ms' => 0,
            'model_terjawab' => '',
            'pesan' => '',
        ];

        if ($meta === null) {
            $base['pesan'] = 'Provider tidak dikenal.';
            return $base;
        }

        $model = $this->sanitizeModel($this->canonicalModel($model)) ?: $meta['model_bawaan'];
        $base['model'] = $model;

        $key = trim((string) config("services.{$provider}.key", ''));
        if ($key === '') {
            $base['pesan'] = 'API key belum diatur. Isi ' . $meta['key_env'] . ' di file .env server, lalu tes lagi.';
            return $base;
        }

        $prompt = 'Balas hanya dengan kata: OK';
        $headers = ['Content-Type' => 'application/json'];
        if ($provider === 'gemini') {
            $url = $meta['url'] . rawurlencode($model) . ':generateContent';
            $payload = [
                'contents' => [['parts' => [['text' => $prompt]]]],
                'generationConfig' => ['temperature' => 0, 'maxOutputTokens' => 256],
            ];
            $headers['x-goog-api-key'] = $key;
        } else {
            $url = $meta['url'];
            $payload = [
                'model' => $model,
                'messages' => [['role' => 'user', 'content' => $prompt]],
                'temperature' => 0,
                'max_tokens' => 512,
            ];
            $headers['Authorization'] = 'Bearer ' . $key;
            if ($provider === 'openrouter') {
                $headers['HTTP-Referer'] = url('/');
                $headers['X-Title'] = config('app.name', 'Web SMP');
                $payload['models'] = $this->openRouterModels($model, $fallback);
                unset($payload['model']);
            }
        }

        $start = microtime(true);
        try {
            $response = Http::withHeaders($headers)->timeout(30)->connectTimeout(10)->post($url, $payload);
            $status = $response->status();
            $raw = $response->body();
            $curlError = '';
        } catch (\Throwable $e) {
            $status = 0;
            $raw = '';
            $curlError = $e->getMessage();
        }
        $base['durasi_ms'] = (int) round((microtime(true) - $start) * 1000);
        $base['http'] = $status;

        if ($curlError !== '' || $status < 200 || $status >= 300) {
            $errObj = $raw !== '' ? json_decode($raw, true) : null;
            $detail = $errObj['error']['message'] ?? (is_string($errObj['error'] ?? null) ? $errObj['error'] : '');
            $base['pesan'] = $curlError !== ''
                ? 'Tidak bisa menghubungi server provider: ' . $curlError
                : 'Provider menolak permintaan (HTTP ' . $status . '). ' . ($detail !== '' ? $detail : 'Periksa API key dan nama model.');
            if ($provider === 'openrouter' && $status === 404) {
                $base['pesan'] .= ' Untuk model free, pastikan slug persis dari katalog OpenRouter (contoh: meta/muse-ember-1.1:free) dan akun OpenRouter mengizinkan routing model free pada pengaturan data/provider akun tersebut.';
            }
            if ($provider === 'openrouter' && $status === 429) {
                $base['pesan'] .= ' Kuota free OpenRouter sedang penuh atau rate limit tercapai. Tunggu sebentar lalu tes lagi, atau tambahkan fallback lain.';
            }
            return $base;
        }

        $json = json_decode($raw, true);
        [$text, $reasoningText, , $modelUsed] = $this->extractResponse($json, $provider);
        $base['model_terjawab'] = $modelUsed !== '' ? $modelUsed : $model;

        $text = trim((string) preg_replace('/<think>[\s\S]*?<\/think>/i', '', $text));
        $base['ok'] = $text !== '';
        if ($base['ok']) {
            $base['pesan'] = 'Terhubung. Jawaban model: "' . mb_substr($text, 0, 120) . '"';
        } elseif ($reasoningText !== '') {
            $base['pesan'] = 'Terhubung, tetapi jawaban akhir kosong (' . strlen($reasoningText) . ' karakter reasoning terpakai). Token kemungkinan habis untuk berpikir sebelum menjawab. Coba tes lagi.';
        } else {
            $base['pesan'] = 'Terhubung, tetapi jawaban model kosong. Kemungkinan token habis untuk reasoning sebelum menjawab. Coba tes lagi.';
        }

        return $base;
    }

    /**
     * @return array{ok: bool, status?: int, error?: string, article?: array, warning?: string}
     */
    public function generateArticle(array $input): array
    {
        $provider = trim((string) ($input['provider'] ?? ''));
        $topic = trim((string) ($input['topic'] ?? ''));
        $tone = trim((string) ($input['tone'] ?? 'informatif dan hangat'));
        $customUrl = trim((string) ($input['custom_url'] ?? ''));
        $customKey = trim((string) ($input['custom_key'] ?? ''));
        $customModel = trim((string) ($input['custom_model'] ?? ''));

        $validProviders = ['openai', 'gemini', 'deepseek', 'openrouter', 'custom'];
        if (! in_array($provider, $validProviders, true)) {
            return ['ok' => false, 'status' => 422, 'error' => 'Provider wajib dipilih.'];
        }

        if ($provider === 'custom') {
            if ($customUrl === '' || $customKey === '') {
                return ['ok' => false, 'status' => 422, 'error' => 'Custom endpoint wajib diisi URL dan API key.'];
            }
            if (! filter_var($customUrl, FILTER_VALIDATE_URL) || ! str_starts_with(strtolower($customUrl), 'https://')) {
                return ['ok' => false, 'status' => 422, 'error' => 'Custom URL harus HTTPS yang valid.'];
            }
            $host = strtolower((string) parse_url($customUrl, PHP_URL_HOST));
            if ($host === '' || in_array($host, ['localhost', '127.0.0.1', '[::1]'], true)) {
                return ['ok' => false, 'status' => 422, 'error' => 'Custom URL tidak diizinkan (host lokal).'];
            }
            $resolved = gethostbyname($host);
            if (filter_var($resolved, FILTER_VALIDATE_IP)) {
                $isPrivate = ! filter_var($resolved, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
                if ($isPrivate || str_starts_with($resolved, '169.254.')) {
                    return ['ok' => false, 'status' => 422, 'error' => 'Custom URL menunjuk ke jaringan internal.'];
                }
            }
            if (strlen($customUrl) > 500 || strlen($customModel) > 100) {
                return ['ok' => false, 'status' => 422, 'error' => 'Custom endpoint terlalu panjang.'];
            }
        }

        // Bahan referensi
        $refSections = [];
        $refImages = [];

        $refText = trim(strip_tags((string) ($input['ref_text'] ?? '')));
        if ($refText !== '') {
            $refSections[] = "Fakta dan catatan dari admin:\n" . $refText;
        }

        $refArticleId = (int) ($input['ref_artikel_id'] ?? 0);
        if ($refArticleId > 0) {
            $refArticle = Article::find($refArticleId);
            if ($refArticle) {
                $refSections[] = "Artikel referensi terpilih:\nJudul: {$refArticle->title}"
                    . "\nRingkasan: " . ($refArticle->excerpt ?? '')
                    . "\nIsi:\n" . trim(strip_tags((string) $refArticle->content));
            }
        }

        $refFile = $input['ref_file'] ?? null;
        if ($refFile instanceof UploadedFile && $refFile->isValid()) {
            $ext = strtolower($refFile->getClientOriginalExtension());
            if (! in_array($ext, ['txt', 'md'], true) || $refFile->getSize() > 1048576) {
                return ['ok' => false, 'status' => 422, 'error' => 'File referensi teks harus .txt atau .md (maks 1 MB).'];
            }
            $fileText = trim(strip_tags((string) file_get_contents($refFile->getRealPath())));
            if ($fileText !== '') {
                $refSections[] = 'File referensi ' . $refFile->getClientOriginalName() . ":\n" . $fileText;
            }
        }

        $refPhotos = $input['ref_foto'] ?? [];
        if ($refPhotos instanceof UploadedFile) {
            $refPhotos = [$refPhotos];
        }
        if (is_array($refPhotos) && count($refPhotos) > 3) {
            return ['ok' => false, 'status' => 422, 'error' => 'Foto referensi maksimal 3 file.'];
        }
        foreach ((array) $refPhotos as $photo) {
            if (! $photo instanceof UploadedFile || ! $photo->isValid()) {
                continue;
            }
            $mime = (string) $photo->getMimeType();
            if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) || $photo->getSize() > 5242880) {
                return ['ok' => false, 'status' => 422, 'error' => 'Foto referensi harus JPG/PNG/WebP maksimal 5 MB.'];
            }
            $encoded = $this->encodeResizedImage($photo->getRealPath(), $mime);
            if ($encoded !== null) {
                $refImages[] = $encoded;
            }
        }

        if ($topic === '' && ! $refSections && ! $refImages) {
            return ['ok' => false, 'status' => 422, 'error' => 'Topik wajib diisi, atau sertakan bahan referensi.'];
        }
        if ($topic === '') {
            $topic = 'artikel berdasarkan bahan referensi yang terlampir';
        }

        $refContext = '';
        $refBudget = 12000;
        foreach ($refSections as $section) {
            if ($refBudget <= 0) {
                break;
            }
            $part = mb_substr($section, 0, $refBudget);
            $refContext .= ($refContext !== '' ? "\n\n" : '') . $part;
            $refBudget -= mb_strlen($part);
        }

        $settings = $this->getSettings();
        $providers = $this->providers();

        if ($provider === 'custom') {
            $cfg = ['key' => $customKey, 'model' => $customModel ?: 'gpt-4.1-mini', 'url' => substr($customUrl, 0, 500)];
        } else {
            $cfg = [
                'key' => (string) config("services.{$provider}.key", ''),
                'model' => $settings['models'][$provider] ?? $providers[$provider]['model_bawaan'],
                'url' => $providers[$provider]['url'],
            ];
        }

        if (trim($cfg['key']) === '') {
            return ['ok' => false, 'status' => 422, 'error' => 'API key ' . ucfirst($provider) . ' belum diatur.'];
        }

        $prompt = "Tulis artikel berbahasa Indonesia untuk website sekolah tentang: {$topic}. "
            . "Nada: {$tone}. Keluarkan HANYA JSON valid dengan properti judul, ringkasan, isi, dan tags (3-5 tag dipisah koma). "
            . "Isi memakai HTML sederhana (p, h2, h3, ul, li, strong), faktual, ramah, 700-1000 kata, "
            . "tanpa markdown fence. JANGAN sertakan penjelasan, analisis, atau teks apapun di luar JSON.";

        if ($refContext !== '' || $refImages) {
            $prompt .= "\n\nBAHAN REFERENSI RESMI untuk artikel ini. Gunakan fakta HANYA dari bahan ini"
                . ($refImages ? ' dan dari foto yang terlampir' : '')
                . ". Jangan mengarang tanggal, nama orang, jumlah peserta, juara, skor, atau kutipan yang tidak ada di bahan. "
                . "Bila informasi kurang, tulis secara umum tanpa membuat detail baru.\n---\n"
                . $refContext
                . "\n---";
        }

        $imagesSkipped = 0;
        $headers = ['Content-Type' => 'application/json'];

        if ($provider === 'gemini') {
            $url = $cfg['url'] . rawurlencode($cfg['model']) . ':generateContent';
            $parts = [['text' => $prompt]];
            foreach ($refImages as $img) {
                $parts[] = ['inline_data' => ['mime_type' => $img['mime'], 'data' => $img['data']]];
            }
            $payload = [
                'contents' => [['parts' => $parts]],
                'generationConfig' => ['responseMimeType' => 'application/json', 'maxOutputTokens' => 8192],
            ];
            $headers['x-goog-api-key'] = $cfg['key'];
        } else {
            $url = $cfg['url'];
            $payload = [
                'model' => $cfg['model'],
                'messages' => [
                    ['role' => 'system', 'content' => 'Anda adalah editor artikel sekolah yang teliti. Jawab HANYA dalam format JSON valid. Jangan sertakan teks penjelasan, analisis, atau reasoning apapun. Langsung mulai dengan karakter { dan tutup dengan }.'],
                    ['role' => 'user', 'content' => $prompt],
                ],
                'temperature' => 0.7,
                'max_tokens' => $provider === 'openrouter' ? 12000 : 8000,
            ];
            $headers['Authorization'] = 'Bearer ' . $cfg['key'];

            if ($refImages && in_array($provider, ['openai', 'openrouter'], true)) {
                $contentParts = [['type' => 'text', 'text' => $prompt]];
                foreach ($refImages as $img) {
                    $contentParts[] = [
                        'type' => 'image_url',
                        'image_url' => ['url' => 'data:' . $img['mime'] . ';base64,' . $img['data']],
                    ];
                }
                $payload['messages'][1]['content'] = $contentParts;
            } elseif ($refImages) {
                $imagesSkipped = count($refImages);
            }

            if ($provider === 'openrouter') {
                $headers['HTTP-Referer'] = url('/');
                $headers['X-Title'] = config('app.name', 'Web SMP');
                $payload['models'] = $this->openRouterModels($cfg['model'], $settings['fallback']);
                unset($payload['model']);
            }
        }

        $retryPayload = $payload;
        if ($provider === 'gemini') {
            $retryPayload['generationConfig']['maxOutputTokens'] = 16384;
            $retryPayload['contents'][0]['parts'][0]['text'] = $prompt
                . ' Ringkas isi artikel 500 sampai 700 kata agar JSON selesai utuh dalam jatah token.';
        } else {
            $retryPayload['max_tokens'] = $provider === 'openrouter' ? 20000 : 16000;
            $lastIdx = count($retryPayload['messages']) - 1;
            $retryText = $prompt
                . ' Jawab langsung dengan JSON diawali { tanpa teks reasoning pada jawaban akhir.'
                . ' Ringkas isi artikel 500 sampai 700 kata agar JSON selesai utuh dalam jatah token.';
            if (is_array($retryPayload['messages'][$lastIdx]['content'] ?? null)) {
                foreach ($retryPayload['messages'][$lastIdx]['content'] as $pi => $part) {
                    if (($part['type'] ?? '') === 'text') {
                        $retryPayload['messages'][$lastIdx]['content'][$pi]['text'] = $retryText;
                        break;
                    }
                }
            } else {
                $retryPayload['messages'][$lastIdx]['content'] = $retryText;
            }
            if ($provider === 'openrouter') {
                $retryPayload['reasoning'] = ['effort' => 'low'];
                $retryPayload['response_format'] = ['type' => 'json_object'];
            }
        }

        $article = null;
        $lastDiag = '';
        foreach ([$payload, $retryPayload] as $attemptIdx => $attemptPayload) {
            try {
                $response = Http::withHeaders($headers)->timeout(120)->connectTimeout(15)->post($url, $attemptPayload);
                $status = $response->status();
                $raw = $response->body();
                $curlError = '';
            } catch (\Throwable $e) {
                $status = 0;
                $raw = '';
                $curlError = $e->getMessage();
            }

            if ($curlError !== '' || $status < 200 || $status >= 300) {
                $errObj = $raw !== '' ? json_decode($raw, true) : null;
                $detail = $errObj['error']['message'] ?? (is_string($errObj['error'] ?? null) ? $errObj['error'] : '');
                return [
                    'ok' => false,
                    'status' => 502,
                    'error' => 'Permintaan AI gagal' . ($curlError ? ': ' . $curlError : ($detail ? ': ' . $detail : '. Periksa API key/model (HTTP ' . $status . ').')),
                ];
            }

            $json = json_decode($raw, true);
            [$text, $reasoningText, $finish, $modelUsed] = $this->extractResponse($json, $provider);
            $parsed = $this->parseArticleJson($text, $topic);

            $lastDiag = sprintf(
                'HTTP %d, finish=%s, model=%s, jawaban=%d karakter, reasoning=%d karakter',
                $status,
                $finish !== '' ? $finish : '-',
                $modelUsed !== '' ? $modelUsed : $cfg['model'],
                strlen($text),
                strlen($reasoningText)
            );
            Log::info('[ai-generate] percobaan=' . ($attemptIdx + 1) . ' provider=' . $provider . ' ' . $lastDiag);

            if (is_array($parsed) && ! empty($parsed['isi'])) {
                $article = $parsed;
                break;
            }
        }

        if (! is_array($article) || empty($article['isi'])) {
            return [
                'ok' => false,
                'status' => 502,
                'error' => 'Format jawaban AI tidak valid setelah 2 percobaan (' . $lastDiag . '). '
                    . 'Biasanya jawaban kosong atau JSON terpotong karena token habis untuk reasoning. '
                    . 'Coba lagi, persingkat topik, atau ganti model di /admin/ai.',
            ];
        }

        $result = [
            'ok' => true,
            'article' => [
                'title' => trim(strip_tags((string) ($article['judul'] ?: $topic))),
                'excerpt' => trim(strip_tags((string) ($article['ringkasan'] ?? ''))),
                'content' => (string) $article['isi'],
                'tags' => trim(strip_tags((string) ($article['tags'] ?? ''))),
            ],
        ];
        if ($imagesSkipped > 0) {
            $result['warning'] = $imagesSkipped . ' foto referensi tidak dikirim karena provider ' . $provider
                . ' tidak memakai input gambar pada pengaturan ini. Gunakan OpenRouter, OpenAI, atau Gemini untuk foto.';
        }

        return $result;
    }

    private function extractResponse($response, string $provider): array
    {
        if (! is_array($response)) {
            return ['', '', '', ''];
        }
        if ($provider === 'gemini') {
            return [
                (string) ($response['candidates'][0]['content']['parts'][0]['text'] ?? ''),
                '',
                (string) ($response['candidates'][0]['finishReason'] ?? ''),
                (string) ($response['modelVersion'] ?? ''),
            ];
        }

        $choice = $response['choices'][0] ?? [];
        $msg = $choice['message'] ?? [];
        $content = $msg['content'] ?? '';
        if (is_array($content)) {
            $parts = [];
            foreach ($content as $part) {
                if (is_array($part)) {
                    $parts[] = (string) ($part['text'] ?? $part['content'] ?? '');
                }
            }
            $content = implode('', $parts);
        }

        $reasoning = is_string($msg['reasoning'] ?? null) ? $msg['reasoning'] : '';
        foreach (($msg['reasoning_details'] ?? []) as $detail) {
            if (is_array($detail) && isset($detail['text'])) {
                $reasoning .= (string) $detail['text'];
            }
        }

        return [
            (string) $content,
            $reasoning,
            (string) ($choice['finish_reason'] ?? ''),
            (string) ($choice['model'] ?? $response['model'] ?? ''),
        ];
    }

    private function encodeResizedImage(string $path, string $mime): ?array
    {
        if (! function_exists('imagecreatefromstring')) {
            return ['mime' => $mime, 'data' => base64_encode((string) file_get_contents($path))];
        }
        $raw = @file_get_contents($path);
        $src = $raw !== false ? @imagecreatefromstring($raw) : false;
        if (! $src) {
            return null;
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $max = 1024;
        if ($w > $max || $h > $max) {
            $scale = min($max / $w, $max / $h);
            $nw = max(1, (int) round($w * $scale));
            $nh = max(1, (int) round($h * $scale));
            $dst = imagecreatetruecolor($nw, $nh);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
            imagedestroy($src);
            $src = $dst;
        }
        ob_start();
        imagejpeg($src, null, 82);
        $jpeg = (string) ob_get_clean();
        imagedestroy($src);

        return $jpeg !== '' ? ['mime' => 'image/jpeg', 'data' => base64_encode($jpeg)] : null;
    }

    private function looksLikeAiReasoning(string $text): bool
    {
        if (str_contains($text, '"judul"') || str_starts_with(ltrim($text), '{')) {
            return false;
        }
        $signals = [
            '/\bGenerating\b.{0,80}\bJSON\s+article\b/is',
            '/\bEnforcing\b.{0,80}\bHTML\b/is',
            '/output format constraints/i',
            '/line-escaped\s+JSON/i',
            '/\bword counting\b/i',
            '/\bfictional event\b/i',
            '/\bDrafting\s+an?\s+(Indonesian\s+)?article\b/is',
            '/\bContinuing\s+Indonesian\s+word\s+counting\b/is',
            '/HTML\s+tag\s+whitelisting/i',
            '/estimated\s+word\s+count/i',
        ];
        $hits = 0;
        foreach ($signals as $pattern) {
            if (preg_match($pattern, $text)) {
                $hits++;
            }
        }

        return $hits >= 2;
    }

    public function parseArticleJson(string $rawText, string $defaultTopic = ''): ?array
    {
        $text = trim($rawText);
        if ($text === '') {
            return null;
        }

        $cleanText = trim((string) preg_replace('/<think>[\s\S]*?<\/think>/i', '', $text));
        if ($cleanText === '') {
            $cleanText = $text;
        }

        if ($this->looksLikeAiReasoning($cleanText)) {
            return null;
        }

        if (preg_match_all('/```(?:json)?\s*([\s\S]*?)\s*```/i', $cleanText, $matches)) {
            for ($i = count($matches[1]) - 1; $i >= 0; $i--) {
                $parsed = $this->tryParseJsonString($matches[1][$i]);
                if ($parsed !== null) {
                    return $parsed;
                }
            }
        }

        $parsed = $this->tryParseJsonString($cleanText);
        if ($parsed !== null) {
            return $parsed;
        }

        if (preg_match_all('/\{[\s\S]*?\}(?=\s*$|\s*```|\s*\n\n)/', $cleanText, $blocks)) {
            for ($i = count($blocks[0]) - 1; $i >= 0; $i--) {
                $parsed = $this->tryParseJsonString($blocks[0][$i]);
                if ($parsed !== null) {
                    return $parsed;
                }
            }
        }

        $lastOpen = strrpos($cleanText, '{');
        $lastClose = strrpos($cleanText, '}');
        if ($lastOpen !== false && $lastClose !== false && $lastClose > $lastOpen) {
            $parsed = $this->tryParseJsonString(substr($cleanText, $lastOpen, $lastClose - $lastOpen + 1));
            if ($parsed !== null) {
                return $parsed;
            }
        }

        $fallback = $this->extractFieldsByRegex($cleanText);
        if ($fallback !== null) {
            return $fallback;
        }

        return $this->parseRawArticleText($cleanText, $defaultTopic);
    }

    private function tryParseJsonString(string $str): ?array
    {
        $str = trim($str);
        if ($str === '' || ! str_starts_with($str, '{')) {
            return null;
        }

        $data = json_decode($str, true);
        if (! is_array($data)) {
            $fixed = (string) preg_replace_callback('/"((?:[^"\\\\]|\\\\.)*)"/s', function ($m) {
                return '"' . str_replace(["\r\n", "\r", "\n", "\t"], ['\n', '\n', '\n', '\t'], $m[1]) . '"';
            }, $str);
            $data = json_decode($fixed, true);
        }

        if (is_array($data)) {
            $isi = (string) ($data['isi'] ?? $data['content'] ?? $data['body'] ?? '');
            if (trim($isi) !== '' && trim($isi) !== '...') {
                $tags = $data['tags'] ?? '';
                if (is_array($tags)) {
                    $tags = implode(', ', $tags);
                }
                return [
                    'judul' => (string) ($data['judul'] ?? $data['title'] ?? ''),
                    'ringkasan' => (string) ($data['ringkasan'] ?? $data['summary'] ?? $data['excerpt'] ?? ''),
                    'isi' => $isi,
                    'tags' => (string) $tags,
                ];
            }
        }

        return null;
    }

    private function extractFieldsByRegex(string $str): ?array
    {
        $judul = '';
        $ringkasan = '';
        $isi = '';
        $tags = '';

        if (preg_match('/"(?:judul|title)"\s*:\s*"((?:[^"\\\\]|\\\\.)*)"/si', $str, $m)) {
            $judul = stripcslashes($m[1]);
        }
        if (preg_match('/"(?:ringkasan|summary|excerpt)"\s*:\s*"((?:[^"\\\\]|\\\\.)*)"/si', $str, $m)) {
            $ringkasan = stripcslashes($m[1]);
        }
        if (preg_match('/"tags"\s*:\s*"((?:[^"\\\\]|\\\\.)*)"/si', $str, $m)) {
            $tags = stripcslashes($m[1]);
        }
        if (preg_match('/"(?:isi|content|body)"\s*:\s*"(.*)"\s*\}?\s*$/s', $str, $m)) {
            $isi = stripcslashes($m[1]);
        } elseif (preg_match('/"(?:isi|content|body)"\s*:\s*"([\s\S]*?)(?:"\s*,\s*"|"\s*\}|$)/s', $str, $m)) {
            $isi = stripcslashes($m[1]);
        } elseif (preg_match('/"(?:isi|content|body)"\s*:\s*"(.*)$/s', $str, $m)) {
            $isi = rtrim(stripcslashes($m[1]), "\\\"} \t\n\r");
        }

        if (trim($isi) !== '' && trim($isi) !== '...') {
            return [
                'judul' => trim($judul),
                'ringkasan' => trim($ringkasan),
                'isi' => trim($isi),
                'tags' => trim($tags),
            ];
        }

        return null;
    }

    private function parseRawArticleText(string $raw, string $defaultTopic): ?array
    {
        $clean = trim(str_replace(["\r\n", "\r"], "\n", $raw));
        if (strlen($clean) < 80) {
            return null;
        }

        $tags = '';
        if (preg_match('/\n\s*Tags?\s*:\s*(.+?)\s*$/is', $clean, $tm)) {
            $tags = trim($tm[1]);
            $clean = trim((string) preg_replace('/\n\s*Tags?\s*:.*$/is', '', $clean));
        }

        $clean = (string) preg_replace('/^(?:Tentu|Berikut|Baik|Halo)[\s\S]*?:\s*\n+/iu', '', $clean);

        $lines = explode("\n", $clean);
        $judul = '';
        $firstLine = trim($lines[0] ?? '');
        if (preg_match('/^#+\s*(.+)$/', $firstLine, $jm)) {
            $judul = trim($jm[1]);
            array_shift($lines);
        } elseif (strlen($firstLine) < 120 && ! str_ends_with($firstLine, '.') && ! str_ends_with($firstLine, ':')) {
            $judul = $firstLine;
            array_shift($lines);
        }

        if ($judul === '') {
            $judul = $defaultTopic ?: 'Artikel Sekolah';
        }

        $body = trim(implode("\n", $lines));
        if (str_contains($body, '<p>') || str_contains($body, '<article>') || str_contains($body, '<div>')) {
            preg_match('/<p>(.*?)<\/p>/is', $body, $pm);
            return [
                'judul' => $judul,
                'ringkasan' => mb_substr(strip_tags($pm[1] ?? $body), 0, 300),
                'isi' => $body,
                'tags' => $tags,
            ];
        }

        $html = '';
        $inList = false;
        $currP = '';
        foreach ($lines as $line) {
            $t = trim($line);
            if ($t === '') {
                if ($currP !== '') {
                    $html .= '<p>' . $currP . '</p>';
                    $currP = '';
                }
                if ($inList) {
                    $html .= '</ul>';
                    $inList = false;
                }
                continue;
            }
            if (preg_match('/^(#{1,4})\s*(.+)$/', $t, $hm)) {
                if ($currP !== '') {
                    $html .= '<p>' . $currP . '</p>';
                    $currP = '';
                }
                if ($inList) {
                    $html .= '</ul>';
                    $inList = false;
                }
                $level = min(4, max(2, strlen($hm[1]) + 1));
                $html .= "<h{$level}>" . e($hm[2]) . "</h{$level}>";
            } elseif (preg_match('/^[-*•]\s*(.+)$/', $t, $lm)) {
                if ($currP !== '') {
                    $html .= '<p>' . $currP . '</p>';
                    $currP = '';
                }
                if (! $inList) {
                    $html .= '<ul>';
                    $inList = true;
                }
                $html .= '<li>' . e($lm[1]) . '</li>';
            } else {
                if ($inList) {
                    $html .= '</ul>';
                    $inList = false;
                }
                $currP = $currP === '' ? e($t) : $currP . '<br>' . e($t);
            }
        }
        if ($currP !== '') {
            $html .= '<p>' . $currP . '</p>';
        }
        if ($inList) {
            $html .= '</ul>';
        }

        return [
            'judul' => $judul,
            'ringkasan' => mb_substr(trim(strip_tags($html)), 0, 300),
            'isi' => $html,
            'tags' => $tags,
        ];
    }
}
