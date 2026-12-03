import 'dart:async';
import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:http/http.dart' show Client, ClientException;

import '../app_theme.dart';
import '../models/petugas_notification.dart';
import '../models/petugas_user.dart';
import '../petugas_api.dart';
import '../petugas_session.dart';
import 'login_screen.dart';

class NotificationsScreen extends StatefulWidget {
  const NotificationsScreen({
    super.key,
    required this.user,
    required this.onRefreshUnreadCount,
    required this.onOpenReport,
    this.client,
  });

  final PetugasUser user;
  final Future<void> Function() onRefreshUnreadCount;
  final Future<void> Function(int reportId) onOpenReport;
  final Client? client;

  @override
  State<NotificationsScreen> createState() => _NotificationsScreenState();
}

class _NotificationsScreenState extends State<NotificationsScreen> {
  late final PetugasApi _api;
  late final bool _ownsApiClient;
  final ScrollController _scrollController = ScrollController();
  final Set<String> _processingIds = {};

  List<PetugasNotification> _notifications = const [];
  int _currentPage = 0;
  int _perPage = 15;
  bool _hasMore = false;
  bool _isLoading = true;
  bool _isLoadingMore = false;
  bool _loadMoreError = false;
  bool _sessionExpired = false;
  String? _errorMessage;
  int _requestVersion = 0;

  @override
  void initState() {
    super.initState();
    _ownsApiClient = widget.client == null;
    _api = PetugasApi(client: widget.client);
    _scrollController.addListener(_onScroll);
    unawaited(_loadFirstPage());
  }

  @override
  void dispose() {
    _requestVersion++;
    _scrollController
      ..removeListener(_onScroll)
      ..dispose();
    if (_ownsApiClient) _api.close();
    super.dispose();
  }

  void _onScroll() {
    if (!_scrollController.hasClients ||
        _scrollController.position.extentAfter > 240) {
      return;
    }
    unawaited(_loadMore());
  }

  Future<void> _refreshNotifications() async {
    await _loadFirstPage();
  }

  Future<void> _loadFirstPage() async {
    if (_sessionExpired) return;
    final requestVersion = ++_requestVersion;

    setState(() {
      _isLoading = true;
      _errorMessage = null;
      _isLoadingMore = false;
      _loadMoreError = false;
    });

    await _fetchPage(
      page: 1,
      requestVersion: requestVersion,
      replaceCurrent: true,
    );
  }

  Future<void> _loadMore({bool retry = false}) async {
    if (_sessionExpired ||
        !_hasMore ||
        _isLoading ||
        _isLoadingMore ||
        (_loadMoreError && !retry)) {
      return;
    }

    final requestedPage = _currentPage + 1;
    final requestVersion = _requestVersion;
    setState(() {
      _isLoadingMore = true;
      _loadMoreError = false;
    });

    await _fetchPage(
      page: requestedPage,
      requestVersion: requestVersion,
      replaceCurrent: false,
    );
  }

  Future<void> _fetchPage({
    required int page,
    required int requestVersion,
    required bool replaceCurrent,
  }) async {
    try {
      final response = await _api
          .request(
            method: 'GET',
            path: '/petugas/notifikasi',
            token: widget.user.token,
            queryParameters: {'page': '$page'},
          )
          .timeout(const Duration(seconds: 20));

      if (!mounted || requestVersion != _requestVersion) return;
      if (response.statusCode == 401) {
        await _handleExpiredSession();
        return;
      }

      final payload = _decodeResponse(response.body);
      if (response.statusCode != 200) {
        throw _NotificationsException(
          _messageForStatus(response.statusCode, payload),
        );
      }

      final result = PetugasNotificationPage.fromJson(
        payload,
        requestedPage: page,
      );
      if (!replaceCurrent && result.perPage != _perPage) {
        throw const FormatException(
          'Jumlah data per halaman berubah saat memuat notifikasi.',
        );
      }

      if (!mounted || requestVersion != _requestVersion) return;
      setState(() {
        if (replaceCurrent) {
          _notifications = result.notifications;
        } else {
          _notifications = _appendWithoutDuplicates(
            _notifications,
            result.notifications,
          );
        }
        _currentPage = result.currentPage;
        _perPage = result.perPage;
        _hasMore = result.hasMore;
        _isLoading = false;
        _isLoadingMore = false;
        _loadMoreError = false;
        _errorMessage = null;
      });
    } on TimeoutException {
      _setPageError(
        requestVersion,
        replaceCurrent,
        'Server tidak dapat dihubungi. Periksa koneksi, lalu coba lagi.',
      );
    } on ClientException {
      _setPageError(
        requestVersion,
        replaceCurrent,
        'Server tidak dapat dihubungi. Periksa alamat API dan koneksi.',
      );
    } on _NotificationsException catch (error) {
      _setPageError(requestVersion, replaceCurrent, error.message);
    } on FormatException {
      _setPageError(
        requestVersion,
        replaceCurrent,
        'Respons notifikasi dari server tidak valid.',
      );
    } catch (_) {
      _setPageError(
        requestVersion,
        replaceCurrent,
        'Notifikasi gagal dimuat. Silakan coba lagi.',
      );
    }
  }

