import 'dart:async';
import 'dart:convert';

import 'package:flutter/foundation.dart' show ValueListenable;
import 'package:flutter/material.dart';
import 'package:http/http.dart' show ClientException;

import '../app_theme.dart';
import '../models/laporan.dart';
import '../models/petugas_user.dart';
import '../petugas_api.dart';
import '../petugas_session.dart';
import 'account_screen.dart';
import 'notifications_screen.dart';
import 'report_detail_screen.dart';
import 'login_screen.dart';

class ReportsScreen extends StatefulWidget {
  const ReportsScreen({
    super.key,
    required this.user,
    required this.unreadCountListenable,
    required this.onRefreshUnreadCount,
    this.onDashboardDataChanged,
  });

  final PetugasUser user;
  final ValueListenable<int?> unreadCountListenable;
  final Future<void> Function() onRefreshUnreadCount;
  final VoidCallback? onDashboardDataChanged;

  @override
  State<ReportsScreen> createState() => _ReportsScreenState();
}

class _ReportsScreenState extends State<ReportsScreen> {
  static const _pageSize = 15;
  static const _filters = [
    'Semua',
    'Sedang Diproses',
    'Diproses',
    'Selesai',
  ];
  static const _apiStatuses = {
    'Sedang Diproses': 'Sedang Diproses',
    'Diproses': 'Diproses',
    'Selesai': 'Selesai',
  };

  final PetugasApi _api = PetugasApi();
  final TextEditingController _searchController = TextEditingController();
  List<Laporan> _reports = const [];
  String _selectedFilter = 'Semua';
  String? _errorMessage;
  String? _loadMoreErrorMessage;
  Timer? _searchDebounce;
  bool _isLoading = true;
  bool _isLoadingMore = false;
  bool _hasMore = false;
  bool _sessionExpired = false;
  int _currentPage = 1;
  int _requestVersion = 0;

  @override
  void initState() {
    super.initState();
    _loadReports();
  }

  @override
  void dispose() {
    _searchDebounce?.cancel();
    _searchController.dispose();
    _requestVersion++;
    _api.close();
    super.dispose();
  }

  Future<void> _selectFilter(String filter) async {
    if (_selectedFilter == filter) return;
    _searchDebounce?.cancel();
    setState(() => _selectedFilter = filter);
    await _loadReports();
  }

  void _onSearchChanged(String _) {
    _searchDebounce?.cancel();
    final requestVersion = ++_requestVersion;
    setState(() {
      _reports = const [];
      _currentPage = 1;
      _hasMore = false;
      _isLoading = true;
      _isLoadingMore = false;
      _errorMessage = null;
      _loadMoreErrorMessage = null;
    });
    _searchDebounce = Timer(const Duration(milliseconds: 350), () {
      if (!mounted || requestVersion != _requestVersion) return;
      _loadReports();
    });
  }

  void _clearSearch() {
    _searchController.clear();
    _onSearchChanged('');
  }

  Future<void> _loadReports() async {
    if (_sessionExpired) return;
    final requestVersion = ++_requestVersion;

    setState(() {
      _reports = const [];
      _currentPage = 1;
      _hasMore = false;
      _isLoading = true;
      _isLoadingMore = false;
      _errorMessage = null;
      _loadMoreErrorMessage = null;
    });

    await _fetchReports(
      page: 1,
      requestVersion: requestVersion,
      append: false,
    );
  }

  Future<void> _refreshReports() async {
    _searchDebounce?.cancel();
    await _loadReports();
  }

  Future<void> _loadMoreReports() async {
    if (_sessionExpired ||
        _isLoading ||
        _isLoadingMore ||
        !_hasMore) {
      return;
    }

    final requestVersion = _requestVersion;
    final page = _currentPage + 1;
    setState(() {
      _isLoadingMore = true;
      _loadMoreErrorMessage = null;
    });

    await _fetchReports(
      page: page,
      requestVersion: requestVersion,
      append: true,
    );
  }

