import 'package:flutter_test/flutter_test.dart';
import 'package:sapa_petugas/models/petugas_notification.dart';

const _notificationId = '123e4567-e89b-12d3-a456-426614174000';
const _assignedAt = '2026-11-22T10:00:00+07:00';
const _transferredAt = '2026-11-22T11:00:00+07:00';
const _createdAt = '2026-11-22T11:00:01+07:00';

Map<String, dynamic> _baseNotification({required String event}) => {
  'id': _notificationId,
  'event': event,
  'report_id': 42,
};

void main() {
  group('PetugasNotification.fromJson', () {
    test('parses an initial assignment', () {
      final notification = PetugasNotification.fromJson({
        ..._baseNotification(event: 'initial_assignment'),
        'report_number': 'LAP-20261122-001',
        'assigned_at': _assignedAt,
        'created_at': _createdAt,
      });

      expect(notification.id, _notificationId);
      expect(notification.event, 'initial_assignment');
      expect(notification.reportId, 42);
      expect(notification.reportNumber, 'LAP-20261122-001');
      expect(notification.assignedAt, _assignedAt);
      expect(notification.recipientContext, isNull);
      expect(notification.transferredAt, isNull);
      expect(notification.readAt, isNull);
      expect(notification.createdAt, _createdAt);
    });

    test('parses a transferred assignment received by this Petugas', () {
      final notification = PetugasNotification.fromJson({
        ..._baseNotification(event: 'assignment_transferred'),
        'recipient_context': 'received',
        'transferred_at': _transferredAt,
      });

      expect(notification.event, 'assignment_transferred');
      expect(notification.recipientContext, 'received');
      expect(notification.transferredAt, _transferredAt);
    });

    test('parses a transferred assignment sent to another Petugas', () {
      final notification = PetugasNotification.fromJson({
        ..._baseNotification(event: 'assignment_transferred'),
        'recipient_context': 'transferred',
        'transferred_at': _transferredAt,
      });

      expect(notification.event, 'assignment_transferred');
      expect(notification.recipientContext, 'transferred');
      expect(notification.transferredAt, _transferredAt);
    });

    test('accepts legacy data without optional fields', () {
      final notification = PetugasNotification.fromJson(
        _baseNotification(event: 'initial_assignment'),
      );

      expect(notification.reportNumber, isNull);
      expect(notification.assignedAt, isNull);
      expect(notification.recipientContext, isNull);
      expect(notification.transferredAt, isNull);
      expect(notification.readAt, isNull);
      expect(notification.createdAt, isNull);
    });

    test('withReadAt updates readAt and preserves other fields', () {
      final notification = PetugasNotification.fromJson({
        ..._baseNotification(event: 'assignment_transferred'),
        'report_number': 'LAP-20261122-001',
        'assigned_at': _assignedAt,
        'recipient_context': 'transferred',
        'transferred_at': _transferredAt,
        'created_at': _createdAt,
      });

      final updated = notification.withReadAt('2026-11-22T12:00:00+07:00');

      expect(updated.readAt, '2026-11-22T12:00:00+07:00');
      expect(updated.id, notification.id);
      expect(updated.event, notification.event);
      expect(updated.reportId, notification.reportId);
      expect(updated.reportNumber, notification.reportNumber);
      expect(updated.assignedAt, notification.assignedAt);
      expect(updated.recipientContext, notification.recipientContext);
      expect(updated.transferredAt, notification.transferredAt);
      expect(updated.createdAt, notification.createdAt);
    });

    test('rejects an unknown event', () {
      expect(
        () => PetugasNotification.fromJson(
          _baseNotification(event: 'unknown_event'),
        ),
        throwsA(isA<FormatException>()),
      );
    });

    test('treats an empty recipient context as absent', () {
      final notification = PetugasNotification.fromJson({
        ..._baseNotification(event: 'assignment_transferred'),
        'recipient_context': '',
      });

      expect(notification.recipientContext, isNull);
    });

    test('rejects a recipient context that is not a string', () {
      expect(
        () => PetugasNotification.fromJson({
          ..._baseNotification(event: 'assignment_transferred'),
          'recipient_context': 42,
        }),
        throwsA(isA<FormatException>()),
      );
    });
  });
}
