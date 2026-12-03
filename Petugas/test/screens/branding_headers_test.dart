import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:sapa_petugas/app_theme.dart';
import 'package:sapa_petugas/models/petugas_user.dart';
import 'package:sapa_petugas/screens/account_screen.dart';
import 'package:sapa_petugas/screens/dashboard_screen.dart';

const _testUser = PetugasUser(
  id: 1,
  name: 'Petugas Test',
  email: 'petugas.test@example.invalid',
  role: 'petugas',
  token: 'fake-test-token',
);

void main() {
  testWidgets('dashboard uses Sarana Pelaporan Aman branding', (tester) async {
    final client = MockClient((request) async {
      if (request.url.path.endsWith('/petugas/dashboard')) {
        return _jsonResponse({
          'status': 'success',
          'data': {
            'name': _testUser.name,
            'jumlah_tugas': 0,
            'laporan_terakhir_ditangani': null,
          },
        });
      }
      if (request.url.path.endsWith('/petugas/notifikasi/unread-count')) {
        return _jsonResponse({
          'status': 'success',
          'data': {'unread_count': 0},
        });
      }
      return http.Response('{}', 404);
    });
    addTearDown(client.close);

    await tester.pumpWidget(
      MaterialApp(
        theme: AppTheme.lightTheme,
        home: DashboardScreen(user: _testUser, client: client),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Sarana Pelaporan Aman · Petugas'), findsOneWidget);
    expect(find.text('Sistem Pelaporan Aman · Petugas'), findsNothing);
    await tester.pumpWidget(const SizedBox.shrink());
  });

  testWidgets('account uses Sarana Pelaporan Aman branding', (tester) async {
    final unreadCountListenable = ValueNotifier<int?>(0);
    addTearDown(unreadCountListenable.dispose);
    final layoutErrors = <FlutterErrorDetails>[];
    final previousErrorHandler = FlutterError.onError;
    FlutterError.onError = layoutErrors.add;
    addTearDown(() => FlutterError.onError = previousErrorHandler);
    tester.view.physicalSize = const Size(400, 260);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);

    await tester.pumpWidget(
      MaterialApp(
        theme: AppTheme.lightTheme,
        home: AccountScreen(
          user: _testUser,
          unreadCountListenable: unreadCountListenable,
          onRefreshUnreadCount: () async {},
          onDashboard: () {},
          onReports: () {},
        ),
      ),
    );

    expect(layoutErrors, isEmpty);
    expect(find.text('Sarana Pelaporan Aman · Petugas'), findsOneWidget);
    expect(find.text('Sistem Pelaporan Aman · Petugas'), findsNothing);
    await tester.pumpWidget(const SizedBox.shrink());
  });
}

http.Response _jsonResponse(Map<String, dynamic> body) {
  return http.Response(
    jsonEncode(body),
    200,
    headers: {'content-type': 'application/json'},
  );
}
