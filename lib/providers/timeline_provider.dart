import 'dart:async';
import 'dart:io' show Platform;
import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';
import 'package:geolocator/geolocator.dart';
import '../core/constants/api_endpoints.dart';
import '../core/network/api_client.dart';
import '../data/models/sales_timeline_model.dart';

typedef PositionFetcher = Future<({double latitude, double longitude})?> Function();

class TimelineProvider extends ChangeNotifier {
  final ApiClient _apiClient;
  final PositionFetcher? _customPositionFetcher;
  final bool enablePeriodicPing;

  static const Duration pingInterval = Duration(minutes: 3);
  static const Duration minAutoPingThrottle = Duration(seconds: 15);
  static const double minMoveDistanceMeters = 30.0;
  static const int workStartMinutes = 8 * 60 + 30; // 08:30 WIB
  static const int workEndMinutes = 18 * 60;       // 18:00 WIB
  static const String workHoursLabel = '08:30 - 18:00 WIB';

  static bool isWithinWorkHoursWib([DateTime? reference]) {
    final wib = (reference ?? DateTime.now()).toUtc().add(const Duration(hours: 7));
    final minutes = (wib.hour * 60) + wib.minute;
    return minutes >= workStartMinutes && minutes < workEndMinutes;
  }

  SalesShiftModel? _activeShift;
  SalesShiftModel? _selectedShift;
  SalesTimelineSummary _summary = const SalesTimelineSummary();
  List<SalesTimelineEventModel> _events = [];
  String _selectedDate = _formatDate(DateTime.now());
  bool _isLoading = false;
  bool _isSubmittingShift = false;
  bool _isPinging = false;
  bool _gpsUnavailableWarning = false;
  bool _autoStartAttempted = false;
  String? _errorMessage;
  String? _statusMessage;
  Timer? _pingTimer;
  StreamSubscription<Position>? _positionSub;
  DateTime? _lastAutoPingAt;
  double? _lastPingLat;
  double? _lastPingLng;

  TimelineProvider(
    this._apiClient, {
    PositionFetcher? positionFetcher,
    this.enablePeriodicPing = true,
  }) : _customPositionFetcher = positionFetcher;

  SalesShiftModel? get activeShift => _activeShift;
  SalesShiftModel? get selectedShift => _selectedShift;
  SalesTimelineSummary get summary => _summary;
  List<SalesTimelineEventModel> get events => _events;
  String get selectedDate => _selectedDate;
  bool get hasActiveShift => _activeShift?.isActive == true;
  bool get isLoading => _isLoading;
  bool get isSubmittingShift => _isSubmittingShift;
  bool get isPinging => _isPinging;
  bool get gpsUnavailableWarning => _gpsUnavailableWarning;
  String? get errorMessage => _errorMessage;
  String? get statusMessage => _statusMessage;

  static String _formatDate(DateTime date) {
    final y = date.year.toString().padLeft(4, '0');
    final m = date.month.toString().padLeft(2, '0');
    final d = date.day.toString().padLeft(2, '0');
    return '$y-$m-$d';
  }

  static String todayDateString() => _formatDate(DateTime.now());

  static String yesterdayDateString() =>
      _formatDate(DateTime.now().subtract(const Duration(days: 1)));

  Future<({double latitude, double longitude})?> _fetchCurrentPosition() async {
    if (_customPositionFetcher != null) {
      return _customPositionFetcher();
    }
    try {
      final serviceEnabled = await Geolocator.isLocationServiceEnabled();
      if (!serviceEnabled) return null;

      var permission = await Geolocator.checkPermission();
      if (permission == LocationPermission.denied) {
        permission = await Geolocator.requestPermission();
      }
      if (permission == LocationPermission.denied ||
          permission == LocationPermission.deniedForever) {
        return null;
      }

      final pos = await Geolocator.getCurrentPosition(
        locationSettings: const LocationSettings(
          accuracy: LocationAccuracy.high,
          timeLimit: Duration(seconds: 12),
        ),
      );
      return (latitude: pos.latitude, longitude: pos.longitude);
    } catch (_) {
      return null;
    }
  }