  List<PetugasNotification> _appendWithoutDuplicates(
    List<PetugasNotification> current,
    List<PetugasNotification> next,
  ) {
    final ids = current.map((notification) => notification.id).toSet();
    return [
      ...current,
      ...next.where((notification) => ids.add(notification.id)),
    ];
  }

  void _setPageError(int requestVersion, bool replaceCurrent, String message) {
    if (!mounted || requestVersion != _requestVersion) return;

    final showMessage = !replaceCurrent || _notifications.isNotEmpty;
    setState(() {
      _isLoading = false;
      _isLoadingMore = false;
      if (replaceCurrent && _notifications.isEmpty) {
        _errorMessage = message;
      } else {
        _loadMoreError = !replaceCurrent;
      }
    });

    if (showMessage) _showMessage(message);
  }

  Future<void> _openNotification(PetugasNotification notification) async {
    if (!_processingIds.add(notification.id)) return;
    setState(() {});

    try {
      final response = await _api
          .request(
            method: 'PATCH',
            path:
                '/petugas/notifikasi/${Uri.encodeComponent(notification.id)}/read',
            token: widget.user.token,
          )
          .timeout(const Duration(seconds: 20));

      if (!mounted) return;
      if (response.statusCode == 401) {
        await _handleExpiredSession();
        return;
      }

      final payload = _decodeResponse(response.body);
      if (response.statusCode < 200 || response.statusCode >= 300) {
        throw _NotificationsException(
          _messageForStatus(response.statusCode, payload),
        );
      }

      final data = payload['data'];
      if (payload['status'] != 'success' || data is! Map) {
        throw const FormatException('Respons tandai dibaca tidak valid.');
      }
      final readAt = data['read_at'];
      if (readAt is! String || readAt.trim().isEmpty) {
        throw const FormatException(
          'Waktu baca notifikasi tidak tersedia pada respons server.',
        );
      }

      setState(() {
        _notifications = _notifications
            .map(
              (item) =>
                  item.id == notification.id ? item.withReadAt(readAt) : item,
            )
            .toList(growable: false);
      });

      try {
        await widget.onRefreshUnreadCount();
      } catch (_) {
        _showMessage('Jumlah notifikasi belum dapat diperbarui.');
      }

      if (!mounted || _sessionExpired) return;
      if (notification.event == 'initial_assignment') {
        await widget.onOpenReport(notification.reportId);
      }
    } on TimeoutException {
      _showMessage('Server tidak merespons. Notifikasi belum dapat dibaca.');
    } on ClientException {
      _showMessage(
        'Server tidak dapat dihubungi. Notifikasi belum dapat dibaca.',
      );
    } on _NotificationsException catch (error) {
      _showMessage(error.message);
    } on FormatException {
      _showMessage(
        'Respons server tidak valid. Notifikasi belum dapat dibaca.',
      );
    } catch (_) {
      _showMessage('Notifikasi gagal diproses. Silakan coba lagi.');
    } finally {
      if (mounted) {
        setState(() => _processingIds.remove(notification.id));
      }
    }
  }

  Future<void> _handleExpiredSession() async {
    if (_sessionExpired) return;
    _sessionExpired = true;
    await PetugasSession.clear();
    if (!mounted) return;
    Navigator.of(context).pushAndRemoveUntil(
      MaterialPageRoute<void>(builder: (_) => const LoginScreen()),
      (route) => false,
    );
  }

  Map<String, dynamic> _decodeResponse(String body) {
    final decoded = jsonDecode(body);
    if (decoded is! Map) {
      throw const FormatException('Respons API bukan objek JSON.');
    }
    return Map<String, dynamic>.from(decoded);
  }

  String _messageForStatus(int statusCode, Map<String, dynamic> payload) {
    if (statusCode == 403) {
      return _serverMessage(payload) ??
          'Akses ditolak atau akun Petugas tidak aktif.';
    }
    if (statusCode == 404) {
      return _serverMessage(payload) ?? 'Notifikasi tidak ditemukan.';
    }
    if (statusCode >= 500) {
      return 'Terjadi gangguan pada server. Silakan coba lagi nanti.';
    }
    return _serverMessage(payload) ?? 'Permintaan notifikasi gagal.';
  }

