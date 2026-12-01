import 'dart:async';
import 'dart:convert';
import 'dart:typed_data';


import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:sapa_petugas/models/petugas_user.dart';
import 'package:sapa_petugas/screens/report_detail_screen.dart';

const _testUser = PetugasUser(
  id: 1,
  name: 'Petugas Test',
  email: 'petugas.test@example.invalid',
  role: 'petugas',
  token: 'fake-test-token',
);

const _reportId = 314;
const _reportNumber = 'TEST-LAP-314';
const _chronology = 'Kronologi sintetis untuk pengujian.';
const _accessUnavailableMessage =
    'Laporan ini sudah tidak tersedia untuk akun Anda. '
    'Silakan kembali ke daftar laporan.';

final Uint8List _imageBytes = base64Decode(
  'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l2cAAAAASUVORK5CYII=',
);

void main() {
  testWidgets('loads report details and evidence', (tester) async {
    final requests = <http.Request>[];
    final client = MockClient((request) async {
      requests.add(request);
      if (_isReportRequest(request)) return _reportResponse();
      if (_isEvidenceRequest(request)) return _imageResponse();
      return http.Response('{}', 404);
    });
    addTearDown(client.close);

    await _pumpReportDetail(tester, client);

    expect(find.text(_reportNumber), findsOneWidget);
    expect(find.text(_chronology), findsOneWidget);
    expect(find.text('Bukti laporan'), findsOneWidget);
    expect(_evidenceImageFinder(), findsOneWidget);
    expect(find.text('Format bukti tidak dapat ditampilkan.'), findsNothing);
    expect(requests.any(_isReportRequest), isTrue);
    expect(requests.any(_isEvidenceRequest), isTrue);
    expect(
      requests.firstWhere(_isReportRequest).headers['Authorization'],
      'Bearer fake-test-token',
    );
    expect(
      requests.firstWhere(_isEvidenceRequest).headers['Accept'],
      'image/*',
    );

    await tester.pumpWidget(const SizedBox.shrink());
  });

  testWidgets('403 detail response removes report and evidence', (tester) {
    return _testDetailAccessDenied(tester, 403);
  });

  testWidgets('404 detail response removes report and evidence', (tester) {
    return _testDetailAccessDenied(tester, 404);
  });

  testWidgets('403 evidence response removes report and evidence', (
    tester,
  ) async {
    await _testEvidenceAccessDenied(tester, 403);
  });

  testWidgets('404 evidence response removes report and evidence', (
    tester,
  ) async {
    await _testEvidenceAccessDenied(tester, 404);
  });

  testWidgets('late evidence response cannot restore content after denial', (
    tester,
  ) async {
    final evidenceResponse = Completer<http.Response>();
    var reportRequestCount = 0;
    final client = MockClient((request) async {
      if (_isReportRequest(request)) {
        reportRequestCount++;
        return reportRequestCount == 1
            ? _reportResponse()
            : _jsonResponse({}, statusCode: 403);
      }
      if (_isEvidenceRequest(request)) return evidenceResponse.future;
      return http.Response('{}', 404);
    });
    addTearDown(client.close);

    await _pumpReportDetail(tester, client, settle: false);
    expect(find.text(_reportNumber), findsOneWidget);

    await _beginRefresh(tester);
    await tester.pumpAndSettle();
    _expectAccessUnavailable(tester);

    evidenceResponse.complete(_imageResponse());
    await tester.pumpAndSettle();
    _expectAccessUnavailable(tester);

    await tester.pumpWidget(const SizedBox.shrink());
  });

  testWidgets('late detail response cannot restore content after denial', (
    tester,
  ) async {
    final evidenceResponse = Completer<http.Response>();
    final refreshResponse = Completer<http.Response>();
    var reportRequestCount = 0;
    final client = MockClient((request) async {
      if (_isReportRequest(request)) {
        reportRequestCount++;
        return reportRequestCount == 1
            ? _reportResponse()
            : refreshResponse.future;
      }
      if (_isEvidenceRequest(request)) return evidenceResponse.future;
      return http.Response('{}', 404);
    });
    addTearDown(client.close);

    await _pumpReportDetail(tester, client, settle: false);
    expect(find.text(_reportNumber), findsOneWidget);

    _startRefresh(tester);
    await tester.pump(const Duration(seconds: 1));

    evidenceResponse.complete(_jsonResponse({}, statusCode: 403));
    await tester.pump();
    await tester.pump();
    _expectAccessUnavailable(tester);

    refreshResponse.complete(_reportResponse());
    await tester.pumpAndSettle();
    _expectAccessUnavailable(tester);

    await tester.pumpWidget(const SizedBox.shrink());
  });

  testWidgets('temporary refresh failure keeps previously loaded details', (
    tester,
  ) async {
    var reportRequestCount = 0;
    final client = MockClient((request) async {
      if (_isReportRequest(request)) {
        reportRequestCount++;
        return reportRequestCount == 1
            ? _reportResponse()
            : _jsonResponse({'message': 'Server unavailable'}, statusCode: 503);
      }
      if (_isEvidenceRequest(request)) return _imageResponse();
      return http.Response('{}', 404);
    });
    addTearDown(client.close);

    await _pumpReportDetail(tester, client);
    expect(find.text(_reportNumber), findsOneWidget);
    expect(_evidenceImageFinder(), findsOneWidget);

    await _beginRefresh(tester);
    await tester.pumpAndSettle();

    expect(find.text(_reportNumber), findsOneWidget);
    expect(find.text(_chronology), findsOneWidget);
    expect(
      find.text('Terjadi gangguan pada server. Silakan coba lagi nanti.'),
      findsOneWidget,
    );
    expect(_evidenceImageFinder(), findsOneWidget);

    await tester.pumpWidget(const SizedBox.shrink());
  });
}

