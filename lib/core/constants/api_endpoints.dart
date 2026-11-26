import 'dart:async';
import 'dart:io' show HttpClient, InternetAddressType, NetworkInterface, Platform, Socket;
import 'package:flutter/foundation.dart';
import 'package:shared_preferences/shared_preferences.dart';

class ApiEndpoints {
  static const String _prefCustomHostKey = 'custom_server_host';
  static const String _prefLastWifiHostKey = 'last_working_wifi_host';
  static const int serverPort = 8000;

  static String _host = '10.0.2.2';

  /// Notifier agar UI dapat menampilkan status alamat server terkini secara reaktif.
  static final ValueNotifier<String> hostNotifier = ValueNotifier<String>(_host);

  /// Mendeteksi host backend secara otomatis:
  /// - Android Emulator: 10.0.2.2
  /// - Tablet USB Reverse / Windows Desktop: 127.0.0.1
  /// - Tablet via Wi-Fi / Hotspot LAN: scan otomatis / IP tersimpan
  static String get host => _host;

  static String get connectionModeLabel {
    if (_host == '127.0.0.1') return 'USB / Lokal (127.0.0.1)';
    if (_host == '10.0.2.2') return 'Android Emulator (10.0.2.2)';
    return 'Wi-Fi / Hotspot LAN ($_host)';
  }

  static void _setHost(String newHost) {
    _host = newHost;
    hostNotifier.value = newHost;
  }

  /// Mengecek apakah [candidate] dapat dijangkau di port 8000 dan merespons `/up` dari Laravel.
  static Future<bool> probeHost(
    String candidate, {
    Duration timeout = const Duration(milliseconds: 1800),
  }) async {
    final trimmed = candidate.trim();
    if (trimmed.isEmpty) return false;

    final client = HttpClient()
      ..connectionTimeout = timeout
      ..idleTimeout = Duration.zero;
    try {
      final req = await client.get(trimmed, serverPort, '/up').timeout(timeout);
      req.headers.set('Connection', 'close');
      final res = await req.close().timeout(timeout);
      await res.drain<void>().timeout(timeout);
      return res.statusCode >= 200 && res.statusCode < 400;
    } catch (_) {
      return false;
    } finally {
      client.close(force: true);
    }
  }

  /// Mengambil host kustom yang tersimpan (jika ada).
  static Future<String?> getSavedCustomHost() async {
    try {
      final prefs = await SharedPreferences.getInstance();
      final saved = prefs.getString(_prefCustomHostKey)?.trim();
      if (saved != null && saved.isNotEmpty) return saved;
    } catch (_) {}
    return null;
  }

  /// Menyimpan dan mengaktifkan host kustom secara manual setelah diuji.
  static Future<bool> setCustomHost(String newHost) async {
    final normalized = _normalizeHostInput(newHost);
    if (normalized.isEmpty) return false;

    final reachable = await probeHost(
      normalized,
      timeout: const Duration(milliseconds: 1200),
    );
    if (!reachable) return false;

    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString(_prefCustomHostKey, normalized);
      if (normalized != '127.0.0.1' && normalized != '10.0.2.2') {
        await prefs.setString(_prefLastWifiHostKey, normalized);
      }
    } catch (_) {}

