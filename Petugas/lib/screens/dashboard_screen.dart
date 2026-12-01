import 'dart:async';
import 'dart:convert';

import 'package:flutter/foundation.dart' show ValueListenable, ValueNotifier;
import 'package:flutter/material.dart';
import 'package:http/http.dart' show ClientException;

import '../app_theme.dart';
import '../models/laporan.dart';
import '../models/petugas_user.dart';
import '../petugas_api.dart';
import '../petugas_session.dart';
import 'account_screen.dart';
import 'login_screen.dart';
import 'notifications_screen.dart';
import 'report_detail_screen.dart';
import 'reports_screen.dart';

class DashboardScreen extends StatefulWidget {
  const DashboardScreen({super.key, required this.user});

  final PetugasUser user;

  @override
  State<DashboardScreen> createState() => _DashboardScreenState();
}

class _DashboardScreenState extends State<DashboardScreen>
    with WidgetsBindingObserver {
  final PetugasApi _api = PetugasApi();

  AppLifecycleState? _lastAppLifecycleState;
  int _dashboardRequestVersion = 0;
  int _unreadCountRequestVersion = 0;
  bool _dashboardDataChanged = false;
  int _postSaveRefreshInProgressCount = 0;
  final ValueNotifier<int?> _unreadCountNotifier = ValueNotifier<int?>(0);
  String? _name;
  int? _jumlahTugas;
  _DashboardLastReport? _laporanTerakhirDitangani;
  String? _errorMessage;
  bool _isLoading = true;
  bool _sessionExpired = false;

  @override
  void initState() {
    super.initState();
    _lastAppLifecycleState = WidgetsBinding.instance.lifecycleState;
    WidgetsBinding.instance.addObserver(this);
    _loadDashboard();
    _loadUnreadCount();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    final previousState = _lastAppLifecycleState;
    _lastAppLifecycleState = state;

    if (state == AppLifecycleState.resumed &&
        previousState != null &&
        previousState != AppLifecycleState.resumed &&
        !_dashboardDataChanged &&
        _postSaveRefreshInProgressCount == 0 &&
        mounted) {
      unawaited(_refreshDashboard());
    }
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _api.close();
    _unreadCountNotifier.dispose();
    super.dispose();
  }

  Future<void> _refreshDashboard() async {
    await Future.wait<void>([_loadDashboard(), _loadUnreadCount()]);
  }

  void _markDashboardDataChanged() {
    _dashboardDataChanged = true;
  }

  Future<void> _refreshDashboardIfChanged() async {
    if (!mounted || !_dashboardDataChanged) return;
    _dashboardDataChanged = false;
    _postSaveRefreshInProgressCount++;
    try {
      await _refreshDashboard();
    } finally {
      _postSaveRefreshInProgressCount--;
    }
  }

  Future<void> _loadDashboard() async {
    if (!mounted || _sessionExpired) return;
    final requestVersion = ++_dashboardRequestVersion;
    setState(() {
      _isLoading = true;
      _errorMessage = null;
    });

    try {
      final response = await _api
          .request(
            method: 'GET',
            path: '/petugas/dashboard',
            token: widget.user.token,
          )
          .timeout(const Duration(seconds: 20));

      if (!mounted || requestVersion != _dashboardRequestVersion) return;
      if (response.statusCode == 401) {
        await _handleExpiredSession();
        return;
      }

      final payload = _decodeResponse(response.body);
      if (response.statusCode != 200) {
        throw _DashboardException(
          _messageForStatus(response.statusCode, payload),
        );
      }

      final data = payload['data'];
      if (payload['status'] != 'success' || data is! Map) {
        throw const FormatException('Respons dashboard tidak valid.');
      }

      final name = data['name'];
      final count = _parseTaskCount(data['jumlah_tugas']);
      final laporanTerakhirData = data['laporan_terakhir_ditangani'];
      final laporanTerakhir = _parseDashboardLastReport(laporanTerakhirData);

      if (name is! String || name.trim().isEmpty || count == null) {
        throw const FormatException('Data dashboard tidak valid.');
      }

      if (!mounted) return;
      if (requestVersion != _dashboardRequestVersion) return;
      setState(() {
        _name = name.trim();
        _jumlahTugas = count;
        _laporanTerakhirDitangani = laporanTerakhir;
        _isLoading = false;
      });
    } on TimeoutException {
      if (requestVersion != _dashboardRequestVersion) return;
      _setError(
        'Server tidak dapat dihubungi. Periksa koneksi, lalu coba lagi.',
      );
    } on ClientException {
      if (requestVersion != _dashboardRequestVersion) return;
      _setError(
        'Server tidak dapat dihubungi. Periksa alamat API dan koneksi.',
      );
    } on _DashboardException catch (error) {
      if (requestVersion != _dashboardRequestVersion) return;
      _setError(error.message);
    } on FormatException {
      if (requestVersion != _dashboardRequestVersion) return;
      _setError('Respons dashboard dari server tidak valid.');
    } catch (_) {
      if (requestVersion != _dashboardRequestVersion) return;
      _setError('Dashboard gagal dimuat. Silakan coba lagi.');
    }
  }

  Future<void> _loadUnreadCount({bool showError = false}) async {
    if (!mounted || _sessionExpired) return;
    final requestVersion = ++_unreadCountRequestVersion;

    try {
      final response = await _api
          .request(
            method: 'GET',
            path: '/petugas/notifikasi/unread-count',
            token: widget.user.token,
          )
          .timeout(const Duration(seconds: 20));

      if (!mounted || requestVersion != _unreadCountRequestVersion) return;
      if (response.statusCode == 401) {
        _unreadCountNotifier.value = null;
        await _handleExpiredSession();
        return;
      }

      final payload = _decodeResponse(response.body);
      if (response.statusCode != 200) {
        throw _DashboardException(
          _messageForStatus(response.statusCode, payload),
        );
      }

      final data = payload['data'];
      final count = data is Map ? _parseTaskCount(data['unread_count']) : null;
      if (payload['status'] != 'success' || count == null) {
        throw const FormatException('Respons jumlah notifikasi tidak valid.');
      }

      if (!mounted) return;
      _unreadCountNotifier.value = count;
    } on TimeoutException {
      if (requestVersion != _unreadCountRequestVersion) return;
      _setUnreadCountError(
        'Jumlah notifikasi belum dapat dimuat. Periksa koneksi.',
        showError: showError,
      );
    } on ClientException {
      if (requestVersion != _unreadCountRequestVersion) return;
      _setUnreadCountError(
        'Jumlah notifikasi belum dapat dimuat. Periksa koneksi.',
        showError: showError,
      );
    } on _DashboardException catch (error) {
      if (requestVersion != _unreadCountRequestVersion) return;
      _setUnreadCountError(error.message, showError: showError);
    } on FormatException {
      if (requestVersion != _unreadCountRequestVersion) return;
      _setUnreadCountError(
        'Respons jumlah notifikasi dari server tidak valid.',
        showError: showError,
      );
    } catch (_) {
      if (requestVersion != _unreadCountRequestVersion) return;
      _setUnreadCountError(
        'Jumlah notifikasi gagal dimuat.',
        showError: showError,
      );
    }
  }

  void _setUnreadCountError(String message, {required bool showError}) {
    if (!mounted) return;
    _unreadCountNotifier.value = null;
    if (showError) _showMessage(message);
  }

  void _showMessage(String message) {
    if (!mounted) return;
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text(message)));
  }

  Map<String, dynamic> _decodeResponse(String body) {
    final decoded = jsonDecode(body);
    if (decoded is! Map) {
      throw const FormatException('Respons API bukan objek JSON.');
    }
    return Map<String, dynamic>.from(decoded);
  }

  int? _parseTaskCount(Object? value) {
    if (value is int && value >= 0) return value;
    if (value is num && value >= 0 && value == value.toInt()) {
      return value.toInt();
    }
    if (value is String) {
      final parsed = int.tryParse(value);
      if (parsed != null && parsed >= 0) return parsed;
    }
    return null;
  }

  String _messageForStatus(int statusCode, Map<String, dynamic> payload) {
    if (statusCode == 403) {
      return _serverMessage(payload) ??
          'Akses ditolak atau akun Petugas tidak aktif.';
    }
    if (statusCode >= 500) {
      return 'Terjadi gangguan pada server. Silakan coba lagi nanti.';
    }
    return _serverMessage(payload) ?? 'Dashboard gagal dimuat.';
  }

  String? _serverMessage(Map<String, dynamic> payload) {
    final message = payload['message'];
    if (message is String && message.trim().isNotEmpty) return message.trim();
    return null;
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

  void _setError(String message) {
    if (!mounted) return;
    setState(() {
      _isLoading = false;
      _errorMessage = message;
    });
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppTheme.background,
      body: SafeArea(
        child: Column(
          children: [
            _DashboardHeader(
              onNotifications: _openNotifications,
              unreadCountListenable: _unreadCountNotifier,
            ),
            Expanded(
              child: _isLoading
                  ? const Center(
                      child: CircularProgressIndicator(
                        color: AppTheme.primaryPink,
                      ),
                    )
                  : _errorMessage != null
                  ? _DashboardError(
                      message: _errorMessage!,
                      onRetry: _loadDashboard,
                    )
                  : _DashboardContent(
                      name: _name!,
                      jumlahTugas: _jumlahTugas!,
                      laporanTerakhirDitangani: _laporanTerakhirDitangani,
                      onRefresh: _refreshDashboard,
                      onOpenReport: _openReport,
                    ),
            ),
          ],
        ),
      ),
      bottomNavigationBar: _DashboardNavigation(
        onSelect: _onNavigationSelected,
      ),
    );
  }

  Future<void> _onNavigationSelected(String label) async {
    if (label == 'Laporan') {
      await Navigator.of(context).push<void>(
        MaterialPageRoute<void>(
          settings: const RouteSettings(name: '/petugas/laporan'),
          builder: (_) => ReportsScreen(
            user: widget.user,
            unreadCountListenable: _unreadCountNotifier,
            onRefreshUnreadCount: () => _loadUnreadCount(showError: true),
            onDashboardDataChanged: _markDashboardDataChanged,
          ),
        ),
      );
    } else {
      await Navigator.of(context).push<void>(
        MaterialPageRoute<void>(
          builder: (_) => AccountScreen(
            user: widget.user,
            unreadCountListenable: _unreadCountNotifier,
            onRefreshUnreadCount: () => _loadUnreadCount(showError: true),
            onDashboardDataChanged: _markDashboardDataChanged,
            onDashboard: () =>
                Navigator.of(context).popUntil((route) => route.isFirst),
            onReports: () => Navigator.of(context).push(
              MaterialPageRoute<void>(
                settings: const RouteSettings(name: '/petugas/laporan'),
                builder: (_) => ReportsScreen(
                  user: widget.user,
                  unreadCountListenable: _unreadCountNotifier,
                  onRefreshUnreadCount: () => _loadUnreadCount(showError: true),
                  onDashboardDataChanged: _markDashboardDataChanged,
                ),
              ),
            ),
          ),
        ),
      );
    }

    if (!mounted) return;
    await _refreshDashboardIfChanged();
  }

  Future<void> _openReport(int reportId) async {
    await Navigator.of(context).push<void>(
      MaterialPageRoute<void>(
        settings: const RouteSettings(name: '/petugas/laporan/detail'),
        builder: (_) => ReportDetailScreen(
          user: widget.user,
          reportId: reportId,
          unreadCountListenable: _unreadCountNotifier,
          onRefreshUnreadCount: () => _loadUnreadCount(showError: true),
          onDashboardDataChanged: _markDashboardDataChanged,
        ),
      ),
    );
    if (!mounted) return;
    await _refreshDashboardIfChanged();
  }

  Future<void> _openNotificationReport(int reportId) async {
    await Navigator.of(context).push<void>(
      MaterialPageRoute<void>(
        settings: const RouteSettings(name: '/petugas/laporan/detail'),
        builder: (_) => ReportDetailScreen(
          user: widget.user,
          reportId: reportId,
          unreadCountListenable: _unreadCountNotifier,
          onRefreshUnreadCount: () => _loadUnreadCount(showError: true),
          onDashboardDataChanged: _markDashboardDataChanged,
        ),
      ),
    );
  }

  Future<void> _openNotifications() async {
    await Navigator.of(context).push<void>(
      MaterialPageRoute<void>(
        builder: (_) => NotificationsScreen(
          user: widget.user,
          onRefreshUnreadCount: () => _loadUnreadCount(showError: true),
          onOpenReport: _openNotificationReport,
        ),
      ),
    );
    if (!mounted) return;
    if (_dashboardDataChanged) {
      await _refreshDashboardIfChanged();
    } else {
      await _loadUnreadCount(showError: true);
    }
  }
}