  Future<void> fetchTimeline({String? date}) async {
    final targetDate = date ?? _selectedDate;
    _selectedDate = targetDate;
    _isLoading = true;
    _errorMessage = null;
    notifyListeners();

    try {
      final response = await _apiClient.dio.get(
        ApiEndpoints.timeline,
        queryParameters: {'date': targetDate},
      );
      final rawBody = response.data;
      final body = rawBody is Map<String, dynamic>
          ? rawBody
          : <String, dynamic>{};

      final activeJson = body['active_shift'];
      _activeShift = activeJson is Map<String, dynamic>
          ? SalesShiftModel.fromJson(activeJson)
          : null;

      final data = body['data'];
      if (data is Map<String, dynamic>) {
        final shiftJson = data['shift'];
        _selectedShift = shiftJson is Map<String, dynamic>
            ? SalesShiftModel.fromJson(shiftJson)
            : null;

        final summaryJson = data['summary'];
        _summary = summaryJson is Map<String, dynamic>
            ? SalesTimelineSummary.fromJson(summaryJson)
            : const SalesTimelineSummary();

        final rawEvents = data['events'];
        _events = rawEvents is List
            ? rawEvents
                .whereType<Map<String, dynamic>>()
                .map(SalesTimelineEventModel.fromJson)
                .toList()
            : [];
      } else {
        _selectedShift = null;
        _summary = const SalesTimelineSummary();
        _events = [];
      }

      if (hasActiveShift) {
        _startPeriodicTimer();
      } else {
        _stopPeriodicTimer();
      }
    } on DioException catch (e) {
      _errorMessage = ApiClient.extractErrorMessage(
        e,
        fallback: 'Gagal memuat linimasa perjalanan.',
      );
    } catch (_) {
      _errorMessage = 'Gagal memuat linimasa perjalanan.';
    } finally {
      _isLoading = false;
      notifyListeners();
    }
  }

  Future<bool> startShift({String? notes}) async {
    if (_isSubmittingShift) return false;
    _isSubmittingShift = true;
    _errorMessage = null;
    _statusMessage = null;
    notifyListeners();

    try {
      final coords = await _fetchCurrentPosition();
      final response = await _apiClient.dio.post(
        ApiEndpoints.timelineShiftStart,
        data: {
          if (coords != null) 'latitude': coords.latitude,
          if (coords != null) 'longitude': coords.longitude,
          if (notes != null && notes.trim().isNotEmpty) 'notes': notes.trim(),
        },
      );
      final rawBody = response.data;
      final body = rawBody is Map<String, dynamic>
          ? rawBody
          : <String, dynamic>{};

      if (body['shift'] is Map<String, dynamic>) {
        _activeShift = SalesShiftModel.fromJson(body['shift'] as Map<String, dynamic>);
      }
      if (coords != null) {
        _lastPingLat = coords.latitude;
        _lastPingLng = coords.longitude;
        _gpsUnavailableWarning = false;
      } else {
        _gpsUnavailableWarning = true;
      }
      _statusMessage = body['message']?.toString() ?? 'Perjalanan dimulai.';
      _startPeriodicTimer();
      await fetchTimeline(date: todayDateString());
      return true;
    } on DioException catch (e) {
      _errorMessage = ApiClient.extractErrorMessage(
        e,
        fallback: 'Gagal memulai sesi perjalanan.',
      );
      notifyListeners();
      return false;
    } catch (_) {
      _errorMessage = 'Gagal memulai sesi perjalanan.';
      notifyListeners();
      return false;
    } finally {
      _isSubmittingShift = false;
      notifyListeners();
    }
  }

  Future<bool> endShift({String? notes}) async {
    if (_isSubmittingShift) return false;
    _isSubmittingShift = true;
    _errorMessage = null;
    _statusMessage = null;
    notifyListeners();

    try {
      final coords = await _fetchCurrentPosition();
      final response = await _apiClient.dio.post(
        ApiEndpoints.timelineShiftEnd,
        data: {
          if (coords != null) 'latitude': coords.latitude,
          if (coords != null) 'longitude': coords.longitude,
          if (notes != null && notes.trim().isNotEmpty) 'notes': notes.trim(),
        },
      );
      final rawBody = response.data;
      final body = rawBody is Map<String, dynamic>
          ? rawBody
          : <String, dynamic>{};

      _activeShift = null;
      _gpsUnavailableWarning = false;
      _stopPeriodicTimer();
      _statusMessage = body['message']?.toString() ?? 'Perjalanan selesai.';
      await fetchTimeline(date: todayDateString());
      return true;
    } on DioException catch (e) {
      _errorMessage = ApiClient.extractErrorMessage(
        e,
        fallback: 'Gagal mengakhiri sesi perjalanan.',
      );
      notifyListeners();
      return false;
    } catch (_) {
      _errorMessage = 'Gagal mengakhiri sesi perjalanan.';
      notifyListeners();
      return false;
    } finally {
      _isSubmittingShift = false;
      notifyListeners();
    }
  }

