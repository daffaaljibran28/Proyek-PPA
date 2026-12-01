import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:http/http.dart' as http;

import '../theme.dart';

class NotificationsScreen extends StatefulWidget {
  const NotificationsScreen({super.key});

  @override
  State<NotificationsScreen> createState() => _NotificationsScreenState();
}

class _NotificationsScreenState extends State<NotificationsScreen> {
  late Future<List<Map<String, dynamic>>> _notifikasiFuture;

  @override
  void initState() {
    super.initState();
    _notifikasiFuture = _ambilNotifikasi();
  }

  Future<List<Map<String, dynamic>>> _ambilNotifikasi() async {
    final idPengguna = UserSession.id;
    if (idPengguna == null) return [];

    final response = await http.get(
      Uri.parse('${AppTheme.apiUrl}/notifikasi/$idPengguna'),
      headers: UserSession.authHeaders(),
    );
    if (response.statusCode != 200) {
      throw Exception('Notifikasi gagal dimuat');
    }

    final responseData = jsonDecode(response.body) as Map<String, dynamic>;
    final data = responseData['data'] as List<dynamic>? ?? [];
    return data.map((item) => Map<String, dynamic>.from(item as Map)).toList();
  }

  Future<void> _refreshNotifikasi() async {
    final request = _ambilNotifikasi();
    setState(() {
      _notifikasiFuture = request;
    });
    await request.then<void>((_) {}, onError: (Object _) {});
  }

  String _pesanNotifikasi(Map<String, dynamic> item) {
    for (final key in ['pesan_pelapor', 'pesan', 'deskripsi']) {
      final value = item[key];
      if (value is String &&
          value.trim().isNotEmpty &&
          value.trim().toLowerCase() != 'null') {
        return value.trim();
      }
    }

    switch (item['status_penanganan']) {
      case 'Menunggu Verifikasi':
        return 'Laporan Anda telah diterima dan menunggu verifikasi.';
      case 'Sedang Diproses':
      case 'Diproses':
        return 'Laporan Anda sedang ditindaklanjuti oleh petugas.';
      case 'Selesai':
        return 'Laporan Anda telah selesai ditangani.';
      case 'Ditolak':
        return 'Laporan Anda ditolak. Silakan periksa detail laporan untuk informasi lebih lanjut.';
      default:
        return 'Status laporan Anda telah diperbarui.';
    }
  }

  Widget _stateList(Widget child) {
    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.symmetric(horizontal: 20),
      children: [
        SizedBox(
          height: MediaQuery.of(context).size.height * 0.65,
          child: Center(child: child),
        ),
      ],
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppTheme.bgLight,
      appBar: AppBar(
        title: Text(
          'Pembaruan Laporan',
          style: GoogleFonts.plusJakartaSans(
            fontSize: 16,
            fontWeight: FontWeight.bold,
          ),
        ),
        backgroundColor: AppTheme.primaryPink,
        foregroundColor: Colors.white,
        elevation: 0,
      ),
      body: RefreshIndicator(
        color: AppTheme.primaryPink,
        onRefresh: _refreshNotifikasi,
        child: FutureBuilder<List<Map<String, dynamic>>>(
          future: _notifikasiFuture,
          builder: (context, snapshot) {
            if (snapshot.connectionState == ConnectionState.waiting) {
              return _stateList(
                const CircularProgressIndicator(color: AppTheme.primaryPink),
              );
            }
            if (snapshot.hasError) {
              return _stateList(
                Text(
                  'Notifikasi belum dapat dimuat. Periksa koneksi Anda.',
                  textAlign: TextAlign.center,
                  style: GoogleFonts.plusJakartaSans(
                    fontSize: 13,
                    color: AppTheme.textGrey,
                  ),
                ),
              );
            }

            final items = snapshot.data ?? const <Map<String, dynamic>>[];
            if (items.isEmpty) {
              return _stateList(
                Text(
                  'Belum ada catatan atau pembaruan dari admin.',
                  textAlign: TextAlign.center,
                  style: GoogleFonts.plusJakartaSans(
                    fontSize: 13,
                    color: AppTheme.textGrey,
                  ),
                ),
              );
            }

            return ListView.separated(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: const EdgeInsets.fromLTRB(20, 16, 20, 24),
              itemCount: items.length,
              separatorBuilder: (_, __) => const SizedBox(height: 10),
              itemBuilder: (context, index) {
                final item = items[index];
                final updatedAt = (item['updated_at'] ?? '').toString();
                final waktu = updatedAt.isEmpty
                    ? ''
                    : updatedAt.replaceFirst('T', ' ').split('.').first;

                return Container(
                  padding: const EdgeInsets.all(14),
                  decoration: BoxDecoration(
                    color: const Color(0xFFFFF7F9),
                    border: Border.all(color: AppTheme.borderPink),
                    borderRadius: BorderRadius.circular(12),
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        (item['nomor_laporan'] ?? 'Pembaruan laporan')
                            .toString(),
                        style: GoogleFonts.plusJakartaSans(
                          fontSize: 12,
                          fontWeight: FontWeight.bold,
                          color: AppTheme.primaryPink,
                        ),
                      ),
                      const SizedBox(height: 4),
                      Text(
                        'Status: ${item['status_penanganan'] ?? '-'}',
                        style: GoogleFonts.plusJakartaSans(
                          fontSize: 11,
                          fontWeight: FontWeight.w600,
                          color: AppTheme.textDark,
                        ),
                      ),
                      const SizedBox(height: 8),
                      Text(
                        _pesanNotifikasi(item),
                        style: GoogleFonts.plusJakartaSans(
                          fontSize: 12,
                          color: AppTheme.textDark,
                          height: 1.4,
                        ),
                      ),
                      if (waktu.isNotEmpty) ...[
                        const SizedBox(height: 8),
                        Text(
                          waktu,
                          style: GoogleFonts.plusJakartaSans(
                            fontSize: 10,
                            color: AppTheme.textGrey,
                          ),
                        ),
                      ],
                    ],
                  ),
                );
              },
            );
          },
        ),
      ),
    );
  }
}