class _DashboardHeader extends StatelessWidget {
  const _DashboardHeader({
    required this.onNotifications,
    required this.unreadCountListenable,
  });

  final VoidCallback onNotifications;
  final ValueListenable<int?> unreadCountListenable;

  @override
  Widget build(BuildContext context) {
    return ClipPath(
      clipper: _DashboardHeaderWaveClipper(),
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
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                mainAxisSize: MainAxisSize.min,
                children: [
                  Text(
                    'SAPA',
                    style: Theme.of(context).textTheme.titleLarge?.copyWith(
                      color: Colors.white,
                      fontSize: 17,
                      fontWeight: FontWeight.w800,
                      height: 1.1,
                    ),
                  ),
                  Text(
                    'Sistem Pelaporan Aman · Petugas',
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: Theme.of(context).textTheme.bodySmall?.copyWith(
                      color: Colors.white.withValues(alpha: 0.85),
                      fontSize: 9,
                      height: 1.2,
                    ),
                  ),
                ],
              ),
            ),
            UnreadCountBell(
              unreadCountListenable: unreadCountListenable,
              onPressed: onNotifications,
            ),
          ],
        ),
      ),
    );
  }
}

class _DashboardHeaderWaveClipper extends CustomClipper<Path> {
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

class _DashboardContent extends StatelessWidget {
  const _DashboardContent({
    required this.name,
    required this.jumlahTugas,
    required this.laporanTerakhirDitangani,
    required this.onRefresh,
    required this.onOpenReport,
  });

