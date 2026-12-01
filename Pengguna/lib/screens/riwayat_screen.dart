import 'dart:convert';
import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:http/http.dart' as http;
import '../theme.dart';
import '../widgets/header.dart';
import '../screens/detail_screen.dart';

class RiwayatPage extends StatefulWidget {
  const RiwayatPage({super.key});

  @override
  State<RiwayatPage> createState() => _RiwayatPageState();
}

class _RiwayatPageState extends State<RiwayatPage> {
  List<dynamic> _list = [];
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _ambilRiwayat();
  }

  String _formatTanggal(dynamic raw) {
    if (raw == null) return '-';
    final text = raw.toString().trim();
    if (text.isEmpty) return '-';

    final parsed = DateTime.tryParse(text);
    if (parsed != null) {
      final local = parsed.toLocal();
      final d = local.day.toString().padLeft(2, '0');
      final m = local.month.toString().padLeft(2, '0');
      final y = local.year.toString();
      return '$d-$m-$y';
    }

    return text.contains('T') ? text.split('T').first : text;
  }

  // 1. Ambil Semua Daftar Riwayat
  Future<void> _ambilRiwayat() async {
    setState(() => _loading = true);
    try {
      final idUser = UserSession.id;
      String url = '${AppTheme.apiUrl}/riwayat';
      if (idUser != null) {
        url += '?id_pengguna=$idUser';
      } else if (UserSession.name.isNotEmpty &&
          UserSession.name != 'Pengguna') {
        url += '?nama_pelapor=${Uri.encodeComponent(UserSession.name)}';
      }
      final res = await http.get(
        Uri.parse(url),
        headers: UserSession.authHeaders(),
      );
      if (res.statusCode == 200) {
        final data = jsonDecode(res.body);
        if (data['status'] == 'success') {
          setState(() {
            _list = data['data'] ?? [];
            _loading = false;
          });
          return;
        }
      }
    } catch (_) {}
    setState(() => _loading = false);
  }

  // 2. Hapus Laporan
  Future<void> _hapus(dynamic id) async {
    final konfirmasi = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
        title: Text(
          'Hapus Laporan',
          style: GoogleFonts.plusJakartaSans(fontWeight: FontWeight.bold),
        ),
        content: Text(
          'Apakah kamu yakin ingin menghapus laporan ini?',
          style: GoogleFonts.plusJakartaSans(fontSize: 13),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(ctx, false),
            child: const Text('Batal', style: TextStyle(color: Colors.grey)),
          ),
          ElevatedButton(
            style: ElevatedButton.styleFrom(
              backgroundColor: Colors.red,
              shape: RoundedRectangleBorder(
                  borderRadius: BorderRadius.circular(8)),
            ),
            onPressed: () => Navigator.pop(ctx, true),
            child: const Text('Hapus', style: TextStyle(color: Colors.white)),
          ),
        ],
      ),
    );

    if (konfirmasi == true) {
      await http.delete(
        Uri.parse('${AppTheme.apiUrl}/laporan/$id'),
        headers: UserSession.authHeaders(),
      );
      _ambilRiwayat();
    }
  }

  // 3. Dialog Form Edit Laporan (hanya aktif saat status == 'Menunggu Verifikasi')
  Future<void> _tampilkanDialogEdit(Map<String, dynamic> item) async {
    final status = (item['status_penanganan'] ?? '').toString();
    if (status != 'Menunggu Verifikasi') return;

    final idLaporan = item['id_laporan'] ?? item['id'];
    final perubahan = await showDialog<Map<String, String>>(
      context: context,
      builder: (_) => _EditLaporanDialog(
        kategori: (item['kategori'] ?? '').toString(),
        lokasi: (item['lokasi_kejadian'] ?? item['lokasi'] ?? '').toString(),
        kronologi: (item['kronologi'] ?? '').toString(),
      ),
    );
    if (perubahan == null || !mounted) return;

    setState(() => _loading = true);
    try {
      final res = await http.put(
        Uri.parse('${AppTheme.apiUrl}/laporan/$idLaporan'),
        headers: UserSession.authHeaders(json: true),
        body: jsonEncode(perubahan),
      );

      if (res.statusCode == 200 && mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text('Laporan berhasil diperbarui!'),
            backgroundColor: Colors.green,
          ),
        );
      } else if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text('Laporan tidak dapat diedit pada status saat ini.'),
            backgroundColor: Colors.red,
          ),
        );
      }
    } catch (_) {}

    if (mounted) _ambilRiwayat();
  }

  @override
  Widget build(BuildContext context) {
    return BaseLayout(
      showBackButton: false,
      child: _loading
          ? const Center(
              child: CircularProgressIndicator(color: AppTheme.primaryPink))
          : _list.isEmpty
              ? Center(
                  child: Text(
                    'Belum ada riwayat laporan.',
                    style:
                        GoogleFonts.plusJakartaSans(color: AppTheme.textGrey),
                  ),
                )
              : ListView.builder(
                  padding:
                      const EdgeInsets.symmetric(horizontal: 20, vertical: 10),
                  itemCount: _list.length,
                  itemBuilder: (ctx, i) {
                    final item = _list[i];
                    final itemMap = Map<String, dynamic>.from(item as Map);
                    final status =
                        (itemMap['status_penanganan'] ?? 'Menunggu Verifikasi')
                            .toString();
                    final bool bisaDiedit = status == 'Menunggu Verifikasi';

                    Color bg = AppTheme.badgeYellowBg;
                    Color txt = AppTheme.badgeYellowText;
                    if (status == 'Diproses' || status == 'Sedang Diproses') {
                      bg = AppTheme.badgeBlueBg;
                      txt = AppTheme.badgeBlueText;
                    } else if (status == 'Selesai') {
                      bg = AppTheme.badgeGreenBg;
                      txt = AppTheme.badgeGreenText;
                    }

                    final String cleanTanggal =
                        _formatTanggal(itemMap['tanggal_kejadian']);

                    final idLaporan =
                        itemMap['id_laporan'] ?? itemMap['id'] ?? (i + 1);
                    final nomorLaporan =
                        (itemMap['nomor_laporan'] ?? '').toString().trim();
                    final teksNomor = nomorLaporan.isNotEmpty
                        ? nomorLaporan
                        : 'LAP-$idLaporan';

                    return Container(
                      margin: const EdgeInsets.only(bottom: 12),
                      padding: const EdgeInsets.all(14),
                      decoration: BoxDecoration(
                        color: Colors.white,
                        borderRadius: BorderRadius.circular(14),
                        border: Border.all(color: const Color(0xFFF0F0F2)),
                        boxShadow: [
                          BoxShadow(
                            color: Colors.black.withValues(alpha: 0.02),
                            blurRadius: 6,
                            offset: const Offset(0, 2),
                          ),
                        ],
                      ),
                      child: Row(
                        children: [
                          // Bagian Informasi Laporan (Klik untuk Detail)
                          Expanded(
                            child: InkWell(
                              onTap: () => Navigator.push(
                                context,
                                MaterialPageRoute(
                                  builder: (_) => DetailPage(laporan: itemMap),
                                ),
                              ),
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(
                                    teksNomor,
                                    style: GoogleFonts.plusJakartaSans(
                                      color: AppTheme.primaryPink,
                                      fontWeight: FontWeight.bold,
                                      fontSize: 13,
                                    ),
                                  ),
                                  const SizedBox(height: 2),
                                  Text(
                                    (itemMap['kategori'] ?? '').toString(),
                                    style: GoogleFonts.plusJakartaSans(
                                      fontWeight: FontWeight.w600,
                                      fontSize: 12,
                                    ),
                                  ),
                                  const SizedBox(height: 2),
                                  Text(
                                    cleanTanggal,
                                    style: GoogleFonts.plusJakartaSans(
                                      fontSize: 10,
                                      color: AppTheme.textGrey,
                                    ),
                                  ),
                                ],
                              ),
                            ),
                          ),

                          // Badge Status
                          Container(
                            padding: const EdgeInsets.symmetric(
                                horizontal: 8, vertical: 4),
                            decoration: BoxDecoration(
                              color: bg,
                              borderRadius: BorderRadius.circular(6),
                            ),
                            child: Text(
                              status,
                              style: GoogleFonts.plusJakartaSans(
                                color: txt,
                                fontSize: 10,
                                fontWeight: FontWeight.bold,
                              ),
                            ),
                          ),
                          const SizedBox(width: 4),

                          // Tombol Edit (nonaktif saat status bukan Menunggu Verifikasi)
                          IconButton(
                            icon: Icon(
                              Icons.edit_outlined,
                              color: bisaDiedit
                                  ? Colors.blue
                                  : Colors.grey.shade400,
                              size: 20,
                            ),
                            tooltip: bisaDiedit
                                ? 'Edit Laporan'
                                : 'Laporan hanya dapat diedit saat Menunggu Verifikasi',
                            onPressed: bisaDiedit
                                ? () => _tampilkanDialogEdit(itemMap)
                                : null,
                          ),

                          // Tombol Hapus
                          IconButton(
                            icon: const Icon(Icons.delete_outline,
                                color: Colors.red, size: 20),
                            tooltip: 'Hapus Laporan',
                            onPressed: () => _hapus(idLaporan),
                          ),
                        ],
                      ),
                    );
                  },
                ),
    );
  }
}

