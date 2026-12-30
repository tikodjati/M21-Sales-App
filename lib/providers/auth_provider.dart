import 'package:flutter/material.dart';
import 'package:dio/dio.dart';
import '../core/constants/api_endpoints.dart';
import '../core/network/api_client.dart';
import '../core/storage/token_storage.dart';
import '../data/models/user_model.dart';

class AuthProvider extends ChangeNotifier {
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
    _onForcedLogout?.call();
    notifyListeners();
  }

  void clearSessionExpiredMessage() {
    if (_sessionExpiredMessage == null) return;
    _sessionExpiredMessage = null;
    notifyListeners();
  }

  /// Inisialisasi token dari SharedPreferences dan ambil profil user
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
            _currentUser = UserModel.fromJson(Map<String, dynamic>.from(rawUser));
          }
        } else {
          await TokenStorage.deleteToken();
          _currentUser = null;
        }
      }
    } catch (_) {
      // Offline fallback atau token invalid
      _currentUser = null;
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

        _currentUser = UserModel.fromJson(Map<String, dynamic>.from(userData as Map));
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

    _currentUser = null;
    _sessionExpiredMessage = null;
    notifyListeners();
  }
}