    _setHost(normalized);
    return true;
  }

  /// Menghapus host kustom agar kembali menggunakan deteksi otomatis penuh.
  static Future<void> clearCustomHost() async {
    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.remove(_prefCustomHostKey);
    } catch (_) {}
  }

  static String _normalizeHostInput(String input) {
    var value = input.trim();
    value = value.replaceFirst(RegExp(r'^https?://'), '');
    value = value.split('/').first;
    if (value.contains(':')) {
      value = value.split(':').first;
    }
    return value.trim();
  }

  /// Mendeteksi alamat server backend aktif (USB, Emulator, atau Wi-Fi/Hotspot LAN).
  /// Jika [preferWifi] = true, koneksi LAN Wi-Fi dicek terlebih dahulu sebelum USB/Emulator.
  static Future<String?> autoDetectHost({bool preferWifi = false}) async {
    if (kIsWeb) {
      _setHost('127.0.0.1');
      return _host;
    }

    try {
      if (!Platform.isAndroid) {
        _setHost('127.0.0.1');
        return _host;
      }

      final prefs = await SharedPreferences.getInstance();
      final customHost = prefs.getString(_prefCustomHostKey)?.trim();
      final lastWifiHost = prefs.getString(_prefLastWifiHostKey)?.trim();

      // 1. Cek host kustom manual terlebih dahulu jika ada
      if (customHost != null && customHost.isNotEmpty) {
        if (await probeHost(customHost, timeout: const Duration(milliseconds: 1500))) {
          _setHost(customHost);
          return _host;
        }
      }

      // 2. Cek USB loopback (127.0.0.1) terlebih dahulu karena merespons <50ms
      if (!preferWifi) {
        if (await probeHost('127.0.0.1', timeout: const Duration(milliseconds: 450))) {
          _setHost('127.0.0.1');
          return _host;
        }
      }

      // 3. Balapkan kandidat Wi-Fi/Emulator secara paralel: ambil respons valid pertama tanpa menunggu IP mati
      final orderedCandidates = <String>{
        if (!preferWifi) '10.0.2.2',
        if (lastWifiHost != null && lastWifiHost.isNotEmpty) lastWifiHost,
        '192.168.137.1', // Default gateway Windows Mobile Hotspot
        '192.168.1.9',
        '192.168.1.19',
      }.toList();

      final firstFound = await _raceProbeCandidates(
        orderedCandidates,
        timeout: const Duration(milliseconds: 2200),
      );
      if (firstFound != null) {
        if (firstFound != '127.0.0.1' && firstFound != '10.0.2.2') {
          await prefs.setString(_prefLastWifiHostKey, firstFound);
        }
        _setHost(firstFound);
        return _host;
      }

      // 4. Jika belum ditemukan, scan seluruh subnet /24 Wi-Fi aktif perangkat
      final discoveredWifiHost = await _scanLocalWifiSubnet();
      if (discoveredWifiHost != null) {
        await prefs.setString(_prefLastWifiHostKey, discoveredWifiHost);
        _setHost(discoveredWifiHost);
        return _host;
      }
    } catch (_) {}

    return null;
  }

  /// Mengembalikan kandidat pertama yang berhasil merespons `/up` tanpa menunggu kandidat lain timeout.
  static Future<String?> _raceProbeCandidates(
    List<String> candidates, {
    required Duration timeout,
  }) async {
    if (candidates.isEmpty) return null;
    final completer = Completer<String?>();
    var remaining = candidates.length;

    for (final candidate in candidates) {
      probeHost(candidate, timeout: timeout).then((ok) {
        if (ok && !completer.isCompleted) {
          completer.complete(candidate);
          return;
        }
        remaining--;
        if (remaining == 0 && !completer.isCompleted) {
          completer.complete(null);
        }
      });
    }

    return completer.future;
  }

  /// Memindai seluruh host .1-.254 pada subnet Wi-Fi /24 perangkat secara paralel (~0.5 detik).
  static Future<String?> _scanLocalWifiSubnet() async {
    try {
      final interfaces = await NetworkInterface.list(
        type: InternetAddressType.IPv4,
        includeLinkLocal: false,
      );

      for (final iface in interfaces) {
        for (final addr in iface.addresses) {
          if (addr.isLoopback) continue;
          final parts = addr.address.split('.');
          if (parts.length != 4) continue;

          final prefix = '${parts[0]}.${parts[1]}.${parts[2]}';
          final selfOctet = int.tryParse(parts[3]) ?? -1;

          final ips = <String>[];
          for (int i = 1; i <= 254; i++) {
            if (i == selfOctet) continue;
            ips.add('$prefix.$i');
          }

          final socketMatches = await Future.wait(
            ips.map((ip) async {
              try {
                final socket = await Socket.connect(
                  ip,
                  serverPort,
                  timeout: const Duration(milliseconds: 450),
                );
                socket.destroy();
                return ip;
              } catch (_) {
                return null;
              }
            }),
          );

          for (final candidate in socketMatches.whereType<String>()) {
            if (await probeHost(candidate, timeout: const Duration(milliseconds: 1800))) {
              return candidate;
            }
          }
        }
      }
    } catch (_) {}

    return null;
  }

  static String get baseUrl => 'http://$host:$serverPort/api';
  static String get storageUrl => 'http://$host:$serverPort/storage';

  // Auth
  static String get login => '$baseUrl/login';
  static String get logout => '$baseUrl/logout';
  static String get profile => '$baseUrl/profile';

  // Stores
  static String get stores => '$baseUrl/stores';
  static String storeDetail(int id) => '$baseUrl/stores/$id';

  // Visits & Check-in
  static String get checkIn => '$baseUrl/visits/check-in';

  // Products
  static String get products => '$baseUrl/products';

  // Orders
  static String get orders => '$baseUrl/orders';
  static String orderDetail(int id) => '$baseUrl/orders/$id';
  static String updateOrder(int id) => '$baseUrl/orders/$id';
  static String cancelOrder(int id) => '$baseUrl/orders/$id/cancel';

  // Bank Account Info
  static const String briAccountNumber = '300601003045505';
  static const String briAccountName = 'PT M21 Corporation';
}
