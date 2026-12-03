<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class ReportNormalizationMigrationTest extends TestCase
{
    private const TEST_CONNECTION = 'report_normalization_test';

    private string $originalDefaultConnection;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalDefaultConnection = DB::getDefaultConnection();
        $sqliteConfig = config('database.connections.sqlite');
        config([
            'database.connections.'.self::TEST_CONNECTION => array_merge($sqliteConfig, [
                'database' => ':memory:',
                'foreign_key_constraints' => true,
            ]),
        ]);
        DB::purge(self::TEST_CONNECTION);
        DB::setDefaultConnection(self::TEST_CONNECTION);
        DB::connection()->getPdo();
    }

    protected function tearDown(): void
    {
        DB::purge(self::TEST_CONNECTION);
        DB::setDefaultConnection($this->originalDefaultConnection);

        parent::tearDown();
    }

    public function test_legacy_report_data_is_normalized_and_preserved(): void
    {
        $this->createLegacySchema();
        $this->insertLegacyRecords($this->validLegacyHistory());

        $this->runMigration('2026_12_01_000000_add_pelapor_foreign_key_to_laporans_table.php');
        $this->runMigration('2026_12_01_000001_normalize_report_details_and_track_information_author.php');

        $evidencePaths = DB::table('laporan_bukti')
            ->where('id_laporan', 1)
            ->orderBy('id')
            ->pluck('path')
            ->all();
        $this->assertSame(['bukti/pertama.jpg', 'bukti/kedua.jpg'], $evidencePaths);

        $history = DB::table('laporan_riwayat_status')
            ->where('id_laporan', 1)
            ->orderBy('id')
            ->get();
        $this->assertCount(2, $history);
        $this->assertSame(['Menunggu Verifikasi', 'Sedang Diproses'], $history->pluck('status')->all());
        $this->assertSame('Laporan diterima.', $history[0]->pesan);
        $this->assertSame('Petugas mulai menindaklanjuti.', $history[1]->pesan);
        $this->assertSame(
            ['sumber' => 'legacy-import', 'kode_tinjauan' => 'A-17'],
            json_decode($history[0]->metadata, true, 512, JSON_THROW_ON_ERROR)
        );
        $this->assertSame(
            ['sumber' => 'petugas', 'urutan' => 2],
            json_decode($history[1]->metadata, true, 512, JSON_THROW_ON_ERROR)
        );

        $this->assertNull(DB::table('informasis')->where('id', 1)->value('created_by'));
        $this->assertFalse(Schema::hasColumn('laporan', 'bukti_lampiran'));
        $this->assertFalse(Schema::hasColumn('laporan', 'riwayat_status'));
        $this->assertTrue(Schema::hasColumn('informasis', 'created_by'));

        DB::table('user')->where('id', 1)->delete();
        $this->assertDatabaseHas('laporan', [
            'id_laporan' => 1,
            'id_pengguna' => null,
        ]);

        DB::table('laporan')->where('id_laporan', 1)->delete();
        $this->assertSame(
            0,
            DB::table('laporan_bukti')->where('id_laporan', 1)->count()
        );
        $this->assertSame(
            0,
            DB::table('laporan_riwayat_status')->where('id_laporan', 1)->count()
        );
    }

    public function test_report_user_id_defaults_to_null_when_omitted_after_foreign_key_migration(): void
    {
        $this->createLegacySchema();
        $this->runMigration('2026_12_01_000000_add_pelapor_foreign_key_to_laporans_table.php');

        $reportId = DB::table('laporan')->insertGetId([
            'kategori' => 'Laporan tanpa id_pengguna',
        ]);

        $this->assertDatabaseHas('laporan', [
            'id_laporan' => $reportId,
            'id_pengguna' => null,
        ]);
    }

    public function test_legacy_note_fields_are_not_imported_into_status_metadata(): void
    {
        $this->createLegacySchema();
        $history = json_encode([[
            'status' => 'Menunggu Verifikasi',
            'pesan' => 'Laporan diterima.',
            'oleh' => 'Sistem',
            'catatan_admin' => 'Catatan lama Admin.',
            'catatan_petugas' => 'Catatan lama Petugas.',
            'pesan_pelapor' => 'Pesan lama Pelapor.',
            'sumber' => 'legacy-import',
        ]], JSON_THROW_ON_ERROR);
        $this->insertLegacyRecords($history);

        $this->runMigration('2026_12_01_000000_add_pelapor_foreign_key_to_laporans_table.php');
        $this->runMigration('2026_12_01_000001_normalize_report_details_and_track_information_author.php');

        $metadata = DB::table('laporan_riwayat_status')
            ->where('id_laporan', 1)
            ->value('metadata');

        $this->assertSame(
            ['sumber' => 'legacy-import'],
            json_decode($metadata, true, 512, JSON_THROW_ON_ERROR)
        );
    }

    public function test_invalid_legacy_history_fails_before_schema_or_source_data_changes(): void
    {
        $this->createLegacySchema();
        $invalidHistory = json_encode([
            'status' => 'Menunggu Verifikasi',
            'pesan' => 'Riwayat ini berbentuk object, bukan daftar event.',
        ], JSON_THROW_ON_ERROR);
        $this->insertLegacyRecords($invalidHistory);

        $this->runMigration('2026_12_01_000000_add_pelapor_foreign_key_to_laporans_table.php');

        try {
            $this->runMigration('2026_12_01_000001_normalize_report_details_and_track_information_author.php');
            $this->fail('Migration seharusnya menolak riwayat legacy yang bukan daftar event.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('harus berupa daftar JSON', $exception->getMessage());
        }

        $this->assertTrue(Schema::hasColumn('laporan', 'bukti_lampiran'));
        $this->assertTrue(Schema::hasColumn('laporan', 'riwayat_status'));
        $this->assertFalse(Schema::hasTable('laporan_bukti'));
        $this->assertFalse(Schema::hasTable('laporan_riwayat_status'));
        $this->assertFalse(Schema::hasColumn('informasis', 'created_by'));
        $this->assertSame(
            $invalidHistory,
            DB::table('laporan')->where('id_laporan', 1)->value('riwayat_status')
        );
        $this->assertSame(
            'bukti/pertama.jpg, bukti/kedua.jpg',
            DB::table('laporan')->where('id_laporan', 1)->value('bukti_lampiran')
        );
    }

    private function createLegacySchema(): void
    {
        Schema::create('user', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->timestamps();
        });

        Schema::create('laporan', function (Blueprint $table): void {
            $table->increments('id_laporan');
            $table->unsignedBigInteger('id_pengguna')->nullable()->default(1);
            $table->string('kategori', 100);
            $table->string('bukti_lampiran', 255)->nullable();
            $table->json('riwayat_status')->nullable();
            $table->string('status_penanganan', 50)->default('Menunggu Verifikasi');
            $table->timestamps();
        });

        Schema::create('informasis', function (Blueprint $table): void {
            $table->id();
            $table->string('judul');
            $table->text('konten');
            $table->string('status')->default('draf');
            $table->date('tanggal_publish')->nullable();
            $table->timestamps();
        });
    }

    private function insertLegacyRecords(string $history): void
    {
        $timestamp = '2026-11-30 10:00:00';

        DB::table('user')->insert([
            'id' => 1,
            'name' => 'Pelapor Legacy',
            'email' => 'legacy@example.test',
            'password' => 'test-password',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        DB::table('laporan')->insert([
            'id_laporan' => 1,
            'id_pengguna' => 1,
            'kategori' => 'Kekerasan',
            'bukti_lampiran' => 'bukti/pertama.jpg, bukti/kedua.jpg',
            'riwayat_status' => $history,
            'status_penanganan' => 'Sedang Diproses',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        DB::table('informasis')->insert([
            'id' => 1,
            'judul' => 'Informasi lama',
            'konten' => 'Informasi dibuat sebelum pencatatan author.',
            'status' => 'published',
            'tanggal_publish' => '2026-11-29',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
    }

    private function validLegacyHistory(): string
    {
        return json_encode([
            [
                'status' => 'Menunggu Verifikasi',
                'pesan' => 'Laporan diterima.',
                'pada' => '2026-11-30T10:00:00+00:00',
                'oleh' => 'Sistem',
                'sumber' => 'legacy-import',
                'kode_tinjauan' => 'A-17',
            ],
            [
                'status' => 'Sedang Diproses',
                'pesan' => 'Petugas mulai menindaklanjuti.',
                'pada' => '2026-11-30T10:30:00+00:00',
                'oleh' => 'Petugas',
                'sumber' => 'petugas',
                'urutan' => 2,
            ],
        ], JSON_THROW_ON_ERROR);
    }

    private function runMigration(string $filename): void
    {
        $migration = require database_path('migrations/'.$filename);
        $migration->up();
    }
}
