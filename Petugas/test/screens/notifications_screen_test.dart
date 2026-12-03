import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:sapa_petugas/models/petugas_user.dart';
import 'package:sapa_petugas/screens/notifications_screen.dart';

const testUser = PetugasUser(
  id: 1,
  name: 'Petugas Test',
  email: 'petugas.test@example.invalid',
  role: 'petugas',
  token: 'fake-test-token',
);

const _notificationId = '123e4567-e89b-12d3-a456-426614174000';
const _reportId = 314;
const _reportNumber = 'LAP-20261122-001';
const _readAt = '2026-11-22T13:00:00+07:00';

void main() {
  testWidgets('initial assignment is read and opens its report', (tester) async {
    final requests = <http.Request>[];
    final client = _createClient(
      event: 'initial_assignment',
      requests: requests,
    );
    addTearDown(client.close);
    final openedReportIds = <int>[];
    var unreadCountRefreshes = 0;

    await _pumpNotifications(
      tester,
      client: client,
      onRefreshUnreadCount: () async {
        unreadCountRefreshes++;
      },
      onOpenReport: (reportId) async {
        openedReportIds.add(reportId);
      },
    );

    expect(find.text('Notifikasi'), findsOneWidget);
    expect(
      find.byWidgetPredicate(
        (widget) =>
            widget is Image &&
            widget.image is AssetImage &&
            (widget.image as AssetImage).assetName == 'assets/images/logo.png',
      ),
      findsOneWidget,
    );
    expect(find.text('Penugasan baru'), findsOneWidget);
    expect(find.text(_reportNumber), findsOneWidget);
    expect(find.byIcon(Icons.markunread_outlined), findsOneWidget);

    await tester.tap(find.text('Penugasan baru'));
    await tester.pumpAndSettle();

    expect(requests, hasLength(2));
    expect(requests[0].method, 'GET');
    expect(requests[0].url.path, endsWith('/petugas/notifikasi'));
    expect(requests[0].url.queryParameters['page'], '1');
    expect(requests[0].headers['Authorization'], 'Bearer fake-test-token');
    expect(requests[1].method, 'PATCH');
    expect(
      requests[1].url.path,
      endsWith('/petugas/notifikasi/$_notificationId/read'),
    );
    expect(requests[1].headers['Authorization'], 'Bearer fake-test-token');
    expect(find.byIcon(Icons.markunread_outlined), findsNothing);
    expect(find.byIcon(Icons.drafts_outlined), findsOneWidget);
    expect(unreadCountRefreshes, 1);
    expect(openedReportIds, [_reportId]);

    await tester.pumpWidget(const SizedBox.shrink());
  });
}

Future<void> _pumpNotifications(
  WidgetTester tester, {
  required http.Client client,
  required Future<void> Function() onRefreshUnreadCount,
  required Future<void> Function(int reportId) onOpenReport,
}) async {
  await tester.pumpWidget(
    MaterialApp(
      home: NotificationsScreen(
        user: testUser,
        client: client,
        onRefreshUnreadCount: onRefreshUnreadCount,
        onOpenReport: onOpenReport,
      ),
    ),
  );
  await tester.pumpAndSettle();
}

MockClient _createClient({
  required String event,
  required List<http.Request> requests,
}) {
  return MockClient((request) async {
    requests.add(request);

    if (request.method == 'GET' &&
        request.url.path.endsWith('/petugas/notifikasi')) {
      return _jsonResponse({
        'status': 'success',
        'data': [
          {
            'id': _notificationId,
            'event': event,
            'report_id': _reportId,
            'report_number': _reportNumber,
            'assigned_at': '2026-11-22T10:00:00+07:00',
            'read_at': null,
            'created_at': '2026-11-22T12:00:01+07:00',
          },
        ],
        'pagination': {
          'current_page': 1,
          'per_page': 15,
          'last_page': 1,
          'total': 1,
          'has_more': false,
        },
      });
    }

    if (request.method == 'PATCH' &&
        request.url.path.endsWith(
          '/petugas/notifikasi/$_notificationId/read',
        )) {
      return _jsonResponse({
        'status': 'success',
        'data': {'id': _notificationId, 'read_at': _readAt},
      });
    }

    return http.Response('{}', 404);
  });
}

http.Response _jsonResponse(Map<String, dynamic> body) {
  return http.Response(
    jsonEncode(body),
    200,
    headers: {'content-type': 'application/json'},
  );
}
