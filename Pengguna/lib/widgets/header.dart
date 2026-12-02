import 'dart:convert';
import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:http/http.dart' as http;
import '../theme.dart';
import '../auth/login.dart';
import '../screens/notifications_screen.dart';

class BaseLayout extends StatelessWidget {
  final Widget child;
  final bool showBackButton;
  final Listenable? notificationRefreshSignal;
  final Future<void> Function()? onPullToRefresh;

  const BaseLayout({
    super.key,
    required this.child,
    this.showBackButton = false,
    this.notificationRefreshSignal,
    this.onPullToRefresh,
  });

  @override
  Widget build(BuildContext context) {
    final pullToRefresh = onPullToRefresh;
    return Scaffold(
      backgroundColor: const Color(0xFFF8F9FA),
      body: SafeArea(
        child: Column(
          children: [
            ClipPath(
              clipper: _BaseHeaderWaveClipper(),
              child: Container(
                width: double.infinity,
                padding: const EdgeInsets.fromLTRB(20, 16, 20, 28),
                decoration: const BoxDecoration(
                  gradient: LinearGradient(
                    begin: Alignment.topLeft,
                    end: Alignment.bottomRight,
                    colors: [
                      Color(0xFFFF719B),
                      AppTheme.primaryPink,
                    ],
                  ),
                ),
                child: Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    showBackButton
                        ? Container(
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
                              icon: const Icon(Icons.arrow_back_rounded,
                                  color: Colors.white, size: 22),
                              onPressed: () async {
                                await Navigator.maybePop(context);
                              },
                            ),
                          )
                        : Row(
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
                                      color:
                                          Colors.black.withValues(alpha: 0.08),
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
                              Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                mainAxisSize: MainAxisSize.min,
                                children: [
                                  Text(
                                    'SAPA',
                                    style: GoogleFonts.plusJakartaSans(
                                      color: Colors.white,
                                      fontSize: 17,
                                      height: 1.1,
                                      fontWeight: FontWeight.w800,
                                    ),
                                  ),
                                  Text(
                                    'Sistem Pelaporan Aman',
                                    style: GoogleFonts.plusJakartaSans(
                                      color:
                                          Colors.white.withValues(alpha: 0.85),
                                      fontSize: 9,
                                      height: 1.2,
                                    ),
                                  ),
                                ],
                              ),
                            ],
                          ),
                    Row(
                      children: [
                        _NotificationBell(
                          refreshSignal: notificationRefreshSignal,
                        ),
                        const SizedBox(width: 4),
                        PopupMenuButton<String>(
                          offset: const Offset(0, 45),
                          shape: RoundedRectangleBorder(
                            borderRadius: BorderRadius.circular(14),
                          ),
                          onSelected: (value) async {
                            if (value == 'logout') {
                              showDialog(
                                context: context,
                                builder: (context) => AlertDialog(
                                  title: Text('Keluar Akun',
                                      style: GoogleFonts.plusJakartaSans(
                                          fontWeight: FontWeight.bold,
                                          fontSize: 16)),
                                  content: Text(
                                      'Apakah Anda yakin ingin keluar dari aplikasi?',
                                      style: GoogleFonts.plusJakartaSans(
                                          fontSize: 13)),
                                  actions: [
                                    TextButton(
                                      onPressed: () => Navigator.pop(context),
                                      child: Text('Batal',
                                          style: GoogleFonts.plusJakartaSans(
                                              color: Colors.grey)),
                                    ),
                                    TextButton(
                                      onPressed: () async {
                                        try {
                                          await UserSession.logout();
                                        } catch (error) {
                                          debugPrint('Logout gagal: $error');
                                          await UserSession.clear();
                                        }
                                        if (!context.mounted) return;
                                        Navigator.pop(context);
                                        Navigator.pushAndRemoveUntil(
                                          context,
                                          MaterialPageRoute(
                                              builder: (_) =>
                                                  Login(onLoginSuccess: () {})),
                                          (route) => false,
                                        );
                                      },
                                      child: Text('Keluar',
                                          style: GoogleFonts.plusJakartaSans(
                                              fontWeight: FontWeight.bold,
                                              color: Colors.red)),
                                    ),
                                  ],
                                ),
                              );
                            }
                          },
                          itemBuilder: (BuildContext context) => [
                            PopupMenuItem<String>(
                              value: 'logout',
                              child: Row(
                                children: [
                                  const Icon(Icons.logout,
                                      color: Colors.red, size: 18),
                                  const SizedBox(width: 10),
                                  Text(
                                    'Keluar',
                                    style: GoogleFonts.plusJakartaSans(
                                      fontSize: 13,
                                      fontWeight: FontWeight.bold,
                                      color: Colors.red,
                                    ),
                                  ),
                                ],
                              ),
                            ),
                          ],
                          child: Container(
                            padding: const EdgeInsets.all(2),
                            decoration: BoxDecoration(
                              color: Colors.white,
                              shape: BoxShape.circle,
                              border: Border.all(color: Colors.white, width: 2),
                            ),
                            child: const CircleAvatar(
                              radius: 16,
                              backgroundColor: Color(0xFFFFEEF2),
                              child: Icon(Icons.person,
                                  color: AppTheme.primaryPink, size: 18),
                            ),
                          ),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
            ),
            Expanded(
              child: pullToRefresh == null
                  ? child
                  : RefreshIndicator(
                      color: AppTheme.primaryPink,
                      onRefresh: pullToRefresh,
                      child: child,
                    ),
            ),
          ],
        ),
      ),
    );
  }
}

class _BaseHeaderWaveClipper extends CustomClipper<Path> {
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

class _NotificationBell extends StatefulWidget {
  final Listenable? refreshSignal;

