<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Gallery;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class GalleryAdminController extends Controller
{
    public function index()
    {
        $albums = Gallery::orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->groupBy(fn (Gallery $g) => trim($g->title) !== '' ? $g->title : '(tanpa judul)')
            ->map(function ($photos, $title) {
                $first = $photos->first();
                return [
                    'title' => $title,
                    'cover' => $first->image_url ?? asset('assets/logo smp.png'),
                    'count' => $photos->count(),
                    'created_at' => $first->created_at,
                ];
            })
            ->values();

        return view('admin.gallery.index', compact('albums'));
    }

    public function create()
    {
        return view('admin.gallery.create');
    }

    public function store(Request $request)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'tanggal' => 'nullable|date',
            'images' => 'required|array',
            'images.*' => 'image|max:10240',
        ]);

        $albumDate = $request->filled('tanggal')
            ? Carbon::parse($request->input('tanggal'))->setTimeFromTimeString(now()->format('H:i:s'))
            : now();

        foreach ($request->file('images') as $image) {
            $path = $image->store('gallery', 'uploads');

            $gallery = new Gallery([
                'title' => $request->title,
                'image' => $path,
            ]);
            $gallery->created_at = $albumDate;
            $gallery->updated_at = $albumDate;
            $gallery->save();
        }

        $count = count($request->file('images'));
        return redirect()->route('admin.gallery.index')->with('success', "$count foto berhasil ditambahkan ke galeri.");
    }

    public function updateDate(Request $request)
    {
        $request->validate([
            'title' => 'required|string',
            'tanggal' => 'required|date',
        ]);

        $title = $request->input('title');
        $newDate = Carbon::parse($request->input('tanggal'))->setTimeFromTimeString(now()->format('H:i:s'));

        $query = $title === '(tanpa judul)'
            ? Gallery::whereNull('title')->orWhere('title', '')
            : Gallery::where('title', $title);

        $query->update(['created_at' => $newDate]);

        return redirect()->route('admin.gallery.index')->with('success', 'Tanggal album "' . $title . '" berhasil diperbarui.');
    }

    public function destroyAlbum(Request $request)
    {
        $request->validate([
            'title' => 'required|string',
        ]);

        $title = $request->input('title');
        $query = $title === '(tanpa judul)'
            ? Gallery::whereNull('title')->orWhere('title', '')
            : Gallery::where('title', $title);

        $items = $query->get();
        $count = $items->count();

        foreach ($items as $item) {
            if ($item->image) {
                Storage::disk('uploads')->delete($item->image);
            }
            $item->delete();
        }

        return redirect()->route('admin.gallery.index')->with('success', "$count foto dihapus dari galeri.");
    }

    public function destroy($id)
    {
        $item = Gallery::findOrFail($id);
        if ($item->image) {
            Storage::disk('uploads')->delete($item->image);
        }
        $item->delete();
        return back();
    }
}
