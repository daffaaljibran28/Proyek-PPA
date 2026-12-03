<?php

namespace Tests\Feature;

use App\Models\Laporan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_counts_statuses_separately_within_the_created_at_date_filter(): void
    {
        $admin = $this->createUser('dashboard-admin@example.test', 'admin');
        $owner = $this->createUser('dashboard-owner@example.test');
        $date = now()->toDateString();
        $this->createReport($owner, 'Menunggu Verifikasi', Carbon::parse($date)->startOfDay());
        $sedangDiproses = $this->createReport($owner, 'Sedang Diproses', Carbon::parse($date)->setTime(12, 0));
        $diproses = $this->createReport($owner, 'Diproses', Carbon::parse($date)->endOfDay());
        $this->createReport($owner, 'Selesai', Carbon::parse($date)->setTime(15, 0));
        $this->createReport($owner, 'Ditolak', Carbon::parse($date)->setTime(18, 0));
        $this->createReport($owner, 'Sedang Diproses', Carbon::parse($date)->subSecond());
        $this->createReport($owner, 'Diproses', Carbon::parse($date)->addDay());

        $response = $this->actingAs($admin)->get(route('dashboard', [
            'filter' => 'hari',
            'tanggal' => $date,
        ]));

        $response->assertOk()
            ->assertViewHas('totalLaporan', 5)
            ->assertViewHas('menungguVerifikasi', 1)
            ->assertViewHas('terverifikasi', 1)
            ->assertViewHas('diproses', 1)
            ->assertViewHas('selesai', 1)
            ->assertViewHas('ditolak', 1)
            ->assertViewHas('laporanTerbaru', function ($laporanTerbaru) {
                return $laporanTerbaru->count() === 5;
            });

        $dashboardHtml = $response->getContent();
        $this->assertDashboardCard($dashboardHtml, 'Total Laporan', '5', 'Total laporan pada periode terpilih');
        $this->assertDashboardCard($dashboardHtml, 'Menunggu Verifikasi', '1', 'Menunggu pemeriksaan Admin');
        $this->assertDashboardCard($dashboardHtml, 'SEDANG DIPROSES', '1', 'Sudah diverifikasi dan ditugaskan kepada Petugas');
        $this->assertDashboardCard($dashboardHtml, 'Diproses', '1', 'Sedang ditangani Petugas');
        $this->assertDashboardCard($dashboardHtml, 'Selesai', '1', 'Penanganan laporan telah selesai');
        $this->assertDashboardCard($dashboardHtml, 'Ditolak', '1', 'Laporan tidak dapat diproses');

        $this->assertReportRowShowsStatus($dashboardHtml, $sedangDiproses->nomor_laporan, 'Sedang Diproses');
        $this->assertReportRowShowsStatus($dashboardHtml, $diproses->nomor_laporan, 'Diproses');
    }

    public function test_dashboard_month_filter_counts_only_reports_created_in_that_month(): void
    {
        $admin = $this->createUser('dashboard-month-admin@example.test', 'admin');
        $owner = $this->createUser('dashboard-month-owner@example.test');
        $month = now()->format('Y-m');
        $monthStart = Carbon::createFromFormat('!Y-m', $month);
        $monthEnd = $monthStart->copy()->addMonth()->subMicrosecond();
        $this->createReport($owner, 'Menunggu Verifikasi', $monthStart);
        $this->createReport($owner, 'Sedang Diproses', $monthEnd);
        $this->createReport($owner, 'Selesai', $monthStart->copy()->subSecond());
        $this->createReport($owner, 'Ditolak', $monthStart->copy()->addMonth());

        $this->actingAs($admin)
            ->get(route('dashboard', [
                'filter' => 'bulan',
                'bulan' => $month,
            ]))
            ->assertOk()
            ->assertViewHas('totalLaporan', 2)
            ->assertViewHas('menungguVerifikasi', 1)
            ->assertViewHas('terverifikasi', 1)
            ->assertViewHas('diproses', 0)
            ->assertViewHas('selesai', 0)
            ->assertViewHas('ditolak', 0)
            ->assertViewHas('laporanTerbaru', function ($laporanTerbaru) {
                return $laporanTerbaru->count() === 2;
            });
    }

    public function test_dashboard_rejects_invalid_date_and_month_filters(): void
    {
        $admin = $this->createUser('dashboard-invalid-admin@example.test', 'admin');
        $this->actingAs($admin)
            ->get(route('dashboard', ['filter' => 'hari', 'tanggal' => '2026-02-30']))
            ->assertSessionHasErrors('tanggal');

        $this->actingAs($admin)
            ->get(route('dashboard', ['filter' => 'bulan', 'bulan' => '2026-13']))
            ->assertSessionHasErrors('bulan');

        $this->actingAs($admin)
            ->get(route('dashboard', ['filter' => 'bulan', 'bulan' => '2026-00']))
            ->assertSessionHasErrors('bulan');

        $this->actingAs($admin)
            ->get(route('dashboard', ['filter' => 'bulan', 'bulan' => '2026-1']))
            ->assertSessionHasErrors('bulan');

        $this->actingAs($admin)
            ->get(route('dashboard', ['filter' => 'bulan', 'bulan' => 'November-2026']))
            ->assertSessionHasErrors('bulan');

        $this->actingAs($admin)
            ->get(route('dashboard', ['filter' => 'minggu']))
            ->assertSessionHasErrors('filter');
    }

    private function createUser(string $email, string $role = 'pengguna'): User
    {
        return User::create([
            'name' => 'Akun Dashboard',
            'email' => $email,
            'role' => $role,
            'is_active' => true,
            'password' => Hash::make('Password123!'),
        ]);
    }

    private function createReport(User $owner, string $status, Carbon $createdAt): Laporan
    {
        return Laporan::create([
            'nomor_laporan' => 'DASH-'.uniqid(),
            'id_pengguna' => $owner->id,
            'kategori' => 'Kekerasan',
            'status_penanganan' => $status,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }

    private function assertReportRowShowsStatus(string $html, string $reportNumber, string $status): void
    {
        $matched = preg_match(
            '~<tr\b[^>]*>(?:(?!<tr\b).)*'.preg_quote($reportNumber, '~').'(?:(?!<tr\b).)*</tr>~s',
            $html,
            $matches
        );

        $this->assertSame(1, $matched, 'Expected report row was not rendered.');
        $statusCellMatched = preg_match(
            '~<td\b[^>]*\btext-center\b[^>]*>(.*?)</td>~s',
            $matches[0],
            $statusCell
        );

        $this->assertSame(1, $statusCellMatched, 'Expected report status cell was not rendered.');
        $statusText = trim(preg_replace('/\s+/', ' ', strip_tags($statusCell[1])));
        $this->assertSame($status, $statusText);
    }

    private function assertDashboardCard(string $html, string $title, string $value, string $description): void
    {
        $document = new \DOMDocument();
        $previousErrorSetting = libxml_use_internal_errors(true);
        $loaded = $document->loadHTML($html);
        libxml_clear_errors();
        libxml_use_internal_errors($previousErrorSetting);
        $this->assertTrue($loaded, 'Dashboard HTML could not be parsed.');

        $escapedTitle = htmlspecialchars($title, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $xpath = new \DOMXPath($document);
        $cards = $xpath->query(
            '//div[contains(concat(" ", normalize-space(@class), " "), " bg-white ")'
            .' and contains(concat(" ", normalize-space(@class), " "), " p-5 ")'
            .' and .//span[contains(concat(" ", normalize-space(@class), " "), " tracking-wider ")'
            .' and normalize-space(.) = "'.$escapedTitle.'"]]'
        );

        $this->assertNotFalse($cards, 'Dashboard card query could not be evaluated.');
        $this->assertSame(1, $cards->length, "Expected exactly one dashboard card titled '{$title}'.");

        $card = $cards->item(0);
        $labels = $xpath->query(
            './/span[contains(concat(" ", normalize-space(@class), " "), " tracking-wider ")'
            .' and normalize-space(.) = "'.$escapedTitle.'"]',
            $card
        );
        $this->assertNotFalse($labels, 'Dashboard card label query could not be evaluated.');
        $this->assertSame(1, $labels->length, "Expected exactly one label for dashboard card '{$title}'.");
        $labelText = trim(preg_replace('/\s+/', ' ', $labels->item(0)->textContent));
        $this->assertSame($title, $labelText);

        $headings = $card->getElementsByTagName('h2');
        $this->assertSame(1, $headings->length, "Expected exactly one value for dashboard card '{$title}'.");
        $valueText = trim(preg_replace('/\s+/', ' ', $headings->item(0)->textContent));
        $this->assertSame($value, $valueText);

        $descriptions = $card->getElementsByTagName('p');
        $this->assertSame(1, $descriptions->length, "Expected exactly one description for dashboard card '{$title}'.");
        $descriptionText = trim(preg_replace('/\s+/', ' ', $descriptions->item(0)->textContent));
        $this->assertSame($description, $descriptionText);
    }
}
