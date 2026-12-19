<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AiService;
use Illuminate\Http\Request;

class AiAdminController extends Controller
{
    public function index(AiService $ai)
    {
        $providers = $ai->providers();
        $settings = $ai->getSettings();
        $keyConfigured = [];
        foreach (array_keys($providers) as $code) {
            $keyConfigured[$code] = $ai->keyConfigured($code);
        }

        $aiSuggest = [
            'openai' => ['gpt-4.1-mini', 'gpt-4o-mini'],
            'deepseek' => ['deepseek-chat', 'deepseek-reasoner'],
            'openrouter' => [
                'meta/muse-ember-1.1:free',
                'particle-ai/particle-1:free',
                'nvidia/nemotron-3.5-lightning:free',
                'google/gemma-4-31b-it:free',
                'google/gemma-4-26b-a4b-it:free',
            ],
            'gemini' => ['gemini-2.5-flash', 'gemini-2.5-flash-lite'],
        ];

        $laporan = session()->pull('ai_test_laporan');

        return view('admin.ai', compact('providers', 'settings', 'keyConfigured', 'aiSuggest', 'laporan'));
    }

    public function update(Request $request, AiService $ai)
    {
        $aksi = (string) $request->input('action', 'simpan');
        $providers = $ai->providers();

        if ($aksi === 'simpan') {
            $errors = $ai->saveSettings([
                'model_openai' => $request->input('model_openai', ''),
                'model_deepseek' => $request->input('model_deepseek', ''),
                'model_openrouter' => $request->input('model_openrouter', ''),
                'model_gemini' => $request->input('model_gemini', ''),
                'default_provider' => $request->input('default_provider', ''),
                'fallback' => $request->input('fallback', ''),
            ]);

            if ($errors) {
                return redirect()->route('admin.ai.index')->with('error', implode(' ', $errors));
            }

            return redirect()->route('admin.ai.index')->with('success', 'Pengaturan model AI tersimpan. Generator artikel langsung memakai nilai ini.');
        }

        if ($aksi === 'tes_satu' || $aksi === 'tes_semua') {
            $tersimpan = $ai->getSettings();
            $fallback = $ai->parseFallbacks((string) $request->input('fallback', ''));

            $targets = [];
            if ($aksi === 'tes_satu') {
                $code = (string) $request->input('tes_provider', '');
                if (isset($providers[$code])) {
                    $targets = [$code];
                }
            } else {
                $targets = array_keys($providers);
            }

            if (! $targets) {
                return redirect()->route('admin.ai.index')->with('error', 'Provider yang dites tidak dikenali. Tekan lagi tombol Tes pada baris providernya.');
            }

            $rows = [];
            foreach ($targets as $code) {
                $postedModel = trim((string) $request->input("model_{$code}", ''));
                $model = $ai->sanitizeModel($postedModel) ?: $tersimpan['models'][$code];
                $rows[] = $ai->testOne($code, $model, $fallback);
            }

            $okCount = count(array_filter($rows, static fn ($r) => $r['ok']));
            session()->put('ai_test_laporan', [
                'waktu' => now()->format('Y-m-d H:i:s'),
                'sumber' => $aksi === 'tes_semua' ? 'Tes semua provider' : 'Tes satu provider',
                'rows' => $rows,
            ]);

            $flashKey = $okCount === count($rows) ? 'success' : 'error';
            $flashMsg = 'Tes selesai: ' . $okCount . ' berhasil, ' . (count($rows) - $okCount) . ' gagal dari ' . count($rows) . ' provider. Detailnya di Laporan Tes bawah.';

            return redirect()->to(route('admin.ai.index') . '#laporan-tes')->with($flashKey, $flashMsg);
        }

        return redirect()->route('admin.ai.index');
    }
}
