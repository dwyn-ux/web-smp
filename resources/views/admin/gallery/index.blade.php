@extends('admin.layout')

@section('content')
<div class="flex justify-between items-center mb-8">
    <h2 class="text-2xl font-bold text-gray-800">Manajemen Galeri</h2>
    <a href="{{ route('admin.gallery.create') }}" class="bg-blue-600 text-white px-6 py-2 rounded-xl flex items-center gap-2 hover:bg-blue-700 font-bold shadow-lg shadow-blue-200 transition">
        <i data-lucide="plus"></i> Tambah Album / Foto
    </a>
</div>

@if(session('success'))
    <div class="mb-6 rounded-2xl bg-green-50 border border-green-200 p-4 text-green-700 font-medium">
        {{ session('success') }}
    </div>
@endif

<div class="bg-white rounded-3xl shadow-xl overflow-hidden border border-gray-100">
    <div class="p-6 border-b bg-gray-50">
        <h3 class="font-bold text-gray-700">Daftar Album Galeri</h3>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 border-b">
                <tr>
                    <th class="text-left p-5 font-bold text-gray-600">Album</th>
                    <th class="text-left p-5 font-bold text-gray-600">Tanggal</th>
                    <th class="text-left p-5 font-bold text-gray-600">Jumlah Foto</th>
                    <th class="text-left p-5 font-bold text-gray-600">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($albums as $album)
                <tr class="hover:bg-gray-50 transition">
                    <td class="p-5">
                        <div class="flex items-center gap-3">
                            <img src="{{ $album['cover'] }}" alt="{{ $album['title'] }}" class="w-24 h-16 object-cover rounded-xl border border-gray-200">
                            <strong class="text-gray-800">{{ $album['title'] }}</strong>
                        </div>
                    </td>
                    <td class="p-5">
                        <form action="{{ route('admin.gallery.updateDate') }}" method="POST" class="inline-flex items-center gap-2">
                            @csrf
                            <input type="hidden" name="title" value="{{ $album['title'] }}">
                            <input type="date" name="tanggal" value="{{ $album['created_at']?->format('Y-m-d') ?? now()->format('Y-m-d') }}"
                                   class="border border-gray-300 rounded-lg px-2.5 py-1.5 text-xs bg-white">
                            <button type="submit" class="bg-gray-100 hover:bg-gray-200 text-gray-700 font-bold px-3 py-1.5 rounded-lg text-xs transition">
                                Ubah
                            </button>
                        </form>
                    </td>
                    <td class="p-5 text-gray-600 font-medium">{{ $album['count'] }} foto</td>
                    <td class="p-5">
                        <form action="{{ route('admin.gallery.destroyAlbum') }}" method="POST"
                              onsubmit="return confirm('Hapus album {{ addslashes($album['title']) }} beserta {{ $album['count'] }} fotonya?')">
                            @csrf
                            @method('DELETE')
                            <input type="hidden" name="title" value="{{ $album['title'] }}">
                            <button type="submit" class="bg-red-50 hover:bg-red-100 text-red-600 font-bold px-3.5 py-2 rounded-xl text-xs transition">
                                Hapus Album
                            </button>
                        </form>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="4" class="p-10 text-center text-gray-400">Belum ada foto galeri.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