  final String name;
  final int jumlahTugas;
  final _DashboardLastReport? laporanTerakhirDitangani;
  final Future<void> Function() onRefresh;
  final ValueChanged<int> onOpenReport;

  @override
  Widget build(BuildContext context) {
    return RefreshIndicator(
      color: AppTheme.primaryPink,
      onRefresh: onRefresh,
      child: ListView(
        padding: const EdgeInsets.fromLTRB(20, 26, 20, 28),
        children: [
          Text(
            'Halo, $name',
            style: Theme.of(context).textTheme.headlineSmall?.copyWith(
              color: AppTheme.textDark,
              fontWeight: FontWeight.w800,
            ),
          ),
          const SizedBox(height: 6),
          Text(
            'Berikut ringkasan tugas yang sedang Anda tangani.',
            style: Theme.of(context).textTheme.bodyMedium
                ?.copyWith(color: AppTheme.textGrey),
          ),
          const SizedBox(height: 24),
          Container(
            padding: const EdgeInsets.all(22),
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(20),
              border: Border.all(color: AppTheme.borderPink),
              boxShadow: [
                BoxShadow(
                  color: AppTheme.primaryPink.withAlpha(18),
                  blurRadius: 18,
                  offset: const Offset(0, 7),
                ),
              ],
            ),
            child: Row(
              children: [
                Container(
                  width: 56,
                  height: 56,
                  decoration: BoxDecoration(
                    color: AppTheme.badgeBlueBackground,
                    borderRadius: BorderRadius.circular(16),
                  ),
                  child: const Icon(
                    Icons.assignment_outlined,
                    color: AppTheme.badgeBlueText,
                    size: 30,
                  ),
                ),
                const SizedBox(width: 16),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        'Tugas Aktif',
                        style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                          color: AppTheme.textGrey,
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                      const SizedBox(height: 4),
                      Text(
                        '$jumlahTugas',
                        style: Theme.of(context).textTheme.headlineMedium
                            ?.copyWith(
                              color: AppTheme.primaryPink,
                              fontWeight: FontWeight.w800,
                            ),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(height: 18),
          Text(
            'Jumlah tugas aktif berasal dari laporan berstatus Sedang Diproses atau Diproses.',
            style: Theme.of(context).textTheme.bodySmall
                ?.copyWith(color: AppTheme.textGrey, height: 1.5),
          ),
          const SizedBox(height: 24),
          Text(
            'Laporan Terakhir Ditangani',
            style: Theme.of(context).textTheme.titleMedium?.copyWith(
              color: AppTheme.textDark,
              fontWeight: FontWeight.w800,
            ),
          ),
          const SizedBox(height: 10),
          if (laporanTerakhirDitangani == null)
            Container(
              padding: const EdgeInsets.all(18),
              decoration: BoxDecoration(
                color: Colors.white,
                borderRadius: BorderRadius.circular(18),
                border: Border.all(color: AppTheme.borderPink),
              ),
              child: Text(
                'Belum ada laporan yang mulai ditangani.',
                style: Theme.of(context).textTheme.bodyMedium
                    ?.copyWith(color: AppTheme.textGrey),
              ),
            )
          else if (laporanTerakhirDitangani!.isMalformed)
            Container(
              padding: const EdgeInsets.all(18),
              decoration: BoxDecoration(
                color: Colors.white,
                borderRadius: BorderRadius.circular(18),
                border: Border.all(color: AppTheme.borderPink),
              ),
              child: Text(
                'Ringkasan laporan terakhir tidak dapat ditampilkan.',
                style: Theme.of(context).textTheme.bodyMedium
                    ?.copyWith(color: AppTheme.textGrey),
              ),
            )
          else
            _HandledReportCard(
              report: laporanTerakhirDitangani!,
              onOpenReport: onOpenReport,
            ),
        ],
      ),
    );
  }
}

_DashboardLastReport? _parseDashboardLastReport(Object? value) {
  if (value == null) return null;
  if (value is! Map) return const _DashboardLastReport.unavailable();

  final data = <String, dynamic>{};
  for (final entry in value.entries) {
    final key = entry.key;
    if (key is! String) return const _DashboardLastReport.unavailable();
    data[key] = entry.value;
  }

  final reportId = data['id_laporan'];
  if (reportId is num && !reportId.isFinite) {
    return const _DashboardLastReport.unavailable();
  }

  final canAccess = data['dapat_diakses'];
  if (canAccess == false) {
    return _DashboardLastReport(
      reportId: _optionalReportId(data['id_laporan']),
      reportNumber: _optionalSummaryText(data['nomor_laporan']),
      category: _optionalSummaryText(data['kategori']),
      isInaccessible: true,
    );
  }

  if (canAccess != null && canAccess is! bool) {
    return const _DashboardLastReport.unavailable();
  }

  try {
    return _DashboardLastReport.fromReport(Laporan.fromJson(data));
  } on FormatException {
    return const _DashboardLastReport.unavailable();
  }
}

int? _optionalReportId(Object? value) {
  if (value is int && value > 0) return value;
  if (value is num && value > 0 && value == value.toInt()) {
    return value.toInt();
  }
  if (value is String) {
    final parsed = int.tryParse(value);
    if (parsed != null && parsed > 0) return parsed;
  }
  return null;
}

String? _optionalSummaryText(Object? value) {
  if (value is! String || value.trim().isEmpty) return null;
  return value.trim();
}

class _DashboardLastReport {
  const _DashboardLastReport({
    this.reportId,
    this.reportNumber,
    this.category,
    this.status,
    required this.isInaccessible,
  }) : isMalformed = false;

  const _DashboardLastReport.unavailable()
    : reportId = null,
      reportNumber = null,
      category = null,
      status = null,
      isInaccessible = true,
      isMalformed = true;

  factory _DashboardLastReport.fromReport(Laporan report) {
    return _DashboardLastReport(
      reportId: report.idLaporan,
      reportNumber: report.nomorLaporan,
      category: report.kategori,
      status: report.statusPenanganan,
      isInaccessible: false,
    );
  }

  final int? reportId;
  final String? reportNumber;
  final String? category;
  final String? status;
  final bool isInaccessible;
  final bool isMalformed;

  bool get canOpen => !isInaccessible && !isMalformed && reportId != null;
}

class _HandledReportCard extends StatelessWidget {
  const _HandledReportCard({
    required this.report,
    required this.onOpenReport,
  });

  final _DashboardLastReport report;
  final ValueChanged<int> onOpenReport;

  @override
  Widget build(BuildContext context) {
    final nomorLaporan = report.reportNumber?.trim();
    final reportId = report.reportId;
    final canOpen = report.canOpen && reportId != null;

    return Material(
      color: Colors.white,
      borderRadius: BorderRadius.circular(18),
      child: InkWell(
        onTap: canOpen ? () => onOpenReport(reportId) : null,
        borderRadius: BorderRadius.circular(18),
        child: Container(
          padding: const EdgeInsets.all(18),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(18),
            border: Border.all(color: AppTheme.borderPink),
          ),
          child: Row(
            children: [
              const Icon(
                Icons.assignment_outlined,
                color: AppTheme.primaryPink,
                size: 28,
              ),
              const SizedBox(width: 14),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      nomorLaporan == null || nomorLaporan.isEmpty
                          ? reportId == null
                                ? 'Ringkasan laporan'
                                : 'Laporan #$reportId'
                          : nomorLaporan,
                      style: Theme.of(context).textTheme.bodyLarge?.copyWith(
                        color: AppTheme.textDark,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                    if (report.category != null) ...[
                      const SizedBox(height: 4),
                      Text(
                        report.category!,
                        style: Theme.of(context).textTheme.bodySmall
                            ?.copyWith(color: AppTheme.textGrey),
                      ),
                    ],
                    if (report.isInaccessible)
                      Padding(
                        padding: const EdgeInsets.only(top: 4),
                        child: Text(
                          'Detail laporan tidak tersedia untuk akun Anda.',
                          style: Theme.of(context).textTheme.bodySmall
                              ?.copyWith(color: AppTheme.textGrey),
                        ),
                      )
                    else
                      Padding(
                        padding: const EdgeInsets.only(top: 4),
                        child: Text(
                          'Status: ${report.status}',
                          style: Theme.of(context).textTheme.bodySmall
                              ?.copyWith(
                                color: AppTheme.textDark,
                                fontWeight: FontWeight.w600,
                              ),
                        ),
                      ),
                  ],
                ),
              ),
              if (canOpen)
                const Icon(Icons.chevron_right, color: AppTheme.textGrey)
              else if (report.isInaccessible)
                const Icon(Icons.lock_outline, color: AppTheme.textGrey),
            ],
          ),
        ),
      ),
    );
  }
}

class _DashboardError extends StatelessWidget {
  const _DashboardError({required this.message, required this.onRetry});

