@extends('admin.layout')

@section('content')
<div class="max-w-5xl mx-auto space-y-8">
    @if(session('success'))
        <div class="rounded-2xl bg-green-50 border border-green-200 p-4 text-green-700 font-medium">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="rounded-2xl bg-red-50 border border-red-200 p-4 text-red-700 font-medium">{{ session('error') }}</div>
    @endif

    <div class="bg-white rounded-3xl shadow-xl overflow-hidden border border-gray-100">
        <div class="bg-blue-900 p-8 text-white">
            <h1 class="text-2xl font-bold">Model AI per Provider</h1>
            <p class="text-blue-200 text-sm mt-1">
                Nama model bisa diganti di sini dan langsung dipakai generator artikel, tanpa mengubah file server.
                API key tidak ditampilkan dan tidak disimpan di halaman ini, key tetap diatur lewat file <strong>.env</strong> di server.
                Kosongkan isian model bila ingin memakai nilai dari .env atau bawaan.
            </p>
        </div>

        <form method="POST" action="{{ route('admin.ai.update') }}" class="p-8 space-y-6">
            @csrf
            <input type="hidden" id="tesProvider" name="tes_provider" value="">

            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 border-b">
                        <tr>
                            <th class="text-left p-4 font-bold text-gray-600">Provider</th>
                            <th class="text-left p-4 font-bold text-gray-600">Nama Model</th>
                            <th class="text-left p-4 font-bold text-gray-600">API Key di .env</th>
                            <th class="text-left p-4 font-bold text-gray-600">Sumber Nilai</th>
                            <th class="text-left p-4 font-bold text-gray-600">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @php
                            $sumberLabel = ['admin' => 'Dari admin', 'env' => 'Dari .env', 'bawaan' => 'Bawaan'];
                        @endphp
                        @foreach($providers as $code => $meta)
                        <tr>
                            <td class="p-4 font-bold text-gray-800">{{ $meta['label'] }}</td>
                            <td class="p-4">
                                <input class="w-full border border-gray-300 rounded-xl px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500 outline-none"
                                       id="ai-model-{{ $code }}" name="model_{{ $code }}" list="ai-suggest-{{ $code }}"
                                       value="{{ $settings['admin_models'][$code] ?? '' }}" maxlength="100" autocomplete="off"
                                       placeholder="{{ $meta['model_bawaan'] }}">
                                <datalist id="ai-suggest-{{ $code }}">
                                    @foreach(($aiSuggest[$code] ?? []) as $slug)
                                        <option value="{{ $slug }}"></option>
                                    @endforeach
                                </datalist>
                                @if($code === 'openrouter')
                                    <div class="text-[11px] text-gray-400 mt-1">Slug free Muse Ember di OpenRouter: <code class="font-mono">meta/muse-ember-1.1:free</code></div>
                                @endif
                                @if(($settings['admin_models'][$code] ?? '') === '')
                                    <div class="text-[11px] text-gray-400 mt-1">Efektif saat ini: <code class="font-mono">{{ $settings['models'][$code] }}</code> ({{ $sumberLabel[$settings['sumber'][$code]] ?? '' }})</div>
                                @endif
                            </td>
                            <td class="p-4">
                                @if($keyConfigured[$code])
                                    <span class="inline-block bg-green-100 text-green-700 text-xs font-bold px-2.5 py-1 rounded-full">Terkonfigurasi</span>
                                @else
                                    <span class="inline-block bg-gray-100 text-gray-600 text-xs font-bold px-2.5 py-1 rounded-full">Belum diatur</span>
                                    <div class="text-[11px] text-gray-400 mt-1">Isi {{ $meta['key_env'] }} di .env</div>
                                @endif
                            </td>
                            <td class="p-4 text-gray-500">{{ $sumberLabel[$settings['sumber'][$code]] ?? $settings['sumber'][$code] }}</td>
                            <td class="p-4">
                                <button type="submit" name="action" value="tes_satu"
                                        onclick="document.getElementById('tesProvider').value='{{ $code }}'"
                                        class="bg-gray-100 hover:bg-gray-200 text-gray-700 font-bold px-3 py-2 rounded-xl text-xs transition whitespace-nowrap">
                                    Tes {{ $meta['label'] }}
                                </button>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="grid md:grid-cols-2 gap-6">
                <div>
                    <label for="aiDefaultProvider" class="block text-sm font-bold text-gray-700 mb-2">Provider bawaan di editor artikel</label>
                    <select id="aiDefaultProvider" name="default_provider" class="w-full border border-gray-300 rounded-xl px-4 py-2.5 text-sm bg-white">
                        @foreach($providers as $code => $meta)
                            <option value="{{ $code }}" {{ $settings['default_provider'] === $code ? 'selected' : '' }}>{{ $meta['label'] }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div>
                <label for="aiFallback" class="block text-sm font-bold text-gray-700 mb-2">
                    Fallback OpenRouter (satu model per baris. OpenRouter hanya menerima maksimal 3 model sekaligus, jadi hanya model utama dan 2 fallback pertama yang dikirim.)
                </label>
                <textarea id="aiFallback" name="fallback" rows="4"
                          class="w-full border border-gray-300 rounded-xl p-3 text-sm font-mono focus:ring-2 focus:ring-blue-500 outline-none"
                          placeholder="particle-ai/particle-1:free">{{ implode("\n", $settings['fallback']) }}</textarea>
            </div>

            <p class="text-xs text-gray-400">Tes memakai isian form saat ini, jadi model bisa diuji sebelum disimpan. Hasil tes hanya tampil sekali setelah halaman dimuat ulang.</p>

            <div class="flex flex-wrap gap-3">
                <button type="submit" name="action" value="simpan" class="bg-blue-600 hover:bg-blue-700 text-white font-bold px-6 py-3 rounded-xl transition shadow-lg shadow-blue-200">
                    Simpan Model
                </button>
                <button type="submit" name="action" value="tes_semua" class="bg-amber-500 hover:bg-amber-600 text-white font-bold px-6 py-3 rounded-xl transition">
                    Tes Semua Provider
                </button>
            </div>
        </form>
    </div>

    <div class="bg-white rounded-3xl shadow-xl overflow-hidden border border-gray-100 p-8" id="laporan-tes">
        <h2 class="text-xl font-bold text-gray-800 mb-4">Laporan Tes Terakhir</h2>
        @if($laporan && !empty($laporan['rows']))
            @php
                $okCount = count(array_filter($laporan['rows'], static fn ($r) => !empty($r['ok'])));
                $gagalCount = count($laporan['rows']) - $okCount;
            @endphp
            <p class="text-sm text-gray-700 mb-4">
                <strong>{{ $laporan['sumber'] ?? 'Tes provider' }}</strong> pada {{ $laporan['waktu'] ?? '' }}:
                {{ $okCount }} berhasil, {{ $gagalCount }} gagal, dari {{ count($laporan['rows']) }} provider yang diuji.
            </p>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 border-b">
                        <tr>
                            <th class="text-left p-3 font-bold text-gray-600">Provider</th>
                            <th class="text-left p-3 font-bold text-gray-600">Model Diuji</th>
                            <th class="text-left p-3 font-bold text-gray-600">Hasil</th>
                            <th class="text-left p-3 font-bold text-gray-600">HTTP</th>
                            <th class="text-left p-3 font-bold text-gray-600">Durasi</th>
                            <th class="text-left p-3 font-bold text-gray-600">Menjawab Sebagai</th>
                            <th class="text-left p-3 font-bold text-gray-600">Pesan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($laporan['rows'] as $r)
                        <tr>
                            <td class="p-3 font-bold">{{ $r['label'] }}</td>
                            <td class="p-3 font-mono text-xs">{{ $r['model'] }}</td>
                            <td class="p-3">
                                @if(!empty($r['ok']))
                                    <span class="bg-green-100 text-green-700 text-xs font-bold px-2.5 py-1 rounded-full">Berhasil</span>
                                @else
                                    <span class="bg-red-100 text-red-700 text-xs font-bold px-2.5 py-1 rounded-full">Gagal</span>
                                @endif
                            </td>
                            <td class="p-3">{{ (int) ($r['http'] ?? 0) > 0 ? (int) $r['http'] : 'Tidak ada' }}</td>
                            <td class="p-3">{{ (int) ($r['durasi_ms'] ?? 0) > 0 ? number_format((int) $r['durasi_ms']) . ' ms' : 'Tidak ada' }}</td>
                            <td class="p-3 font-mono text-xs">{{ $r['model_terjawab'] ?: '-' }}</td>
                            <td class="p-3 text-gray-600">{{ $r['pesan'] }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="text-sm text-gray-400">Belum ada tes yang dijalankan pada kunjungan ini. Tekan Tes pada satu provider, atau Tes Semua Provider di atas, lalu laporan lengkapnya akan muncul di sini.</p>
        @endif
    </div>
</div>
@endsection