  const _NotificationBell({this.refreshSignal});

  @override
  State<_NotificationBell> createState() => _NotificationBellState();
}

class _NotificationBellState extends State<_NotificationBell>
    with WidgetsBindingObserver {
  int? _unreadCount;
  int _requestVersion = 0;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    widget.refreshSignal?.addListener(_onRefreshRequested);
    _refreshUnreadCount();
  }

  @override
  void didUpdateWidget(covariant _NotificationBell oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.refreshSignal != widget.refreshSignal) {
      oldWidget.refreshSignal?.removeListener(_onRefreshRequested);
      widget.refreshSignal?.addListener(_onRefreshRequested);
    }
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    widget.refreshSignal?.removeListener(_onRefreshRequested);
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) {
      _refreshUnreadCount();
    }
  }

  void _onRefreshRequested() {
    _refreshUnreadCount();
  }

  Future<void> _refreshUnreadCount() async {
    final requestVersion = ++_requestVersion;
    if (mounted) {
      setState(() => _unreadCount = null);
    }

    try {
      final response = await http.get(
        Uri.parse('${AppTheme.apiUrl}/notifikasi/unread-count'),
        headers: UserSession.authHeaders(),
      );
      if (response.statusCode != 200) {
        throw StateError('Unread count gagal dimuat (${response.statusCode}).');
      }

      final decoded = jsonDecode(response.body);
      if (decoded is! Map) {
        throw const FormatException('Respons unread count tidak valid.');
      }
      final responseData = Map<String, dynamic>.from(decoded);
      final data = responseData['data'];
      if (responseData['status'] != 'success' ||
          data is! Map ||
          data['unread_count'] is! int ||
          (data['unread_count'] as int) < 0) {
        throw const FormatException('Respons unread count tidak valid.');
      }

      if (mounted && requestVersion == _requestVersion) {
        setState(() => _unreadCount = data['unread_count'] as int);
      }
    } catch (error, stackTrace) {
      debugPrint('Gagal memuat unread count notifikasi: $error');
      debugPrintStack(stackTrace: stackTrace);
      if (mounted && requestVersion == _requestVersion) {
        setState(() => _unreadCount = null);
      }
    }
  }

  Future<void> _bukaNotifikasi() async {
    await Navigator.of(context).push<void>(
      MaterialPageRoute<void>(
        builder: (_) => NotificationsScreen(
          onUnreadCountChanged: _refreshUnreadCount,
        ),
      ),
    );
    if (!mounted) return;
    await _refreshUnreadCount();
  }

  @override
  Widget build(BuildContext context) {
    final jumlah = _unreadCount;
    return IconButton(
      tooltip: 'Pembaruan laporan',
      onPressed: _bukaNotifikasi,
      icon: Stack(
        clipBehavior: Clip.none,
        children: [
          const Icon(Icons.notifications_none, color: Colors.white),
          if (jumlah != null && jumlah > 0)
            Positioned(
              top: -5,
              right: -7,
              child: Container(
                constraints: const BoxConstraints(minWidth: 16, minHeight: 16),
                padding: const EdgeInsets.symmetric(horizontal: 4),
                decoration: const BoxDecoration(
                  color: Color(0xFFB91C4B),
                  shape: BoxShape.circle,
                ),
                alignment: Alignment.center,
                child: Text(
                  jumlah > 9 ? '9+' : '$jumlah',
                  style: GoogleFonts.plusJakartaSans(
                    color: Colors.white,
                    fontSize: 9,
                    fontWeight: FontWeight.bold,
                  ),
                ),
              ),
            ),
        ],
      ),
    );
  }
}
