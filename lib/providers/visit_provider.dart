import 'package:flutter/foundation.dart';
import 'package:dio/dio.dart';
import 'package:geolocator/geolocator.dart';
import '../core/constants/api_endpoints.dart';
import '../core/network/api_client.dart';
import '../core/utils/location_helper.dart';
import '../data/models/store_model.dart';

class VisitProvider extends ChangeNotifier {
  final ApiClient _apiClient;
  final Future<Position?> Function()? positionFetcher;
  int? _checkingInStoreId;
  int? _cancellingStoreId;
  String? _errorMessage;
  int? _activeVisitId;
  StoreModel? _activeStore;

  VisitProvider(
    this._apiClient, {
    this.positionFetcher,
  });

  bool get isLoading => _checkingInStoreId != null;
  int? get checkingInStoreId => _checkingInStoreId;
  bool isCheckingInStore(int storeId) => _checkingInStoreId == storeId;
  bool get isCancelling => _cancellingStoreId != null;
  bool isCancellingStore(int storeId) => _cancellingStoreId == storeId;
  String? get errorMessage => _errorMessage;
  int? get activeVisitId => _activeVisitId;
  StoreModel? get activeStore => _activeStore;
  bool get hasActiveVisit => _activeVisitId != null && _activeStore != null;

  /// Melakukan validasi check-in kehadiran di toko dengan verifikasi GPS radius (<= 100m)
  Future<bool> checkIn(
    StoreModel store, {
    bool isDeviation = false,
    String? deviationReason,
  }) async {
    if (_checkingInStoreId != null) return false;
    _checkingInStoreId = store.id;
    _errorMessage = null;
    notifyListeners();

    try {
      if (!store.hasCoordinates) {
        _errorMessage =
            'Koordinat GPS toko ini belum diatur. Hubungi admin untuk melengkapi titik lokasi terlebih dahulu.';
        return false;
      }

      // 1. Ambil koordinat GPS perangkat sales terkini
      final currentPos = await (positionFetcher ?? LocationHelper.getCurrentPosition)();
      if (currentPos == null) {
        _errorMessage = 'Tidak dapat mendeteksi lokasi GPS Anda. Pastikan layanan GPS diaktifkan.';
        return false;
      }

      // 1b. Tolak lokasi palsu / mock GPS pada build rilis untuk integritas kunjungan
      if (kReleaseMode && currentPos.isMocked) {
        _errorMessage = 'Lokasi palsu (Mock/Fake GPS) terdeteksi. Matikan aplikasi lokasi palsu untuk melakukan check-in.';
        return false;
      }

      // 2. Hitung jarak ke toko
      final distance = LocationHelper.calculateDistanceInMeters(
        currentLat: currentPos.latitude,
        currentLong: currentPos.longitude,
        targetLat: store.latitude,
        targetLong: store.longitude,
      );

      // 3. Verifikasi batasan radius 100 meter (BR-03)
      if (distance > LocationHelper.maxCheckInRadiusMeters) {
        _errorMessage =
            'Check-in gagal! Anda berada ${distance.toStringAsFixed(1)} meter dari toko. '
            'Batas toleransi maksimal adalah 100 meter.';
        return false;
      }

      // 4. Kirim log check-in ke API backend
      final response = await _apiClient.dio.post(
        ApiEndpoints.checkIn,
        data: {
          'store_id': store.id,
          'checkin_latitude': currentPos.latitude,
          'checkin_longitude': currentPos.longitude,
          'distance_meters': distance,
          'is_deviation': isDeviation,
          if (isDeviation && deviationReason != null && deviationReason.trim().isNotEmpty)
            'deviation_reason': deviationReason.trim(),
        },
      );

      if (response.statusCode == 200 || response.statusCode == 201) {
        _activeVisitId = response.data['visit_id'] ?? response.data['id'] ?? 1;
        _activeStore = store;
        return true;
      } else {
        _errorMessage = response.data['message'] ?? 'Check-in gagal diproses oleh server.';
        return false;
      }
    } on DioException catch (e) {
      _errorMessage = ApiClient.extractErrorMessage(
        e,
        fallback: 'Terjadi kesalahan jaringan saat check-in.',
      );
      return false;
    } catch (e) {
      _errorMessage = 'Gagal melakukan check-in: $e';
      return false;
    } finally {
      _checkingInStoreId = null;
      notifyListeners();
    }
  }

  /// Membatalkan check-in kunjungan aktif pada server dan membersihkan sesi lokal
  Future<bool> cancelCheckIn() async {
    final visitId = _activeVisitId;
    final store = _activeStore;
    if (visitId == null || store == null || isLoading || isCancelling) {
      return false;
    }

    _cancellingStoreId = store.id;
    _errorMessage = null;
    notifyListeners();

    try {
      final response = await _apiClient.dio.post(ApiEndpoints.cancelCheckIn(visitId));
      if (response.statusCode == 200 || response.statusCode == 201) {
        _activeVisitId = null;
        _activeStore = null;
        return true;
      } else {
        _errorMessage = response.data['message'] ?? 'Gagal membatalkan check-in kunjungan.';
        return false;
      }
    } on DioException catch (e) {
      _errorMessage = ApiClient.extractErrorMessage(
        e,
        fallback: 'Terjadi kesalahan jaringan saat membatalkan check-in.',
      );
      return false;
    } catch (e) {
      _errorMessage = 'Gagal membatalkan check-in: $e';
      return false;
    } finally {
      _cancellingStoreId = null;
      notifyListeners();
    }
  }

  void clearActiveVisit() {
    _checkingInStoreId = null;
    _cancellingStoreId = null;
    _errorMessage = null;
    _activeVisitId = null;
    _activeStore = null;
    notifyListeners();
  }
}
