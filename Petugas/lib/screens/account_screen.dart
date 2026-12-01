import 'dart:async';
import 'dart:convert';

import 'package:flutter/foundation.dart' show ValueListenable;
import 'package:flutter/material.dart';
import 'package:http/http.dart' show ClientException, Response;

import '../app_theme.dart';
import '../models/petugas_user.dart';
import '../petugas_api.dart';
import '../petugas_session.dart';
import 'login_screen.dart';
import 'notifications_screen.dart';
import 'report_detail_screen.dart';

class AccountScreen extends StatefulWidget {
  const AccountScreen({
    super.key,
    required this.user,
    required this.unreadCountListenable,
    required this.onRefreshUnreadCount,
    this.onDashboardDataChanged,
    required this.onDashboard,
    required this.onReports,
  });

  final PetugasUser user;
  final ValueListenable<int?> unreadCountListenable;
  final Future<void> Function() onRefreshUnreadCount;
  final VoidCallback? onDashboardDataChanged;
  final VoidCallback onDashboard;
  final VoidCallback onReports;

  @override
  State<AccountScreen> createState() => _AccountScreenState();
}

class _AccountScreenState extends State<AccountScreen> {
  final PetugasApi _api = PetugasApi();
  bool _isLoggingOut = false;

  @override
  void dispose() {
    _api.close();
    super.dispose();
  }