  Future<void> _fetchReports({
    required int page,
    required int requestVersion,
    required bool append,
  }) async {
    try {
      final apiStatus = _apiStatuses[_selectedFilter];
      final queryParameters = <String, String>{
        'page': '$page',
        'per_page': '$_pageSize',
      };
      if (apiStatus != null) queryParameters['status'] = apiStatus;
      final search = _searchController.text.trim();
      if (search.isNotEmpty) queryParameters['search'] = search;

      final response = await _api
          .request(
            method: 'GET',
            path: '/petugas/laporan',
            token: widget.user.token,
            queryParameters: queryParameters,
          )
          .timeout(const Duration(seconds: 20));

      if (requestVersion != _requestVersion || !mounted) return;
      if (response.statusCode == 401) {
        await _handleExpiredSession();
        return;
      }

      final payload = _decodeResponse(response.body);
      if (response.statusCode != 200) {
        throw _ReportsException(
          _messageForStatus(response.statusCode, payload),
        );
      }

      final data = payload['data'];
      final pagination = payload['pagination'];
      if (payload['status'] != 'success' ||
          data is! List ||
          pagination is! Map) {
        throw const FormatException('Respons daftar laporan tidak valid.');
      }

      final currentPage = _requiredPaginationInt(pagination, 'current_page');
      final perPage = _requiredPaginationInt(pagination, 'per_page');
      _requiredPaginationInt(pagination, 'last_page');
      _requiredPaginationInt(pagination, 'total');
      final hasMore = pagination['has_more'];
      if (currentPage != page || perPage != _pageSize || hasMore is! bool) {
        throw const FormatException('Metadata pagination tidak valid.');
      }

      final reports = data
          .map((entry) {
            if (entry is! Map) {
              throw const FormatException(
                'Data laporan dari server tidak valid.',
              );
            }
            return Laporan.fromJson(Map<String, dynamic>.from(entry));
          })
          .toList(growable: false);

      if (requestVersion != _requestVersion || !mounted) return;
      setState(() {
        if (append) {
          final combinedReports = List<Laporan>.of(_reports);
          final reportIds = combinedReports
              .map((report) => report.idLaporan)
              .toSet();
          for (final report in reports) {
            if (reportIds.add(report.idLaporan)) {
              combinedReports.add(report);
            }
          }
          _reports = combinedReports;
          _isLoadingMore = false;
          _loadMoreErrorMessage = null;
        } else {
          _reports = reports;
          _isLoading = false;
        }
        _currentPage = currentPage;
        _hasMore = hasMore;
      });
    } on TimeoutException {
      _setRequestError(
        requestVersion,
        'Server tidak dapat dihubungi. Periksa koneksi, lalu coba lagi.',
        append: append,
      );
    } on ClientException {
      _setRequestError(
        requestVersion,
        'Server tidak dapat dihubungi. Periksa alamat API dan koneksi.',
        append: append,
      );
    } on _ReportsException catch (error) {
      _setRequestError(requestVersion, error.message, append: append);
    } on FormatException {
      _setRequestError(
        requestVersion,
        'Respons daftar laporan dari server tidak valid.',
        append: append,
      );
    } catch (_) {
      _setRequestError(
        requestVersion,
        'Daftar laporan gagal dimuat. Silakan coba lagi.',
        append: append,
      );
    }
  }

  int _requiredPaginationInt(Map<dynamic, dynamic> pagination, String field) {
    final value = pagination[field];
    if (value is int) return value;
    if (value is num) return value.toInt();
    throw FormatException('Metadata pagination "$field" tidak valid.');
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
    if (statusCode >= 500) {
      return 'Terjadi gangguan pada server. Silakan coba lagi nanti.';
    }
    return _serverMessage(payload) ?? 'Daftar laporan gagal dimuat.';
  }

  String? _serverMessage(Map<String, dynamic> payload) {
    final message = payload['message'];
    if (message is String && message.trim().isNotEmpty) return message.trim();
    return null;
  }

