class SalesShiftModel {
  final int id;
  final String shiftDate;
  final String status; // active, ended, auto_closed
  final DateTime? startedAt;
  final String? startedTimeLabel;
  final DateTime? endedAt;
  final String? endedTimeLabel;
  final double totalDistanceKm;
  final String? notes;

  const SalesShiftModel({
    required this.id,
    required this.shiftDate,
    required this.status,
    this.startedAt,
    this.startedTimeLabel,
    this.endedAt,
    this.endedTimeLabel,
    this.totalDistanceKm = 0,
    this.notes,
  });

  bool get isActive => status == 'active';

  factory SalesShiftModel.fromJson(Map<String, dynamic> json) {
    final startedRaw = json['started_at']?.toString();
    final endedRaw = json['ended_at']?.toString();
    final startedDt = startedRaw != null ? DateTime.tryParse(startedRaw)?.toLocal() : null;
    final endedDt = endedRaw != null ? DateTime.tryParse(endedRaw)?.toLocal() : null;

    return SalesShiftModel(
      id: (json['id'] as num?)?.toInt() ?? 0,
      shiftDate: json['shift_date']?.toString() ?? '',
      status: json['status']?.toString() ?? 'none',
      startedAt: startedDt,
      startedTimeLabel: json['started_time_label']?.toString() ??
          (startedDt != null
              ? '${startedDt.hour.toString().padLeft(2, '0')}:${startedDt.minute.toString().padLeft(2, '0')}'
              : null),
      endedAt: endedDt,
      endedTimeLabel: json['ended_time_label']?.toString() ??
          (endedDt != null
              ? '${endedDt.hour.toString().padLeft(2, '0')}:${endedDt.minute.toString().padLeft(2, '0')}'
              : null),
      totalDistanceKm: (json['total_distance_km'] as num?)?.toDouble() ?? 0.0,
      notes: json['notes']?.toString(),
    );
  }
}

class SalesTimelineEventModel {
  final int id;
  final String eventType;
  final String typeLabel;
  final String title;
  final String? description;
  final int? storeId;
  final String? storeName;
  final String? storeCode;
  final double? amount;
  final double? latitude;
  final double? longitude;
  final bool isDeviation;
  final DateTime? recordedAt;
  final String timeLabel;

  const SalesTimelineEventModel({
    required this.id,
    required this.eventType,
    required this.typeLabel,
    required this.title,
    this.description,
    this.storeId,
    this.storeName,
    this.storeCode,
    this.amount,
    this.latitude,
    this.longitude,
    this.isDeviation = false,
    this.recordedAt,
    required this.timeLabel,
  });

  bool get hasCoordinates => latitude != null && longitude != null;

  factory SalesTimelineEventModel.fromJson(Map<String, dynamic> json) {
    final recordedRaw = json['recorded_at']?.toString();
    final recordedDt = recordedRaw != null ? DateTime.tryParse(recordedRaw)?.toLocal() : null;
    final rawTime = json['time_label']?.toString();

    return SalesTimelineEventModel(
      id: (json['id'] as num?)?.toInt() ?? 0,
      eventType: json['event_type']?.toString() ?? '',
      typeLabel: json['type_label']?.toString() ?? '',
      title: json['title']?.toString() ?? '',
      description: json['description']?.toString(),
      storeId: (json['store_id'] as num?)?.toInt(),
      storeName: json['store_name']?.toString(),
      storeCode: json['store_code']?.toString(),
      amount: (json['amount'] as num?)?.toDouble(),
      latitude: (json['latitude'] as num?)?.toDouble(),
      longitude: (json['longitude'] as num?)?.toDouble(),
      isDeviation: json['is_deviation'] == true,
      recordedAt: recordedDt,
      timeLabel: (rawTime != null && rawTime.isNotEmpty)
          ? rawTime
          : (recordedDt != null
              ? '${recordedDt.hour.toString().padLeft(2, '0')}:${recordedDt.minute.toString().padLeft(2, '0')}'
              : '--:--'),
    );
  }
}

class SalesTimelineSummary {
  final int eventCount;
  final int visitCount;
  final int deviationCount;
  final int orderCount;
  final double orderValue;
  final double totalDistanceKm;
  final String shiftStatus;
  final String? lastSeenLabel;

  const SalesTimelineSummary({
    this.eventCount = 0,
    this.visitCount = 0,
    this.deviationCount = 0,
    this.orderCount = 0,
    this.orderValue = 0,
    this.totalDistanceKm = 0,
    this.shiftStatus = 'none',
    this.lastSeenLabel,
  });

  factory SalesTimelineSummary.fromJson(Map<String, dynamic> json) {
    return SalesTimelineSummary(
      eventCount: (json['event_count'] as num?)?.toInt() ?? 0,
      visitCount: (json['visit_count'] as num?)?.toInt() ?? 0,
      deviationCount: (json['deviation_count'] as num?)?.toInt() ?? 0,
      orderCount: (json['order_count'] as num?)?.toInt() ?? 0,
      orderValue: (json['order_value'] as num?)?.toDouble() ?? 0.0,
      totalDistanceKm: (json['total_distance_km'] as num?)?.toDouble() ?? 0.0,
      shiftStatus: json['shift_status']?.toString() ?? 'none',
      lastSeenLabel: json['last_seen_label']?.toString(),
    );
  }
}
