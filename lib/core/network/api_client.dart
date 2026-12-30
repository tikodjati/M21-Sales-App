import 'dart:async';
import 'package:dio/dio.dart';
import '../constants/api_endpoints.dart';
import '../storage/token_storage.dart';

class ApiClient {
  static const String sessionExpiredMessage =
      'Sesi Anda berakhir karena akun masuk di perangkat lain atau masa login sudah habis. Silakan login kembali.';

  late final Dio dio;
  Completer<String?>? _failoverCompleter;
  void Function(String message)? _onUnauthorized;

  void setUnauthorizedHandler(void Function(String message)? handler) {
    _onUnauthorized = handler;
  }

  static bool _isAuthEndpoint(String path) {
    final lower = path.toLowerCase();
    return lower.endsWith('/login') || lower.endsWith('/logout');
  }

  ApiClient() {
    dio = Dio(
      BaseOptions(
        baseUrl: ApiEndpoints.baseUrl,
        connectTimeout: const Duration(seconds: 12),
        receiveTimeout: const Duration(seconds: 15),
        headers: {
          'Accept': 'application/json',
        },
      ),
    );

    dio.interceptors.add(
      InterceptorsWrapper(
        onRequest: (options, handler) async {
          options.baseUrl = ApiEndpoints.baseUrl;
          if (ApiEndpoints.isCloudServer) {
            options.connectTimeout = const Duration(seconds: 45);
            options.receiveTimeout = const Duration(seconds: 45);
          }
          final token = await TokenStorage.readToken();
          if (token != null && token.isNotEmpty) {
            options.headers['Authorization'] = 'Bearer $token';
          }
          return handler.next(options);
        },
        onError: (DioException error, handler) async {
          final authHeader = error.requestOptions.headers['Authorization']?.toString() ?? '';
          final hasBearerHeader = authHeader.trim().toLowerCase().startsWith('bearer ') &&
              authHeader.trim().length > 7;

          // Hanya cabut token & logout otomatis bila request yang ditolak 401
          // benar-benar membawa Bearer token (mencegah logout palsu akibat Keystore sibuk).
          if (error.response?.statusCode == 401 &&
              hasBearerHeader &&
              !_isAuthEndpoint(error.requestOptions.path)) {
            await TokenStorage.deleteToken();
            _onUnauthorized?.call(sessionExpiredMessage);
            return handler.next(error);
          }

          final isNetworkError = error.type == DioExceptionType.connectionError ||
              error.type == DioExceptionType.connectionTimeout;

          if (isNetworkError && error.requestOptions.extra['_retriedHost'] != true) {
            final previousHost = ApiEndpoints.host;
            final newHost = await _failoverToReachableHost();

            if (newHost != null && newHost != previousHost) {
              error.requestOptions.extra['_retriedHost'] = true;

              // FormData yang sudah terpakai tidak dapat dikirim ulang secara langsung
              if (error.requestOptions.data is! FormData) {
                error.requestOptions.baseUrl = ApiEndpoints.baseUrl;
                error.requestOptions.path = _rewritePathHost(
                  error.requestOptions.path,
                  newHost,
                );
                try {
                  final response = await dio.fetch(error.requestOptions);
                  return handler.resolve(response);
                } on DioException catch (retryError) {
                  return handler.next(retryError);
                }
              }
            }
          }

          return handler.next(error);
        },
      ),
    );
  }

  /// Menghindari pemindaian paralel saat banyak request gagal bersamaan (mis. USB tercabut).
  Future<String?> _failoverToReachableHost() async {
    if (_failoverCompleter != null) {
      return _failoverCompleter!.future;
    }

    final completer = Completer<String?>();
    _failoverCompleter = completer;
    try {
      final detected = await ApiEndpoints.autoDetectHost();
      completer.complete(detected);
      return detected;
    } catch (_) {
      completer.complete(null);
      return null;
    } finally {
      _failoverCompleter = null;
    }
  }

  String _rewritePathHost(String path, String newHost) {
    final parsed = Uri.tryParse(path);
    final targetOrigin = Uri.tryParse(ApiEndpoints.originFor(newHost));
    if (parsed != null && parsed.hasScheme && targetOrigin != null && targetOrigin.hasAuthority) {
      return parsed
          .replace(
            scheme: targetOrigin.scheme,
            host: targetOrigin.host,
            port: targetOrigin.hasPort ? targetOrigin.port : null,
          )
          .toString();
    }
    return path;
  }

  /// Mengekstrak pesan error yang informatif dari DioException API Laravel.
  static String extractErrorMessage(
    DioException error, {
    required String fallback,
  }) {
    if (error.response?.statusCode == 401 &&
        !_isAuthEndpoint(error.requestOptions.path)) {
      return sessionExpiredMessage;
    }

    final resData = error.response?.data;
    if (resData is Map) {
      if (resData['errors'] is Map && (resData['errors'] as Map).isNotEmpty) {
        final firstVal = (resData['errors'] as Map).values.first;
        if (firstVal is List && firstVal.isNotEmpty) {
          return firstVal.first.toString();
        }
      }
      final msg = resData['message']?.toString();
      if (msg != null && msg.isNotEmpty) {
        return msg;
      }
    }

    if (error.type == DioExceptionType.connectionTimeout ||
        error.type == DioExceptionType.receiveTimeout ||
        error.type == DioExceptionType.sendTimeout) {
      return ApiEndpoints.isCloudServer
          ? 'Server cloud sedang memulai ulang atau koneksi internet lambat. Coba lagi beberapa detik.'
          : 'Koneksi ke server melebihi batas waktu. Periksa Wi-Fi/hotspot atau atur IP server.';
    }

    if (error.type == DioExceptionType.connectionError) {
      return ApiEndpoints.isCloudServer
          ? 'Tidak dapat terhubung ke server (${ApiEndpoints.origin}). Periksa koneksi internet Anda.'
          : 'Tidak dapat terhubung ke server (${ApiEndpoints.origin}). Pastikan laptop & perangkat di jaringan yang sama.';
    }

    return fallback;
  }
}