  Future<void> _confirmLogout() async {
    if (_isLoggingOut) return;
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Keluar dari akun?'),
        content: const Text('Anda perlu login kembali untuk menggunakan SAPA.'),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(context).pop(false),
            child: const Text('Batal'),
          ),
          FilledButton(
            onPressed: () => Navigator.of(context).pop(true),
            style: FilledButton.styleFrom(
              backgroundColor: AppTheme.primaryPink,
            ),
            child: const Text('Logout'),
          ),
        ],
      ),
    );

    if (confirmed == true && mounted) {
      await _logout();
    }
  }

  Future<void> _logout() async {
    if (_isLoggingOut) return;
    setState(() => _isLoggingOut = true);

    String? warning;
    try {
      final response = await _api
          .request(method: 'POST', path: '/logout', token: widget.user.token)
          .timeout(const Duration(seconds: 20));
      if (response.statusCode < 200 || response.statusCode >= 300) {
        warning =
            'Sesi lokal dihapus, tetapi pencabutan token di server '
            'belum dapat dikonfirmasi.';
      }
    } on TimeoutException {
      warning =
          'Sesi lokal dihapus, tetapi server tidak merespons untuk '
          'mengonfirmasi pencabutan token.';
    } on ClientException {
      warning =
          'Sesi lokal dihapus, tetapi server tidak dapat dihubungi untuk '
          'mengonfirmasi pencabutan token.';
    } catch (_) {
      warning =
          'Sesi lokal dihapus, tetapi pencabutan token di server '
          'belum dapat dikonfirmasi.';
    }

    try {
      await PetugasSession.clear();
    } catch (_) {
      if (!mounted) return;
      setState(() => _isLoggingOut = false);
      _showMessage(
        'Sesi lokal gagal dihapus. Anda tetap di halaman Akun; '
        'silakan coba logout kembali.',
      );
      return;
    }

    if (!mounted) return;
    final messenger = ScaffoldMessenger.of(context);
    Navigator.of(context).pushAndRemoveUntil(
      MaterialPageRoute<void>(builder: (_) => const LoginScreen()),
      (route) => false,
    );

    if (warning != null) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (!messenger.mounted) return;
        messenger
          ..hideCurrentSnackBar()
          ..showSnackBar(SnackBar(content: Text(warning!)));
      });
    }
  }

  Future<void> _openChangePassword() async {
    if (_isLoggingOut) return;

    final message = await showDialog<String>(
      context: context,
      barrierDismissible: false,
      builder: (_) => _ChangePasswordDialog(
        user: widget.user,
        api: _api,
      ),
    );

    if (message != null) _showMessage(message);
  }

  void _showMessage(String message) {
    if (!mounted) return;
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text(message)));
  }

  @override
  Widget build(BuildContext context) {
    return PopScope(
      canPop: !_isLoggingOut,
      child: Scaffold(
        backgroundColor: AppTheme.background,
        body: SafeArea(
          child: Column(
            children: [
              _AccountHeader(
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
                                onRefreshUnreadCount:
                                    widget.onRefreshUnreadCount,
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
              Expanded(
                child: ListView(
                  padding: const EdgeInsets.fromLTRB(20, 20, 20, 28),
                  children: [
                    Container(
                      width: double.infinity,
                      padding: const EdgeInsets.all(20),
                      decoration: BoxDecoration(
                        color: Colors.white,
                        borderRadius: BorderRadius.circular(18),
                        border: Border.all(color: const Color(0xFFF0F0F2)),
                      ),
                      child: Column(
                        children: [
                          const CircleAvatar(
                            radius: 38,
                            backgroundColor: Color(0xFFFFEEF2),
                            child: Icon(
                              Icons.person,
                              color: AppTheme.primaryPink,
                              size: 40,
                            ),
                          ),
                          const SizedBox(height: 10),
                          Text(
                            widget.user.name,
                            textAlign: TextAlign.center,
                            style: Theme.of(context).textTheme.titleMedium
                                ?.copyWith(
                                  color: AppTheme.textDark,
                                  fontSize: 18,
                                  fontWeight: FontWeight.w800,
                                ),
                          ),
                          const SizedBox(height: 4),
                          Text(
                            widget.user.email,
                            textAlign: TextAlign.center,
                            style: Theme.of(context).textTheme.bodySmall
                                ?.copyWith(color: AppTheme.textGrey),
                          ),
                          const SizedBox(height: 10),
                          Container(
                            padding: const EdgeInsets.symmetric(
                              horizontal: 10,
                              vertical: 4,
                            ),
                            decoration: BoxDecoration(
                              color: const Color(0xFFFFEEF2),
                              borderRadius: BorderRadius.circular(20),
                            ),
                            child: Text(
                              'Petugas',
                              style: Theme.of(context).textTheme.labelSmall
                                  ?.copyWith(
                                    color: AppTheme.primaryPink,
                                    fontWeight: FontWeight.w700,
                                  ),
                            ),
                          ),
                          const SizedBox(height: 16),
                          const Divider(
                            height: 1,
                            color: Color(0xFFF0F0F2),
                          ),
                          const SizedBox(height: 12),
                          _AccountInfoRow(
                            icon: Icons.badge_outlined,
                            label: 'ID Card',
                            value: widget.user.noIdCard?.trim().isNotEmpty == true
                                ? widget.user.noIdCard!.trim()
                                : 'Belum tersedia',
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(height: 16),
                    Container(
                      decoration: BoxDecoration(
                        color: Colors.white,
                        borderRadius: BorderRadius.circular(16),
                        border: Border.all(color: const Color(0xFFF0F0F2)),
                      ),
                      child: Column(
                        children: [
                          ListTile(
                            contentPadding: const EdgeInsets.symmetric(
                              horizontal: 16,
                              vertical: 2,
                            ),
                            onTap: _isLoggingOut ? null : _openChangePassword,
                            leading: const Icon(
                              Icons.lock_outline,
                              color: AppTheme.primaryPink,
                            ),
                            title: Text(
                              'Ubah Password',
                              style: Theme.of(context).textTheme.bodyMedium
                                  ?.copyWith(
                                    fontSize: 13,
                                    fontWeight: FontWeight.w600,
                                  ),
                            ),
                            subtitle: Text(
                              'Perbarui password akun Petugas',
                              style: Theme.of(context).textTheme.bodySmall
                                  ?.copyWith(fontSize: 11),
                            ),
                            trailing: const Icon(
                              Icons.chevron_right,
                              size: 20,
                              color: Colors.grey,
                            ),
                          ),
                          const Divider(
                            height: 1,
                            indent: 56,
                            color: Color(0xFFF0F0F2),
                          ),
                          ListTile(
                            contentPadding: const EdgeInsets.symmetric(
                              horizontal: 16,
                              vertical: 2,
                            ),
                            onTap: _isLoggingOut ? null : _confirmLogout,
                            leading: _isLoggingOut
                                ? const SizedBox(
                                    width: 24,
                                    height: 24,
                                    child: CircularProgressIndicator(
                                      strokeWidth: 2,
                                      color: AppTheme.primaryPink,
                                    ),
                                  )
                                : const Icon(
                                    Icons.logout,
                                    color: AppTheme.primaryPink,
                                  ),
                            title: Text(
                              _isLoggingOut
                                  ? 'Memproses logout...'
                                  : 'Keluar dari Akun',
                              style: Theme.of(context).textTheme.bodyMedium
                                  ?.copyWith(
                                    fontSize: 13,
                                    fontWeight: FontWeight.w600,
                                  ),
                            ),
                            subtitle: Text(
                              'Akhiri sesi pada perangkat ini',
                              style: Theme.of(context).textTheme.bodySmall
                                  ?.copyWith(fontSize: 11),
                            ),
                            trailing: const Icon(
                              Icons.chevron_right,
                              size: 20,
                              color: Colors.grey,
                            ),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
        bottomNavigationBar: _AccountNavigation(
          onDashboard: widget.onDashboard,
          onReports: widget.onReports,
        ),
      ),
    );
  }
}

class _AccountInfoRow extends StatelessWidget {
  const _AccountInfoRow({
    required this.icon,
    required this.label,
    required this.value,
  });

  final IconData icon;
  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        Icon(icon, color: AppTheme.primaryPink, size: 20),
        const SizedBox(width: 8),
        Text(
          label,
          style: Theme.of(context).textTheme.bodySmall?.copyWith(
            color: AppTheme.textGrey,
            fontSize: 12,
          ),
        ),
        const SizedBox(width: 12),
        Expanded(
          child: Text(
            value,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            textAlign: TextAlign.end,
            style: Theme.of(context).textTheme.bodyMedium?.copyWith(
              color: AppTheme.textDark,
              fontSize: 13,
              fontWeight: FontWeight.w700,
            ),
          ),
        ),
      ],
    );
  }
}

class _ChangePasswordDialog extends StatefulWidget {
  const _ChangePasswordDialog({required this.user, required this.api});

  final PetugasUser user;
  final PetugasApi api;

  @override
  State<_ChangePasswordDialog> createState() => _ChangePasswordDialogState();
}

class _ChangePasswordDialogState extends State<_ChangePasswordDialog> {
  final _formKey = GlobalKey<FormState>();
  final _oldPasswordController = TextEditingController();
  final _newPasswordController = TextEditingController();
  final _confirmationController = TextEditingController();

  bool _isSubmitting = false;
  bool _showOldPassword = false;
  bool _showNewPassword = false;
  bool _showConfirmation = false;
  String? _errorMessage;

  @override
  void dispose() {
    _oldPasswordController.dispose();
    _newPasswordController.dispose();
    _confirmationController.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (_isSubmitting || !(_formKey.currentState?.validate() ?? false)) return;

    setState(() {
      _isSubmitting = true;
      _errorMessage = null;
    });

    try {
      final response = await widget.api
          .request(
            method: 'PUT',
            path: '/petugas/password',
            token: widget.user.token,
            body: {
              'password_lama': _oldPasswordController.text,
              'password_baru': _newPasswordController.text,
              'password_baru_confirmation': _confirmationController.text,
            },
          )
          .timeout(const Duration(seconds: 20));

      if (response.statusCode >= 200 && response.statusCode < 300) {
        _oldPasswordController.clear();
        _newPasswordController.clear();
        _confirmationController.clear();
        if (mounted) Navigator.of(context).pop('Password berhasil diubah.');
      } else if (mounted) {
        setState(() => _errorMessage = _responseError(response));
      }
    } on TimeoutException {
      if (mounted) {
        setState(() {
          _errorMessage = 'Server tidak merespons. Silakan coba kembali.';
        });
      }
    } on ClientException {
      if (mounted) {
        setState(() {
          _errorMessage = 'Server tidak dapat dihubungi. Periksa koneksi Anda.';
        });
      }
    } finally {
      if (mounted) setState(() => _isSubmitting = false);
    }
  }

  String _responseError(Response response) {
    try {
      final decoded = jsonDecode(response.body);
      if (decoded is Map<String, dynamic>) {
        final errors = decoded['errors'];
        if (errors is Map) {
          for (final value in errors.values) {
            if (value is List && value.isNotEmpty && value.first is String) {
              return value.first as String;
            }
          }
        }

        final message = decoded['message'];
        if (message is String && message.isNotEmpty) return message;
      }
    } on FormatException {
      // Use the HTTP status when the server response is not JSON.
    }

    return 'Gagal mengubah password (HTTP ${response.statusCode}).';
  }

  Widget _passwordField({
    required String label,
    required TextEditingController controller,
    required bool visible,
    required ValueChanged<bool> onVisibilityChanged,
    required String? Function(String?) validator,
  }) {
    return TextFormField(
      controller: controller,
      obscureText: !visible,
      autocorrect: false,
      enableSuggestions: false,
      decoration: InputDecoration(
        labelText: label,
        suffixIcon: IconButton(
          tooltip: visible ? 'Sembunyikan password' : 'Tampilkan password',
          onPressed: _isSubmitting
              ? null
              : () => onVisibilityChanged(!visible),
          icon: Icon(visible ? Icons.visibility_off : Icons.visibility),
        ),
      ),
      validator: validator,
    );
  }

  @override
  Widget build(BuildContext context) {
    return PopScope(
      canPop: !_isSubmitting,
      child: AlertDialog(
        scrollable: true,
        title: const Text('Ubah Password'),
        content: Form(
          key: _formKey,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              _passwordField(
                label: 'Password Lama',
                controller: _oldPasswordController,
                visible: _showOldPassword,
                onVisibilityChanged: (value) {
                  setState(() => _showOldPassword = value);
                },
                validator: (value) => value == null || value.isEmpty
                    ? 'Password lama wajib diisi.'
                    : null,
              ),
              const SizedBox(height: 12),
              _passwordField(
                label: 'Password Baru',
                controller: _newPasswordController,
                visible: _showNewPassword,
                onVisibilityChanged: (value) {
                  setState(() => _showNewPassword = value);
                },
                validator: (value) {
                  if (value == null || value.isEmpty) {
                    return 'Password baru wajib diisi.';
                  }
                  if (value.length < 8) {
                    return 'Password baru minimal 8 karakter.';
                  }
                  return null;
                },
              ),
              const SizedBox(height: 12),
              _passwordField(
                label: 'Konfirmasi Password Baru',
                controller: _confirmationController,
                visible: _showConfirmation,
                onVisibilityChanged: (value) {
                  setState(() => _showConfirmation = value);
                },
                validator: (value) {
                  if (value == null || value.isEmpty) {
                    return 'Konfirmasi password wajib diisi.';
                  }
                  if (value != _newPasswordController.text) {
                    return 'Konfirmasi password tidak cocok.';
                  }
                  return null;
                },
              ),
              if (_errorMessage != null) ...[
                const SizedBox(height: 12),
                Align(
                  alignment: Alignment.centerLeft,
                  child: Text(
                    _errorMessage!,
                    style: TextStyle(
                      color: Theme.of(context).colorScheme.error,
                    ),
                  ),
                ),
              ],
            ],
          ),
        ),
        actions: [
          TextButton(
            onPressed: _isSubmitting
                ? null
                : () => Navigator.of(context).pop(),
            child: const Text('Batal'),
          ),
          FilledButton(
            onPressed: _isSubmitting ? null : _submit,
            style: FilledButton.styleFrom(
              backgroundColor: AppTheme.primaryPink,
            ),
            child: _isSubmitting
                ? const SizedBox(
                    width: 18,
                    height: 18,
                    child: CircularProgressIndicator(
                      strokeWidth: 2,
                      color: Colors.white,
                    ),
                  )
                : const Text('Simpan'),
          ),
        ],
      ),
    );
  }
}

class _AccountHeader extends StatelessWidget {
  const _AccountHeader({
    required this.unreadCountListenable,
    required this.onNotifications,
  });

  final ValueListenable<int?> unreadCountListenable;
  final VoidCallback onNotifications;

  @override
  Widget build(BuildContext context) {
    return ClipPath(
      clipper: _AccountHeaderWaveClipper(),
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

class _AccountHeaderWaveClipper extends CustomClipper<Path> {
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

class UnreadCountBell extends StatelessWidget {
  const UnreadCountBell({
    super.key,
    required this.unreadCountListenable,
    required this.onPressed,
  });

  final ValueListenable<int?> unreadCountListenable;
  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<int?>(
      valueListenable: unreadCountListenable,
      builder: (context, unreadCount, _) {
        return SizedBox(
          width: 40,
          height: 40,
          child: Stack(
            clipBehavior: Clip.none,
            children: [
              Center(
                child: IconButton(
                  onPressed: onPressed,
                  tooltip: unreadCount == null
                      ? 'Notifikasi; jumlah belum dapat dimuat'
                      : 'Notifikasi',
                  padding: EdgeInsets.zero,
                  constraints: const BoxConstraints.tightFor(
                    width: 40,
                    height: 40,
                  ),
                  icon: const Icon(
                    Icons.notifications_none,
                    color: Colors.white,
                    size: 30,
                  ),
                ),
              ),
              if (unreadCount == null)
                Positioned(
                  top: 0,
                  right: 0,
                  child: Container(
                    width: 18,
                    height: 18,
                    decoration: BoxDecoration(
                      color: AppTheme.badgeYellowText,
                      shape: BoxShape.circle,
                      border: Border.all(color: Colors.white, width: 1.5),
                    ),
                    alignment: Alignment.center,
                    child: const Text(
                      '!',
                      style: TextStyle(
                        color: Colors.white,
                        fontSize: 11,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                  ),
                )
              else if (unreadCount > 0)
                Positioned(
                  top: 0,
                  right: 0,
                  child: Container(
                    constraints: const BoxConstraints(
                      minWidth: 18,
                      minHeight: 18,
                    ),
                    padding: const EdgeInsets.symmetric(horizontal: 4),
                    decoration: BoxDecoration(
                      color: const Color(0xFFD71950),
                      borderRadius: BorderRadius.circular(10),
                      border: Border.all(color: Colors.white, width: 1.5),
                    ),
                    alignment: Alignment.center,
                    child: Text(
                      unreadCount > 99 ? '99+' : '$unreadCount',
                      style: const TextStyle(
                        color: Colors.white,
                        fontSize: 9,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                  ),
                ),
            ],
          ),
        );
      },
    );
  }
}

class _AccountNavigation extends StatelessWidget {
  const _AccountNavigation({
    required this.onDashboard,
    required this.onReports,
  });

  final VoidCallback onDashboard;
  final VoidCallback onReports;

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
          _NavigationItem(
            icon: Icons.description_outlined,
            label: 'Laporan',
            onTap: onReports,
          ),
          const _NavigationItem(
            icon: Icons.person_outline,
            label: 'Akun',
            selected: true,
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
