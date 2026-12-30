import 'dart:async';
import 'package:flutter/foundation.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// Penyimpanan token autentikasi terenkripsi menggunakan Android Keystore / iOS Keychain.
/// Dilengkapi cache memori & serialisasi pembacaan agar request paralel saat aplikasi
/// dibuka ulang dari Recent Apps tidak mengalami kegagalan baca Keystore sesaat.
class TokenStorage {
  static const String _tokenKey = 'auth_token';

  static const FlutterSecureStorage _secureStorage = FlutterSecureStorage(
    aOptions: AndroidOptions(encryptedSharedPreferences: true),
  );

  static String? _cachedToken;
  static bool _hasLoadedOnce = false;
  static Future<String?>? _pendingRead;

  @visibleForTesting
  static void clearMemoryCache() {
    _cachedToken = null;
    _hasLoadedOnce = false;
    _pendingRead = null;
  }

  static Future<String?> readToken() async {
    if (_hasLoadedOnce && _cachedToken != null && _cachedToken!.isNotEmpty) {
      return _cachedToken;
    }

    if (_pendingRead != null) {
      return _pendingRead!;
    }

    final future = _readFromStorage();
    _pendingRead = future;
    try {
      return await future;
    } finally {
      _pendingRead = null;
    }
  }

  static Future<String?> _readFromStorage() async {
    // Retry 1x jika Keystore Android sibuk sesaat saat cold-start aplikasi
    for (var attempt = 0; attempt < 2; attempt++) {
      try {
        final token = await _secureStorage.read(key: _tokenKey);
        if (token != null && token.isNotEmpty) {
          _cachedToken = token;
          _hasLoadedOnce = true;
          return token;
        }
        // Keystore merespons normal tapi kosong -> jangan ulangi read Keystore
        break;
      } catch (e) {
        if (attempt == 0) {
          await Future<void>.delayed(const Duration(milliseconds: 80));
        } else {
          debugPrint('TokenStorage secure read failed: $e');
        }
      }
    }

    // Migrasi otomatis sekali dari SharedPreferences lama lalu hapus salinan plaintext-nya
    try {
      final prefs = await SharedPreferences.getInstance();
      final legacyToken = prefs.getString(_tokenKey);
      if (legacyToken != null && legacyToken.isNotEmpty) {
        await writeToken(legacyToken);
        await prefs.remove(_tokenKey);
        return legacyToken;
      }
    } catch (_) {}

    _cachedToken = null;
    _hasLoadedOnce = true;
    return null;
  }

  static Future<void> writeToken(String token) async {
    _cachedToken = token;
    _hasLoadedOnce = true;

    try {
      await _secureStorage.write(key: _tokenKey, value: token);
    } catch (e) {
      debugPrint('TokenStorage secure write failed: $e');
    }

    try {
      final prefs = await SharedPreferences.getInstance();
      if (prefs.containsKey(_tokenKey)) {
        await prefs.remove(_tokenKey);
      }
    } catch (_) {}
  }

  static Future<void> deleteToken() async {
    _cachedToken = null;
    _hasLoadedOnce = true;

    try {
      await _secureStorage.delete(key: _tokenKey);
    } catch (e) {
      debugPrint('TokenStorage secure delete failed: $e');
    }

    try {
      final prefs = await SharedPreferences.getInstance();
      if (prefs.containsKey(_tokenKey)) {
        await prefs.remove(_tokenKey);
      }
    } catch (_) {}
  }
}
