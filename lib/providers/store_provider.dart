import 'dart:io';
import 'package:flutter/material.dart';
import 'package:dio/dio.dart';
import '../core/constants/api_endpoints.dart';
import '../core/network/api_client.dart';
import '../data/models/store_model.dart';
import '../data/models/store_product_history_model.dart';
import '../data/models/store_product_recommendation_model.dart';

class StoreProvider extends ChangeNotifier {
  final ApiClient _apiClient;
  List<StoreModel> _stores = [];
  ScheduleMeta? _scheduleMeta;
  final Map<int, String> _deviationReasons = {};
  bool _isLoading = false;
  String? _errorMessage;
  StoreModel? _lastRegisteredStore;
  final Map<String, StoreProductHistoryResult> _historyCache = {};
  final Set<String> _loadingHistoryKeys = {};
  final Map<String, String> _historyErrors = {};
  final Map<int, StoreProductRecommendationResult> _recommendationsCache = {};
  final Set<int> _loadingRecommendationIds = {};
  final Map<int, String> _recommendationErrors = {};

  StoreProvider(this._apiClient);

  List<StoreModel> get stores => _stores;
  List<StoreModel> get myStores => _stores.where((s) => s.isMyStore).toList();
  List<StoreModel> get otherStores => _stores.where((s) => !s.isMyStore).toList();
  ScheduleMeta? get scheduleMeta => _scheduleMeta;

  /// True bila akun sales ini memiliki minimal 1 toko dengan jadwal kunjungan rutin.
  bool get hasScheduledRoute =>
      myStores.any((s) => s.visitSchedule != null && s.visitSchedule!.isNotEmpty);

  /// Daftar toko binaan yang terjadwal pada hari kunjungan hari ini (WIB).
  List<StoreModel> get todayScheduledStores =>
      myStores.where((s) => s.isScheduledToday).toList();

  /// Toko di luar jadwal yang sedang ditarik sales melalui fitur Deviasi.
  List<StoreModel> get deviationStores =>
      myStores.where((s) => !s.isScheduledToday && _deviationReasons.containsKey(s.id)).toList();

  /// Toko aktif yang tampil di daftar utama (ketat hanya jadwal hari ini + Deviasi jika punya jadwal).
  List<StoreModel> get activeRouteStores {
    if (!hasScheduledRoute) return myStores;
    return [
      ...deviationStores,
      ...todayScheduledStores,
    ];
  }

  /// Daftar seluruh outlet milik sales yang berada di luar jadwal hari ini (tersedia untuk ditarik via Deviasi).
  List<StoreModel> get offScheduleStores =>
      myStores.where((s) => !s.isScheduledToday && !_deviationReasons.containsKey(s.id)).toList();

  bool isDeviationStore(int storeId) => _deviationReasons.containsKey(storeId);
  String? deviationReasonFor(int storeId) => _deviationReasons[storeId];

  void addDeviationStore(int storeId, String reason) {
    final trimmed = reason.trim();
    _deviationReasons[storeId] =
        trimmed.isEmpty ? 'Kunjungan deviasi di luar jadwal' : trimmed;
    notifyListeners();
  }

  void removeDeviationStore(int storeId) {
    if (_deviationReasons.remove(storeId) != null) {
      notifyListeners();
    }
  }

  /// Tandai toko sudah check-in hari ini secara instan setelah API check-in berhasil.
  void markCheckedInToday(int storeId) {
    final idx = _stores.indexWhere((s) => s.id == storeId);
    if (idx == -1) return;
    final current = _stores[idx];
    _stores[idx] = current.copyWith(
      checkedInToday: true,
      todayVisitCount: current.todayVisitCount + 1,
      lastCheckinTodayAt: DateTime.now(),
    );
    notifyListeners();
  }

  /// Perbarui status check-in hari ini bila kunjungan aktif dibatalkan.
  void unmarkCheckedInToday(int storeId) {
    final idx = _stores.indexWhere((s) => s.id == storeId);
    if (idx == -1) return;
    final current = _stores[idx];
    final nextCount = (current.todayVisitCount - 1).clamp(0, 999);
    _stores[idx] = current.copyWith(
      checkedInToday: nextCount > 0,
      todayVisitCount: nextCount,
      clearLastCheckinToday: nextCount == 0,
    );
    notifyListeners();
  }

