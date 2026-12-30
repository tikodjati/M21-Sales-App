import 'dart:convert';
import 'package:flutter/material.dart';
import 'package:dio/dio.dart';
import 'package:shared_preferences/shared_preferences.dart';
import '../core/constants/api_endpoints.dart';
import '../core/network/api_client.dart';
import '../core/storage/token_storage.dart';
import '../data/models/user_model.dart';

class AuthProvider extends ChangeNotifier {
  static const String _cachedUserKey = 'cached_user_profile';

  final ApiClient _apiClient;
  UserModel? _currentUser;
  bool _isInitializing = true;
  bool _isLoading = false;
  String? _errorMessage;
  String? _sessionExpiredMessage;
  VoidCallback? _onForcedLogout;

  AuthProvider(this._apiClient) {
    _apiClient.setUnauthorizedHandler(_handleSessionExpired);
  }

  void setForcedLogoutCallback(VoidCallback? callback) {
    _onForcedLogout = callback;
  }

  UserModel? get currentUser => _currentUser;
  bool get isInitializing => _isInitializing;
  bool get isLoading => _isLoading;
  String? get errorMessage => _errorMessage;
  String? get sessionExpiredMessage => _sessionExpiredMessage;
  bool get isAuthenticated => _currentUser != null;

  void _handleSessionExpired(String message) {
    if (_currentUser == null) return;
    _currentUser = null;
    _errorMessage = message;
    _sessionExpiredMessage = message;
    _clearCachedUser();
    _onForcedLogout?.call();
    notifyListeners();
  }

  Future<void> _saveCachedUser(Map<String, dynamic> userMap) async {
    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString(_cachedUserKey, jsonEncode(userMap));
    } catch (_) {}
  }

  Future<UserModel?> _readCachedUser() async {
    try {
      final prefs = await SharedPreferences.getInstance();
      final raw = prefs.getString(_cachedUserKey);
      if (raw == null || raw.isEmpty) return null;
      final decoded = jsonDecode(raw);
      if (decoded is Map) {
        return UserModel.fromJson(Map<String, dynamic>.from(decoded));
      }
    } catch (_) {}
    return null;
  }

  Future<void> _clearCachedUser() async {
    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.remove(_cachedUserKey);
    } catch (_) {}
  }

  void clearSessionExpiredMessage() {
    if (_sessionExpiredMessage == null) return;
    _sessionExpiredMessage = null;
    notifyListeners();
  }

  /// Inisialisasi token dari TokenStorage dan ambil profil user.
  /// Saat koneksi lambat/timeout (bukan 401), profil tersimpan dipertahankan agar
  /// aplikasi tidak memaksa login ulang setelah dihapus dari Recent Apps.
  Future<void> checkAuthStatus() async {
    _isInitializing = true;
    notifyListeners();

    try {
      final token = await TokenStorage.readToken();

      if (token != null && token.isNotEmpty) {
        final response = await _apiClient.dio.get(ApiEndpoints.profile);
        if (response.statusCode == 200) {
          final rawUser = response.data['user'] ?? response.data;
          if (rawUser is Map) {
            final map = Map<String, dynamic>.from(rawUser);
            _currentUser = UserModel.fromJson(map);
            await _saveCachedUser(map);
          }
        }
      } else {
        await _clearCachedUser();
        _currentUser = null;
      }
    } on DioException catch (e) {
      if (e.response?.statusCode == 401) {
        await TokenStorage.deleteToken();
        await _clearCachedUser();
        _currentUser = null;
        _sessionExpiredMessage = ApiClient.sessionExpiredMessage;
        _errorMessage = ApiClient.sessionExpiredMessage;
      } else {
        // Gangguan jaringan sementara saat membuka ulang app -> jangan hapus token
        final cached = await _readCachedUser();
        _currentUser = cached;
      }
    } catch (_) {
      final cached = await _readCachedUser();
      _currentUser = cached;
    } finally {
      _isInitializing = false;
      notifyListeners();
    }
  }

  /// Login dengan Username dan Password (sesuai SRS tanpa email)
  Future<bool> login(String username, String password) async {
    _isLoading = true;
    _errorMessage = null;
    _sessionExpiredMessage = null;
    notifyListeners();

    try {
      final response = await _apiClient.dio.post(
        ApiEndpoints.login,
        data: {
          'username': username,
          'password': password,
        },
      );

      if (response.statusCode == 200) {
        final token = response.data['token']?.toString() ?? '';
        final userData = response.data['user'];

        await TokenStorage.writeToken(token);

        final userMap = Map<String, dynamic>.from(userData as Map);
        await _saveCachedUser(userMap);
        _currentUser = UserModel.fromJson(userMap);
        _isLoading = false;
        notifyListeners();
        return true;
      } else {
        _errorMessage = response.data['message']?.toString() ?? 'Login gagal. Periksa kredensial Anda.';
        _isLoading = false;
        notifyListeners();
        return false;
      }
    } on DioException catch (e) {
      _errorMessage = ApiClient.extractErrorMessage(
        e,
        fallback: 'Tidak dapat terhubung ke server backend.',
      );
      _isLoading = false;
      notifyListeners();
      return false;
    } catch (e) {
      _errorMessage = 'Terjadi kesalahan tidak terduga: $e';
      _isLoading = false;
      notifyListeners();
      return false;
    }
  }

  /// Logout
  Future<void> logout() async {
    try {
      await _apiClient.dio.post(ApiEndpoints.logout);
    } catch (_) {}

    await TokenStorage.deleteToken();
    await _clearCachedUser();

    _currentUser = null;
    _sessionExpiredMessage = null;
    notifyListeners();
  }
}