  Future<bool> sendLocationPing({
    bool force = false,
    String? notes,
    double? latitudeOverride,
    double? longitudeOverride,
  }) async {
    if (!hasActiveShift || _isPinging) return false;
    _isPinging = true;
    if (force) {
      _errorMessage = null;
      _statusMessage = null;
      notifyListeners();
    }

    try {
      final ({double latitude, double longitude})? coords =
          (latitudeOverride != null && longitudeOverride != null)
              ? (latitude: latitudeOverride, longitude: longitudeOverride)
              : await _fetchCurrentPosition();
      if (coords == null) {
        _gpsUnavailableWarning = true;
        if (force) {
          _errorMessage = 'GPS belum aktif atau izin lokasi belum diberikan.';
        }
        return false;
      }
      _gpsUnavailableWarning = false;

      if (!force && _lastPingLat != null && _lastPingLng != null) {
        final delta = Geolocator.distanceBetween(
          _lastPingLat!,
          _lastPingLng!,
          coords.latitude,
          coords.longitude,
        );
        if (delta < minMoveDistanceMeters) {
          return false;
        }
      }

      final response = await _apiClient.dio.post(
        ApiEndpoints.timelinePing,
        data: {
          'latitude': coords.latitude,
          'longitude': coords.longitude,
          'force': force,
          if (notes != null && notes.trim().isNotEmpty) 'notes': notes.trim(),
        },
      );
      final rawBody = response.data;
      final body = rawBody is Map<String, dynamic>
          ? rawBody
          : <String, dynamic>{};

      if (body['recorded'] == true) {
        _lastPingLat = coords.latitude;
        _lastPingLng = coords.longitude;
        _lastAutoPingAt = DateTime.now();
        if (force) {
          _statusMessage = body['message']?.toString() ?? 'Posisi berhasil dicatat.';
          await fetchTimeline(date: todayDateString());
        }
        return true;
      }
      return false;
    } on DioException catch (e) {
      if (force) {
        _errorMessage = ApiClient.extractErrorMessage(
          e,
          fallback: 'Gagal mencatat posisi saat ini.',
        );
      }
      return false;
    } catch (_) {
      if (force) {
        _errorMessage = 'Gagal mencatat posisi saat ini.';
      }
      return false;
    } finally {
      _isPinging = false;
      if (force) {
        notifyListeners();
      }
    }
  }

  void _startPeriodicTimer() {
    if (!enablePeriodicPing) return;
    _startRealtimePositionStream();
    if (_pingTimer?.isActive == true) return;
    _pingTimer = Timer.periodic(pingInterval, (_) {
      if (!hasActiveShift || !isWithinWorkHoursWib()) {
        _stopPeriodicTimer();
        return;
      }
      sendLocationPing(force: false);
    });
  }

