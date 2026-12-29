class ScheduleMeta {
  final String date;
  final String dayLabel;
  final int weekOfMonth;
  final String cycle;
  final String? scheduleCode;
  final bool isSunday;

  const ScheduleMeta({
    required this.date,
    required this.dayLabel,
    required this.weekOfMonth,
    required this.cycle,
    this.scheduleCode,
    this.isSunday = false,
  });

  factory ScheduleMeta.fromJson(Map<String, dynamic> json) {
    final rawCode = json['schedule_code']?.toString().trim();
    return ScheduleMeta(
      date: (json['date'] ?? '').toString(),
      dayLabel: (json['day_label'] ?? '').toString(),
      weekOfMonth: json['week_of_month'] is int
          ? json['week_of_month'] as int
          : int.tryParse(json['week_of_month']?.toString() ?? '1') ?? 1,
      cycle: (json['cycle'] ?? '13').toString(),
      scheduleCode: (rawCode == null || rawCode.isEmpty) ? null : rawCode,
      isSunday: json['is_sunday'] == true || json['is_sunday'] == 1,
    );
  }
}

class StoreModel {
  final int id;
  final int userId;
  final String? storeCode;
  final String? salesName;
  final String storeName;
  final String ownerName;
  final String phoneNumber;
  final String address;
  final String? district;
  final double latitude;
  final double longitude;
  final bool hasCoordinates;
  final String? mapsUrl;
  final String? visitSchedule;
  final bool isScheduledToday;
  final bool checkedInToday;
  final int todayVisitCount;
  final DateTime? lastCheckinTodayAt;
  final String? storeImageUrl;
  final DateTime? createdAt;
  final bool isMyStore;

  StoreModel({
    required this.id,
    required this.userId,
    this.storeCode,
    this.salesName,
    required this.storeName,
    required this.ownerName,
    required this.phoneNumber,
    required this.address,
    this.district,
    required this.latitude,
    required this.longitude,
    this.hasCoordinates = true,
    this.mapsUrl,
    this.visitSchedule,
    this.isScheduledToday = false,
    this.checkedInToday = false,
    this.todayVisitCount = 0,
    this.lastCheckinTodayAt,
    this.storeImageUrl,
    this.createdAt,
    this.isMyStore = true,
  });

  StoreModel copyWith({
    bool? checkedInToday,
    int? todayVisitCount,
    DateTime? lastCheckinTodayAt,
    bool clearLastCheckinToday = false,
  }) {
    return StoreModel(
      id: id,
      userId: userId,
      storeCode: storeCode,
      salesName: salesName,
      storeName: storeName,
      ownerName: ownerName,
      phoneNumber: phoneNumber,
      address: address,
      district: district,
      latitude: latitude,
      longitude: longitude,
      hasCoordinates: hasCoordinates,
      mapsUrl: mapsUrl,
      visitSchedule: visitSchedule,
      isScheduledToday: isScheduledToday,
      checkedInToday: checkedInToday ?? this.checkedInToday,
      todayVisitCount: todayVisitCount ?? this.todayVisitCount,
      lastCheckinTodayAt: clearLastCheckinToday
          ? null
          : (lastCheckinTodayAt ?? this.lastCheckinTodayAt),
      storeImageUrl: storeImageUrl,
      createdAt: createdAt,
      isMyStore: isMyStore,
    );
  }

  factory StoreModel.fromJson(Map<String, dynamic> json, {int? currentUserId}) {
    final storeUserId = json['user_id'] is int
        ? json['user_id']
        : int.tryParse(json['user_id']?.toString() ?? '0') ?? 0;

    final rawLat = json['latitude'];
    final rawLng = json['longitude'];
    final parsedLat = rawLat == null
        ? null
        : (rawLat is num ? rawLat.toDouble() : double.tryParse(rawLat.toString()));
    final parsedLng = rawLng == null
        ? null
        : (rawLng is num ? rawLng.toDouble() : double.tryParse(rawLng.toString()));

    final hasCoords = json.containsKey('has_coordinates')
        ? (json['has_coordinates'] == true || json['has_coordinates'] == 1)
        : (parsedLat != null && parsedLng != null);

    final rawCode = json['store_code']?.toString().trim();
    final rawDistrict = json['district']?.toString().trim();
    final rawMapsUrl = json['maps_url']?.toString().trim();
    final rawSchedule = json['visit_schedule']?.toString().trim();

    return StoreModel(
      id: json['id'] is int ? json['id'] : (int.tryParse(json['id']?.toString() ?? '0') ?? 0),
      userId: storeUserId,
      storeCode: (rawCode == null || rawCode.isEmpty) ? null : rawCode,
      salesName: (json['sales_name'] ?? json['user']?['name'])?.toString(),
      storeName: json['store_name']?.toString() ?? '',
      ownerName: json['owner_name']?.toString() ?? '',
      phoneNumber: json['phone_number']?.toString() ?? '',
      address: json['address']?.toString() ?? '',
      district: (rawDistrict == null || rawDistrict.isEmpty) ? null : rawDistrict,
      latitude: parsedLat ?? 0.0,
      longitude: parsedLng ?? 0.0,
      hasCoordinates: hasCoords,
      mapsUrl: (rawMapsUrl == null || rawMapsUrl.isEmpty) ? null : rawMapsUrl,
      visitSchedule: (rawSchedule == null || rawSchedule.isEmpty) ? null : rawSchedule.toUpperCase(),
      isScheduledToday: json['is_scheduled_today'] == true || json['is_scheduled_today'] == 1,
      checkedInToday: json['checked_in_today'] == true || json['checked_in_today'] == 1,
      todayVisitCount: json['today_visit_count'] is int
          ? json['today_visit_count'] as int
          : int.tryParse(json['today_visit_count']?.toString() ?? '0') ?? 0,
      lastCheckinTodayAt: json['last_checkin_today_at'] != null
          ? DateTime.tryParse(json['last_checkin_today_at'].toString())?.toLocal()
          : null,
      storeImageUrl: json['store_image_url']?.toString(),
      createdAt: json['created_at'] != null
          ? DateTime.tryParse(json['created_at'].toString())
          : null,
      isMyStore: currentUserId != null
          ? (storeUserId == currentUserId)
          : (json['is_my_store'] == true || json['is_my_store'] == 1),
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'user_id': userId,
      'store_code': storeCode,
      'store_name': storeName,
      'owner_name': ownerName,
      'phone_number': phoneNumber,
      'address': address,
      'district': district,
      'latitude': hasCoordinates ? latitude : null,
      'longitude': hasCoordinates ? longitude : null,
      'has_coordinates': hasCoordinates,
      'maps_url': mapsUrl,
      'visit_schedule': visitSchedule,
      'is_scheduled_today': isScheduledToday,
      'store_image_url': storeImageUrl,
    };
  }
}