  int get checkedInTodayCount =>
      activeRouteStores.where((s) => s.checkedInToday).length;

  bool get isLoading => _isLoading;
  String? get errorMessage => _errorMessage;
  StoreModel? get lastRegisteredStore => _lastRegisteredStore;

  String _historyKey(int storeId, String period) => '$storeId:$period';

  StoreProductHistoryResult? historyForStore(int storeId, {String period = 'all'}) {
    return _historyCache[_historyKey(storeId, period)];
  }

  bool isLoadingHistory(int storeId, {String period = 'all'}) {
    return _loadingHistoryKeys.contains(_historyKey(storeId, period));
  }

  String? historyErrorForStore(int storeId, {String period = 'all'}) {
    return _historyErrors[_historyKey(storeId, period)];
  }

  StoreProductRecommendationResult? recommendationsForStore(int storeId) {
    return _recommendationsCache[storeId];
  }

  bool isLoadingRecommendations(int storeId) {
    return _loadingRecommendationIds.contains(storeId);
  }

  String? recommendationErrorForStore(int storeId) {
    return _recommendationErrors[storeId];
  }

  void invalidateStoreHistory(int storeId) {
    final prefix = '$storeId:';
    _historyCache.removeWhere((key, _) => key.startsWith(prefix));
    _historyErrors.removeWhere((key, _) => key.startsWith(prefix));
    _recommendationsCache.remove(storeId);
    _recommendationErrors.remove(storeId);
    notifyListeners();
  }

  void reset() {
    _stores = [];
    _scheduleMeta = null;
    _deviationReasons.clear();
    _lastRegisteredStore = null;
    _isLoading = false;
    _errorMessage = null;
    _historyCache.clear();
    _loadingHistoryKeys.clear();
    _historyErrors.clear();
    _recommendationsCache.clear();
    _loadingRecommendationIds.clear();
    _recommendationErrors.clear();
    notifyListeners();
  }

  /// Mengambil rekomendasi produk cerdas (SPK) yang dapat ditawarkan ke toko tertentu.
  Future<StoreProductRecommendationResult?> fetchStoreRecommendations(
    int storeId, {
    int limit = 8,
    bool forceRefresh = false,
  }) async {
    if (!forceRefresh && _recommendationsCache.containsKey(storeId)) {
      return _recommendationsCache[storeId];
    }
    if (_loadingRecommendationIds.contains(storeId)) {
      return null;
    }

    _loadingRecommendationIds.add(storeId);
    _recommendationErrors.remove(storeId);
    notifyListeners();

    try {
      final response = await _apiClient.dio.get(
        ApiEndpoints.storeRecommendations(storeId),
        queryParameters: {'limit': limit},
      );
      if (response.statusCode == 200 && response.data is Map) {
        final result = StoreProductRecommendationResult.fromJson(
          Map<String, dynamic>.from(response.data as Map),
        );
        _recommendationsCache[storeId] = result;
        return result;
      }
      _recommendationErrors[storeId] = 'Gagal memuat rekomendasi produk.';
      return null;
    } on DioException catch (e) {
      _recommendationErrors[storeId] = ApiClient.extractErrorMessage(
        e,
        fallback: 'Gagal memuat rekomendasi produk.',
      );
      return null;
    } catch (e) {
      _recommendationErrors[storeId] = 'Terjadi kesalahan: $e';
      return null;
    } finally {
      _loadingRecommendationIds.remove(storeId);
      notifyListeners();
    }
  }

  /// Mengambil riwayat produk yang pernah dibeli oleh toko tertentu.
  Future<StoreProductHistoryResult?> fetchStoreProductHistory(
    int storeId, {
    String period = 'all',
    bool forceRefresh = false,
  }) async {
    final key = _historyKey(storeId, period);
    if (!forceRefresh && _historyCache.containsKey(key)) {
      return _historyCache[key];
    }
    if (_loadingHistoryKeys.contains(key)) {
      return null;
    }

    _loadingHistoryKeys.add(key);
    _historyErrors.remove(key);
    notifyListeners();

    try {
      final response = await _apiClient.dio.get(
        ApiEndpoints.storeProductHistory(storeId),
        queryParameters: {'period': period},
      );
      if (response.statusCode == 200 && response.data is Map) {
        final result = StoreProductHistoryResult.fromJson(
          Map<String, dynamic>.from(response.data as Map),
        );
        _historyCache[key] = result;
        return result;
      }
      _historyErrors[key] = 'Gagal memuat riwayat pembelian produk.';
      return null;
    } on DioException catch (e) {
      _historyErrors[key] = ApiClient.extractErrorMessage(
        e,
        fallback: 'Gagal memuat riwayat pembelian produk.',
      );
      return null;
    } catch (e) {
      _historyErrors[key] = 'Terjadi kesalahan: $e';
      return null;
    } finally {
      _loadingHistoryKeys.remove(key);
      notifyListeners();
    }
  }