  /// Mengaktifkan aliran GPS real-time berbasis pergerakan (>= 30 meter) menggunakan
  /// Android Foreground Location Service agar perjalanan tetap terekam saat sales
  /// berkendara, membuka WhatsApp, atau layar HP terkunci.
  Future<void> _startRealtimePositionStream() async {
    if (_positionSub != null || kIsWeb || !Platform.isAndroid) return;
    if (_customPositionFetcher != null) return;

    try {
      final serviceEnabled = await Geolocator.isLocationServiceEnabled();
      if (!serviceEnabled) {
        _gpsUnavailableWarning = true;
        notifyListeners();
        return;
      }

      var permission = await Geolocator.checkPermission();
      if (permission == LocationPermission.denied) {
        permission = await Geolocator.requestPermission();
      }
      if (permission == LocationPermission.denied ||
          permission == LocationPermission.deniedForever) {
        _gpsUnavailableWarning = true;
        notifyListeners();
        return;
      }

      final settings = AndroidSettings(
        accuracy: LocationAccuracy.high,
        distanceFilter: 30,
        intervalDuration: const Duration(seconds: 20),
        foregroundNotificationConfig: const ForegroundNotificationConfig(
          notificationTitle: 'M21 Sales · Pelacakan Perjalanan Aktif',
          notificationText:
              'Linimasa perjalanan direkam pada jam kerja 08:30 - 18:00 WIB.',
          notificationChannelName: 'Pelacakan Perjalanan Sales',
          enableWakeLock: true,
          setOngoing: true,
        ),
      );

      _positionSub = Geolocator.getPositionStream(locationSettings: settings).listen(
        (Position pos) {
          if (!hasActiveShift) {
            _stopPeriodicTimer();
            return;
          }
          if (kReleaseMode && pos.isMocked) {
            return;
          }
          if (!isWithinWorkHoursWib()) {
            _stopPeriodicTimer();
            return;
          }
          final now = DateTime.now();
          if (_lastAutoPingAt != null &&
              now.difference(_lastAutoPingAt!) < minAutoPingThrottle) {
            return;
          }
          _gpsUnavailableWarning = false;
          sendLocationPing(
            force: false,
            latitudeOverride: pos.latitude,
            longitudeOverride: pos.longitude,
          );
        },
        onError: (_) {
          _positionSub?.cancel();
          _positionSub = null;
        },
        cancelOnError: false,
      );
    } catch (_) {
      _positionSub = null;
    }
  }

  void _stopPeriodicTimer() {
    _pingTimer?.cancel();
    _pingTimer = null;
    _positionSub?.cancel();
    _positionSub = null;
  }

  /// Memulai sesi perjalanan secara otomatis & transparan saat sales login/membuka aplikasi
  /// pada jam kerja (08:30 - 18:00 WIB). Tidak memaksa restart jika sales sudah menekan
  /// "Akhiri Perjalanan" atau shift sudah ditutup otomatis.
  Future<void> ensureAutoShiftStarted({DateTime? referenceTime}) async {
    if (_autoStartAttempted || _isSubmittingShift) return;
    _autoStartAttempted = true;

    await fetchTimeline(date: todayDateString());
    if (hasActiveShift) {
      final coords = await _fetchCurrentPosition();
      _gpsUnavailableWarning = coords == null;
      notifyListeners();
      return;
    }

    if (_summary.shiftStatus == 'ended' || _summary.shiftStatus == 'auto_closed') {
      return;
    }

    if (!isWithinWorkHoursWib(referenceTime)) {
      return;
    }

    await startShift(notes: 'Sesi perjalanan dimulai otomatis saat login.');
  }

  /// Dipanggil saat pengguna kembali ke aplikasi (mis. dari WhatsApp / aplikasi lain).
  /// Tidak pernah logout dan tidak menutup sesi; langsung menyinkronkan linimasa & lokasi terbaru.
  Future<void> onAppResumed() async {
    await fetchTimeline(date: todayDateString());
    if (hasActiveShift) {
      _startPeriodicTimer();
      await sendLocationPing(force: false);
    } else if (_summary.shiftStatus == 'none' && isWithinWorkHoursWib()) {
      await startShift(notes: 'Sesi perjalanan dimulai otomatis saat kembali ke aplikasi.');
    }
  }

  /// Mengakhiri sesi perjalanan secara otomatis saat sales logout (maks 4 detik agar logout tidak macet).
  Future<void> stopShiftOnLogout() async {
    if (!hasActiveShift) return;
    try {
      await endShift(notes: 'Sesi perjalanan berakhir otomatis saat logout.')
          .timeout(const Duration(seconds: 4));
    } catch (_) {
      _stopPeriodicTimer();
    }
  }

  void reset() {
    _stopPeriodicTimer();
    _activeShift = null;
    _selectedShift = null;
    _summary = const SalesTimelineSummary();
    _events = [];
    _selectedDate = todayDateString();
    _gpsUnavailableWarning = false;
    _autoStartAttempted = false;
    _errorMessage = null;
    _statusMessage = null;
    _lastAutoPingAt = null;
    _lastPingLat = null;
    _lastPingLng = null;
    notifyListeners();
  }

  @override
  void dispose() {
    _stopPeriodicTimer();
    super.dispose();
  }
}
