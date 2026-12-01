import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:http/http.dart' as http;
import 'package:url_launcher/url_launcher.dart';

import '../widgets/header.dart';
import '../theme.dart';

class EdukasiPage extends StatefulWidget {
  const EdukasiPage({super.key});

  @override
  State<EdukasiPage> createState() => _EdukasiPageState();
}

class _EdukasiPageState extends State<EdukasiPage> {
  final ScrollController _scrollController = ScrollController();
  final List<Map<String, dynamic>> _informasi = [];
  int _currentPage = 0;
  int _lastPage = 1;
  int _requestGeneration = 0;
  bool _isLoading = true;
  bool _isRefreshing = false;
  bool _isLoadingMore = false;
  String? _initialError;
  String? _loadMoreError;

  bool get _hasMore => _currentPage < _lastPage;

  @override
  void initState() {
    super.initState();
    _scrollController.addListener(_loadMoreWhenNearEnd);
    _loadInitialPage(showLoading: false);
  }

  @override
  void dispose() {
    _requestGeneration++;
    _scrollController
      ..removeListener(_loadMoreWhenNearEnd)
      ..dispose();
    super.dispose();
  }

  Future<_InformationPage> _fetchInformationPage(int page) async {
    final response = await http.get(
      Uri.parse('${AppTheme.apiUrl}/informasi')
          .replace(queryParameters: {'page': '$page'}),
      headers: const {'Accept': 'application/json'},
    );

    final data = jsonDecode(response.body);
    if (response.statusCode != 200 || data is! Map<String, dynamic>) {
      final message =
          data is Map<String, dynamic> ? data['message']?.toString() : null;
      throw StateError(message ?? 'Informasi gagal dimuat dari server.');
    }

    final items = data['data'];
    final currentPage = int.tryParse('${data['current_page']}');
    final lastPage = int.tryParse('${data['last_page']}');
    if (data['status'] != 'success' ||
        items is! List ||
        currentPage == null ||
        lastPage == null) {
      throw const FormatException(
          'Format data informasi dari server tidak valid.');
    }

    return _InformationPage(
      items: items
          .whereType<Map<String, dynamic>>()
          .map((item) => Map<String, dynamic>.from(item))
          .toList(),
      currentPage: currentPage,
      lastPage: lastPage,
    );
  }

  Future<void> _loadInitialPage({bool showLoading = true}) async {
    final generation = ++_requestGeneration;
    if (showLoading) {
      setState(() {
        _isLoading = true;
        _isLoadingMore = false;
        _loadMoreError = null;
        _initialError = null;
        _informasi.clear();
        _currentPage = 0;
        _lastPage = 1;
      });
    }

    try {
      final page = await _fetchInformationPage(1);
      if (!mounted || generation != _requestGeneration) return;
      setState(() {
        _informasi
          ..clear()
          ..addAll(page.items);
        _currentPage = page.currentPage;
        _lastPage = page.lastPage;
        _initialError = null;
      });
    } catch (error) {
      if (!mounted || generation != _requestGeneration) return;
      setState(() => _initialError = error.toString());
    } finally {
      if (mounted && generation == _requestGeneration) {
        setState(() => _isLoading = false);
      }
    }
  }

