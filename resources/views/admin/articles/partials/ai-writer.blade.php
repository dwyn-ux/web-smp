<div class="bg-white rounded-3xl shadow-xl overflow-hidden border border-gray-100 mb-8">
    <div class="bg-gradient-to-r from-indigo-900 to-blue-900 p-6 text-white flex flex-wrap items-center justify-between gap-4">
        <div>
            <h2 class="text-xl font-bold flex items-center gap-2">
                <i data-lucide="sparkles" class="w-5 h-5"></i> Tulis dengan AI
            </h2>
            <p class="text-indigo-200 text-xs mt-1">
                Hasil AI masuk ke editor sebagai draft. Tetap cek fakta dan edit sebelum dipublikasikan.
                Model per provider bisa diatur di <a href="{{ route('admin.ai.index') }}" class="underline font-semibold text-white">Model AI</a>.
            </p>
        </div>
    </div>

    <div class="p-6 space-y-4">
        <div class="grid md:grid-cols-3 gap-4">
            <div>
                <label for="aiProvider" class="block text-xs font-bold text-gray-700 mb-1">Provider</label>
                <select id="aiProvider" class="w-full border border-gray-300 rounded-xl px-3 py-2.5 text-sm bg-white">
                    @foreach(['gemini' => 'Gemini', 'deepseek' => 'DeepSeek', 'openai' => 'OpenAI', 'openrouter' => 'OpenRouter', 'custom' => 'Custom Endpoint'] as $pv => $pl)
                        <option value="{{ $pv }}" {{ ($aiDefaultProvider ?? 'gemini') === $pv ? 'selected' : '' }}>{{ $pl }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="aiTopic" class="block text-xs font-bold text-gray-700 mb-1">Topik</label>
                <input id="aiTopic" type="text" class="w-full border border-gray-300 rounded-xl px-3 py-2.5 text-sm bg-white" placeholder="Contoh: pentingnya pendidikan karakter di SMP">
            </div>
            <div>
                <label for="aiTone" class="block text-xs font-bold text-gray-700 mb-1">Gaya</label>
                <select id="aiTone" class="w-full border border-gray-300 rounded-xl px-3 py-2.5 text-sm bg-white">
                    <option value="informatif dan hangat">Informatif</option>
                    <option value="inspiratif dan menyentuh">Inspiratif</option>
                    <option value="formal dan edukatif">Formal</option>
                </select>
            </div>
        </div>

        <div class="grid md:grid-cols-2 gap-4">
            <div>
                <label for="aiRefArtikel" class="block text-xs font-bold text-gray-700 mb-1">Artikel referensi terbit (opsional)</label>
                <select id="aiRefArtikel" class="w-full border border-gray-300 rounded-xl px-3 py-2.5 text-sm bg-white">
                    <option value="">Tidak ada</option>
                    @foreach(($aiRefArticles ?? []) as $ra)
                        <option value="{{ $ra->id }}">{{ $ra->title }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="aiRefFile" class="block text-xs font-bold text-gray-700 mb-1">File teks referensi (.txt/.md, maks 1 MB)</label>
                <input type="file" id="aiRefFile" class="w-full border border-gray-300 rounded-xl px-3 py-2 text-xs bg-white" accept=".txt,.md,text/plain">
            </div>
        </div>

        <div class="grid md:grid-cols-2 gap-4">
            <div>
                <label for="aiRefFoto" class="block text-xs font-bold text-gray-700 mb-1">Foto referensi (maks 3, 5 MB per foto, untuk OpenAI/OpenRouter/Gemini)</label>
                <input type="file" id="aiRefFoto" class="w-full border border-gray-300 rounded-xl px-3 py-2 text-xs bg-white" accept="image/jpeg,image/png,image/webp" multiple>
            </div>
            <div>
                <label for="aiRefText" class="block text-xs font-bold text-gray-700 mb-1">Teks atau fakta referensi</label>
                <textarea id="aiRefText" rows="3" class="w-full border border-gray-300 rounded-xl p-3 text-sm bg-white" placeholder="Contoh: Acara dilaksanakan 12 Desember 2026 di aula sekolah, diikuti 120 siswa."></textarea>
            </div>
        </div>

        <p class="text-[11px] text-gray-500">Bahan referensi dipakai sebagai satu-satunya sumber fakta. AI dilarang mengarang tanggal, nama, jumlah, dan juara di luar bahan ini.</p>

        <div id="aiCustomFields" class="hidden grid md:grid-cols-3 gap-4 bg-gray-50 p-4 rounded-2xl border border-gray-200">
            <div>
                <label for="aiCustomUrl" class="block text-xs font-bold text-gray-700 mb-1">API URL</label>
                <input id="aiCustomUrl" type="text" class="w-full border border-gray-300 rounded-xl px-3 py-2 text-sm bg-white" placeholder="https://api.groq.com/openai/v1/chat/completions">
            </div>
            <div>
                <label for="aiCustomKey" class="block text-xs font-bold text-gray-700 mb-1">API Key</label>
                <input id="aiCustomKey" type="password" class="w-full border border-gray-300 rounded-xl px-3 py-2 text-sm bg-white" placeholder="API Key">
            </div>
            <div>
                <label for="aiCustomModel" class="block text-xs font-bold text-gray-700 mb-1">Model</label>
                <input id="aiCustomModel" type="text" class="w-full border border-gray-300 rounded-xl px-3 py-2 text-sm bg-white" placeholder="llama-3.1-70b-versatile">
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-4">
            <button type="button" id="aiGenerate" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold px-5 py-2.5 rounded-xl transition flex items-center gap-2 text-sm">
                <i data-lucide="cpu" class="w-4 h-4"></i> Generate Artikel
            </button>
            <p id="aiStatus" class="text-sm text-gray-600" role="status"></p>
        </div>
    </div>
</div>

<script>
(function () {
    const btn = document.getElementById('aiGenerate');
    const sel = document.getElementById('aiProvider');
    const customFields = document.getElementById('aiCustomFields');
    if (!btn || !sel) return;

    function toggleCustom() {
        customFields.classList.toggle('hidden', sel.value !== 'custom');
    }
    sel.addEventListener('change', toggleCustom);
    toggleCustom();

    btn.addEventListener('click', function () {
        const topic = document.getElementById('aiTopic').value.trim();
        const status = document.getElementById('aiStatus');
        const refText = document.getElementById('aiRefText');
        const refFoto = document.getElementById('aiRefFoto');
        const refFile = document.getElementById('aiRefFile');
        const refArtikel = document.getElementById('aiRefArtikel');
        const hasRef = (refText && refText.value.trim()) || (refFoto && refFoto.files.length) || (refFile && refFile.files.length) || (refArtikel && refArtikel.value);

        if (!topic && !hasRef) {
            status.textContent = 'Topik wajib diisi, atau sertakan bahan referensi.';
            return;
        }

        const provider = sel.value;
        if (provider === 'custom') {
            const cu = document.getElementById('aiCustomUrl').value.trim();
            const ck = document.getElementById('aiCustomKey').value.trim();
            if (!cu || !ck) {
                status.textContent = 'Custom endpoint: URL dan API Key wajib diisi.';
                return;
            }
        }

        btn.disabled = true;
        status.textContent = hasRef ? 'AI sedang menulis dari bahan referensi...' : 'AI sedang menulis...';

        const body = new FormData();
        body.append('_token', '{{ csrf_token() }}');
        body.append('provider', provider);
        body.append('topic', topic);
        body.append('tone', document.getElementById('aiTone').value);
        if (refText) body.append('ref_text', refText.value.trim());
        if (refArtikel && refArtikel.value) body.append('ref_artikel_id', refArtikel.value);
        if (refFile && refFile.files.length) body.append('ref_file', refFile.files[0]);
        if (refFoto) {
            for (let i = 0; i < refFoto.files.length; i++) {
                body.append('ref_foto[]', refFoto.files[i]);
            }
        }
        if (provider === 'custom') {
            body.append('custom_url', document.getElementById('aiCustomUrl').value.trim());
            body.append('custom_key', document.getElementById('aiCustomKey').value.trim());
            body.append('custom_model', document.getElementById('aiCustomModel').value.trim());
        }

        fetch('{{ route("admin.articles.generate") }}', {
            method: 'POST',
            body: body,
            credentials: 'same-origin',
        })
        .then(r => r.json().then(j => { if (!r.ok) throw new Error(j.error || 'Gagal'); return j; }))
        .then(j => {
            const art = j.article || j;
            const titleInput = document.querySelector('input[name="title"]');
            const excerptInput = document.querySelector('textarea[name="excerpt"]');
            const tagsInput = document.querySelector('input[name="tags"]');
            if (titleInput && (art.title || j.title)) titleInput.value = art.title || j.title;
            if (excerptInput && (art.excerpt || j.excerpt)) excerptInput.value = art.excerpt || j.excerpt;
            if (tagsInput && (art.tags || j.tags)) tagsInput.value = art.tags || j.tags;
            if (typeof editorInstance !== 'undefined' && editorInstance) {
                editorInstance.setData(art.content || j.content || '');
            }
            status.textContent = (j.warning ? j.warning + ' ' : '') + 'Draft AI siap. Silakan tinjau dan edit.';
        })
        .catch(e => {
            status.textContent = e.message || 'Terjadi kesalahan saat membuat artikel AI.';
        })
        .finally(() => {
            btn.disabled = false;
        });
    });
})();
</script>