class _EditLaporanDialog extends StatefulWidget {
  const _EditLaporanDialog({
    required this.kategori,
    required this.lokasi,
    required this.kronologi,
  });

  final String kategori;
  final String lokasi;
  final String kronologi;

  @override
  State<_EditLaporanDialog> createState() => _EditLaporanDialogState();
}

class _EditLaporanDialogState extends State<_EditLaporanDialog> {
  late final TextEditingController _kategoriController;
  late final TextEditingController _lokasiController;
  late final TextEditingController _kronologiController;

  @override
  void initState() {
    super.initState();
    _kategoriController = TextEditingController(text: widget.kategori);
    _lokasiController = TextEditingController(text: widget.lokasi);
    _kronologiController = TextEditingController(text: widget.kronologi);
  }

  @override
  void dispose() {
    _kategoriController.dispose();
    _lokasiController.dispose();
    _kronologiController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
      title: Text(
        'Edit Laporan',
        style: GoogleFonts.plusJakartaSans(
          fontWeight: FontWeight.bold,
          color: AppTheme.primaryPink,
        ),
      ),
      content: SingleChildScrollView(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            TextField(
              controller: _kategoriController,
              style: GoogleFonts.plusJakartaSans(fontSize: 13),
              decoration: const InputDecoration(
                labelText: 'Kategori Kejadian',
                border: OutlineInputBorder(),
                contentPadding:
                    EdgeInsets.symmetric(horizontal: 12, vertical: 10),
              ),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: _lokasiController,
              style: GoogleFonts.plusJakartaSans(fontSize: 13),
              decoration: const InputDecoration(
                labelText: 'Lokasi Kejadian',
                border: OutlineInputBorder(),
                contentPadding:
                    EdgeInsets.symmetric(horizontal: 12, vertical: 10),
              ),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: _kronologiController,
              maxLines: 3,
              style: GoogleFonts.plusJakartaSans(fontSize: 13),
              decoration: const InputDecoration(
                labelText: 'Kronologi Singkat',
                border: OutlineInputBorder(),
                contentPadding: EdgeInsets.all(12),
              ),
            ),
          ],
        ),
      ),
      actions: [
        TextButton(
          onPressed: () {
            FocusScope.of(context).unfocus();
            Navigator.pop(context);
          },
          child: const Text('Batal', style: TextStyle(color: Colors.grey)),
        ),
        ElevatedButton(
          style: ElevatedButton.styleFrom(
            backgroundColor: AppTheme.primaryPink,
            shape:
                RoundedRectangleBorder(borderRadius: BorderRadius.circular(8)),
          ),
          onPressed: () {
            FocusScope.of(context).unfocus();
            Navigator.pop(context, {
              'kategori': _kategoriController.text,
              'lokasi': _lokasiController.text,
              'kronologi': _kronologiController.text,
            });
          },
          child: const Text(
            'Simpan Perubahan',
            style: TextStyle(color: Colors.white),
          ),
        ),
      ],
    );
  }
}
