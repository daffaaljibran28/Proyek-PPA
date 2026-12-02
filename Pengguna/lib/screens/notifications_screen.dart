import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:http/http.dart' as http;

import '../screens/detail_screen.dart';
import '../theme.dart';

class NotificationsScreen extends StatefulWidget {
  final Future<void> Function()? onUnreadCountChanged;

  const NotificationsScreen({
    super.key,
    this.onUnreadCountChanged,
  });

  @override
  State<NotificationsScreen> createState() => _NotificationsScreenState();
}

class _NotificationsScreenState extends State<NotificationsScreen> {
  final List<Map<String, dynamic>> _notifications = [];
  final Set<String> _processingNotificationIds = {};
  final ScrollController _scrollController = ScrollController();
  bool _isLoading = true;
  bool _isRefreshing = false;
  bool _isLoadingMore = false;
  bool _hasMore = false;
  bool _loadMoreError = false;
  int _currentPage = 0;
  String? _loadError;

  @override
  void initState() {
    super.initState();
    _scrollController.addListener(_onScroll);
    _loadNotifications(reset: true, initial: true);
  }

  @override
  void dispose() {
    _scrollController
      ..removeListener(_onScroll)
      ..dispose();
    super.dispose();
  }

  void _onScroll() {
    if (!_scrollController.hasClients ||
        _scrollController.position.extentAfter > 240 ||
        _isLoading ||
        _isRefreshing ||
        _isLoadingMore ||
        _loadMoreError ||
        !_hasMore) {
      return;
    }

    _loadNotifications(reset: false);
  }

  Future<void> _loadNotifications({
    required bool reset,
    bool initial = false,
  }) async {
    if (reset) {
      if (_isRefreshing || _isLoadingMore || (!initial && _isLoading)) {
        return;
      }
      setState(() {
        _loadError = null;
        if (initial || _notifications.isEmpty) {
          _isLoading = true;
        } else {
          _isRefreshing = true;
        }
      });
    } else {
      if (_isLoadingMore || _isRefreshing || _isLoading || !_hasMore) {
        return;
      }
      setState(() {
        _isLoadingMore = true;
        _loadMoreError = false;
      });
    }

    final page = reset ? 1 : _currentPage + 1;
    try {
      final uri = Uri.parse('${AppTheme.apiUrl}/notifikasi').replace(
        queryParameters: {'page': '$page'},
      );
      final response = await http.get(
        uri,
        headers: UserSession.authHeaders(),
      );
      if (response.statusCode != 200) {
        throw StateError(
          'Notifikasi gagal dimuat (${response.statusCode}).',
        );
      }

      final responseData = _decodeObject(response.body);
      final rawItems = responseData['data'];
      if (responseData['status'] != 'success' || rawItems is! List) {
        throw const FormatException('Respons notifikasi tidak valid.');
      }

      final items = rawItems.map((item) {
        if (item is! Map) {
          throw const FormatException('Data notifikasi tidak valid.');
        }
        return Map<String, dynamic>.from(item);
      }).toList();
      final pagination = responseData['pagination'];
      final hasMore = pagination is Map && pagination['has_more'] == true;

      if (!mounted) return;
      setState(() {
        if (reset) {
          _notifications
            ..clear()
            ..addAll(items);
        } else {
          _notifications.addAll(items);
        }
        _currentPage = page;
        _hasMore = hasMore;
        _loadMoreError = false;
        _loadError = null;
      });
    } catch (error, stackTrace) {
      debugPrint('Gagal memuat notifikasi: $error');
      debugPrintStack(stackTrace: stackTrace);
      if (mounted) {
        String? feedback;
        setState(() {
          if (reset) {
            if (_notifications.isEmpty) {
              _loadError =
                  'Notifikasi belum dapat dimuat. Periksa koneksi Anda.';
            } else if (!initial) {
              feedback =
                  'Notifikasi gagal diperbarui. Data sebelumnya tetap ditampilkan.';
            }
          } else {
            _loadMoreError = true;
            feedback = 'Notifikasi berikutnya gagal dimuat.';
          }
        });
        if (feedback != null) _showMessage(feedback!);
      }
    } finally {
      if (mounted) {
        setState(() {
          _isLoading = false;
          _isRefreshing = false;
          _isLoadingMore = false;
        });
      }
    }
  }