  Future<void> _handleExpiredSession() async {
    _sessionExpired = true;
    await PetugasSession.clear();
    if (!mounted) return;
    Navigator.of(context).pushAndRemoveUntil(
      MaterialPageRoute<void>(builder: (_) => const LoginScreen()),
      (route) => false,
    );
  }

  void _setRequestError(
    int requestVersion,
    String message, {
    required bool append,
  }) {
    if (!mounted || requestVersion != _requestVersion) return;
    setState(() {
      if (append) {
        _isLoadingMore = false;
        _loadMoreErrorMessage = message;
      } else {
        _isLoading = false;
        _errorMessage = message;
      }
    });
  }

  String get _emptyMessage {
    if (_searchController.text.trim().isNotEmpty) {
      return 'Tidak ada laporan yang cocok dengan pencarian pada filter ini.';
    }
    if (_selectedFilter == 'Semua') return 'Belum ada laporan.';
    return 'Belum ada laporan dengan status $_selectedFilter.';
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppTheme.background,
      body: SafeArea(
        child: Column(
          children: [
            _ReportsHeader(
              unreadCountListenable: widget.unreadCountListenable,
              onNotifications: () {
                Navigator.of(context).push<void>(
                  MaterialPageRoute<void>(
                    builder: (_) => NotificationsScreen(
                      user: widget.user,
                      onRefreshUnreadCount: widget.onRefreshUnreadCount,
                      onOpenReport: (reportId) async {
                        await Navigator.of(context).push<void>(
                          MaterialPageRoute<void>(
                            settings: const RouteSettings(
                              name: '/petugas/laporan/detail',
                            ),
                            builder: (_) => ReportDetailScreen(
                              user: widget.user,
                              reportId: reportId,
                              unreadCountListenable:
                                  widget.unreadCountListenable,
                              onRefreshUnreadCount: widget.onRefreshUnreadCount,
                              onDashboardDataChanged:
                                  widget.onDashboardDataChanged,
                            ),
                          ),
                        );
                      },
                    ),
                  ),
                );
              },
            ),
            Padding(
              padding: const EdgeInsets.fromLTRB(18, 14, 18, 0),
              child: TextField(
                controller: _searchController,
                onChanged: _onSearchChanged,
                textInputAction: TextInputAction.search,
                decoration: InputDecoration(
                  hintText: 'Cari nomor, kategori, atau lokasi laporan',
                  prefixIcon: const Icon(Icons.search),
                  suffixIcon: _searchController.text.isEmpty
                      ? null
                      : IconButton(
                          tooltip: 'Hapus pencarian',
                          onPressed: _clearSearch,
                          icon: const Icon(Icons.close),
                        ),
                  filled: true,
                  fillColor: Colors.white,
                  border: OutlineInputBorder(
                    borderRadius: BorderRadius.circular(14),
                    borderSide: const BorderSide(color: AppTheme.borderPink),
                  ),
                  enabledBorder: OutlineInputBorder(
                    borderRadius: BorderRadius.circular(14),
                    borderSide: const BorderSide(color: AppTheme.borderPink),
                  ),
                  focusedBorder: OutlineInputBorder(
                    borderRadius: BorderRadius.circular(14),
                    borderSide: const BorderSide(
                      color: AppTheme.primaryPink,
                      width: 1.5,
                    ),
                  ),
                ),
              ),
            ),
            _FilterBar(
              filters: _filters,
              selectedFilter: _selectedFilter,
              onSelected: _selectFilter,
            ),
            Expanded(
              child: RefreshIndicator(
                color: AppTheme.primaryPink,
                onRefresh: _refreshReports,
                child: ListView(
                  physics: const AlwaysScrollableScrollPhysics(),
                  padding: const EdgeInsets.fromLTRB(18, 8, 18, 24),
                  children: [
                    if (_isLoading)
                      const _ListState(
                        child: CircularProgressIndicator(
                          color: AppTheme.primaryPink,
                        ),
                      )
                    else if (_errorMessage != null)
                      _ErrorState(
                        message: _errorMessage!,
                        onRetry: _loadReports,
                      )
                    else if (_reports.isEmpty)
                      _EmptyState(message: _emptyMessage)
                    else
                      ..._reports.map(
                        (report) => _ReportCard(
                          report: report,
                          onTap: () => _openReport(report.idLaporan),
                        ),
                      ),
                    if (!_isLoading && _errorMessage == null && _hasMore)
                      Padding(
                        padding: const EdgeInsets.only(top: 4, bottom: 12),
                        child: Center(
                          child: _isLoadingMore
                              ? const CircularProgressIndicator(
                                  color: AppTheme.primaryPink,
                                )
                              : _loadMoreErrorMessage != null
                              ? Column(
                                  children: [
                                    Text(
                                      _loadMoreErrorMessage!,
                                      textAlign: TextAlign.center,
                                    ),
                                    const SizedBox(height: 8),
                                    OutlinedButton(
                                      onPressed: _loadMoreReports,
                                      child: const Text('Coba lagi'),
                                    ),
                                  ],
                                )
                              : OutlinedButton(
                                  onPressed: _loadMoreReports,
                                  child: const Text('Muat Lagi'),
                                ),
                        ),
                      ),
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
      bottomNavigationBar: _ReportsNavigation(
        onDashboard: () => Navigator.of(context).pop(),
        onAccount: _openAccount,
      ),
    );
  }

  void _openAccount() {
    Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) => AccountScreen(
          user: widget.user,
          unreadCountListenable: widget.unreadCountListenable,
          onRefreshUnreadCount: widget.onRefreshUnreadCount,
          onDashboardDataChanged: widget.onDashboardDataChanged,
          onDashboard: () =>
              Navigator.of(context).popUntil((route) => route.isFirst),
          onReports: () => Navigator.of(context).pop(),
        ),
      ),
    );
  }

  void _openReport(int reportId) {
    Navigator.of(context).push(
      MaterialPageRoute<void>(
        settings: const RouteSettings(name: '/petugas/laporan/detail'),
        builder: (_) => ReportDetailScreen(
          user: widget.user,
          reportId: reportId,
          unreadCountListenable: widget.unreadCountListenable,
          onRefreshUnreadCount: widget.onRefreshUnreadCount,
          onDashboardDataChanged: widget.onDashboardDataChanged,
        ),
      ),
    );
  }
}

class _ReportsHeader extends StatelessWidget {
  const _ReportsHeader({
    required this.unreadCountListenable,
    required this.onNotifications,
  });

  final ValueListenable<int?> unreadCountListenable;
  final VoidCallback onNotifications;

  @override
  Widget build(BuildContext context) {
    return ClipPath(
      clipper: _ReportsHeaderWaveClipper(),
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

class _ReportsHeaderWaveClipper extends CustomClipper<Path> {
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

class _FilterBar extends StatelessWidget {
  const _FilterBar({
    required this.filters,
    required this.selectedFilter,
    required this.onSelected,
  });

  final List<String> filters;
  final String selectedFilter;
  final ValueChanged<String> onSelected;

  @override
  Widget build(BuildContext context) {
    return SingleChildScrollView(
      scrollDirection: Axis.horizontal,
      padding: const EdgeInsets.fromLTRB(14, 18, 14, 12),
      child: Row(
        children: filters
            .map((filter) {
              final selected = filter == selectedFilter;
              return Padding(
                padding: const EdgeInsets.symmetric(horizontal: 4),
                child: ChoiceChip(
                  label: Text(filter),
                  selected: selected,
                  onSelected: (_) => onSelected(filter),
                  showCheckmark: false,
                  labelStyle: Theme.of(context).textTheme.labelLarge?.copyWith(
                    color: selected ? Colors.white : AppTheme.textGrey,
                    fontWeight: FontWeight.w700,
                  ),
                  selectedColor: AppTheme.primaryPink,
                  backgroundColor: Colors.white,
                  side: BorderSide(
                    color: selected
                        ? AppTheme.primaryPink
                        : AppTheme.borderPink,
                  ),
                ),
              );
            })
            .toList(growable: false),
      ),
    );
  }
}

class _ReportCard extends StatelessWidget {
  const _ReportCard({required this.report, required this.onTap});

  final Laporan report;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final reportNumber = report.nomorLaporan?.trim();
    final date = _formatDate(report.createdAt ?? report.tanggalKejadian);
    final (backgroundColor, foregroundColor) = _statusColors(
      report.statusPenanganan,
    );

    return Card(
      margin: const EdgeInsets.only(bottom: 12),
      color: Colors.white,
      elevation: 0,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(18),
        side: const BorderSide(color: AppTheme.borderPink),
      ),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(18),
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Expanded(
                    child: Text(
                      reportNumber == null || reportNumber.isEmpty
                          ? 'Laporan #${report.idLaporan}'
                          : reportNumber,
                      style: Theme.of(context).textTheme.titleSmall?.copyWith(
                        color: AppTheme.textDark,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                  ),
                  Container(
                    padding: const EdgeInsets.symmetric(
                      horizontal: 10,
                      vertical: 6,
                    ),
                    decoration: BoxDecoration(
                      color: backgroundColor,
                      borderRadius: BorderRadius.circular(20),
                    ),
                    child: Text(
                      _statusLabel(report.statusPenanganan),
                      style: Theme.of(context).textTheme.labelSmall?.copyWith(
                        color: foregroundColor,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 10),
              Text(
                report.kategori,
                style: Theme.of(context).textTheme.bodyLarge?.copyWith(
                  color: AppTheme.primaryPink,
                  fontWeight: FontWeight.w700,
                ),
              ),
              if (date != null) ...[
                const SizedBox(height: 8),
                Row(
                  children: [
                    const Icon(
                      Icons.calendar_today_outlined,
                      size: 15,
                      color: AppTheme.textGrey,
                    ),
                    const SizedBox(width: 7),
                    Text(
                      'Tanggal laporan: $date',
                      style: Theme.of(context).textTheme.bodySmall
                          ?.copyWith(color: AppTheme.textGrey),
                    ),
                  ],
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }

  static String _statusLabel(String status) {
    return status;
  }

  static (Color, Color) _statusColors(String status) {
    return switch (status) {
      'Sedang Diproses' => (
        AppTheme.badgeYellowBackground,
        AppTheme.badgeYellowText,
      ),
      'Diproses' => (AppTheme.badgeBlueBackground, AppTheme.badgeBlueText),
      'Selesai' => (AppTheme.badgeGreenBackground, AppTheme.badgeGreenText),
      _ => (AppTheme.background, AppTheme.textGrey),
    };
  }

  static String? _formatDate(String? value) {
    if (value == null || value.isEmpty) return null;
    final parsed = DateTime.tryParse(value);
    if (parsed == null) return value;
    final day = parsed.day.toString().padLeft(2, '0');
    final month = parsed.month.toString().padLeft(2, '0');
    return '$day/$month/${parsed.year}';
  }
}

class _ListState extends StatelessWidget {
  const _ListState({required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) {
    return SizedBox(height: 300, child: Center(child: child));
  }
}

class _EmptyState extends StatelessWidget {
  const _EmptyState({required this.message});

  final String message;

  @override
  Widget build(BuildContext context) {
    return _ListState(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          const Icon(Icons.inbox_outlined, color: AppTheme.textGrey, size: 50),
          const SizedBox(height: 12),
          Text(message),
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

class _ReportsNavigation extends StatelessWidget {
  const _ReportsNavigation({
    required this.onDashboard,
    required this.onAccount,
  });

  final VoidCallback onDashboard;
  final VoidCallback onAccount;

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
          _NavigationItem(
            icon: Icons.home_rounded,
            label: 'Dashboard',
            onTap: onDashboard,
          ),
          const _NavigationItem(
            icon: Icons.description_outlined,
            label: 'Laporan',
            selected: true,
          ),
          _NavigationItem(
            icon: Icons.person_outline,
            label: 'Akun',
            onTap: onAccount,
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
        width: 96,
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

class _ReportsException implements Exception {
  const _ReportsException(this.message);

  final String message;
}
