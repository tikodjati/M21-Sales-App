import 'package:flutter/material.dart';
import 'package:dio/dio.dart';
import 'package:shared_preferences/shared_preferences.dart';
import '../core/constants/api_endpoints.dart';
import '../core/network/api_client.dart';
import '../data/models/user_model.dart';

class AuthProvider extends ChangeNotifier {
  final ApiClient _apiClient;
  UserModel? _currentUser;
  bool _isInitializing = true;
  bool _isLoading = false;
  String? _errorMessage;

  AuthProvider(this._apiClient);

  UserModel? get currentUser => _currentUser;
  bool get isInitializing => _isInitializing;
  bool get isLoading => _isLoading;
  String? get errorMessage => _errorMessage;
  bool get isAuthenticated => _currentUser != null;

  /// Inisialisasi token dari SharedPreferences dan ambil profil user
  Future<void> checkAuthStatus() async {
    _isInitializing = true;
    notifyListeners();

    try {
      final prefs = await SharedPreferences.getInstance();
      final token = prefs.getString('auth_token');

      if (token != null && token.isNotEmpty) {
        final response = await _apiClient.dio.get(ApiEndpoints.profile);
        if (response.statusCode == 200) {
          final rawUser = response.data['user'] ?? response.data;
          if (rawUser is Map) {
            _currentUser = UserModel.fromJson(Map<String, dynamic>.from(rawUser));
          }
        } else {
          await prefs.remove('auth_token');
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

        final prefs = await SharedPreferences.getInstance();
        await prefs.setString('auth_token', token);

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

    final prefs = await SharedPreferences.getInstance();
    await prefs.remove('auth_token');

    _currentUser = null;
    notifyListeners();
  }
}
