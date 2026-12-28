import 'dart:io';
import 'package:flutter/material.dart';
import 'package:dio/dio.dart';
import '../core/constants/api_endpoints.dart';
import '../core/network/api_client.dart';
import '../data/models/store_model.dart';
import '../data/models/store_product_history_model.dart';

class StoreProvider extends ChangeNotifier {
  final ApiClient _apiClient;
  List<StoreModel> _stores = [];
  bool _isLoading = false;
  String? _errorMessage;
  final Map<String, StoreProductHistoryResult> _historyCache = {};
  final Set<String> _loadingHistoryKeys = {};
  final Map<String, String> _historyErrors = {};

  StoreProvider(this._apiClient);

  List<StoreModel> get stores => _stores;
  List<StoreModel> get myStores => _stores.where((s) => s.isMyStore).toList();
  List<StoreModel> get otherStores => _stores.where((s) => !s.isMyStore).toList();
  bool get isLoading => _isLoading;
  String? get errorMessage => _errorMessage;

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

  void invalidateStoreHistory(int storeId) {
    final prefix = '$storeId:';
    _historyCache.removeWhere((key, _) => key.startsWith(prefix));
    _historyErrors.removeWhere((key, _) => key.startsWith(prefix));
    notifyListeners();
  }

  void reset() {
    _stores = [];
    _isLoading = false;
    _errorMessage = null;
    _historyCache.clear();
    _loadingHistoryKeys.clear();
    _historyErrors.clear();
    notifyListeners();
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

  /// Pendaftaran toko baru dengan dukungan upload foto dan koordinat
  Future<bool> registerStore({
    required String storeName,
    required String ownerName,
    required String phoneNumber,
    required String address,
    required double latitude,
    required double longitude,
    File? storeImage,
  }) async {
    _isLoading = true;
    _errorMessage = null;
    notifyListeners();

    try {
      final formData = FormData.fromMap({
        'store_name': storeName,
        'owner_name': ownerName,
        'phone_number': phoneNumber,
        'address': address,
        'latitude': latitude,
        'longitude': longitude,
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
        _stores.insert(0, newStore);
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
