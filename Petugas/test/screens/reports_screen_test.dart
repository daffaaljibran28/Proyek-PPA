import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:sapa_petugas/app_theme.dart';
import 'package:sapa_petugas/models/petugas_user.dart';
import 'package:sapa_petugas/screens/reports_screen.dart';

const _testUser = PetugasUser(
  id: 1,
  name: 'Petugas Test',
  email: 'petugas.test@example.invalid',
  role: 'petugas',
  token: 'fake-test-token',
);

const _statusStyles = <String, (Color, Color)>{
  'Sedang Diproses': (Color(0xFFEFF6FF), Color(0xFF2563EB)),
  'Diproses': (Color(0xFFEEF2FF), Color(0xFF4F46E5)),
  'Selesai': (Color(0xFFECFDF5), Color(0xFF059669)),
  'Status Baru': (AppTheme.background, AppTheme.textGrey),
};

void main() {
  testWidgets('report date uses localized created_at only', (tester) async {
    _setLargeViewport(tester);
    final localTimestamp = DateTime(2026, 11, 22, 0, 30);
    final createdAt = localTimestamp.toUtc().toIso8601String();
    final client = _reportsClient([
      _report(
        id: 1,
        status: 'Diproses',
        incidentDate: '2026-10-10',
        createdAt: createdAt,
      ),
    ]);
    addTearDown(client.close);

    await _pumpReports(tester, client);

    expect(
      find.text('Tanggal laporan: ${_formatDate(localTimestamp)}'),
      findsOneWidget,
    );
    expect(find.text('Tanggal laporan: 10/10/2026'), findsNothing);
    expect(find.text('Sarana Pelaporan Aman · Petugas'), findsOneWidget);
    expect(find.text('Sistem Pelaporan Aman · Petugas'), findsNothing);
  });

  testWidgets('missing empty and invalid created_at render a dash', (
    tester,
  ) async {
    _setLargeViewport(tester);
    final client = _reportsClient([
      _report(id: 1, status: 'Diproses', createdAt: null),
      _report(id: 2, status: 'Selesai', createdAt: ''),
      _report(id: 3, status: 'Diproses', createdAt: 'not-a-date'),
    ]);
    addTearDown(client.close);

    await _pumpReports(tester, client);

    expect(find.text('Tanggal laporan: -'), findsNWidgets(3));
  });

  testWidgets('report list preserves exact status labels and matching colors', (
    tester,
  ) async {
    _setLargeViewport(tester);
    final statuses = _statusStyles.keys.toList(growable: false);
    final client = _reportsClient([
      for (var index = 0; index < statuses.length; index++)
        _report(id: index + 1, status: statuses[index], createdAt: null),
    ]);
    addTearDown(client.close);

    await _pumpReports(tester, client);

    for (var index = 0; index < statuses.length; index++) {
      final status = statuses[index];
      final (backgroundColor, foregroundColor) = _statusStyles[status]!;
      final card = find.ancestor(
        of: find.text('LAP-${index + 1}'),
        matching: find.byType(Card),
      );
      final badge = find.descendant(
        of: card,
        matching: _badgeContainer(status),
      );

      expect(
        find.descendant(of: card, matching: find.text(status)),
        findsOneWidget,
      );
      expect(badge, findsOneWidget);
      final badgeContainer = tester.widget<Container>(badge);
      expect(
        (badgeContainer.decoration as BoxDecoration).color,
        backgroundColor,
      );
      final badgeText = tester.widget<Text>(
        find.descendant(of: badge, matching: find.byType(Text)),
      );
      expect(badgeText.style?.color, foregroundColor);
    }

    expect(find.text('Sedang Diproses'), findsWidgets);
    expect(find.text('Menunggu'), findsNothing);
  });
}

Finder _badgeContainer(String status) {
  return find.byWidgetPredicate(
    (widget) =>
        widget is Container &&
        widget.decoration is BoxDecoration &&
        widget.child is Text &&
        (widget.child as Text).data == status,
  );
}

Map<String, dynamic> _report({
  required int id,
  required String status,
  String? incidentDate = '2026-11-22',
  String? createdAt = '2026-11-22T10:00:00Z',
}) {
  return {
    'id_laporan': id,
    'nomor_laporan': 'LAP-$id',
    'kategori': 'Kategori sintetis',
    'tanggal_kejadian': incidentDate,
    'status_penanganan': status,
    'created_at': createdAt,
  };
}

MockClient _reportsClient(List<Map<String, dynamic>> reports) {
  return MockClient((_) async {
    return http.Response(
      jsonEncode({
        'status': 'success',
        'data': reports,
        'pagination': {
          'current_page': 1,
          'per_page': 15,
          'last_page': 1,
          'total': reports.length,
          'has_more': false,
        },
      }),
      200,
      headers: {'content-type': 'application/json'},
    );
  });
}

String _formatDate(DateTime date) {
  final day = date.day.toString().padLeft(2, '0');
  final month = date.month.toString().padLeft(2, '0');
  return '$day/$month/${date.year}';
}

Future<void> _pumpReports(WidgetTester tester, http.Client client) async {
  final unreadCountListenable = ValueNotifier<int?>(0);
  addTearDown(() async {
    await tester.pumpWidget(const SizedBox.shrink());
    unreadCountListenable.dispose();
  });

  await tester.pumpWidget(
    MaterialApp(
      theme: AppTheme.lightTheme,
      home: ReportsScreen(
        user: _testUser,
        unreadCountListenable: unreadCountListenable,
        onRefreshUnreadCount: () async {},
        client: client,
      ),
    ),
  );
  await tester.pumpAndSettle();
}

void _setLargeViewport(WidgetTester tester) {
  tester.view.physicalSize = const Size(1200, 2400);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(tester.view.resetDevicePixelRatio);
}