  Future<void> _refresh() async {
    final generation = ++_requestGeneration;
    setState(() {
      _isRefreshing = true;
      _isLoading = false;
      _isLoadingMore = false;
      _loadMoreError = null;
    });

    try {
      final page = await _fetchInformationPage(1);
      if (!mounted || generation != _requestGeneration) return;
      setState(() {
        _informasi
          ..clear()
          ..addAll(page.items);
        _currentPage = page.currentPage;
        _lastPage = page.lastPage;
        _initialError = null;
      });
    } catch (error) {
      if (!mounted || generation != _requestGeneration) return;
      if (_informasi.isEmpty) {
        setState(() => _initialError = error.toString());
      } else {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Informasi gagal diperbarui.')),
        );
      }
    } finally {
      if (mounted && generation == _requestGeneration) {
        setState(() => _isRefreshing = false);
      }
    }
  }

  void _loadMoreWhenNearEnd() {
    if (!_scrollController.hasClients ||
        _scrollController.position.extentAfter > 300) {
      return;
    }
    _loadMore();
  }

  Future<void> _loadMore() async {
    if (_isLoading ||
        _isRefreshing ||
        _isLoadingMore ||
        _loadMoreError != null ||
        !_hasMore) {
      return;
    }

    final generation = _requestGeneration;
    setState(() {
      _isLoadingMore = true;
      _loadMoreError = null;
    });

    try {
      final page = await _fetchInformationPage(_currentPage + 1);
      if (!mounted || generation != _requestGeneration) return;
      setState(() {
        _informasi.addAll(page.items);
        _currentPage = page.currentPage;
        _lastPage = page.lastPage;
      });
    } catch (error) {
      if (!mounted || generation != _requestGeneration) return;
      setState(() => _loadMoreError = error.toString());
    } finally {
      if (mounted && generation == _requestGeneration) {
        setState(() => _isLoadingMore = false);
      }
    }
  }

  int get _listItemCount {
    if (_isLoading || _initialError != null || _informasi.isEmpty) return 5;
    final hasFooter = _hasMore || _isLoadingMore || _loadMoreError != null;
    return 4 + _informasi.length + (hasFooter ? 1 : 0);
  }

  Widget _listItem(BuildContext context, int index) {
    switch (index) {
      case 0:
        return Text(
          'Informasi & Edukasi',
          style: GoogleFonts.plusJakartaSans(
            fontSize: 18,
            fontWeight: FontWeight.bold,
            color: AppTheme.textDark,
          ),
        );
      case 1:
        return const SizedBox(height: 6);
      case 2:
        return Text(
          'Artikel dan panduan yang diterbitkan oleh admin.',
          style: GoogleFonts.plusJakartaSans(
            fontSize: 12,
            height: 1.5,
            color: AppTheme.textGrey,
          ),
        );
      case 3:
        return const SizedBox(height: 20);
    }

    if (_isLoading) {
      return const Padding(
        padding: EdgeInsets.symmetric(vertical: 48),
        child: Center(child: CircularProgressIndicator()),
      );
    }
    if (_initialError != null) {
      return _messageCard(
        icon: Icons.cloud_off_outlined,
        message: 'Informasi belum dapat dimuat.',
        detail: _initialError!,
        action: TextButton.icon(
          onPressed: () => _loadInitialPage(),
          icon: const Icon(Icons.refresh),
          label: const Text('Coba lagi'),
        ),
      );
    }
    if (_informasi.isEmpty) {
      return _messageCard(
        icon: Icons.menu_book_outlined,
        message: 'Belum ada informasi atau edukasi.',
        detail: 'Informasi yang diterbitkan admin akan tampil di sini.',
      );
    }

    final articleIndex = index - 4;
    if (articleIndex < _informasi.length) {
      return _informationCard(_informasi[articleIndex]);
    }
    if (_loadMoreError != null) {
      return Padding(
        padding: const EdgeInsets.symmetric(vertical: 16),
        child: Center(
          child: TextButton.icon(
            onPressed: () {
              setState(() => _loadMoreError = null);
              _loadMore();
            },
            icon: const Icon(Icons.refresh),
            label: const Text('Gagal memuat. Coba lagi'),
          ),
        ),
      );
    }
    if (_isLoadingMore) {
      return const Padding(
        padding: EdgeInsets.symmetric(vertical: 20),
        child: Center(child: CircularProgressIndicator()),
      );
    }

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 16),
      child: Center(
        child: Text(
          'Gulir ke bawah untuk memuat artikel lainnya',
          style: GoogleFonts.plusJakartaSans(
            fontSize: 11,
            color: AppTheme.textGrey,
          ),
        ),
      ),
    );
  }

  String? _imageUrl(Map<String, dynamic> item) {
    final apiUri = Uri.parse(AppTheme.apiUrl);
    final imageUrl = item['gambar_url'];
    final imageUri = imageUrl is String && imageUrl.isNotEmpty
        ? Uri.tryParse(imageUrl)
        : null;
    if (imageUri != null &&
        (imageUri.scheme == 'http' || imageUri.scheme == 'https') &&
        imageUri.host == apiUri.host &&
        imageUri.port == apiUri.port &&
        imageUri.path.startsWith('/api/informasi/') &&
        imageUri.path.endsWith('/gambar')) {
      return imageUri.toString();
    }

    final imagePath = item['gambar'];
    if (imagePath is! String || imagePath.isEmpty) return null;

    final cleanPath = imagePath.replaceFirst(RegExp(r'^/+'), '');
    final storagePath = cleanPath.startsWith('storage/')
        ? '/$cleanPath'
        : '/storage/$cleanPath';
    return apiUri.resolve(storagePath).toString();
  }

  Uri? _videoUri(Map<String, dynamic> item) {
    final fileUrl = item['video_file_url'];
    if (fileUrl is String && fileUrl.isNotEmpty) {
      final uri = Uri.tryParse(fileUrl);
      final apiUri = Uri.parse(AppTheme.apiUrl);
      if (uri != null &&
          (uri.scheme == 'http' || uri.scheme == 'https') &&
          uri.scheme == apiUri.scheme &&
          uri.host == apiUri.host &&
          uri.port == apiUri.port &&
          uri.path.startsWith('/storage/informasi/videos/')) {
        return uri;
      }
    }

    final videoUrl = item['video_url'];
    if (videoUrl is String) {
      final uri = Uri.tryParse(videoUrl);
      if (uri != null &&
          (uri.scheme == 'http' || uri.scheme == 'https') &&
          const {
            'youtube.com',
            'www.youtube.com',
            'm.youtube.com',
            'youtu.be',
            'youtube-nocookie.com',
            'www.youtube-nocookie.com',
            'vimeo.com',
            'www.vimeo.com',
            'player.vimeo.com',
          }.contains(uri.host)) {
        return uri;
      }
    }
    return null;
  }

  Future<void> _openVideo(Uri uri) async {
    try {
      final opened = await launchUrl(uri, mode: LaunchMode.externalApplication);
      if (!opened && mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
              content: Text('Video tidak dapat dibuka di perangkat ini.')),
        );
      }
    } on PlatformException {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
              content: Text('Terjadi kesalahan saat membuka video.')),
        );
      }
    }
  }

  String _publishedDate(dynamic value) {
    if (value is! String) return '';

    final date = DateTime.tryParse(value);
    if (date == null) return '';

    const months = [
      'Jan',
      'Feb',
      'Mar',
      'Apr',
      'Mei',
      'Jun',
      'Jul',
      'Agu',
      'Sep',
      'Okt',
      'Nov',
      'Des',
    ];
    return '${date.day} ${months[date.month - 1]} ${date.year}';
  }

  @override
  Widget build(BuildContext context) {
    return BaseLayout(
      showBackButton: true,
      child: RefreshIndicator(
        onRefresh: _refresh,
        child: ListView.builder(
          controller: _scrollController,
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.fromLTRB(20, 18, 20, 28),
          itemCount: _listItemCount,
          itemBuilder: _listItem,
        ),
      ),
    );
  }

  Widget _messageCard({
    required IconData icon,
    required String message,
    required String detail,
    Widget? action,
  }) =>
      Container(
        padding: const EdgeInsets.all(24),
        decoration: BoxDecoration(
          color: Colors.white,
          border: Border.all(color: const Color(0xFFF0F0F2)),
          borderRadius: BorderRadius.circular(14),
        ),
        child: Column(
          children: [
            Icon(icon, size: 32, color: AppTheme.primaryPink),
            const SizedBox(height: 10),
            Text(
              message,
              textAlign: TextAlign.center,
              style: GoogleFonts.plusJakartaSans(
                fontSize: 13,
                fontWeight: FontWeight.bold,
                color: AppTheme.textDark,
              ),
            ),
            const SizedBox(height: 4),
            Text(
              detail,
              textAlign: TextAlign.center,
              style: GoogleFonts.plusJakartaSans(
                fontSize: 11,
                height: 1.5,
                color: AppTheme.textGrey,
              ),
            ),
            if (action != null) action,
          ],
        ),
      );

  Widget _informationCard(Map<String, dynamic> item) {
    final imageUrl = _imageUrl(item);
    final videoUri = _videoUri(item);
    final date = _publishedDate(item['tanggal_publish']);

    return Container(
      margin: const EdgeInsets.only(bottom: 12),
      clipBehavior: Clip.antiAlias,
      decoration: BoxDecoration(
        color: Colors.white,
        border: Border.all(color: const Color(0xFFF0F0F2)),
        borderRadius: BorderRadius.circular(14),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (imageUrl != null)
            Image.network(
              imageUrl,
              width: double.infinity,
              height: 190,
              fit: BoxFit.cover,
              errorBuilder: (context, error, stackTrace) => Container(
                width: double.infinity,
                height: 190,
                alignment: Alignment.center,
                color: const Color(0xFFFFF1F4),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    const Icon(
                      Icons.broken_image_outlined,
                      color: AppTheme.primaryPink,
                      size: 28,
                    ),
                    const SizedBox(height: 6),
                    Text(
                      'Gambar tidak dapat dimuat',
                      style: GoogleFonts.plusJakartaSans(
                        fontSize: 11,
                        color: AppTheme.textGrey,
                      ),
                    ),
                  ],
                ),
              ),
            ),
          Padding(
            padding: const EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                if (date.isNotEmpty) ...[
                  Text(
                    date,
                    style: GoogleFonts.plusJakartaSans(
                      fontSize: 10,
                      fontWeight: FontWeight.w600,
                      color: AppTheme.primaryPink,
                    ),
                  ),
                  const SizedBox(height: 6),
                ],
                Text(
                  item['judul']?.toString() ?? '',
                  style: GoogleFonts.plusJakartaSans(
                    fontSize: 14,
                    fontWeight: FontWeight.bold,
                    color: AppTheme.textDark,
                  ),
                ),
                const SizedBox(height: 8),
                Text(
                  item['konten']?.toString() ?? '',
                  style: GoogleFonts.plusJakartaSans(
                    fontSize: 12,
                    height: 1.6,
                    color: AppTheme.textGrey,
                  ),
                ),
                if (videoUri != null) ...[
                  const SizedBox(height: 12),
                  OutlinedButton.icon(
                    onPressed: () => _openVideo(videoUri),
                    icon: const Icon(Icons.play_circle_outline),
                    label: const Text('Tonton video'),
                    style: OutlinedButton.styleFrom(
                      foregroundColor: AppTheme.primaryPink,
                      side: const BorderSide(color: AppTheme.primaryPink),
                    ),
                  ),
                ],
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _InformationPage {
  const _InformationPage({
    required this.items,
    required this.currentPage,
    required this.lastPage,
  });

  final List<Map<String, dynamic>> items;
  final int currentPage;
  final int lastPage;
}
