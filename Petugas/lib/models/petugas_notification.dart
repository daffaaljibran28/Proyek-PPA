class PetugasNotification {
  const PetugasNotification({
    required this.id,
    required this.event,
    required this.reportId,
    this.reportNumber,
    this.assignedAt,
    this.recipientContext,
    this.transferredAt,
    this.readAt,
    this.createdAt,
  });

  final String id;
  final String event;
  final int reportId;
  final String? reportNumber;
  final String? assignedAt;
  final String? recipientContext;
  final String? transferredAt;
  final String? readAt;
  final String? createdAt;

  factory PetugasNotification.fromJson(Map<String, dynamic> json) {
    final id = _requiredString(json['id'], 'id');
    if (!_uuidPattern.hasMatch(id)) {
      throw const FormatException('ID notifikasi bukan UUID yang valid.');
    }

    final event = _requiredString(json['event'], 'event');
    if (event != 'initial_assignment' && event != 'assignment_transferred') {
      throw const FormatException('Jenis notifikasi tidak didukung.');
    }

    return PetugasNotification(
      id: id,
      event: event,
      reportId: _requiredInt(json['report_id'], 'report_id'),
      reportNumber: _optionalString(json['report_number'], 'report_number'),
      assignedAt: _optionalString(json['assigned_at'], 'assigned_at'),
      recipientContext: _optionalString(
        json['recipient_context'],
        'recipient_context',
      ),
      transferredAt: _optionalString(
        json['transferred_at'],
        'transferred_at',
      ),
      readAt: _optionalString(json['read_at'], 'read_at'),
      createdAt: _optionalString(json['created_at'], 'created_at'),
    );
  }

  PetugasNotification withReadAt(String value) {
    return PetugasNotification(
      id: id,
      event: event,
      reportId: reportId,
      reportNumber: reportNumber,
      assignedAt: assignedAt,
      recipientContext: recipientContext,
      transferredAt: transferredAt,
      readAt: value,
      createdAt: createdAt,
    );
  }

  static final RegExp _uuidPattern = RegExp(
    r'^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$',
  );

  static String _requiredString(Object? value, String field) {
    if (value is String && value.trim().isNotEmpty) return value;
    throw FormatException('Field "$field" tidak berisi teks yang valid.');
  }

  static int _requiredInt(Object? value, String field) {
    if (value is int && value > 0) return value;
    if (value is num && value > 0 && value == value.toInt()) {
      return value.toInt();
    }
    if (value is String) {
      final parsed = int.tryParse(value);
      if (parsed != null && parsed > 0) return parsed;
    }

    throw FormatException('Field "$field" tidak berisi ID yang valid.');
  }

  static String? _optionalString(Object? value, String field) {
    if (value == null) return null;
    if (value is String) return value.isEmpty ? null : value;
    throw FormatException('Field "$field" tidak berisi teks yang valid.');
  }
}

class PetugasNotificationPage {
  const PetugasNotificationPage({
    required this.notifications,
    required this.currentPage,
    required this.perPage,
    required this.lastPage,
    required this.total,
    required this.hasMore,
  });

  final List<PetugasNotification> notifications;
  final int currentPage;
  final int perPage;
  final int lastPage;
  final int total;
  final bool hasMore;

  factory PetugasNotificationPage.fromJson(
    Map<String, dynamic> json, {
    required int requestedPage,
  }) {
    final data = json['data'];
    final pagination = json['pagination'];
    if (json['status'] != 'success' || data is! List || pagination is! Map) {
      throw const FormatException('Respons notifikasi tidak valid.');
    }

    final metadata = Map<String, dynamic>.from(pagination);
    final currentPage = _requiredInt(metadata['current_page'], 'current_page');
    final perPage = _requiredInt(metadata['per_page'], 'per_page');
    final lastPage = _requiredInt(metadata['last_page'], 'last_page');
    final total = _nonNegativeInt(metadata['total'], 'total');
    final hasMore = metadata['has_more'];

    if (currentPage != requestedPage ||
        perPage > 15 ||
        currentPage > lastPage ||
        hasMore is! bool ||
        (hasMore && currentPage >= lastPage) ||
        (hasMore && data.isEmpty) ||
        data.length > perPage) {
      throw const FormatException(
        'Metadata pagination notifikasi tidak valid.',
      );
    }

    final notifications = data
        .map((entry) {
          if (entry is! Map) {
            throw const FormatException('Data notifikasi tidak valid.');
          }
          return PetugasNotification.fromJson(Map<String, dynamic>.from(entry));
        })
        .toList(growable: false);

    return PetugasNotificationPage(
      notifications: notifications,
      currentPage: currentPage,
      perPage: perPage,
      lastPage: lastPage,
      total: total,
      hasMore: hasMore,
    );
  }

  static int _requiredInt(Object? value, String field) {
    if (value is int && value > 0) return value;
    if (value is num && value > 0 && value == value.toInt()) {
      return value.toInt();
    }
    if (value is String) {
      final parsed = int.tryParse(value);
      if (parsed != null && parsed > 0) return parsed;
    }

    throw FormatException('Metadata "$field" tidak valid.');
  }

  static int _nonNegativeInt(Object? value, String field) {
    if (value is int && value >= 0) return value;
    if (value is num && value >= 0 && value == value.toInt()) {
      return value.toInt();
    }
    if (value is String) {
      final parsed = int.tryParse(value);
      if (parsed != null && parsed >= 0) return parsed;
    }

    throw FormatException('Metadata "$field" tidak valid.');
  }
}
