<?php

namespace Tests\Feature;

use App\Models\Informasi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminInformasiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->actingAs(User::create([
            'name' => 'Admin Uji',
            'email' => 'admin-informasi@example.test',
            'password' => Hash::make('Password123!'),
            'role' => 'admin',
        ]));
    }

    public function test_admin_can_upload_video_and_it_is_embedded_on_the_public_page(): void
    {
        $this->post(route('admin.informasi.store'), [
            'judul' => 'Edukasi video',
            'konten' => 'Deskripsi video.',
            'status' => 'published',
            'tanggal_publish' => today()->toDateString(),
            'video' => UploadedFile::fake()->create('edukasi.mp4', 100, 'video/mp4'),
        ])->assertRedirect(route('admin.informasi.index'))->assertSessionHasNoErrors();

        $informasi = Informasi::firstOrFail();
        $this->assertStringStartsWith('informasi/videos/', $informasi->video_path);
        $this->assertSame(auth()->id(), $informasi->created_by);
        $this->assertSame('Admin Uji', $informasi->creator->name);
        $this->assertTrue(auth()->user()->createdInformation()->whereKey($informasi->id)->exists());
        Storage::disk('public')->assertExists($informasi->video_path);

        $this->actingAs(User::create([
            'name' => 'Pelapor Uji',
            'email' => 'pelapor-informasi@example.test',
            'password' => Hash::make('Password123!'),
            'role' => 'pengguna',
            'email_verified_at' => now(),
        ]));
        $this->get(route('pelapor.information'))
            ->assertOk()
            ->assertSee('<video controls playsinline', false)
            ->assertSee('/storage/'.$informasi->video_path, false);
    }

    public function test_deleting_an_information_creator_preserves_information(): void
    {
        $creator = auth()->user();
        $informasi = Informasi::create([
            'judul' => 'Informasi tetap ada',
            'konten' => 'Konten edukasi.',
            'status' => 'draf',
            'created_by' => $creator->id,
        ]);

        $creator->delete();

        $this->assertDatabaseHas('informasis', [
            'id' => $informasi->id,
            'created_by' => null,
        ]);
    }

    public function test_information_index_shows_creator_and_fallback_for_missing_creator(): void
    {
        $creator = auth()->user();
        Informasi::create([
            'judul' => 'Informasi dengan creator',
            'konten' => 'Konten edukasi.',
            'status' => 'draf',
            'tanggal_publish' => today(),
            'created_by' => $creator->id,
        ]);
        Informasi::create([
            'judul' => 'Informasi tanpa creator',
            'konten' => 'Konten edukasi.',
            'status' => 'draf',
            'tanggal_publish' => today(),
        ]);

        $this->get(route('admin.informasi.index'))
            ->assertOk()
            ->assertSee('Dibuat Oleh')
            ->assertSee('Admin Uji')
            ->assertSee('Informasi tanpa creator')
            ->assertSee('<td class="py-4 px-4 text-gray-600">-</td>', false);
    }

    public function test_create_and_edit_forms_show_the_unified_attachment_selector(): void
    {
        $this->get(route('admin.informasi.create'))
            ->assertOk()
            ->assertSee('Lampiran Informasi')
            ->assertSee('Gambar / Foto')
            ->assertSee('Tautan YouTube / Vimeo')
            ->assertSee('File Video')
            ->assertSee('Pilih salah satu opsi lampiran di atas untuk menampilkan formulirnya.')
            ->assertSee('data-attachment-panel="gambar" hidden', false);

        $gambarPath = UploadedFile::fake()->image('edukasi.jpg')->store('informasi', 'public');
        $informasi = Informasi::create([
            'judul' => 'Edukasi',
            'konten' => 'Isi.',
            'status' => 'draf',
            'tanggal_publish' => today(),
            'gambar' => $gambarPath,
        ]);

        $this->get(route('admin.informasi.edit', $informasi))
            ->assertOk()
            ->assertSee('data-attachment-form', false)
            ->assertSee('Hapus lampiran saat ini');
    }

    public function test_admin_can_remove_existing_image_and_video_from_an_information_item(): void
    {
        $gambar = UploadedFile::fake()->image('edukasi.jpg');
        $video = UploadedFile::fake()->create('edukasi.webm', 100, 'video/webm');
        $gambarPath = $gambar->store('informasi', 'public');
        $videoPath = $video->store('informasi/videos', 'public');
        $informasi = Informasi::create([
            'judul' => 'Edukasi',
            'konten' => 'Isi.',
            'status' => 'draf',
            'tanggal_publish' => today(),
            'gambar' => $gambarPath,
            'video_path' => $videoPath,
        ]);

        $this->put(route('admin.informasi.update', $informasi), [
            'judul' => $informasi->judul,
            'konten' => $informasi->konten,
            'status' => $informasi->status,
            'tanggal_publish' => today()->toDateString(),
            'hapus_lampiran' => '1',
        ])->assertRedirect(route('admin.informasi.index'))->assertSessionHasNoErrors();

        $this->assertNull($informasi->fresh()->gambar);
        $this->assertNull($informasi->fresh()->video_path);
        Storage::disk('public')->assertMissing([$gambarPath, $videoPath]);
    }

    public function test_upload_rejects_unsupported_video_formats_and_video_links(): void
    {
        $this->from(route('admin.informasi.create'))->post(route('admin.informasi.store'), [
            'judul' => 'Edukasi',
            'konten' => 'Isi.',
            'status' => 'draf',
            'tanggal_publish' => today()->toDateString(),
            'video' => UploadedFile::fake()->create('dokumen.pdf', 100, 'application/pdf'),
        ])->assertRedirect(route('admin.informasi.create'))->assertSessionHasErrors('video');

        $this->from(route('admin.informasi.create'))->post(route('admin.informasi.store'), [
            'judul' => 'Edukasi',
            'konten' => 'Isi.',
            'status' => 'draf',
            'tanggal_publish' => today()->toDateString(),
            'video_url' => 'https://example.com/video',
        ])->assertRedirect(route('admin.informasi.create'))->assertSessionHasErrors('video_url');
    }

    public function test_upload_rejects_multiple_attachment_types(): void
    {
        $attachmentCombinations = [
            [
                'gambar' => UploadedFile::fake()->image('edukasi.jpg'),
                'video' => UploadedFile::fake()->create('edukasi.mp4', 100, 'video/mp4'),
            ],
            [
                'gambar' => UploadedFile::fake()->image('edukasi.jpg'),
                'video_url' => 'https://youtu.be/abcdefghijk',
            ],
            [
                'video' => UploadedFile::fake()->create('edukasi.mp4', 100, 'video/mp4'),
                'video_url' => 'https://youtu.be/abcdefghijk',
            ],
        ];

        foreach ($attachmentCombinations as $attachments) {
            $this->from(route('admin.informasi.create'))->post(route('admin.informasi.store'), array_merge([
                'judul' => 'Edukasi',
                'konten' => 'Isi.',
                'status' => 'draf',
                'tanggal_publish' => today()->toDateString(),
            ], $attachments))
                ->assertRedirect(route('admin.informasi.create'))
                ->assertSessionHasErrors('lampiran');
        }

        $this->assertDatabaseCount('informasis', 0);
    }

    public function test_updating_information_rejects_multiple_attachment_types(): void
    {
        $gambar = UploadedFile::fake()->image('edukasi.jpg');
        $gambarPath = $gambar->store('informasi', 'public');
        $informasi = Informasi::create([
            'judul' => 'Edukasi',
            'konten' => 'Isi.',
            'status' => 'draf',
            'tanggal_publish' => today(),
            'gambar' => $gambarPath,
        ]);

        $this->from(route('admin.informasi.edit', $informasi))->put(route('admin.informasi.update', $informasi), [
            'judul' => $informasi->judul,
            'konten' => $informasi->konten,
            'status' => $informasi->status,
            'tanggal_publish' => today()->toDateString(),
            'video' => UploadedFile::fake()->create('edukasi.mp4', 100, 'video/mp4'),
            'video_url' => 'https://youtu.be/abcdefghijk',
        ])->assertRedirect(route('admin.informasi.edit', $informasi))
            ->assertSessionHasErrors('lampiran');

        $this->assertSame($gambarPath, $informasi->fresh()->gambar);
        Storage::disk('public')->assertExists($gambarPath);
    }

    public function test_updating_information_replaces_the_existing_attachment_type(): void
    {
        $gambar = UploadedFile::fake()->image('edukasi.jpg');
        $gambarPath = $gambar->store('informasi', 'public');
        $informasi = Informasi::create([
            'judul' => 'Edukasi',
            'konten' => 'Isi.',
            'status' => 'draf',
            'tanggal_publish' => today(),
            'gambar' => $gambarPath,
        ]);

        $this->put(route('admin.informasi.update', $informasi), [
            'judul' => $informasi->judul,
            'konten' => $informasi->konten,
            'status' => $informasi->status,
            'tanggal_publish' => today()->toDateString(),
            'video' => UploadedFile::fake()->create('edukasi.mp4', 100, 'video/mp4'),
        ])->assertRedirect(route('admin.informasi.index'))->assertSessionHasNoErrors();

        $updated = $informasi->fresh();
        $this->assertNull($updated->gambar);
        $this->assertNull($updated->video_url);
        $this->assertStringStartsWith('informasi/videos/', $updated->video_path);
        Storage::disk('public')->assertMissing($gambarPath);
        Storage::disk('public')->assertExists($updated->video_path);
    }

    public function test_supported_video_links_are_embedded_instead_of_showing_unavailable(): void
    {
        $informasi = Informasi::create([
            'judul' => 'Video YouTube',
            'konten' => 'Isi.',
            'status' => 'published',
            'tanggal_publish' => today(),
            'video_url' => 'https://youtu.be/abcdefghijk',
        ]);

        $this->actingAs(User::create([
            'name' => 'Pelapor Uji',
            'email' => 'pelapor-link@example.test',
            'password' => Hash::make('Password123!'),
            'role' => 'pengguna',
            'email_verified_at' => now(),
        ]));
        $this->get(route('pelapor.information'))
            ->assertOk()
            ->assertSee('https://www.youtube-nocookie.com/embed/abcdefghijk', false);
    }
}
