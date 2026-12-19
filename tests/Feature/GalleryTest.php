<?php

namespace Tests\Feature;

use App\Models\Gallery;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GalleryTest extends TestCase
{
    use RefreshDatabase;

    public function test_photos_with_the_same_title_are_presented_as_one_album(): void
    {
        Gallery::create(['title' => 'Kegiatan Sekolah', 'image' => 'gallery/satu.jpg']);
        Gallery::create(['title' => 'Kegiatan Sekolah', 'image' => 'gallery/dua.jpg']);
        Gallery::create(['title' => 'Album Lain', 'image' => 'gallery/tiga.jpg']);

        $response = $this->get(route('galeri.index'));

        $response->assertOk();
        $response->assertViewHas('albums', function ($albums) {
            $schoolAlbum = $albums->getCollection()->firstWhere('title', 'Kegiatan Sekolah');

            return $albums->total() === 2
                && $schoolAlbum !== null
                && $schoolAlbum['photos']->count() === 2;
        });
    }

    public function test_admin_can_update_album_date_and_delete_album(): void
    {
        $user = User::factory()->create();
        Gallery::create(['title' => 'Rihlah', 'image' => 'gallery/r1.jpg']);
        Gallery::create(['title' => 'Rihlah', 'image' => 'gallery/r2.jpg']);

        $this->actingAs($user)
            ->get(route('admin.gallery.index'))
            ->assertOk()
            ->assertSee('Rihlah')
            ->assertSee('2 foto');

        $this->actingAs($user)
            ->post(route('admin.gallery.updateDate'), [
                'title' => 'Rihlah',
                'tanggal' => '2026-10-05',
            ])
            ->assertRedirect(route('admin.gallery.index'));

        $this->assertSame('2026-10-05', Gallery::where('title', 'Rihlah')->first()->created_at->format('Y-m-d'));

        $this->actingAs($user)
            ->delete(route('admin.gallery.destroyAlbum'), ['title' => 'Rihlah'])
            ->assertRedirect(route('admin.gallery.index'));

        $this->assertSame(0, Gallery::where('title', 'Rihlah')->count());
    }
}