  final String message;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(28),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const Icon(
              Icons.cloud_off_outlined,
              color: AppTheme.textGrey,
              size: 52,
            ),
            const SizedBox(height: 14),
            Text(
              message,
              textAlign: TextAlign.center,
              style: Theme.of(context).textTheme.bodyMedium
                  ?.copyWith(color: AppTheme.textDark),
            ),
            const SizedBox(height: 18),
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

class _DashboardNavigation extends StatelessWidget {
  const _DashboardNavigation({required this.onSelect});

  final void Function(String label) onSelect;

  @override
  Widget build(BuildContext context) {
    return Container(
      height: 68,
      decoration: const BoxDecoration(
        color: AppTheme.headerPink,
        borderRadius: BorderRadius.vertical(top: Radius.circular(26)),
      ),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceAround,
        children: [
          const Expanded(
            child: _NavigationItem(
              icon: Icons.home_rounded,
              label: 'Dashboard',
              selected: true,
            ),
          ),
          Expanded(
            child: _NavigationItem(
              icon: Icons.description_outlined,
              label: 'Laporan',
              onTap: () => onSelect('Laporan'),
            ),
          ),
          Expanded(
            child: _NavigationItem(
              icon: Icons.person_outline,
              label: 'Akun',
              onTap: () => onSelect('Akun'),
            ),
          ),
        ],
      ),
    );
  }
}

class _NavigationItem extends StatelessWidget {
  const _NavigationItem({
    required this.icon,
    required this.label,
    this.selected = false,
    this.onTap,
  });

  final IconData icon;
  final String label;
  final bool selected;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final color = selected ? Colors.white : Colors.white.withAlpha(153);

    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(14),
      child: SizedBox(
        height: 68,
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            Icon(icon, color: color, size: 26),
            const SizedBox(height: 2),
            Text(
              label,
              style: Theme.of(context).textTheme.labelSmall?.copyWith(
                color: color,
                fontWeight: selected ? FontWeight.w700 : FontWeight.w500,
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _DashboardException implements Exception {
  const _DashboardException(this.message);

  final String message;
}