  String? _serverMessage(Map<String, dynamic> payload) {
    final message = payload['message'];
    if (message is String && message.trim().isNotEmpty) return message.trim();
    return null;
  }

  void _showMessage(String message) {
    if (!mounted) return;
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text(message)));
  }

  String _formatDateTime(String? value) {
    if (value == null || value.isEmpty) return '';
    final parsed = DateTime.tryParse(value);
    if (parsed == null) return value;
    final local = parsed.toLocal();
    final day = local.day.toString().padLeft(2, '0');
    final month = local.month.toString().padLeft(2, '0');
    final hour = local.hour.toString().padLeft(2, '0');
    final minute = local.minute.toString().padLeft(2, '0');
    return '$day/$month/${local.year} $hour:$minute';
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppTheme.background,
      body: SafeArea(
        child: Column(
          children: [
            const _NotificationsHeader(),
            Expanded(
              child: RefreshIndicator(
                color: AppTheme.primaryPink,
                onRefresh: _refreshNotifications,
                child: ListView(
                  controller: _scrollController,
                  physics: const AlwaysScrollableScrollPhysics(),
                  padding: const EdgeInsets.fromLTRB(18, 12, 18, 24),
                  children: [
                    if (_isLoading && _notifications.isEmpty)
                      const _ListState(
                        child: CircularProgressIndicator(
                          color: AppTheme.primaryPink,
                        ),
                      )
                    else if (_errorMessage != null && _notifications.isEmpty)
                      _ErrorState(
                        message: _errorMessage!,
                        onRetry: _loadFirstPage,
                      )
                    else if (_notifications.isEmpty)
                      const _EmptyState()
                    else
                      ..._notifications.map(
                        (notification) => _NotificationCard(
                          notification: notification,
                          isProcessing: _processingIds.contains(
                            notification.id,
                          ),
                          formatDateTime: _formatDateTime,
                          onTap: () => _openNotification(notification),
                        ),
                      ),
                    if (_isLoadingMore)
                      const _ListState(
                        child: CircularProgressIndicator(
                          color: AppTheme.primaryPink,
                        ),
                      ),
                    if (_loadMoreError)
                      _LoadMoreError(onRetry: () => _loadMore(retry: true)),
                    if (_hasMore && !_isLoadingMore && !_loadMoreError)
                      const SizedBox(height: 12),
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _NotificationsHeader extends StatelessWidget {
  const _NotificationsHeader();

  @override
  Widget build(BuildContext context) {
    return ClipPath(
      clipper: _NotificationsHeaderWaveClipper(),
      child: Container(
        width: double.infinity,
        padding: const EdgeInsets.fromLTRB(20, 16, 20, 28),
        decoration: const BoxDecoration(
          gradient: LinearGradient(
            begin: Alignment.topLeft,
            end: Alignment.bottomRight,
            colors: [
              Color(0xFFFF719B),
              Color(0xFFE0245E),
            ],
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
                onPressed: () => Navigator.of(context).maybePop(),
                padding: EdgeInsets.zero,
                constraints: const BoxConstraints.tightFor(
                  width: 44,
                  height: 44,
                ),
                tooltip: 'Kembali',
                icon: const Icon(
                  Icons.arrow_back_rounded,
                  color: Colors.white,
                  size: 22,
                ),
              ),
            ),
            const SizedBox(width: 10),
            Container(
              width: 42,
              height: 42,
              padding: const EdgeInsets.all(5),
              decoration: BoxDecoration(
                color: Colors.white,
                shape: BoxShape.circle,
                boxShadow: [
                  BoxShadow(
                    color: Colors.black.withValues(alpha: 0.08),
                    blurRadius: 8,
                    offset: const Offset(0, 3),
                  ),
                ],
              ),
              child: Image.asset(
                'assets/images/logo.png',
                fit: BoxFit.contain,
              ),
            ),
            const SizedBox(width: 9),
            Expanded(
              child: Text(
                'Notifikasi',
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: Theme.of(context).textTheme.titleLarge?.copyWith(
                  color: Colors.white,
                  fontSize: 17,
                  fontWeight: FontWeight.w800,
                  height: 1.1,
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _NotificationsHeaderWaveClipper extends CustomClipper<Path> {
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

class _NotificationCard extends StatelessWidget {
  const _NotificationCard({
    required this.notification,
    required this.isProcessing,
    required this.formatDateTime,
    required this.onTap,
  });

  final PetugasNotification notification;
  final bool isProcessing;
  final String Function(String?) formatDateTime;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final isUnread = notification.readAt == null;
    final reportNumber = notification.reportNumber?.trim();
    final reportTitle = reportNumber == null || reportNumber.isEmpty
        ? 'Laporan #${notification.reportId}'
        : reportNumber;
    final assignedAt = formatDateTime(notification.assignedAt);
    final createdAt = formatDateTime(notification.createdAt);
    final isInitialAssignment = notification.event == 'initial_assignment';
    final canOpenReport = isInitialAssignment;
    final title = isInitialAssignment
        ? 'Penugasan baru'
        : 'Pembaruan penugasan laporan';

    return Card(
      margin: const EdgeInsets.only(bottom: 12),
      color: Colors.white,
      elevation: 0,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(18),
        side: BorderSide(
          color: isUnread ? AppTheme.primaryPink : AppTheme.borderPink,
          width: isUnread ? 1.5 : 1,
        ),
      ),
      child: InkWell(
        onTap: isProcessing ? null : onTap,
        borderRadius: BorderRadius.circular(18),
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Padding(
                padding: const EdgeInsets.only(top: 3),
                child: Icon(
                  isUnread ? Icons.markunread_outlined : Icons.drafts_outlined,
                  color: isUnread ? AppTheme.primaryPink : AppTheme.textGrey,
                  size: 22,
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      title,
                      style: Theme.of(context).textTheme.bodyLarge?.copyWith(
                        color: AppTheme.textDark,
                        fontWeight: isUnread
                            ? FontWeight.w800
                            : FontWeight.w600,
                      ),
                    ),
                    const SizedBox(height: 5),
                    Text(
                      reportTitle,
                      style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                        color: AppTheme.primaryPink,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                    if (assignedAt.isNotEmpty) ...[
                      const SizedBox(height: 8),
                      _NotificationTime(label: 'Ditugaskan', value: assignedAt),
                    ],
                    if (createdAt.isNotEmpty) ...[
                      const SizedBox(height: 5),
                      _NotificationTime(
                        label: isInitialAssignment ? 'Diterima' : 'Notifikasi',
                        value: createdAt,
                      ),
                    ],
                  ],
                ),
              ),
              const SizedBox(width: 8),
              if (isProcessing)
                const SizedBox(
                  width: 20,
                  height: 20,
                  child: CircularProgressIndicator(
                    strokeWidth: 2,
                    color: AppTheme.primaryPink,
                  ),
                )
              else if (canOpenReport)
                Icon(
                  Icons.chevron_right,
                  color: isUnread ? AppTheme.primaryPink : AppTheme.textGrey,
                ),
            ],
          ),
        ),
      ),
    );
  }
}

class _NotificationTime extends StatelessWidget {
  const _NotificationTime({required this.label, required this.value});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        const Icon(Icons.schedule_outlined, size: 14, color: AppTheme.textGrey),
        const SizedBox(width: 6),
        Expanded(
          child: Text(
            '$label: $value',
            style: Theme.of(context).textTheme.bodySmall
                ?.copyWith(color: AppTheme.textGrey),
          ),
        ),
      ],
    );
  }
}

class _ListState extends StatelessWidget {
  const _ListState({required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) {
    return SizedBox(height: 280, child: Center(child: child));
  }
}

class _EmptyState extends StatelessWidget {
  const _EmptyState();

  @override
  Widget build(BuildContext context) {
    return const _ListState(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(Icons.notifications_none, color: AppTheme.textGrey, size: 50),
          SizedBox(height: 12),
          Text('Belum ada notifikasi penugasan.'),
        ],
      ),
    );
  }
}

class _ErrorState extends StatelessWidget {
  const _ErrorState({required this.message, required this.onRetry});

  final String message;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    return _ListState(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const Icon(
              Icons.cloud_off_outlined,
              color: AppTheme.textGrey,
              size: 48,
            ),
            const SizedBox(height: 12),
            Text(message, textAlign: TextAlign.center),
            const SizedBox(height: 16),
            FilledButton.icon(
              onPressed: onRetry,
              icon: const Icon(Icons.refresh),
              label: const Text('Coba lagi'),
              style: FilledButton.styleFrom(
                backgroundColor: AppTheme.primaryPink,
                foregroundColor: Colors.white,
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _LoadMoreError extends StatelessWidget {
  const _LoadMoreError({required this.onRetry});

  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 12),
      child: Center(
        child: TextButton.icon(
          onPressed: onRetry,
          icon: const Icon(Icons.refresh),
          label: const Text('Gagal memuat lainnya. Coba lagi'),
          style: TextButton.styleFrom(foregroundColor: AppTheme.primaryPink),
        ),
      ),
    );
  }
}

class _NotificationsException implements Exception {
  const _NotificationsException(this.message);

  final String message;
}