Future<void> _testDetailAccessDenied(
  WidgetTester tester,
  int statusCode,
) async {
  var reportRequestCount = 0;
  final client = MockClient((request) async {
    if (_isReportRequest(request)) {
      reportRequestCount++;
      return reportRequestCount == 1
          ? _reportResponse()
          : _jsonResponse({}, statusCode: statusCode);
    }
    if (_isEvidenceRequest(request)) return _imageResponse();
    return http.Response('{}', 404);
  });
  addTearDown(client.close);

  await _pumpReportDetail(tester, client);
  expect(find.text(_reportNumber), findsOneWidget);
  expect(_evidenceImageFinder(), findsOneWidget);

  await _beginRefresh(tester);
  await tester.pumpAndSettle();

  _expectAccessUnavailable(tester);
  await tester.pumpWidget(const SizedBox.shrink());
}

Future<void> _testEvidenceAccessDenied(
  WidgetTester tester,
  int statusCode,
) async {
  final client = MockClient((request) async {
    if (_isReportRequest(request)) return _reportResponse();
    if (_isEvidenceRequest(request)) {
      return _jsonResponse({}, statusCode: statusCode);
    }
    return http.Response('{}', 404);
  });
  addTearDown(client.close);

  await _pumpReportDetail(tester, client);
  _expectAccessUnavailable(tester);
  await tester.pumpWidget(const SizedBox.shrink());
}

Future<void> _pumpReportDetail(
  WidgetTester tester,
  http.Client client, {
  bool settle = true,
}) async {
  final unreadCountListenable = ValueNotifier<int?>(0);
  addTearDown(() async {
    await tester.pumpWidget(const SizedBox.shrink());
    unreadCountListenable.dispose();
  });

  await tester.pumpWidget(
    MaterialApp(
      home: ReportDetailScreen(
        user: _testUser,
        reportId: _reportId,
        unreadCountListenable: unreadCountListenable,
        onRefreshUnreadCount: () async {},
        client: client,
      ),
    ),
  );
  if (settle) {
    await tester.pumpAndSettle();
    return;
  }

  for (var attempt = 0;
      attempt < 20 && find.text(_reportNumber).evaluate().isEmpty;
      attempt++) {
    await tester.pump(const Duration(milliseconds: 100));
  }
  expect(find.text(_reportNumber), findsOneWidget);
}

void _startRefresh(WidgetTester tester) {
  final refreshIndicator = tester.state<RefreshIndicatorState>(
    find.byType(RefreshIndicator),
  );
  unawaited(refreshIndicator.show());
}

Future<void> _beginRefresh(WidgetTester tester) async {
  _startRefresh(tester);
  await tester.pump(const Duration(seconds: 1));
}

bool _isReportRequest(http.Request request) {
  return request.method == 'GET' &&
      request.url.path.endsWith('/petugas/laporan/$_reportId');
}

bool _isEvidenceRequest(http.Request request) {
  return request.method == 'GET' &&
      request.url.path.endsWith('/petugas/laporan/$_reportId/bukti/0');
}

Finder _evidenceImageFinder() {
  return find.byWidgetPredicate(
    (widget) => widget is Image && widget.image is MemoryImage,
  );
}

http.Response _reportResponse() {
  return _jsonResponse({
    'status': 'success',
    'data': {
      'id_laporan': _reportId,
      'nomor_laporan': _reportNumber,
      'kategori': 'Kategori sintetis',
      'tanggal_kejadian': '2026-11-22',
      'lokasi_kejadian': 'Lokasi sintetis',
      'status_penanganan': 'Diproses',
      'created_at': '2026-11-22T10:00:00Z',
      'sebagai': 'Pelapor sintetis',
      'kronologi': _chronology,
      'bukti_lampiran': 'laporan/$_reportId/bukti.png',
      'riwayat_status': <Map<String, dynamic>>[],
    },
  });
}

http.Response _imageResponse() {
  return http.Response.bytes(
    _imageBytes,
    200,
    headers: {'content-type': 'image/png'},
  );
}

http.Response _jsonResponse(
  Map<String, dynamic> body, {
  int statusCode = 200,
}) {
  return http.Response(
    jsonEncode(body),
    statusCode,
    headers: {'content-type': 'application/json'},
  );
}

void _expectAccessUnavailable(WidgetTester tester) {
  expect(find.text(_accessUnavailableMessage), findsOneWidget);
  expect(find.text(_reportNumber), findsNothing);
  expect(find.text(_chronology), findsNothing);
  expect(find.text('Catatan Admin sintetis.'), findsNothing);
  expect(find.text('Catatan Petugas sintetis.'), findsNothing);
  expect(find.text('Pesan Pelapor sintetis.'), findsNothing);
  expect(_evidenceImageFinder(), findsNothing);
  expect(find.byType(TextField), findsNothing);
}