  /// Mengambil seluruh data toko (toko milik sales + toko sales lain untuk peta teritori)
  Future<void> fetchStores({int? currentUserId}) async {
    _isLoading = true;
    _errorMessage = null;
    notifyListeners();

    try {
      final response = await _apiClient.dio.get(ApiEndpoints.stores);
      if (response.statusCode == 200) {
        if (response.data is Map && response.data['schedule_meta'] is Map) {
          _scheduleMeta = ScheduleMeta.fromJson(
            Map<String, dynamic>.from(response.data['schedule_meta'] as Map),
          );
        }
        final List rawData = response.data['data'] ?? response.data;
        _stores = rawData
            .map((item) => StoreModel.fromJson(Map<String, dynamic>.from(item as Map), currentUserId: currentUserId))
            .toList();
      }
    } on DioException catch (e) {
      _errorMessage = ApiClient.extractErrorMessage(
        e,
        fallback: 'Gagal memuat daftar toko.',
      );
    } catch (e) {
      _errorMessage = 'Terjadi kesalahan: $e';
    } finally {
      _isLoading = false;
      notifyListeners();
    }
  }

  /// Pendaftaran toko baru dengan dukungan upload foto, jadwal kunjungan, dan koordinat
  Future<bool> registerStore({
    required String storeName,
    required String ownerName,
    required String phoneNumber,
    required String address,
    required double latitude,
    required double longitude,
    String? visitSchedule,
    File? storeImage,
  }) async {
    _isLoading = true;
    _errorMessage = null;
    notifyListeners();

    try {
      final cleanSchedule = visitSchedule?.trim();
      final formData = FormData.fromMap({
        'store_name': storeName,
        'owner_name': ownerName,
        'phone_number': phoneNumber,
        'address': address,
        'latitude': latitude,
        'longitude': longitude,
        if (cleanSchedule != null && cleanSchedule.isNotEmpty)
          'visit_schedule': cleanSchedule,
      });

      if (storeImage != null) {
        final fileName = storeImage.path.split(RegExp(r'[/\\]')).last;
        formData.files.add(MapEntry(
          'store_image',
          await MultipartFile.fromFile(
            storeImage.path,
            filename: fileName,
          ),
        ));
      }

      final response = await _apiClient.dio.post(
        ApiEndpoints.stores,
        data: formData,
      );

      if (response.statusCode == 200 || response.statusCode == 201) {
        final rawStore = response.data['data'] ?? response.data;
        final newStore = StoreModel.fromJson(
          Map<String, dynamic>.from(rawStore as Map),
          currentUserId: null,
        );
        _lastRegisteredStore = newStore;
        _stores.insert(0, newStore);
        // Pastikan NOO / toko baru langsung tampil di tab Jadwal hari ini
        // meskipun dibuat pada hari libur atau dijadwalkan untuk hari lain.
        if (!newStore.isScheduledToday && hasScheduledRoute) {
          _deviationReasons[newStore.id] = 'NOO baru terdaftar hari ini';
        }
        _isLoading = false;
        notifyListeners();
        return true;
      }

      _errorMessage = 'Gagal mendaftarkan toko baru.';
      _isLoading = false;
      notifyListeners();
      return false;
    } on DioException catch (e) {
      _errorMessage = ApiClient.extractErrorMessage(
        e,
        fallback: e.response?.statusCode == 422
            ? 'Nomor telepon toko sudah terdaftar di sistem oleh sales lain.'
            : 'Gagal mendaftarkan toko baru.',
      );
      _isLoading = false;
      notifyListeners();
      return false;
    } catch (e) {
      _errorMessage = 'Kesalahan saat menyimpan toko: $e';
      _isLoading = false;
      notifyListeners();
      return false;
    }
  }
}
