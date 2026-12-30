import 'dart:async';
import 'dart:io' show HttpClient, InternetAddressType, NetworkInterface, Platform, Socket;
import 'package:flutter/foundation.dart';
import 'package:shared_preferences/shared_preferences.dart';

class ApiEndpoints {
  static const String _prefCustomHostKey = 'custom_server_host';
  static const String _prefLastWifiHostKey = 'last_working_wifi_host';
  static const int serverPort = 8000;

  /// Default server cloud aktif sehingga `flutter run` lokal langsung tersambung ke sistem terdeploy.
  /// Bisa dioverride saat build/run via: --dart-define=API_BASE_URL=http://127.0.0.1:8000
  static const String defaultCloudBaseUrl = 'https://m21-sales-app.vercel.app';
  static const String compiledBaseUrl = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: defaultCloudBaseUrl,
  );

  static String _host = compiledBaseUrl.trim().isNotEmpty
      ? normalizeHostInput(compiledBaseUrl)
      : '10.0.2.2';

  /// Notifier agar UI dapat menampilkan status alamat server terkini secara reaktif.
  static final ValueNotifier<String> hostNotifier = ValueNotifier<String>(_host);

  /// Mendeteksi host backend secara otomatis:
  /// - Cloud HTTPS (via --dart-define=API_BASE_URL atau URL kustom)
  /// - Android Emulator: 10.0.2.2
  /// - Tablet USB Reverse / Windows Desktop: 127.0.0.1
  /// - Tablet via Wi-Fi / Hotspot LAN: scan otomatis / IP tersimpan
  static String get host => _host;

  static bool get isCloudServer => origin.startsWith('https://');

  static String get origin => originFor(_host);

  static String get connectionModeLabel {
    if (isCloudServer) {
      final parsed = Uri.tryParse(origin);
      return 'Cloud HTTPS (${parsed?.host ?? origin})';
    }
    if (_host == '127.0.0.1') return 'USB / Lokal (127.0.0.1)';
    if (_host == '10.0.2.2') return 'Android Emulator (10.0.2.2)';
    return 'Wi-Fi / Hotspot LAN ($_host)';
  }

  static void _setHost(String newHost) {
    _host = newHost;
    hostNotifier.value = newHost;
  }

  /// Mengonversi input host (IP lokal, domain, atau URL https://) menjadi origin bersih tanpa trailing slash.
  static String originFor(String candidate) {
    final normalized = normalizeHostInput(candidate);
    if (normalized.startsWith('https://') || normalized.startsWith('http://')) {
      return normalized;
    }
    // Jika domain publik (mengandung huruf & titik, bukan IPv4), gunakan HTTPS tanpa port :8000
    final isDomain = RegExp(r'[a-zA-Z]').hasMatch(normalized) &&
        normalized.contains('.') &&
        !normalized.contains(':');
    if (isDomain) {
      return 'https://$normalized';
    }
    if (normalized.contains(':')) {
      return 'http://$normalized';
    }
    return 'http://$normalized:$serverPort';
  }

  /// Mengecek apakah [candidate] dapat dijangkau dan merespons `/up` dari Laravel.
  static Future<bool> probeHost(
    String candidate, {
    Duration timeout = const Duration(milliseconds: 1800),
  }) async {
    final trimmed = candidate.trim();
    if (trimmed.isEmpty) return false;

    final targetOrigin = originFor(trimmed);
    final uri = Uri.tryParse('$targetOrigin/up');
    if (uri == null || !uri.hasAuthority) return false;

    final client = HttpClient()
      ..connectionTimeout = timeout
      ..idleTimeout = Duration.zero;
    try {
      final req = await client.getUrl(uri).timeout(timeout);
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

  /// Menyimpan dan mengaktifkan host kustom (IP lokal atau URL https://) secara manual setelah diuji.
  static Future<bool> setCustomHost(String newHost) async {
    final normalized = normalizeHostInput(newHost);
    if (normalized.isEmpty) return false;

    final isCloud = originFor(normalized).startsWith('https://');
    final reachable = await probeHost(
      normalized,
      timeout: isCloud ? const Duration(seconds: 25) : const Duration(milliseconds: 1500),
    );
    if (!reachable) return false;

    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString(_prefCustomHostKey, normalized);
      if (!isCloud && normalized != '127.0.0.1' && normalized != '10.0.2.2') {
        await prefs.setString(_prefLastWifiHostKey, normalized);
      }
    } catch (_) {}

    _setHost(normalized);
    return true;
  }

  /// Menghapus host kustom agar kembali menggunakan default (Cloud build / deteksi otomatis).
  static Future<void> clearCustomHost() async {
    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.remove(_prefCustomHostKey);
    } catch (_) {}
    if (compiledBaseUrl.trim().isNotEmpty) {
      _setHost(normalizeHostInput(compiledBaseUrl));
    }
  }

  static String normalizeHostInput(String input) {
    var value = input.trim();
    if (value.isEmpty) return '';

    // Pertahankan skema https:// atau http:// bila diberikan (mis. URL Render / Cloud)
    if (value.startsWith('https://') || value.startsWith('http://')) {
      final parsed = Uri.tryParse(value);
      if (parsed != null && parsed.hasAuthority) {
        final hasCustomPort = parsed.hasPort &&
            !((parsed.scheme == 'https' && parsed.port == 443) ||
                (parsed.scheme == 'http' && parsed.port == 80));
        final authority = hasCustomPort ? '${parsed.host}:${parsed.port}' : parsed.host;
        return '${parsed.scheme}://$authority';
      }
      return value.replaceAll(RegExp(r'/+$'), '');
    }

    // Input domain tanpa skema (mis. m21-sales-trial.onrender.com/admin)
    value = value.split('/').first.trim();
    if (RegExp(r'[a-zA-Z]').hasMatch(value) && value.contains('.') && !value.contains(':')) {
      return 'https://$value';
    }

    // Input IP lokal (mis. 192.168.1.8:8000 -> 192.168.1.8)
    if (value.contains(':')) {
      value = value.split(':').first;
    }
    return value.trim();
  }

  /// Mendeteksi alamat server backend aktif (Cloud HTTPS, USB, Emulator, atau Wi-Fi/Hotspot LAN).
  /// Jika [preferWifi] = true, koneksi LAN Wi-Fi dicek terlebih dahulu sebelum USB/Emulator.
  static Future<String?> autoDetectHost({bool preferWifi = false}) async {
    try {
      final prefs = await SharedPreferences.getInstance();
      final customHost = prefs.getString(_prefCustomHostKey)?.trim();
      final lastWifiHost = prefs.getString(_prefLastWifiHostKey)?.trim();

      // 1. Cek host kustom manual terlebih dahulu jika ada
      if (customHost != null && customHost.isNotEmpty) {
        final normalizedCustom = normalizeHostInput(customHost);
        if (originFor(normalizedCustom).startsWith('https://')) {
          _setHost(normalizedCustom);
          return _host;
        }
        if (await probeHost(normalizedCustom, timeout: const Duration(milliseconds: 1500))) {
          _setHost(normalizedCustom);
          return _host;
        }
      }

      // 2. Jika APK dibuild dengan API_BASE_URL cloud (mode trial/produksi), langsung gunakan tanpa scan LAN
      if (!preferWifi && compiledBaseUrl.trim().isNotEmpty) {
        final cloud = normalizeHostInput(compiledBaseUrl);
        _setHost(cloud);
        return _host;
      }

      if (kIsWeb || !Platform.isAndroid) {
        _setHost('127.0.0.1');
        return _host;
      }

      // 3. Cek USB loopback (127.0.0.1) terlebih dahulu karena merespons <50ms
      if (!preferWifi) {
        if (await probeHost('127.0.0.1', timeout: const Duration(milliseconds: 450))) {
          _setHost('127.0.0.1');
          return _host;
        }
      }

      // 4. Balapkan kandidat Wi-Fi/Emulator secara paralel: ambil respons valid pertama tanpa menunggu IP mati
      final orderedCandidates = <String>{
        if (!preferWifi) '10.0.2.2',
        if (lastWifiHost != null && lastWifiHost.isNotEmpty) lastWifiHost,
        '192.168.137.1', // Default gateway Windows Mobile Hotspot
        '192.168.1.8',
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

      // 5. Jika belum ditemukan, scan seluruh subnet /24 Wi-Fi aktif perangkat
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

  static String get baseUrl => '$origin/api';
  static String get storageUrl => '$origin/storage';

  // Auth
  static String get login => '$baseUrl/login';
  static String get logout => '$baseUrl/logout';
  static String get profile => '$baseUrl/profile';

  // Stores
  static String get stores => '$baseUrl/stores';
  static String storeDetail(int id) => '$baseUrl/stores/$id';
  static String storeProductHistory(int id) => '$baseUrl/stores/$id/product-history';
  static String storeRecommendations(int id) => '$baseUrl/stores/$id/recommendations';

  // Visits & Check-in
  static String get checkIn => '$baseUrl/visits/check-in';
  static String cancelCheckIn(int visitId) => '$baseUrl/visits/$visitId/cancel';

  // Products
  static String get products => '$baseUrl/products';

  // Orders
  static String get orders => '$baseUrl/orders';
  static String orderDetail(int id) => '$baseUrl/orders/$id';
  static String updateOrder(int id) => '$baseUrl/orders/$id';
  static String cancelOrder(int id) => '$baseUrl/orders/$id/cancel';
  static String markOrderPaid(int id) => '$baseUrl/orders/$id/mark-paid';

  // Returns (Retur Kiriman & Tagihan)
  static String get returns => '$baseUrl/returns';

  // SFA Linimasa & Perekam Perjalanan Sales
  static String get timeline => '$baseUrl/timeline';
  static String get timelineShiftStart => '$baseUrl/timeline/shift/start';
  static String get timelineShiftEnd => '$baseUrl/timeline/shift/end';
  static String get timelinePing => '$baseUrl/timeline/ping';

  // Bank Account Info
  static const String briAccountNumber = '300601003045505';
  static const String briAccountName = 'PT M21 Corporation';
}