  Map<String, dynamic> _decodeObject(String body) {
    final decoded = jsonDecode(body);
    if (decoded is! Map) {
      throw const FormatException('Respons server tidak valid.');
    }
    return Map<String, dynamic>.from(decoded);
  }

  Future<void> _refreshNotifications() {
    return _loadNotifications(reset: true);
  }

  void _showMessage(String message) {
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(
          message,
          style: GoogleFonts.plusJakartaSans(color: Colors.white),
        ),
      ),
    );
  }

  String _textValue(dynamic value, String fallback) {
    if (value is String && value.trim().isNotEmpty) {
      return value.trim();
    }
    return fallback;
  }

  String _formatTime(dynamic raw) {
    if (raw == null) return '';
    final value = raw.toString().trim();
    if (value.isEmpty) return '';

    final parsed = DateTime.tryParse(value);
    if (parsed == null) {
      return value.replaceFirst('T', ' ').split('.').first;
    }

    final local = parsed.toLocal();
    final day = local.day.toString().padLeft(2, '0');
    final month = local.month.toString().padLeft(2, '0');
    final hour = local.hour.toString().padLeft(2, '0');
    final minute = local.minute.toString().padLeft(2, '0');
    return '$day-$month-${local.year} $hour:$minute';
  }

  Future<void> _markAsRead(Map<String, dynamic> item) async {
    final notificationId = item['id']?.toString();
    if (notificationId == null || notificationId.isEmpty) {
      throw const FormatException('ID notifikasi tidak tersedia.');
    }

    final response = await http.patch(
      Uri.parse(
        '${AppTheme.apiUrl}/notifikasi/${Uri.encodeComponent(notificationId)}/read',
      ),
      headers: UserSession.authHeaders(),
    );
    if (response.statusCode != 200) {
      throw StateError(
        'Notifikasi gagal ditandai dibaca (${response.statusCode}).',
      );
    }

    final responseData = _decodeObject(response.body);
    final data = responseData['data'];
    if (responseData['status'] != 'success' ||
        data is! Map ||
        data['read_at'] is! String ||
        (data['read_at'] as String).isEmpty) {
      throw const FormatException('Respons mark-as-read tidak valid.');
    }

    final currentIndex = _notifications.indexWhere(
      (notification) => notification['id']?.toString() == notificationId,
    );
    if (mounted && currentIndex >= 0) {
      setState(() {
        _notifications[currentIndex] = {
          ..._notifications[currentIndex],
          'read_at': data['read_at'],
        };
      });
    }
    await widget.onUnreadCountChanged?.call();
  }

  Future<Map<String, dynamic>?> _findReport(dynamic reportId) async {
    if (reportId == null || reportId.toString().isEmpty) return null;

    final response = await http.get(
      Uri.parse('${AppTheme.apiUrl}/riwayat'),
      headers: UserSession.authHeaders(),
    );
    if (response.statusCode != 200) {
      throw StateError(
        'Riwayat laporan gagal dimuat (${response.statusCode}).',
      );
    }

    final responseData = _decodeObject(response.body);
    final rawReports = responseData['data'];
    if (responseData['status'] != 'success' || rawReports is! List) {
      throw const FormatException('Respons riwayat laporan tidak valid.');
    }

    for (final rawReport in rawReports) {
      if (rawReport is! Map) continue;
      final report = Map<String, dynamic>.from(rawReport);
      final id = report['id_laporan'] ?? report['id'];
      if (id?.toString() == reportId.toString()) {
        return report;
      }
    }
    return null;
  }

  Future<void> _openNotification(
    Map<String, dynamic> item,
    int index,
  ) async {
    final notificationId = item['id']?.toString();
    final processingKey = notificationId == null || notificationId.isEmpty
        ? 'index-$index'
        : notificationId;
    if (_processingNotificationIds.contains(processingKey)) return;

    setState(() => _processingNotificationIds.add(processingKey));
    var markingAsRead = item['read_at'] == null;
    try {
      if (markingAsRead) {
        await _markAsRead(item);
        markingAsRead = false;
      }

      final reportId = item['report_id'] ?? item['id_laporan'];
      if (reportId == null || reportId.toString().isEmpty) {
        _showMessage('Laporan tidak tersedia.');
        return;
      }

      final report = await _findReport(reportId);
      if (!mounted) return;
      if (report == null) {
        _showMessage('Laporan tidak tersedia.');
        return;
      }

      await Navigator.of(context).push<void>(
        MaterialPageRoute<void>(
          builder: (_) => DetailPage(laporan: report),
        ),
      );
    } catch (error, stackTrace) {
      debugPrint('Gagal membuka notifikasi: $error');
      debugPrintStack(stackTrace: stackTrace);
      _showMessage(
        markingAsRead
            ? 'Notifikasi gagal ditandai dibaca. Coba lagi.'
            : 'Detail laporan tidak dapat dimuat. Coba lagi.',
      );
    } finally {
      if (mounted) {
        setState(() => _processingNotificationIds.remove(processingKey));
      }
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

  Widget _buildNotificationCard(
    Map<String, dynamic> item,
    int index,
  ) {
    final isUnread = item['read_at'] == null;
    final notificationId = item['id']?.toString();
    final processingKey = notificationId == null || notificationId.isEmpty
        ? 'index-$index'
        : notificationId;
    final isProcessing = _processingNotificationIds.contains(processingKey);
    final reportNumber = _textValue(
      item['report_number'] ?? item['nomor_laporan'],
      'Pembaruan laporan',
    );
    final status = _textValue(item['status'], '-');
    final message = _textValue(
      item['message'] ?? item['pesan'],
      'Detail pembaruan tidak tersedia.',
    );
    final time = _formatTime(item['created_at'] ?? item['updated_at']);

    return Material(
      color: Colors.transparent,
      child: InkWell(
        borderRadius: BorderRadius.circular(12),
        onTap: isProcessing ? null : () => _openNotification(item, index),
        child: Ink(
          padding: const EdgeInsets.all(14),
          decoration: BoxDecoration(
            color: isUnread ? const Color(0xFFFFF7F9) : Colors.white,
            border: Border.all(
              color: isUnread ? AppTheme.borderPink : const Color(0xFFF0F0F2),
            ),
            borderRadius: BorderRadius.circular(12),
          ),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      reportNumber,
                      style: GoogleFonts.plusJakartaSans(
                        fontSize: 12,
                        fontWeight: FontWeight.bold,
                        color: AppTheme.primaryPink,
                      ),
                    ),
                    const SizedBox(height: 4),
                    Text(
                      'Status: $status',
                      style: GoogleFonts.plusJakartaSans(
                        fontSize: 11,
                        fontWeight: FontWeight.w600,
                        color: AppTheme.textDark,
                      ),
                    ),
                    const SizedBox(height: 8),
                    Text(
                      message,
                      style: GoogleFonts.plusJakartaSans(
                        fontSize: 12,
                        color: AppTheme.textDark,
                        height: 1.4,
                      ),
                    ),
                    if (time.isNotEmpty) ...[
                      const SizedBox(height: 8),
                      Text(
                        time,
                        style: GoogleFonts.plusJakartaSans(
                          fontSize: 10,
                          color: AppTheme.textGrey,
                        ),
                      ),
                    ],
                  ],
                ),
              ),
              if (isProcessing)
                const Padding(
                  padding: EdgeInsets.only(left: 12, top: 4),
                  child: SizedBox(
                    width: 18,
                    height: 18,
                    child: CircularProgressIndicator(
                      strokeWidth: 2,
                      color: AppTheme.primaryPink,
                    ),
                  ),
                )
              else if (isUnread)
                const Padding(
                  padding: EdgeInsets.only(left: 12, top: 5),
                  child: Icon(
                    Icons.circle,
                    size: 9,
                    color: AppTheme.primaryPink,
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppTheme.bgLight,
      appBar: PreferredSize(
        preferredSize: const Size.fromHeight(88),
        child: ClipPath(
          clipper: _NotificationHeaderClipper(),
          child: Container(
            width: double.infinity,
            padding: const EdgeInsets.fromLTRB(20, 16, 20, 28),
            decoration: const BoxDecoration(
              gradient: LinearGradient(
                begin: Alignment.topLeft,
                end: Alignment.bottomRight,
                colors: [Color(0xFFFF719B), AppTheme.primaryPink],
              ),
            ),
            child: Row(
              children: [
                Container(
                  width: 44,
                  height: 44,
                  decoration: BoxDecoration(
                    color: Colors.white.withValues(alpha: 0.16),
                    shape: BoxShape.circle,
                    border: Border.all(
                      color: Colors.white.withValues(alpha: 0.24),
                    ),
                  ),
                  child: IconButton(
                    tooltip: 'Kembali',
                    icon: const Icon(
                      Icons.arrow_back_rounded,
                      color: Colors.white,
                      size: 22,
                    ),
                    onPressed: () async {
                      await Navigator.maybePop(context);
                    },
                  ),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Text(
                    'Pembaruan Laporan',
                    style: GoogleFonts.plusJakartaSans(
                      color: Colors.white,
                      fontSize: 16,
                      fontWeight: FontWeight.bold,
                    ),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
      body: RefreshIndicator(
        color: AppTheme.primaryPink,
        onRefresh: _refreshNotifications,
        child: _isLoading
            ? _stateList(
                const CircularProgressIndicator(color: AppTheme.primaryPink),
              )
            : _loadError != null
                ? _stateList(
                    Column(
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: [
                        Text(
                          _loadError!,
                          textAlign: TextAlign.center,
                          style: GoogleFonts.plusJakartaSans(
                            fontSize: 13,
                            color: AppTheme.textGrey,
                          ),
                        ),
                        const SizedBox(height: 12),
                        TextButton(
                          onPressed: () => _loadNotifications(reset: true),
                          child: const Text('Coba lagi'),
                        ),
                      ],
                    ),
                  )
                : _notifications.isEmpty
                    ? _stateList(
                        Text(
                          'Belum ada catatan atau pembaruan dari admin.',
                          textAlign: TextAlign.center,
                          style: GoogleFonts.plusJakartaSans(
                            fontSize: 13,
                            color: AppTheme.textGrey,
                          ),
                        ),
                      )
                    : ListView.separated(
                        controller: _scrollController,
                        physics: const AlwaysScrollableScrollPhysics(),
                        padding: const EdgeInsets.fromLTRB(20, 16, 20, 24),
                        itemCount: _notifications.length + (_hasMore ? 1 : 0),
                        separatorBuilder: (_, __) => const SizedBox(height: 10),
                        itemBuilder: (context, index) {
                          if (index == _notifications.length) {
                            if (_isLoadingMore) {
                              return const Padding(
                                padding: EdgeInsets.all(12),
                                child: Center(
                                  child: CircularProgressIndicator(
                                    color: AppTheme.primaryPink,
                                  ),
                                ),
                              );
                            }
                            if (_loadMoreError) {
                              return Center(
                                child: TextButton(
                                  onPressed: () =>
                                      _loadNotifications(reset: false),
                                  child: const Text('Coba muat lagi'),
                                ),
                              );
                            }
                            return const SizedBox(height: 12);
                          }
                          return _buildNotificationCard(
                            _notifications[index],
                            index,
                          );
                        },
                      ),
      ),
    );
  }
}

class _NotificationHeaderClipper extends CustomClipper<Path> {
  @override
  Path getClip(Size size) {
    final path = Path();
    path.lineTo(0, size.height - 16);
    path.quadraticBezierTo(
      size.width * 0.25,
      size.height + 4,
      size.width * 0.5,
      size.height - 10,
    );
    path.quadraticBezierTo(
      size.width * 0.75,
      size.height - 24,
      size.width,
      size.height - 10,
    );
    path.lineTo(size.width, 0);
    path.close();
    return path;
  }

  @override
  bool shouldReclip(CustomClipper<Path> oldClipper) => false;
}
