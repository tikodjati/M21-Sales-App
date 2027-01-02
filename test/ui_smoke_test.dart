import 'dart:async';
import 'dart:convert';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_map/flutter_map.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:geolocator/geolocator.dart';
import 'package:provider/provider.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:m21_sales_app/core/constants/api_endpoints.dart';
import 'package:m21_sales_app/core/constants/app_colors.dart';
import 'package:m21_sales_app/core/network/api_client.dart';
import 'package:m21_sales_app/core/storage/token_storage.dart';
import 'package:m21_sales_app/core/theme/app_theme.dart';
import 'package:m21_sales_app/core/utils/formatters.dart';
import 'package:m21_sales_app/data/models/order_model.dart';
import 'package:m21_sales_app/data/models/store_model.dart';
import 'package:m21_sales_app/providers/auth_provider.dart';
import 'package:m21_sales_app/providers/order_provider.dart';
import 'package:m21_sales_app/providers/store_provider.dart';
import 'package:m21_sales_app/providers/theme_provider.dart';
import 'package:m21_sales_app/providers/timeline_provider.dart';
import 'package:m21_sales_app/providers/visit_provider.dart';
import 'package:m21_sales_app/ui/screens/auth/login_screen.dart';
import 'package:m21_sales_app/ui/screens/home/admin_home_screen.dart';
import 'package:m21_sales_app/ui/screens/home/sales_home_screen.dart';
import 'package:m21_sales_app/ui/screens/orders/collections_screen.dart';
import 'package:m21_sales_app/ui/screens/orders/create_order_screen.dart';
import 'package:m21_sales_app/ui/screens/orders/create_return_screen.dart';
import 'package:m21_sales_app/ui/screens/orders/order_list_screen.dart';
import 'package:m21_sales_app/ui/screens/orders/return_list_screen.dart';
import 'package:m21_sales_app/ui/screens/stores/add_store_screen.dart';
import 'package:m21_sales_app/ui/screens/stores/map_location_picker_screen.dart';
import 'package:m21_sales_app/ui/screens/stores/store_list_screen.dart';
import 'package:m21_sales_app/ui/screens/timeline/sales_timeline_screen.dart';
import 'package:m21_sales_app/ui/widgets/server_config_dialog.dart';

class _OfflineTestTileProvider extends TileProvider {
  @override
  ImageProvider getImage(TileCoordinates coordinates, TileLayer options) {
    return MemoryImage(TileProvider.transparentImage);
  }
}

class _MockApiAdapter implements HttpClientAdapter {
  _MockApiAdapter({
    List<Map<String, dynamic>>? initialOrders,
    List<Map<String, dynamic>>? initialProducts,
    List<Map<String, dynamic>>? initialReturns,
    List<Map<String, dynamic>>? initialStores,
    Map<String, dynamic>? initialScheduleMeta,
  })  : _orders = (initialOrders ?? _defaultOrders())
            .map((o) => jsonDecode(jsonEncode(o)) as Map<String, dynamic>)
            .toList(),
        _products = initialProducts,
        _stores = initialStores,
        _scheduleMeta = initialScheduleMeta,
        _returns = (initialReturns ?? _defaultReturns())
            .map((r) => jsonDecode(jsonEncode(r)) as Map<String, dynamic>)
            .toList();

  final List<Map<String, dynamic>> _orders;
  final List<Map<String, dynamic>>? _products;
  final List<Map<String, dynamic>>? _stores;
  final Map<String, dynamic>? _scheduleMeta;
  final List<Map<String, dynamic>> _returns;
  static String? lastSubmittedPaymentMethod;
  static String? lastSubmittedNotes;
  static Map<String, dynamic>? lastSubmittedReturn;
  Map<String, dynamic>? _activeShift;
  final List<Map<String, dynamic>> _timelineEvents = [];

  static List<Map<String, dynamic>> _defaultReturns() => [
        {
          'id': 1,
          'return_number': 'RET-20261228-DEMO1',
          'order_id': 1,
          'order_number': 'M21-20261214-TEST1',
          'store_id': 1,
          'store_name': 'Toko Sembako Berkah Malioboro',
          'user_id': 2,
          'submitted_by': 'Budi Pratama',
          'return_type': 'delivery',
          'return_type_label': 'Retur Kiriman',
          'resolution': 'deduct_bill',
          'resolution_label': 'Potong Tagihan',
          'status': 'pending',
          'status_label': 'Menunggu',
          'total_return_amount': 140000,
          'reason': 'Kemasan bocor saat pengiriman',
          'notes': '1 pack sobek di pojok',
          'created_at': '2026-12-28T07:00:00Z',
          'items': [
            {
              'id': 1,
              'order_item_id': 1,
              'product_id': 1,
              'product_name': 'Kopi M21 Signature Blend',
              'unit': 'pack',
              'quantity': 1,
              'unit_price': 140000,
              'item_condition': 'damaged',
              'condition_label': 'Rusak / Kemasan Bocor',
              'subtotal': 140000,
            },
          ],
        },
      ];

  static List<Map<String, dynamic>> _defaultOrders() => [
        {
          'id': 1,
          'order_number': 'M21-20261214-TEST1',
          'user_id': 2,
          'sales_name': 'Budi Pratama',
          'store_id': 1,
          'store_name': 'Toko Sembako Berkah Malioboro',
          'total_amount': 520000,
          'order_status': 'approved',
          'created_at': '2026-12-14T03:00:00Z',
          'payment': {
            'id': 1,
            'order_id': 1,
            'payment_method': 'tempo',
            'payment_status': 'overdue',
            'due_date': '2026-12-01',
            'is_overdue': true,
          },
          'items': [
            {
              'id': 1,
              'product_id': 1,
              'product_name': 'Kopi M21 Signature Blend',
              'unit': 'box',
              'quantity': 1,
              'unit_price': 520000,
              'is_discount_requested': true,
              'discount_percentage': 0,
              'discount_amount': 0,
              'subtotal': 520000,
            },
          ],
        },
      ];

  @override
  Future<ResponseBody> fetch(
    RequestOptions options,
    Stream<List<int>>? requestStream,
    Future<void>? cancelFuture,
  ) async {
    dynamic body = {'data': []};
    final markPaidMatch = RegExp(r'/orders/(\d+)/mark-paid$').firstMatch(options.path);
    if (markPaidMatch != null) {
      final targetId = int.parse(markPaidMatch.group(1)!);
      double? payNow;
      if (options.data is Map && (options.data as Map)['paid_amount'] != null) {
        payNow = double.tryParse((options.data as Map)['paid_amount'].toString());
      }
      var isFullyPaid = true;
      var newRemaining = 0.0;
      for (final order in _orders) {
        if (order['id'] == targetId) {
          final total = (order['total_amount'] as num).toDouble();
          final payment = Map<String, dynamic>.from(order['payment'] as Map<String, dynamic>);
          final alreadyPaid = ((payment['paid_amount'] ?? 0) as num).toDouble();
          final remainingBefore = (total - alreadyPaid).clamp(0.0, total);
          final actualPay = payNow ?? remainingBefore;
          final updatedPaid = (alreadyPaid + actualPay).clamp(0.0, total);
          newRemaining = (total - updatedPaid).clamp(0.0, total);
          isFullyPaid = newRemaining <= 0.01;
          payment['paid_amount'] = updatedPaid;
          payment['remaining_amount'] = newRemaining;
          if (isFullyPaid) {
            payment['payment_status'] = 'paid';
            payment['is_overdue'] = false;
          }
          order['payment'] = payment;
        }
      }
      body = {
        'message': isFullyPaid
            ? 'Tagihan berhasil dilunasi.'
            : 'Cicilan berhasil dicatat. Sisa tagihan diperbarui.',
        'is_fully_paid': isFullyPaid,
        'remaining_amount': newRemaining,
      };
    } else if (RegExp(r'/stores/\d+/recommendations$').hasMatch(options.path)) {
      body = {
        'store': {
          'id': 1,
          'store_name': 'Toko Sembako Berkah Malioboro',
          'owner_name': 'H. Ahmad Subandi',
        },
        'meta': {
          'mode': 'personalized',
          'mode_label': 'Berbasis Histori Toko & Pola Belanja',
          'signals_used': ['Siklus Restock', 'Cross-Sell Toko Lain'],
          'restock_count': 1,
          'new_offer_count': 1,
        },
        'data': [
          {
            'product_id': 1,
            'product_name': 'Kopi M21 Signature Blend',
            'sku': 'KOP-M21',
            'principle': 'M21 FOOD',
            'category': 'BEVERAGE',
            'strategy': 'restock',
            'strategy_label': 'Restock Rutin',
            'score': 89,
            'priority': 'high',
            'priority_label': 'Prioritas Tinggi',
            'reason': 'Biasanya restock tiap ~14 hari · Terakhir beli 18 hari lalu (2 BOX)',
            'suggested_unit': 'box',
            'suggested_quantity': 2,
            'current_price': 520000,
          },
          {
            'product_id': 2,
            'product_name': 'Teh Celup M21 Melati',
            'sku': 'TEH-M21',
            'principle': 'M21 FOOD',
            'category': 'BEVERAGE',
            'strategy': 'cross_sell',
            'strategy_label': 'Tawaran Baru',
            'score': 78,
            'priority': 'medium',
            'priority_label': 'Direkomendasikan',
            'reason': 'Sering dibeli bersamaan dengan Kopi M21 Signature Blend di 3 toko lain',
            'suggested_unit': 'pack',
            'suggested_quantity': 1,
            'current_price': 80000,
          },
        ],
      };
    } else if (RegExp(r'/stores/\d+/product-history$').hasMatch(options.path)) {
      final period = (options.queryParameters['period'] ?? 'all').toString();
      final allItems = [
        {
          'product_id': 1,
          'product_name': 'Kopi M21 Signature Blend',
          'sku': 'KOP-M21',
          'principle': 'M21 FOOD',
          'category': 'BEVERAGE',
          'unit': 'box',
          'is_active': true,
          'current_price': 520000,
          'order_count': 3,
          'total_quantity': 5,
          'returned_quantity': 1,
          'net_quantity': 4,
          'total_spent': 2080000,
          'last_quantity': 2,
          'last_unit_price': 520000,
          'last_order_id': 1,
          'last_order_number': 'M21-20261214-TEST1',
          'last_purchased_at': '2026-12-14T03:00:00Z',
        },
        {
          'product_id': 99,
          'product_name': 'Biskuit Lama M21',
          'sku': 'BSK-OLD',
          'principle': 'M21 FOOD',
          'category': 'SNACK',
          'unit': 'pack',
          'is_active': false,
          'current_price': 90000,
          'order_count': 1,
          'total_quantity': 3,
          'returned_quantity': 0,
          'net_quantity': 3,
          'total_spent': 270000,
          'last_quantity': 3,
          'last_unit_price': 90000,
          'last_order_id': 2,
          'last_order_number': 'M21-20261001-OLD2',
          'last_purchased_at': '2026-10-01T03:00:00Z',
        },
      ];
      final filtered = period == '30d' ? [allItems.first] : allItems;
      body = {
        'store': {
          'id': 1,
          'store_name': 'Toko Sembako Berkah Malioboro',
          'owner_name': 'H. Ahmad Subandi',
        },
        'period': period,
        'summary': {
          'total_orders': period == '30d' ? 1 : 2,
          'unique_products': filtered.length,
          'total_units': period == '30d' ? 4 : 7,
          'total_returned_units': 1,
          'total_spent': period == '30d' ? 2080000 : 2350000,
          'last_order_at': '2026-12-14T03:00:00Z',
        },
        'data': filtered,
        'recent_transactions': [],
      };
    } else if (options.path.endsWith('/stores')) {
      if (_stores != null) {
        body = {
          if (_scheduleMeta != null) 'schedule_meta': _scheduleMeta,
          'data': _stores,
        };
      } else {
        body = {
          'data': [
          {
            'id': 1,
            'user_id': 2,
            'sales_name': 'Budi Pratama',
            'store_name': 'Toko Sembako Berkah Malioboro',
            'owner_name': 'Bapak H. Ahmad Susanto',
            'phone_number': '081234567890',
            'address': 'Jl. Malioboro No. 45, Gedong Tengen, Kota Yogyakarta, DIY',
            'latitude': -7.792842,
            'longitude': 110.365842,
            'is_my_store': true,
          },
          {
            'id': 2,
            'user_id': 3,
            'sales_name': 'Doni Setiawan',
            'store_name': 'Minimarket Barokah Sewon',
            'owner_name': 'Ibu Hj. Siti Aminah',
            'phone_number': '089876543210',
            'address': 'Jl. Bantul KM 6.5, Sewon, Bantul, DIY',
            'latitude': -7.834521,
            'longitude': 110.355018,
            'is_my_store': false,
          },
          {
            'id': 3,
            'user_id': 2,
            'sales_name': 'Budi Pratama',
            'store_name': 'Warung Pojok Kaliurang',
            'owner_name': 'Pak Joko Widodo',
            'phone_number': '081322445566',
            'address': 'Jl. Kaliurang KM 7, Sleman, DIY',
            'latitude': -7.747890,
            'longitude': 110.388120,
            'is_my_store': true,
          },
        ],
      };
      }
    } else if (options.path.endsWith('/visits/check-in')) {
      body = {'visit_id': 99, 'message': 'Check-in berhasil'};
    } else if (options.path.contains('/visits/') && options.path.endsWith('/cancel')) {
      body = {'message': 'Check-in kunjungan berhasil dibatalkan.'};
    } else if (options.path.endsWith('/products')) {
      body = {
        'data': _products ??
            [
              {
                'id': 1,
                'product_name': 'Kopi M21 Signature Blend',
                'price_pcs': 15000,
                'price_pack': 140000,
                'price_box': 520000,
                'is_active': true,
              },
              {
                'id': 2,
                'product_name': 'Teh Celup M21 Melati',
                'price_pcs': 8500,
                'price_pack': 80000,
                'price_box': 300000,
                'is_active': true,
              },
            ],
      };
    } else if (options.path.endsWith('/orders') && options.method.toUpperCase() == 'POST') {
      if (options.data is Map) {
        lastSubmittedPaymentMethod = (options.data as Map)['payment_method']?.toString();
        lastSubmittedNotes = (options.data as Map)['notes']?.toString();
      } else if (options.data is FormData) {
        final fd = options.data as FormData;
        for (final entry in fd.fields) {
          if (entry.key == 'payment_method') {
            lastSubmittedPaymentMethod = entry.value;
          } else if (entry.key == 'notes') {
            lastSubmittedNotes = entry.value;
          }
        }
      }
      return ResponseBody.fromString(
        jsonEncode({
          'message': 'Pesanan berhasil dibuat dan otomatis disetujui (Auto-approved).',
          'order_id': 99,
          'order_number': 'M21-20261219-NEW1',
        }),
        201,
        headers: {
          Headers.contentTypeHeader: [Headers.jsonContentType],
        },
      );
    } else if (options.path.endsWith('/orders')) {
      body = {'data': _orders};
    } else if (options.path.endsWith('/returns') && options.method.toUpperCase() == 'POST') {
      if (options.data is Map) {
        lastSubmittedReturn = Map<String, dynamic>.from(options.data as Map);
      }
      final newReturn = {
        'id': 77,
        'return_number': 'RET-20261228-NEW77',
        'order_id': lastSubmittedReturn?['order_id'] ?? 1,
        'order_number': 'M21-20261214-TEST1',
        'store_id': 1,
        'store_name': 'Toko Sembako Berkah Malioboro',
        'user_id': 2,
        'submitted_by': 'Budi Pratama',
        'return_type': lastSubmittedReturn?['return_type'] ?? 'delivery',
        'return_type_label': (lastSubmittedReturn?['return_type'] == 'billing')
            ? 'Retur Tagihan'
            : 'Retur Kiriman',
        'resolution': lastSubmittedReturn?['resolution'] ?? 'deduct_bill',
        'resolution_label': 'Potong Tagihan',
        'status': 'pending',
        'status_label': 'Menunggu',
        'total_return_amount': lastSubmittedReturn?['adjustment_amount'] ?? 520000,
        'reason': lastSubmittedReturn?['reason'] ?? 'Barang rusak',
        'created_at': '2026-12-28T08:00:00Z',
        'items': [],
      };
      _returns.insert(0, newReturn);
      return ResponseBody.fromString(
        jsonEncode({
          'message': 'Pengajuan retur #RET-20261228-NEW77 berhasil dikirim.',
          'data': newReturn,
        }),
        201,
        headers: {
          Headers.contentTypeHeader: [Headers.jsonContentType],
        },
      );
    } else if (options.path.endsWith('/returns')) {
      body = {'data': _returns};
    } else if (options.path.endsWith('/timeline/shift/start')) {
      _activeShift = {
        'id': 1,
        'shift_date': '2026-12-30',
        'status': 'active',
        'started_at': '2026-12-30T01:00:00Z',
        'started_time_label': '08:00',
        'total_distance_km': 0.0,
      };
      _timelineEvents.add({
        'id': _timelineEvents.length + 1,
        'event_type': 'shift_start',
        'type_label': 'Mulai Perjalanan',
        'title': 'Mulai Perjalanan',
        'description': 'Sesi perjalanan lapangan dimulai.',
        'latitude': -7.792842,
        'longitude': 110.365842,
        'is_deviation': false,
        'recorded_at': '2026-12-30T01:00:00Z',
        'time_label': '08:00',
      });
      body = {
        'message': 'Sesi perjalanan lapangan dimulai.',
        'already_active': false,
        'shift': _activeShift,
      };
    } else if (options.path.endsWith('/timeline/shift/end')) {
      _activeShift = null;
      _timelineEvents.add({
        'id': _timelineEvents.length + 1,
        'event_type': 'shift_end',
        'type_label': 'Akhiri Perjalanan',
        'title': 'Akhiri Perjalanan',
        'description': 'Sesi perjalanan lapangan selesai.',
        'is_deviation': false,
        'recorded_at': '2026-12-30T09:00:00Z',
        'time_label': '16:00',
      });
      body = {
        'message': 'Sesi perjalanan hari ini berhasil diakhiri.',
        'shift': {
          'id': 1,
          'shift_date': '2026-12-30',
          'status': 'ended',
          'total_distance_km': 2.35,
        },
      };
    } else if (options.path.endsWith('/timeline/ping')) {
      _timelineEvents.add({
        'id': _timelineEvents.length + 1,
        'event_type': 'location_ping',
        'type_label': 'Titik Lokasi',
        'title': 'Catat Posisi Manual',
        'description': 'Posisi dicatat manual oleh sales.',
        'latitude': -7.795000,
        'longitude': 110.367000,
        'is_deviation': false,
        'recorded_at': '2026-12-30T02:00:00Z',
        'time_label': '09:00',
      });
      body = {
        'message': 'Titik lokasi berhasil dicatat ke linimasa.',
        'recorded': true,
      };
    } else if (options.path.endsWith('/timeline')) {
      body = {
        'active_shift': _activeShift,
        'data': {
          'date': '2026-12-30',
          'shift': _activeShift,
          'summary': {
            'event_count': _timelineEvents.length,
            'visit_count': _timelineEvents.where((e) => e['event_type'] == 'checkin').length,
            'deviation_count': 0,
            'order_count': 0,
            'order_value': 0,
            'total_distance_km': _timelineEvents.length > 1 ? 2.35 : 0.0,
            'shift_status': _activeShift != null ? 'active' : 'none',
          },
          'events': _timelineEvents,
        },
      };
    }

    return ResponseBody.fromString(
      jsonEncode(body),
      200,
      headers: {
        Headers.contentTypeHeader: [Headers.jsonContentType],
      },
    );
  }

  @override
  void close({bool force = false}) {}
}

Widget _wrapWithProviders(
  Widget child, {
  Size size = const Size(390, 844),
  double textScale = 1.0,
  Future<Position?> Function()? positionFetcher,
  List<Map<String, dynamic>>? mockOrders,
  List<Map<String, dynamic>>? mockProducts,
  List<Map<String, dynamic>>? mockStores,
  Map<String, dynamic>? scheduleMeta,
  ThemeProvider? themeProvider,
}) {
  final apiClient = ApiClient();
  apiClient.dio.httpClientAdapter = _MockApiAdapter(
    initialOrders: mockOrders,
    initialProducts: mockProducts,
    initialStores: mockStores,
    initialScheduleMeta: scheduleMeta,
  );
  final activeThemeProvider = themeProvider ?? ThemeProvider();

  return MultiProvider(
    providers: [
      ChangeNotifierProvider.value(value: activeThemeProvider),
      ChangeNotifierProvider(create: (_) => AuthProvider(apiClient)),
      ChangeNotifierProvider(create: (_) => StoreProvider(apiClient)),
      ChangeNotifierProvider(create: (_) => VisitProvider(apiClient, positionFetcher: positionFetcher)),
      ChangeNotifierProvider(create: (_) => OrderProvider(apiClient)),
      ChangeNotifierProvider(
        create: (_) => TimelineProvider(
          apiClient,
          enablePeriodicPing: false,
          positionFetcher: () async => (latitude: -7.792842, longitude: 110.365842),
        ),
      ),
    ],
    child: Consumer<ThemeProvider>(
      builder: (context, tp, _) {
        return MaterialApp(
          theme: AppTheme.lightTheme,
          darkTheme: AppTheme.darkTheme,
          themeMode: tp.themeMode,
          builder: (context, appChild) {
            return KeyedSubtree(
              key: ValueKey<bool>(tp.isDarkMode),
              child: appChild ?? const SizedBox.shrink(),
            );
          },
          home: MediaQuery(
            data: MediaQueryData(
              size: size,
              textScaler: TextScaler.linear(textScale),
            ),
            child: child,
          ),
        );
      },
    ),
  );
}

void main() {
  setUpAll(() {
    TestWidgetsFlutterBinding.ensureInitialized();
    SharedPreferences.setMockInitialValues({});
    FlutterSecureStorage.setMockInitialValues({});
  });

  final sampleStore = StoreModel(
    id: 1,
    userId: 2,
    storeName: 'Toko Sembako Berkah Malioboro',
    ownerName: 'Bapak H. Ahmad Susanto',
    phoneNumber: '081234567890',
    address: 'Jl. Malioboro No. 45, Kota Yogyakarta',
    latitude: -7.792842,
    longitude: 110.365842,
  );

  for (final viewport in [
    const Size(360, 780),
    const Size(600, 960),
    const Size(1024, 768),
  ]) {
    testWidgets('LoginScreen & ServerConfigDialog render cleanly at ${viewport.width}x${viewport.height}', (tester) async {
      tester.view.physicalSize = viewport;
      tester.view.devicePixelRatio = 1.0;
      addTearDown(tester.view.resetPhysicalSize);

      await tester.pumpWidget(_wrapWithProviders(const LoginScreen(), size: viewport));
      await tester.pumpAndSettle();

      expect(find.text('M21 Sales App'), findsOneWidget);
      expect(find.text('Masuk ke Sistem'), findsOneWidget);

      await tester.tap(find.text('Admin'));
      await tester.pump();
      expect(find.text('admin'), findsOneWidget);
    });

    testWidgets('SalesHomeScreen populated stores render cleanly at ${viewport.width}x${viewport.height}', (tester) async {
      tester.view.physicalSize = viewport;
      tester.view.devicePixelRatio = 1.0;
      addTearDown(tester.view.resetPhysicalSize);

      await tester.pumpWidget(_wrapWithProviders(const SalesHomeScreen(), size: viewport));
      await tester.pumpAndSettle();

      expect(find.text('Toko Sembako Berkah Malioboro'), findsOneWidget);

      final isWide = viewport.width >= 760;
      final navFinder = find.byType(isWide ? NavigationRail : NavigationBar);
      final pesananNav = find.descendant(of: navFinder, matching: find.text('Pesanan'));
      final tagihanNav = find.descendant(of: navFinder, matching: find.text('Tagihan'));
      if (isWide) {
        expect(tester.getCenter(pesananNav).dy, lessThan(tester.getCenter(tagihanNav).dy));
      } else {
        expect(tester.getCenter(pesananNav).dx, lessThan(tester.getCenter(tagihanNav).dx));
      }

      await tester.tap(pesananNav);
      await tester.pumpAndSettle();
      expect(find.text('Riwayat Pesanan'), findsOneWidget);

      await tester.tap(tagihanNav);
      await tester.pumpAndSettle();
      expect(find.text('Penagihan & Jatuh Tempo'), findsOneWidget);
    });

    testWidgets('AdminHomeScreen populated dashboard renders cleanly at ${viewport.width}x${viewport.height}', (tester) async {
      tester.view.physicalSize = viewport;
      tester.view.devicePixelRatio = 1.0;
      addTearDown(tester.view.resetPhysicalSize);

      await tester.pumpWidget(_wrapWithProviders(const AdminHomeScreen(), size: viewport));
      await tester.pumpAndSettle();

      expect(find.text('Total Omzet Aktif'), findsOneWidget);
      expect(find.text('1 Jatuh Tempo'), findsOneWidget);
    });

    testWidgets('CreateOrderScreen renders cleanly at ${viewport.width}x${viewport.height}', (tester) async {
      tester.view.physicalSize = viewport;
      tester.view.devicePixelRatio = 1.0;
      addTearDown(tester.view.resetPhysicalSize);

      await tester.pumpWidget(_wrapWithProviders(CreateOrderScreen(store: sampleStore), size: viewport));
      await tester.pumpAndSettle();

      expect(find.text('Kopi M21 Signature Blend'), findsOneWidget);
      expect(find.text('Pilih Pembayaran'), findsOneWidget);
    });

    testWidgets('OrderListScreen & AddStoreScreen render cleanly at ${viewport.width}x${viewport.height}', (tester) async {
      tester.view.physicalSize = viewport;
      tester.view.devicePixelRatio = 1.0;
      addTearDown(tester.view.resetPhysicalSize);

      await tester.pumpWidget(_wrapWithProviders(const OrderListScreen(), size: viewport));
      await tester.pumpAndSettle();
      expect(find.text('Toko Sembako Berkah Malioboro'), findsOneWidget);

      await tester.pumpWidget(_wrapWithProviders(const AddStoreScreen(), size: viewport));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 250));
      expect(find.text('Pendaftaran Toko Baru'), findsOneWidget);
      expect(find.text('3. Alamat & Titik Lokasi Toko'), findsOneWidget);
      expect(find.text('Pilih Titik & Alamat di Peta'), findsOneWidget);
    });

    testWidgets('CollectionsScreen renders cleanly at ${viewport.width}x${viewport.height}', (tester) async {
      tester.view.physicalSize = viewport;
      tester.view.devicePixelRatio = 1.0;
      addTearDown(tester.view.resetPhysicalSize);

      await tester.pumpWidget(_wrapWithProviders(const CollectionsScreen(), size: viewport));
      await tester.pumpAndSettle();
      expect(find.text('Penagihan & Jatuh Tempo'), findsOneWidget);
      expect(find.text('Total Tagihan Overdue'), findsOneWidget);
      expect(find.text('Toko Sembako Berkah Malioboro'), findsOneWidget);
    });
  }

  final zoomScreens = <String, Widget>{
    'LoginScreen': const LoginScreen(),
    'StoreListScreen': const StoreListScreen(),
    'CollectionsScreen': const CollectionsScreen(),
    'OrderListScreen': const OrderListScreen(),
    'AdminHomeScreen': const AdminHomeScreen(),
    'CreateOrderScreen': CreateOrderScreen(store: sampleStore),
    'AddStoreScreen': const AddStoreScreen(),
    'ServerConfigDialog': const ServerConfigDialog(),
    'MapLocationPickerScreen': MapLocationPickerScreen(
      initialLatitude: -7.7956,
      initialLongitude: 110.3695,
      tileProvider: _OfflineTestTileProvider(),
      reverseGeocode: (_, _) async => 'Jl. Malioboro No. 45, Yogyakarta',
    ),
  };

  for (final entry in zoomScreens.entries) {
    testWidgets('${entry.key} holds at 200% font scale without overflow', (tester) async {
      tester.view.physicalSize = const Size(360, 780);
      tester.view.devicePixelRatio = 1.0;
      addTearDown(tester.view.resetPhysicalSize);

      await tester.pumpWidget(
        _wrapWithProviders(entry.value, size: const Size(360, 780), textScale: 2.0),
      );
      if (entry.key == 'AddStoreScreen') {
        await tester.pump();
        await tester.pump(const Duration(milliseconds: 250));
      } else {
        await tester.pumpAndSettle();
      }
    });
  }

  testWidgets('Expanded Order cards & populated Cart hold at 200% font scale', (tester) async {
    tester.view.physicalSize = const Size(360, 780);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);

    await tester.pumpWidget(
      _wrapWithProviders(const AdminHomeScreen(), size: const Size(360, 780), textScale: 2.0),
    );
    await tester.pumpAndSettle();
    await tester.drag(find.byType(ListView).first, const Offset(0, -600));
    await tester.pumpAndSettle();
    await tester.drag(find.byType(ListView).first, const Offset(0, -600));
    await tester.pumpAndSettle();
    await tester.tap(find.text('#M21-20261214-TEST1'));
    await tester.pumpAndSettle();
    expect(find.text('Minta Diskon'), findsOneWidget);

    await tester.pumpWidget(
      _wrapWithProviders(const OrderListScreen(), size: const Size(360, 780), textScale: 2.0),
    );
    await tester.pumpAndSettle();
    final orderCardFinder = find.text('#M21-20261214-TEST1');
    await tester.scrollUntilVisible(
      orderCardFinder,
      200,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.ensureVisible(orderCardFinder);
    await tester.pumpAndSettle();
    await tester.tap(orderCardFinder);
    await tester.pumpAndSettle();
    expect(find.text('Batalkan Pesanan'), findsOneWidget);

    await tester.pumpWidget(
      _wrapWithProviders(CreateOrderScreen(store: sampleStore), size: const Size(360, 780), textScale: 2.0),
    );
    await tester.pumpAndSettle();
    await tester.ensureVisible(find.text('Pilih').first);
    await tester.pumpAndSettle();
    await tester.tap(find.text('Pilih').first);
    await tester.pumpAndSettle();
    await tester.ensureVisible(find.byType(Switch));
    await tester.pumpAndSettle();
    await tester.tap(find.byType(Switch));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Tambah ke Order'));
    await tester.pumpAndSettle();
    expect(find.text('Item Pesanan (1)'), findsOneWidget);
    expect(find.text('Permintaan diskon aktif'), findsOneWidget);
  });

  testWidgets('Check-in loading isolates only the tapped store', (tester) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);

    final gpsCompleter = Completer<Position?>();

    await tester.pumpWidget(
      _wrapWithProviders(
        const StoreListScreen(),
        size: const Size(390, 844),
        positionFetcher: () => gpsCompleter.future,
      ),
    );
    await tester.pumpAndSettle();

    // Sebelum check-in: kedua toko binaan menampilkan ikon GPS statis.
    expect(find.byIcon(Icons.gps_fixed), findsNWidgets(2));
    expect(find.byType(CircularProgressIndicator), findsNothing);

    // Ketuk Check-in pada toko pertama.
    await tester.tap(find.text('Check-in Kunjungan').first);
    await tester.pump();

    // Hanya toko pertama yang berputar loading; toko kedua tetap menampilkan ikon GPS.
    expect(find.byType(CircularProgressIndicator), findsOneWidget);
    expect(find.byIcon(Icons.gps_fixed), findsOneWidget);

    // Mengetuk toko kedua saat toko pertama masih berjalan tidak menggandakan loading.
    await tester.drag(find.byType(CustomScrollView).first, const Offset(0, -340));
    await tester.pump();
    await tester.tap(find.text('Check-in Kunjungan').last);
    await tester.pump();
    expect(find.byType(CircularProgressIndicator), findsOneWidget);
    expect(find.byIcon(Icons.gps_fixed), findsOneWidget);

    // Selesaikan lokasi GPS tepat pada toko pertama.
    gpsCompleter.complete(
      Position(
        longitude: 110.365842,
        latitude: -7.792842,
        timestamp: DateTime(2026, 12, 14),
        accuracy: 5,
        altitude: 0,
        altitudeAccuracy: 0,
        heading: 0,
        headingAccuracy: 0,
        speed: 0,
        speedAccuracy: 0,
      ),
    );
    await tester.pumpAndSettle();

    expect(find.byType(CircularProgressIndicator), findsNothing);
    expect(find.text('Kunjungan Aktif'), findsNothing);
    expect(find.text('Sesi Check-in Aktif'), findsOneWidget);
    expect(find.text('Batalkan Check-in'), findsOneWidget);
    expect(find.text('Buat Order'), findsOneWidget);
    expect(find.byIcon(Icons.gps_fixed), findsOneWidget);

    // Uji batalkan check-in melalui tombol kartu dan konfirmasi dialog.
    await tester.ensureVisible(find.text('Batalkan Check-in'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Batalkan Check-in'));
    await tester.pumpAndSettle();
    expect(find.text('Batalkan Check-in?'), findsOneWidget);

    await tester.tap(find.text('Ya, Batalkan'));
    await tester.pumpAndSettle();
    expect(find.text('Kunjungan Aktif'), findsNothing);
    expect(find.text('Sesi Check-in Aktif'), findsNothing);
    expect(find.byIcon(Icons.gps_fixed), findsNWidgets(2));
  });

  testWidgets('Checked-in StoreListScreen holds at 200% font scale without overflow', (tester) async {
    tester.view.physicalSize = const Size(360, 780);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);

    await tester.pumpWidget(
      _wrapWithProviders(
        const StoreListScreen(),
        size: const Size(360, 780),
        textScale: 2.0,
        positionFetcher: () async => Position(
          longitude: 110.365842,
          latitude: -7.792842,
          timestamp: DateTime(2026, 12, 14),
          accuracy: 5,
          altitude: 0,
          altitudeAccuracy: 0,
          heading: 0,
          headingAccuracy: 0,
          speed: 0,
          speedAccuracy: 0,
        ),
      ),
    );
    await tester.pumpAndSettle();

    await tester.scrollUntilVisible(
      find.text('Check-in Kunjungan'),
      150,
      scrollable: find.byType(Scrollable).at(1),
    );
    await tester.pumpAndSettle();
    await tester.tap(find.text('Check-in Kunjungan').first);
    await tester.pumpAndSettle();

    expect(find.text('Sesi Check-in Aktif'), findsOneWidget);
    expect(find.text('Batalkan Check-in'), findsOneWidget);
    expect(find.text('Kunjungan Aktif'), findsNothing);
  });

  test('MapLocationPickerScreen.formatNominatimAddress builds clean Indonesian address', () {
    final formatted = MapLocationPickerScreen.formatNominatimAddress({
      'address': {
        'road': 'Jl. Kaliurang',
        'house_number': '12',
        'village': 'Sinduadi',
        'city_district': 'Mlati',
        'county': 'Sleman',
        'state': 'Daerah Istimewa Yogyakarta',
      },
      'display_name': 'Full fallback string',
    });
    expect(
      formatted,
      'Jl. Kaliurang No. 12, Sinduadi, Mlati, Sleman, Daerah Istimewa Yogyakarta',
    );

    final detailed = MapLocationPickerScreen.formatNominatimAddress({
      'name': 'Ruko Tanjung',
      'address': {
        'road': 'Jalan Tanjung',
        'house_number': '14B',
        'hamlet': 'Karangkajen',
        'suburb': 'Sorosutan',
        'city_district': 'Umbulharjo',
        'city': 'Kota Yogyakarta',
        'state': 'Daerah Istimewa Yogyakarta',
        'postcode': '55162',
      },
    });
    expect(
      detailed,
      'Ruko Tanjung, Jalan Tanjung No. 14B, Karangkajen, Sorosutan, Umbulharjo, Kota Yogyakarta, Daerah Istimewa Yogyakarta 55162',
    );

    expect(
      AddStoreScreen.composeFullAddress(
        'Jalan Tanjung, Sorosutan, Umbulharjo, Kota Yogyakarta 55162',
        'No. 14B, RT 03/RW 02',
      ),
      'Jalan Tanjung, No. 14B, RT 03/RW 02, Sorosutan, Umbulharjo, Kota Yogyakarta 55162',
    );
    expect(
      AddStoreScreen.composeFullAddress('Jl. Kaliurang KM 6', 'Depan Masjid'),
      'Jl. Kaliurang KM 6, Depan Masjid',
    );
  });

  testWidgets('AddStoreScreen map picker fills address and coordinates', (tester) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);

    await tester.pumpWidget(
      _wrapWithProviders(
        AddStoreScreen(
          positionFetcher: () async => Position(
            longitude: 110.3695,
            latitude: -7.7956,
            timestamp: DateTime(2026, 12, 14),
            accuracy: 5,
            altitude: 0,
            altitudeAccuracy: 0,
            heading: 0,
            headingAccuracy: 0,
            speed: 0,
            speedAccuracy: 0,
          ),
          mapTileProvider: _OfflineTestTileProvider(),
          mapReverseGeocode: (lat, lon) async =>
              'Jl. Kaliurang KM 6, Sinduadi, Sleman, DIY',
        ),
        size: const Size(390, 844),
      ),
    );
    await tester.pumpAndSettle();

    await tester.ensureVisible(find.text('Pilih Titik & Alamat di Peta'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Pilih Titik & Alamat di Peta'));
    await tester.pumpAndSettle();

    expect(find.text('Tentukan Titik Toko'), findsOneWidget);
    expect(find.text('Jl. Kaliurang KM 6, Sinduadi, Sleman, DIY'), findsOneWidget);

    // Ketuk pada area peta untuk menggeser titik pin lalu konfirmasi.
    await tester.tap(find.byType(FlutterMap));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Gunakan Titik & Alamat Ini'));
    await tester.pumpAndSettle();

    expect(find.text('Jl. Kaliurang KM 6, Sinduadi, Sleman, DIY'), findsOneWidget);
    expect(find.text('Detail Alamat / Patokan (Opsional)'), findsOneWidget);
    expect(
      find.text('Titik dipilih melalui peta (alamat dapat disesuaikan)'),
      findsOneWidget,
    );
  });

  testWidgets('AddStoreScreen Gunakan GPS auto-fills complete address and coordinates', (tester) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);

    await tester.pumpWidget(
      _wrapWithProviders(
        AddStoreScreen(
          positionFetcher: () async => Position(
            longitude: 110.3658420,
            latitude: -7.7928420,
            timestamp: DateTime(2026, 12, 19),
            accuracy: 5,
            altitude: 0,
            altitudeAccuracy: 0,
            heading: 0,
            headingAccuracy: 0,
            speed: 0,
            speedAccuracy: 0,
          ),
          mapReverseGeocode: (lat, lon) async =>
              'Jl. Malioboro No. 45, Sosromenduran, Gedong Tengen, Kota Yogyakarta, Daerah Istimewa Yogyakarta 55271',
        ),
        size: const Size(390, 844),
      ),
    );
    await tester.pumpAndSettle();

    await tester.ensureVisible(find.text('Gunakan GPS'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Gunakan GPS'));
    await tester.pumpAndSettle();

    expect(
      find.text(
        'Jl. Malioboro No. 45, Sosromenduran, Gedong Tengen, Kota Yogyakarta, Daerah Istimewa Yogyakarta 55271',
      ),
      findsOneWidget,
    );
    expect(find.text('-7.7928420'), findsOneWidget);
    expect(find.text('110.3658420'), findsOneWidget);
    expect(
      find.text('Alamat & GPS diisi otomatis (dapat diubah)'),
      findsOneWidget,
    );
  });

  testWidgets('CreateOrderScreen filters products by name and resets empty search', (tester) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);

    await tester.pumpWidget(
      _wrapWithProviders(CreateOrderScreen(store: sampleStore), size: const Size(390, 844)),
    );
    await tester.pumpAndSettle();

    expect(find.text('2 produk'), findsOneWidget);
    expect(find.text('Kopi M21 Signature Blend'), findsOneWidget);
    expect(find.text('Teh Celup M21 Melati'), findsOneWidget);
    expect(find.textContaining('Pcs:'), findsNothing);
    expect(find.textContaining(' | Box:'), findsNothing);
    expect(find.text('Pack'), findsNWidgets(2));
    expect(find.text('Box'), findsNWidgets(2));
    expect(
      tester.getCenter(find.text('Pack').first).dy,
      lessThan(tester.getCenter(find.text('Box').first).dy),
    );

    // Pastikan dialog pilih produk hanya menyediakan PACK dan BOX (tanpa PCS).
    await tester.tap(find.text('Pilih').first);
    await tester.pumpAndSettle();
    expect(find.text('PACK'), findsOneWidget);
    expect(find.text('BOX'), findsOneWidget);
    expect(find.text('PCS'), findsNothing);
    expect(find.textContaining('Harga per PACK:'), findsOneWidget);
    await tester.tap(find.text('Batal'));
    await tester.pumpAndSettle();

    await tester.enterText(find.byType(TextField), 'teh melati');
    await tester.pumpAndSettle();

    expect(find.text('1 / 2 produk'), findsOneWidget);
    expect(find.text('Teh Celup M21 Melati'), findsOneWidget);
    expect(find.text('Kopi M21 Signature Blend'), findsNothing);

    await tester.enterText(find.byType(TextField), 'tidak ada');
    await tester.pumpAndSettle();

    expect(find.text('0 / 2 produk'), findsOneWidget);
    expect(find.text('Produk tidak ditemukan'), findsOneWidget);

    await tester.ensureVisible(find.text('Reset Pencarian'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Reset Pencarian'));
    await tester.pumpAndSettle();

    expect(find.text('2 produk'), findsOneWidget);
    expect(find.text('Kopi M21 Signature Blend'), findsOneWidget);
    expect(find.text('Teh Celup M21 Melati'), findsOneWidget);
  });

  testWidgets('CreateOrderScreen requires payment step and explicit payment method before submitting', (tester) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);
    _MockApiAdapter.lastSubmittedPaymentMethod = null;

    await tester.pumpWidget(
      _wrapWithProviders(CreateOrderScreen(store: sampleStore), size: const Size(390, 844)),
    );
    await tester.pumpAndSettle();

    // Tahap 1: tombol utama mengarah ke Pilih Pembayaran, bukan langsung Kirim Pesanan.
    expect(find.text('Pilih Pembayaran'), findsOneWidget);
    expect(find.text('Kirim Pesanan'), findsNothing);

    // Tambah 1 produk ke keranjang.
    await tester.tap(find.text('Pilih').first);
    await tester.pumpAndSettle();
    await tester.tap(find.text('Tambah ke Order'));
    await tester.pumpAndSettle();
    expect(find.text('Item Pesanan (1)'), findsOneWidget);

    // Lanjut ke Tahap 2 (Metode Pembayaran); pesanan belum terkirim.
    await tester.tap(find.text('Pilih Pembayaran'));
    await tester.pumpAndSettle();
    expect(find.text('Metode Pembayaran'), findsOneWidget);
    expect(find.text('Ringkasan Pesanan (1 item)'), findsOneWidget);
    expect(find.text('Pilih Metode Pembayaran'), findsOneWidget);
    expect(find.text('Pesanan Berhasil'), findsNothing);
    expect(_MockApiAdapter.lastSubmittedPaymentMethod, isNull);

    // Menekan Kirim Pesanan sebelum memilih metode ditolak dengan pesan jelas.
    await tester.tap(find.text('Kirim Pesanan'));
    await tester.pumpAndSettle();
    expect(find.text('Pilih metode pembayaran terlebih dahulu.'), findsOneWidget);
    expect(find.text('Pesanan Berhasil'), findsNothing);
    expect(_MockApiAdapter.lastSubmittedPaymentMethod, isNull);

    // Kembali ke tahap produk menjaga isi keranjang.
    await tester.tap(find.text('Ubah Produk'));
    await tester.pumpAndSettle();
    expect(find.text('Item Pesanan (1)'), findsOneWidget);
    expect(find.text('Pilih Pembayaran'), findsOneWidget);

    // Tunggu snackbar validasi selesai agar tombol bawah dapat ditekan.
    await tester.pump(const Duration(seconds: 5));
    await tester.pumpAndSettle();

    // Masuk kembali ke Tahap 2, pilih Tempo 14 Hari, lalu kirim pesanan.
    await tester.tap(find.text('Pilih Pembayaran'));
    await tester.pumpAndSettle();
    await tester.ensureVisible(find.text('Tempo 14 Hari (Kredit)'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Tempo 14 Hari (Kredit)'));
    await tester.pumpAndSettle();
    expect(find.text('Total (Tempo 14 Hari (Kredit))'), findsOneWidget);

    await tester.tap(find.text('Kirim Pesanan'));
    await tester.pumpAndSettle();
    expect(_MockApiAdapter.lastSubmittedPaymentMethod, 'tempo');
    expect(find.text('Pesanan Berhasil'), findsOneWidget);
    expect(find.text('Metode: Tempo 14 Hari (Kredit)'), findsOneWidget);
  });

  testWidgets('CreateOrderScreen payment step holds at 200% font scale without overflow', (tester) async {
    tester.view.physicalSize = const Size(360, 780);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);

    await tester.pumpWidget(
      _wrapWithProviders(
        CreateOrderScreen(store: sampleStore),
        size: const Size(360, 780),
        textScale: 2.0,
      ),
    );
    await tester.pumpAndSettle();

    await tester.ensureVisible(find.text('Pilih').first);
    await tester.pumpAndSettle();
    await tester.tap(find.text('Pilih').first);
    await tester.pumpAndSettle();
    await tester.ensureVisible(find.text('Tambah ke Order'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Tambah ke Order'));
    await tester.pumpAndSettle();

    await tester.tap(find.text('Pilih Pembayaran'));
    await tester.pumpAndSettle();
    expect(find.text('Pilih Metode Pembayaran'), findsOneWidget);
    expect(find.text('Kirim Pesanan'), findsOneWidget);
  });

  testWidgets('CollectionsScreen filters overdue orders by store and marks bill as paid', (tester) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);

    final ordersFixture = [
      {
        'id': 1,
        'order_number': 'M21-20261214-TEST1',
        'user_id': 2,
        'sales_name': 'Budi Pratama',
        'store_id': 1,
        'store_name': 'Toko Sembako Berkah Malioboro',
        'total_amount': 1040000,
        'order_status': 'approved',
        'created_at': '2026-12-01T03:00:00Z',
        'payment': {
          'id': 1,
          'order_id': 1,
          'payment_method': 'tempo',
          'payment_status': 'overdue',
          'paid_amount': 0,
          'remaining_amount': 1040000,
          'due_date': '2026-12-05',
          'is_overdue': true,
        },
        'items': [
          {
            'id': 1,
            'product_id': 1,
            'product_name': 'Kopi M21 Signature Blend',
            'unit': 'box',
            'quantity': 2,
            'unit_price': 520000,
            'is_discount_requested': false,
            'discount_percentage': 0,
            'discount_amount': 0,
            'subtotal': 1040000,
          },
        ],
      },
      {
        'id': 2,
        'order_number': 'M21-20261214-TEST2',
        'user_id': 2,
        'sales_name': 'Budi Pratama',
        'store_id': 3,
        'store_name': 'Warung Pojok Kaliurang',
        'total_amount': 300000,
        'order_status': 'approved',
        'created_at': '2026-12-02T03:00:00Z',
        'payment': {
          'id': 2,
          'order_id': 2,
          'payment_method': 'tempo',
          'payment_status': 'overdue',
          'due_date': '2026-12-06',
          'is_overdue': true,
        },
        'items': [
          {
            'id': 2,
            'product_id': 2,
            'product_name': 'Teh Celup M21 Melati',
            'unit': 'box',
            'quantity': 1,
            'unit_price': 300000,
            'is_discount_requested': false,
            'discount_percentage': 0,
            'discount_amount': 0,
            'subtotal': 300000,
          },
        ],
      },
      {
        'id': 3,
        'order_number': 'M21-20261214-TEMP1',
        'user_id': 2,
        'sales_name': 'Budi Pratama',
        'store_id': 1,
        'store_name': 'Toko Sembako Berkah Malioboro',
        'total_amount': 140000,
        'order_status': 'approved',
        'created_at': '2026-12-14T03:00:00Z',
        'payment': {
          'id': 3,
          'order_id': 3,
          'payment_method': 'tempo',
          'payment_status': 'pending',
          'due_date': '${DateTime.now().add(const Duration(days: 7)).year.toString().padLeft(4, '0')}-${DateTime.now().add(const Duration(days: 7)).month.toString().padLeft(2, '0')}-${DateTime.now().add(const Duration(days: 7)).day.toString().padLeft(2, '0')}',
          'is_overdue': false,
        },
        'items': [],
      },
    ];

    await tester.pumpWidget(
      _wrapWithProviders(const CollectionsScreen(), size: const Size(390, 844), mockOrders: ordersFixture),
    );
    await tester.pumpAndSettle();

    expect(find.text('Overdue (2)'), findsOneWidget);
    expect(find.text('Tempo Aktif (1)'), findsOneWidget);
    expect(find.text('Lunas (0)'), findsOneWidget);
    expect(find.text('Semua Toko (2)'), findsOneWidget);
    expect(find.text('Toko Sembako Berkah Malioboro (1)'), findsOneWidget);
    expect(find.text('Warung Pojok Kaliurang (1)'), findsOneWidget);
    expect(find.textContaining('#M21-20261214-TEST1'), findsOneWidget);
    expect(find.textContaining('#M21-20261214-TEST2'), findsOneWidget);

    // Filter per toko
    await tester.ensureVisible(find.text('Warung Pojok Kaliurang (1)'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Warung Pojok Kaliurang (1)'));
    await tester.pumpAndSettle();
    expect(find.textContaining('#M21-20261214-TEST2'), findsOneWidget);
    expect(find.textContaining('#M21-20261214-TEST1'), findsNothing);

    // Reset ke semua toko lalu cari berdasarkan nomor nota
    await tester.ensureVisible(find.text('Semua Toko (2)'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Semua Toko (2)'));
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextField), 'TEST1');
    await tester.pumpAndSettle();
    expect(find.textContaining('#M21-20261214-TEST1'), findsOneWidget);
    expect(find.textContaining('#M21-20261214-TEST2'), findsNothing);

    // Expand rincian item lalu cicil Rp 500.000 pada tagihan TEST1 (Rp 1.040.000 -> sisa Rp 540.000)
    await tester.ensureVisible(find.text('Lihat rincian (1 item)'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Lihat rincian (1 item)'));
    await tester.pumpAndSettle();
    expect(find.text('Kopi M21 Signature Blend'), findsOneWidget);

    await tester.ensureVisible(find.text('Bayar / Cicil'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Bayar / Cicil'));
    await tester.pumpAndSettle();

    expect(find.text('Pembayaran & Cicilan'), findsOneWidget);
    await tester.tap(find.text('Cicil Sebagian'));
    await tester.pumpAndSettle();

    final amountField = find.descendant(
      of: find.byType(AlertDialog),
      matching: find.byType(TextField),
    ).first;
    // Simulasi typo kurang satu nol (50.000 dari 1.040.000) -> auto-format, terbilang, & peringatan <10% muncul
    await tester.enterText(amountField, '50000');
    await tester.pumpAndSettle();
    expect(find.text('50.000'), findsOneWidget);
    expect(find.text('Terbilang: Lima puluh ribu rupiah'), findsOneWidget);
    expect(
      find.text('Nominal di bawah 10% sisa tagihan. Pastikan jumlah angka nol sudah benar.'),
      findsOneWidget,
    );

    // Perbaiki ke nominal yang benar (500.000)
    await tester.enterText(amountField, '500000');
    await tester.pumpAndSettle();
    expect(find.text('500.000'), findsOneWidget);
    expect(find.text('Terbilang: Lima ratus ribu rupiah'), findsOneWidget);
    expect(
      find.text('Nominal di bawah 10% sisa tagihan. Pastikan jumlah angka nol sudah benar.'),
      findsNothing,
    );
    expect(find.text('Setoran menunggu verifikasi Admin. Sisa tagihan setelah disetujui: Rp 540.000'), findsOneWidget);

    // Uji dialog konfirmasi tahap 2: Periksa Ulang kembali ke form tanpa menyimpan
    await tester.tap(
      find.descendant(of: find.byType(AlertDialog), matching: find.text('Ajukan Cicilan')),
    );
    await tester.pumpAndSettle();
    expect(find.text('Pastikan Nominal Benar'), findsOneWidget);
    expect(find.text('Lima ratus ribu rupiah'), findsOneWidget);
    await tester.tap(find.text('Periksa Ulang'));
    await tester.pumpAndSettle();
    expect(find.text('Pembayaran & Cicilan'), findsOneWidget);

    // Konfirmasi ajukan cicilan
    await tester.tap(
      find.descendant(of: find.byType(AlertDialog), matching: find.text('Ajukan Cicilan')),
    );
    await tester.pumpAndSettle();
    await tester.tap(find.text('Ya, Ajukan Setoran'));
    await tester.pumpAndSettle();

    // Setelah dicicil Rp 500.000, tagihan masih overdue dengan sisa Rp 540.000
    expect(find.text('Overdue (2)'), findsOneWidget);
    expect(find.text('Lunas (0)'), findsOneWidget);
    expect(find.text('Terbayar: Rp 500.000'), findsOneWidget);
    expect(find.text('Sisa Tagihan'), findsOneWidget);
    expect(find.text('Rp 540.000'), findsOneWidget);

    // Tunggu snackbar cicilan selesai, lalu lunasi sisa Rp 540.000
    await tester.pump(const Duration(seconds: 5));
    await tester.pumpAndSettle();

    await tester.ensureVisible(find.text('Bayar / Cicil'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Bayar / Cicil'));
    await tester.pumpAndSettle();

    expect(find.text('Sisa Tagihan Saat Ini'), findsOneWidget);
    expect(find.text('540.000'), findsOneWidget);
    expect(find.text('Terbilang: Lima ratus empat puluh ribu rupiah'), findsOneWidget);
    expect(find.text('Setoran menunggu verifikasi Admin sebelum piutang berkurang atau berstatus LUNAS.'), findsOneWidget);
    await tester.ensureVisible(find.text('Transfer BRI'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Transfer BRI'));
    await tester.pumpAndSettle();
    expect(find.text('Unggah Bukti Transfer (Wajib)'), findsOneWidget);
    expect(find.text('Wajib melampirkan foto bukti transfer BRI.'), findsOneWidget);
    await tester.tap(find.text('Tunai (Cash)'));
    await tester.pumpAndSettle();
    await tester.tap(
      find.descendant(of: find.byType(AlertDialog), matching: find.text('Ajukan Pelunasan')),
    );
    await tester.pumpAndSettle();
    expect(find.text('Pastikan Nominal Benar'), findsOneWidget);
    await tester.tap(find.text('Ya, Ajukan Setoran'));
    await tester.pumpAndSettle();

    // Hapus filter pencarian agar sisa tagihan terlihat
    await tester.ensureVisible(find.byTooltip('Hapus pencarian'));
    await tester.pumpAndSettle();
    await tester.tap(find.byTooltip('Hapus pencarian'));
    await tester.pumpAndSettle();

    expect(find.text('Overdue (1)'), findsOneWidget);
    expect(find.text('Lunas (1)'), findsOneWidget);
    expect(find.textContaining('#M21-20261214-TEST2'), findsOneWidget);

    // Tunggu snackbar pelunasan pertama selesai sebelum melunasi tagihan kedua
    await tester.pump(const Duration(seconds: 5));
    await tester.pumpAndSettle();

    // Lunasi tagihan kedua
    await tester.ensureVisible(find.text('Bayar / Cicil'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Bayar / Cicil'));
    await tester.pumpAndSettle();
    await tester.tap(
      find.descendant(of: find.byType(AlertDialog), matching: find.text('Ajukan Pelunasan')),
    );
    await tester.pumpAndSettle();
    await tester.tap(find.text('Ya, Ajukan Setoran'));
    await tester.pumpAndSettle();

    expect(find.text('Overdue (0)'), findsOneWidget);
    expect(find.text('Lunas (2)'), findsOneWidget);
    expect(find.text('Tidak Ada Tagihan Overdue'), findsOneWidget);
    expect(find.text('Tidak ada tagihan overdue'), findsOneWidget);

    // Periksa tab Lunas (list virtualisasi: pastikan kedua nota lunas tampil)
    await tester.ensureVisible(find.text('Lunas (2)'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Lunas (2)'));
    await tester.pumpAndSettle();
    expect(find.text('Sudah Lunas'), findsWidgets);
    await tester.scrollUntilVisible(
      find.text('Warung Pojok Kaliurang'),
      250,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.pumpAndSettle();
    expect(find.text('Sudah Lunas'), findsNWidgets(2));
  });

  testWidgets('StoreListScreen shows compact debt strip only for stores with unpaid bills', (tester) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);

    final debtOrders = [
      {
        'id': 10,
        'order_number': 'M21-20261214-OVD1',
        'user_id': 2,
        'sales_name': 'Budi Pratama',
        'store_id': 1,
        'store_name': 'Toko Sembako Berkah Malioboro',
        'total_amount': 1040000,
        'order_status': 'approved',
        'created_at': '2026-12-01T03:00:00Z',
        'payment': {
          'id': 10,
          'order_id': 10,
          'payment_method': 'tempo',
          'payment_status': 'overdue',
          'paid_amount': 500000,
          'remaining_amount': 540000,
          'due_date': '2026-12-05',
          'is_overdue': true,
        },
        'items': [],
      },
      {
        'id': 11,
        'order_number': 'M21-20261218-TMP1',
        'user_id': 2,
        'sales_name': 'Budi Pratama',
        'store_id': 3,
        'store_name': 'Warung Pojok Kaliurang',
        'total_amount': 300000,
        'order_status': 'approved',
        'created_at': '2026-12-18T03:00:00Z',
        'payment': {
          'id': 11,
          'order_id': 11,
          'payment_method': 'tempo',
          'payment_status': 'pending',
          'paid_amount': 0,
          'remaining_amount': 300000,
          'due_date': '${DateTime.now().add(const Duration(days: 7)).year.toString().padLeft(4, '0')}-${DateTime.now().add(const Duration(days: 7)).month.toString().padLeft(2, '0')}-${DateTime.now().add(const Duration(days: 7)).day.toString().padLeft(2, '0')}',
          'is_overdue': false,
        },
        'items': [],
      },
    ];

    await tester.pumpWidget(
      _wrapWithProviders(
        const StoreListScreen(),
        size: const Size(390, 844),
        mockOrders: debtOrders,
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Overdue (1 nota)'), findsOneWidget);
    expect(find.text('Sisa Rp 540.000'), findsOneWidget);
    expect(find.text('Tempo Aktif (1 nota)'), findsOneWidget);
    expect(find.text('Sisa Rp 300.000'), findsOneWidget);

    // Jika semua tagihan sudah lunas, strip hutang tidak tampil.
    await tester.pumpWidget(const SizedBox.shrink());
    await tester.pumpWidget(
      _wrapWithProviders(
        const StoreListScreen(),
        size: const Size(390, 844),
        mockOrders: const [],
      ),
    );
    await tester.pumpAndSettle();
    expect(find.textContaining('Overdue ('), findsNothing);
    expect(find.textContaining('Tempo Aktif ('), findsNothing);
  });

  testWidgets('OrderListScreen shows installment progress on card and guards cancellation for paid orders', (tester) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);

    final futureDue1 = DateTime.now().add(const Duration(days: 5));
    final futureDue2 = DateTime.now().add(const Duration(days: 7));
    final futureDue3 = DateTime.now().add(const Duration(days: 10));
    String fmtDate(DateTime d) =>
        '${d.year.toString().padLeft(4, '0')}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';

    final ordersFixture = [
      {
        'id': 20,
        'order_number': 'M21-20261219-CICIL1',
        'user_id': 2,
        'sales_name': 'Budi Pratama',
        'store_id': 1,
        'store_name': 'Toko Sembako Berkah Malioboro',
        'total_amount': 1040000,
        'order_status': 'approved',
        'created_at': '2026-12-15T03:00:00Z',
        'payment': {
          'id': 20,
          'order_id': 20,
          'payment_method': 'tempo',
          'payment_status': 'pending',
          'paid_amount': 500000,
          'remaining_amount': 540000,
          'due_date': fmtDate(futureDue1),
          'is_overdue': false,
        },
        'items': [],
      },
      {
        'id': 21,
        'order_number': 'M21-20261219-PAID1',
        'user_id': 2,
        'sales_name': 'Budi Pratama',
        'store_id': 3,
        'store_name': 'Warung Pojok Kaliurang',
        'total_amount': 300000,
        'order_status': 'approved',
        'created_at': '2026-12-16T03:00:00Z',
        'payment': {
          'id': 21,
          'order_id': 21,
          'payment_method': 'tempo',
          'payment_status': 'paid',
          'paid_amount': 300000,
          'remaining_amount': 0,
          'due_date': fmtDate(futureDue2),
          'is_overdue': false,
        },
        'items': [],
      },
      {
        'id': 22,
        'order_number': 'M21-20261219-UNPAID1',
        'user_id': 2,
        'sales_name': 'Budi Pratama',
        'store_id': 1,
        'store_name': 'Toko Sembako Berkah Malioboro',
        'total_amount': 140000,
        'order_status': 'approved',
        'created_at': '2026-12-19T03:00:00Z',
        'payment': {
          'id': 22,
          'order_id': 22,
          'payment_method': 'tempo',
          'payment_status': 'pending',
          'paid_amount': 0,
          'remaining_amount': 140000,
          'due_date': fmtDate(futureDue3),
          'is_overdue': false,
        },
        'items': [],
      },
    ];

    await tester.pumpWidget(
      _wrapWithProviders(
        const OrderListScreen(),
        size: const Size(390, 844),
        mockOrders: ordersFixture,
      ),
    );
    await tester.pumpAndSettle();

    // Sebelum kartu dibuka: status CICILAN, nominal dicicil & sisa, serta badge LUNAS langsung terlihat.
    expect(find.text('CICILAN'), findsOneWidget);
    expect(find.text('Dicicil Rp 500.000'), findsOneWidget);
    expect(find.text('Sisa Rp 540.000'), findsOneWidget);
    expect(find.text('LUNAS'), findsOneWidget);

    // Buka kartu cicilan: status pembayaran jelas dan tombol Batalkan Pesanan disembunyikan.
    await tester.tap(find.text('#M21-20261219-CICIL1'));
    await tester.pumpAndSettle();
    expect(find.text('Status Pembayaran: Cicilan (Belum Lunas)'), findsOneWidget);
    expect(
      find.text('Pesanan yang sudah dibayar atau dicicil tidak dapat dibatalkan.'),
      findsOneWidget,
    );
    expect(find.text('Batalkan Pesanan'), findsNothing);

    // Buka kartu yang belum dibayar sama sekali: tombol Batalkan Pesanan tetap tersedia.
    await tester.scrollUntilVisible(
      find.text('#M21-20261219-UNPAID1'),
      200,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.pumpAndSettle();
    await tester.tap(find.text('#M21-20261219-UNPAID1'));
    await tester.pumpAndSettle();
    expect(find.text('Status Pembayaran: Belum Lunas (Tempo)'), findsOneWidget);
    expect(find.text('Batalkan Pesanan'), findsOneWidget);

    // Pastikan tetap tanpa overflow di skala teks 200%.
    await tester.pumpWidget(const SizedBox.shrink());
    await tester.pumpWidget(
      _wrapWithProviders(
        const OrderListScreen(),
        size: const Size(360, 780),
        textScale: 2.0,
        mockOrders: ordersFixture,
      ),
    );
    await tester.pumpAndSettle();
    await tester.scrollUntilVisible(
      find.text('Dicicil Rp 500.000'),
      200,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.pumpAndSettle();
    expect(find.text('Dicicil Rp 500.000'), findsOneWidget);
  });

  testWidgets('SalesHomeScreen jumps from store debt strip directly to filtered Tagihan and shows clean Profil', (tester) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);

    await tester.pumpWidget(_wrapWithProviders(const SalesHomeScreen(), size: const Size(390, 844)));
    await tester.pumpAndSettle();

    // Filter Ada Tagihan pada tab Toko menampilkan hanya toko yang memiliki hutang.
    await tester.tap(find.text('Ada Tagihan (1)'));
    await tester.pumpAndSettle();
    expect(find.text('Toko Sembako Berkah Malioboro'), findsOneWidget);
    expect(find.text('Warung Pojok Kaliurang'), findsNothing);

    // Mengetuk strip Overdue pada kartu toko langsung melompat ke tab Tagihan terfilter toko tersebut.
    await tester.ensureVisible(find.text('Overdue (1 nota)'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Overdue (1 nota)'));
    await tester.pumpAndSettle();
    expect(find.text('Penagihan & Jatuh Tempo'), findsOneWidget);
    expect(find.textContaining('#M21-20261214-TEST1'), findsOneWidget);

    // Tab Profil bebas istilah teknis dan menampilkan ringkasan sales.
    await tester.tap(find.text('Profil'));
    await tester.pumpAndSettle();
    expect(find.text('Profil Sales'), findsOneWidget);
    expect(find.text('Aktif & Terhubung'), findsOneWidget);
    expect(find.textContaining('Token Sanctum'), findsNothing);
  });

  testWidgets('ThemeToggleButton and Profil switch toggle Light/Dark mode cleanly and persist', (tester) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    SharedPreferences.setMockInitialValues({});
    AppColors.setDarkMode(false);
    addTearDown(() {
      AppColors.setDarkMode(false);
      tester.view.resetPhysicalSize();
    });

    final themeProvider = ThemeProvider();
    await tester.pumpWidget(
      _wrapWithProviders(
        const LoginScreen(),
        size: const Size(390, 844),
        themeProvider: themeProvider,
      ),
    );
    await tester.pumpAndSettle();

    expect(themeProvider.isDarkMode, isFalse);
    expect(AppColors.isDarkMode, isFalse);
    expect(find.byTooltip('Ganti ke Tema Gelap'), findsOneWidget);

    await tester.tap(find.byTooltip('Ganti ke Tema Gelap'));
    await tester.pumpAndSettle();

    expect(themeProvider.isDarkMode, isTrue);
    expect(AppColors.isDarkMode, isTrue);
    expect(find.byTooltip('Ganti ke Tema Terang'), findsOneWidget);

    final prefs = await SharedPreferences.getInstance();
    expect(prefs.getString('m21_theme_mode'), 'dark');

    // Render SalesHomeScreen dalam Dark Mode pada 200% text scale tanpa overflow.
    await tester.pumpWidget(const SizedBox.shrink());
    await tester.pumpWidget(
      _wrapWithProviders(
        const SalesHomeScreen(),
        size: const Size(390, 844),
        textScale: 2.0,
        themeProvider: themeProvider,
      ),
    );
    await tester.pumpAndSettle();
    expect(find.byTooltip('Ganti ke Tema Terang'), findsOneWidget);

    // Cek switch Tema Tampilan pada tab Profil dan kembali ke tema terang.
    await tester.pumpWidget(const SizedBox.shrink());
    await tester.pumpWidget(
      _wrapWithProviders(
        const SalesHomeScreen(),
        size: const Size(390, 844),
        themeProvider: themeProvider,
      ),
    );
    await tester.pumpAndSettle();
    await tester.tap(find.text('Profil'));
    await tester.pumpAndSettle();
    expect(find.text('Tema Tampilan'), findsOneWidget);
    expect(find.text('Mode Gelap aktif'), findsOneWidget);

    await tester.tap(find.byType(Switch));
    await tester.pumpAndSettle();
    expect(themeProvider.isDarkMode, isFalse);
    expect(AppColors.isDarkMode, isFalse);
    expect(find.text('Mode Terang aktif'), findsOneWidget);
    expect(prefs.getString('m21_theme_mode'), 'light');
  });

  testWidgets('CreateOrderScreen handles Box-only imported products and SKU search safely', (tester) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);

    final boxOnlyProducts = [
      {
        'id': 10,
        'product_name': 'JOOYNORI RUMPUT LAUT ORIGINAL_5X13_4GR',
        'description': 'Kode: JGJ-JRLO | Principle: JOOY NORI RUMPUT LAUT | Kategori: FOOD',
        'price_pcs': 0,
        'price_pack': 0,
        'price_box': 105000,
        'is_active': true,
      },
      {
        'id': 11,
        'product_name': 'MR. PANDA KACANG_500',
        'description': 'Kode: JGJ-MRPK500 | Principle: CV. BINTANG WALLET | Kategori: FOOD',
        'price_pcs': 0,
        'price_pack': 0,
        'price_box': 43500,
        'is_active': true,
      },
    ];

    await tester.pumpWidget(
      _wrapWithProviders(
        CreateOrderScreen(store: sampleStore),
        size: const Size(390, 844),
        mockProducts: boxOnlyProducts,
      ),
    );
    await tester.pumpAndSettle();

    // Pencarian berdasarkan kode SKU di deskripsi bekerja
    await tester.enterText(find.byType(TextField).first, 'JGJ-JRLO');
    await tester.pumpAndSettle();
    expect(find.text('JOOYNORI RUMPUT LAUT ORIGINAL_5X13_4GR'), findsOneWidget);
    expect(find.text('MR. PANDA KACANG_500'), findsNothing);
    expect(find.text('Pack'), findsNothing);
    expect(find.text('Box'), findsOneWidget);

    // Dialog tambah produk otomatis memilih BOX dan tidak menawarkan PACK Rp 0
    await tester.tap(find.text('Pilih'));
    await tester.pumpAndSettle();
    expect(find.text('BOX'), findsOneWidget);
    expect(find.text('PACK'), findsNothing);
    expect(find.text('Harga per BOX: Rp 105.000'), findsOneWidget);
  });

  test('CurrencyFormatter formats thousands and Indonesian terbilang accurately', () {
    expect(CurrencyFormatter.formatDigits(50000), '50.000');
    expect(CurrencyFormatter.formatDigits(500000), '500.000');
    expect(CurrencyFormatter.formatDigits(1040000), '1.040.000');
    expect(CurrencyFormatter.toIndonesianWords(0), 'Nol rupiah');
    expect(CurrencyFormatter.toIndonesianWords(100), 'Seratus rupiah');
    expect(CurrencyFormatter.toIndonesianWords(1000), 'Seribu rupiah');
    expect(CurrencyFormatter.toIndonesianWords(11000), 'Sebelas ribu rupiah');
    expect(CurrencyFormatter.toIndonesianWords(50000), 'Lima puluh ribu rupiah');
    expect(CurrencyFormatter.toIndonesianWords(500000), 'Lima ratus ribu rupiah');
    expect(CurrencyFormatter.toIndonesianWords(540000), 'Lima ratus empat puluh ribu rupiah');
    expect(CurrencyFormatter.toIndonesianWords(1040000), 'Satu juta empat puluh ribu rupiah');
  });

  test('ApiEndpoints.originFor handles HTTPS cloud domains and local LAN IPs cleanly', () {
    expect(ApiEndpoints.originFor('https://m21-sales-trial.onrender.com/'), 'https://m21-sales-trial.onrender.com');
    expect(ApiEndpoints.originFor('https://m21-sales-trial.onrender.com/admin'), 'https://m21-sales-trial.onrender.com');
    expect(ApiEndpoints.originFor('m21-sales-trial.onrender.com'), 'https://m21-sales-trial.onrender.com');
    expect(ApiEndpoints.originFor('192.168.1.9'), 'http://192.168.1.9:8000');
    expect(ApiEndpoints.originFor('127.0.0.1:8000'), 'http://127.0.0.1:8000');
  });

  test('TokenStorage migrates legacy SharedPreferences token into secure storage and removes plaintext copy', () async {
    SharedPreferences.setMockInitialValues({'auth_token': 'legacy-secret-token-123'});
    FlutterSecureStorage.setMockInitialValues({});

    final token = await TokenStorage.readToken();
    expect(token, 'legacy-secret-token-123');

    final prefs = await SharedPreferences.getInstance();
    expect(prefs.getString('auth_token'), isNull);

    await TokenStorage.deleteToken();
    expect(await TokenStorage.readToken(), isNull);
  });

  testWidgets('ReturnListScreen & CreateReturnScreen render cleanly at 360px and 200% text scale and submit return', (tester) async {
    tester.view.physicalSize = const Size(360, 800);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);

    // 1. ReturnListScreen renders cleanly at 200% font scale
    await tester.pumpWidget(
      _wrapWithProviders(
        const ReturnListScreen(),
        size: const Size(360, 800),
        textScale: 2.0,
      ),
    );
    await tester.pumpAndSettle();
    expect(find.text('Riwayat Retur'), findsOneWidget);
    expect(find.text('#RET-20261228-DEMO1'), findsOneWidget);
    expect(find.text('Retur Kiriman'), findsOneWidget);

    // 2. CreateReturnScreen submits Retur Kiriman smoothly
    final sampleOrder = OrderModel.fromJson(_MockApiAdapter._defaultOrders().first);
    _MockApiAdapter.lastSubmittedReturn = null;

    await tester.pumpWidget(const SizedBox.shrink());
    await tester.pumpWidget(
      _wrapWithProviders(
        CreateReturnScreen(order: sampleOrder, initialReturnType: 'delivery'),
        size: const Size(360, 800),
        textScale: 1.0,
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Ajukan Retur'), findsWidgets);

    // Scroll ke tombol + stepper lalu naikkan qty retur item pertama menjadi 1
    await tester.scrollUntilVisible(
      find.byIcon(Icons.add_rounded).first,
      200,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.pumpAndSettle();
    expect(find.text('Kopi M21 Signature Blend'), findsOneWidget);

    await tester.tap(find.byIcon(Icons.add_rounded).first);
    await tester.pumpAndSettle();

    // Scroll ke alasan preset lalu pilih
    final reasonChip = find.text('Barang rusak / kemasan bocor saat pengiriman');
    await tester.scrollUntilVisible(
      reasonChip,
      200,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.pumpAndSettle();
    await tester.tap(reasonChip);
    await tester.pumpAndSettle();

    // Klik Ajukan Retur -> konfirmasi dialog -> kirim
    await tester.tap(find.widgetWithText(ElevatedButton, 'Ajukan Retur'));
    await tester.pumpAndSettle();
    expect(find.text('Konfirmasi Pengajuan Retur'), findsOneWidget);

    await tester.tap(find.text('Kirim Pengajuan'));
    await tester.pumpAndSettle();

    expect(_MockApiAdapter.lastSubmittedReturn, isNotNull);
    expect(_MockApiAdapter.lastSubmittedReturn!['return_type'], 'delivery');
    expect(_MockApiAdapter.lastSubmittedReturn!['resolution'], 'deduct_bill');
    expect(_MockApiAdapter.lastSubmittedReturn!['order_id'], 1);

    // 3. Paid order exposes Tukar Barang, Refund Tunai & Refund Transfer (no Potong Tagihan)
    final paidOrder = OrderModel.fromJson({
      ..._MockApiAdapter._defaultOrders().first,
      'payment': {
        'id': 1,
        'order_id': 1,
        'payment_method': 'cash',
        'payment_status': 'paid',
        'paid_amount': 520000,
        'remaining_amount': 0,
        'is_overdue': false,
      },
    });
    await tester.pumpWidget(const SizedBox.shrink());
    await tester.pumpWidget(
      _wrapWithProviders(
        CreateReturnScreen(order: paidOrder, initialReturnType: 'delivery'),
        size: const Size(360, 800),
        textScale: 1.0,
      ),
    );
    await tester.pumpAndSettle();
    expect(find.text('Tukar Barang'), findsOneWidget);
    expect(find.text('Refund Tunai'), findsOneWidget);
    expect(find.text('Refund Transfer'), findsOneWidget);
    expect(find.text('Potong Tagihan'), findsNothing);
  });

  testWidgets('StoreProductHistorySheet and CreateOrderScreen Pernah Dibeli work cleanly at 360px and 200% font scale', (tester) async {
    // 1. Buka bottom sheet Riwayat dari StoreListScreen pada 360px & 200% text scale
    tester.view.physicalSize = const Size(360, 780);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);

    await tester.pumpWidget(
      _wrapWithProviders(
        const StoreListScreen(),
        size: const Size(360, 780),
        textScale: 2.0,
      ),
    );
    await tester.pumpAndSettle();

    await tester.scrollUntilVisible(
      find.text('Riwayat'),
      150,
      scrollable: find.byType(Scrollable).at(1),
    );
    await tester.pumpAndSettle();
    await tester.tap(find.text('Riwayat').first);
    await tester.pumpAndSettle();

    expect(find.text('Riwayat Produk Pernah Dibeli'), findsOneWidget);
    expect(find.text('Kopi M21 Signature Blend'), findsOneWidget);
    expect(find.text('Biskuit Lama M21'), findsOneWidget);
    expect(find.text('Nonaktif'), findsOneWidget);

    // Filter 30 Hari menyaring produk lama
    await tester.tap(find.text('30 Hari'));
    await tester.pumpAndSettle();
    expect(find.text('Kopi M21 Signature Blend'), findsOneWidget);
    expect(find.text('Biskuit Lama M21'), findsNothing);

    await tester.tap(find.byTooltip('Tutup'));
    await tester.pumpAndSettle();

    // 2. CreateOrderScreen menampilkan tab Pernah Dibeli & tombol Pesan Lagi dengan pre-select unit & qty
    tester.view.physicalSize = const Size(390, 844);
    await tester.pumpWidget(const SizedBox.shrink());
    await tester.pumpWidget(
      _wrapWithProviders(
        CreateOrderScreen(store: sampleStore),
        size: const Size(390, 844),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Pernah Dibeli (2)'), findsOneWidget);
    await tester.tap(find.text('Pernah Dibeli (2)'));
    await tester.pumpAndSettle();

    expect(find.text('Produk Pernah Dibeli Toko Ini'), findsOneWidget);
    expect(find.text('Kopi M21 Signature Blend'), findsOneWidget);
    expect(find.text('Biskuit Lama M21'), findsOneWidget);
    expect(find.text('Pesan Lagi'), findsOneWidget); // hanya untuk produk aktif
    expect(find.text('Produk tidak lagi tersedia di katalog aktif'), findsOneWidget);

    await tester.ensureVisible(find.text('Pesan Lagi'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Pesan Lagi'));
    await tester.pumpAndSettle();

    // Dialog otomatis terisi unit BOX & qty 2 (pembelian terakhir) dengan harga katalog aktif
    expect(find.textContaining('Harga per BOX: Rp 520.000'), findsOneWidget);
    expect(find.text('2'), findsOneWidget);
    await tester.tap(find.text('Tambah ke Order'));
    await tester.pumpAndSettle();

    expect(find.text('Item Pesanan (1)'), findsOneWidget);
    expect(find.textContaining('2 box x Rp 520.000'), findsOneWidget);
  });

  testWidgets('Smart SPK recommendations render in StoreProductHistorySheet and CreateOrderScreen with 1-tap Tawarkan', (tester) async {
    // 1. Tab Rekomendasi pada StoreProductHistorySheet di 360px & 200% font scale
    tester.view.physicalSize = const Size(360, 780);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);

    await tester.pumpWidget(
      _wrapWithProviders(
        const StoreListScreen(),
        size: const Size(360, 780),
        textScale: 2.0,
      ),
    );
    await tester.pumpAndSettle();

    await tester.scrollUntilVisible(
      find.text('Riwayat'),
      150,
      scrollable: find.byType(Scrollable).at(1),
    );
    await tester.pumpAndSettle();
    await tester.tap(find.text('Riwayat').first);
    await tester.pumpAndSettle();

    await tester.tap(find.text('Rekomendasi'));
    await tester.pumpAndSettle();

    expect(find.text('Rekomendasi Penawaran Cerdas'), findsOneWidget);
    expect(find.text('Restock Rutin'), findsOneWidget);
    expect(find.text('Skor 89'), findsOneWidget);

    await tester.tap(find.byTooltip('Tutup'));
    await tester.pumpAndSettle();

    // 2. Tab Rekomendasi di CreateOrderScreen + aksi 1-tap Tawarkan -> pre-fill PACK qty 1
    tester.view.physicalSize = const Size(390, 844);
    await tester.pumpWidget(const SizedBox.shrink());
    await tester.pumpWidget(
      _wrapWithProviders(
        CreateOrderScreen(store: sampleStore),
        size: const Size(390, 844),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Rekomendasi (2)'), findsOneWidget);
    await tester.tap(find.text('Rekomendasi (2)'));
    await tester.pumpAndSettle();

    expect(find.text('Rekomendasi Penawaran Cerdas'), findsOneWidget);
    expect(find.text('Restock Rutin'), findsOneWidget);
    expect(find.text('Tawaran Baru'), findsOneWidget);
    expect(find.text('Restock'), findsOneWidget);
    expect(find.text('Tawarkan'), findsOneWidget);

    await tester.ensureVisible(find.text('Tawarkan'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Tawarkan'));
    await tester.pumpAndSettle();

    expect(find.textContaining('Harga per PACK: Rp 80.000'), findsOneWidget);
    await tester.tap(find.text('Tambah ke Order'));
    await tester.pumpAndSettle();

    expect(find.text('Item Pesanan (1)'), findsOneWidget);
    expect(find.textContaining('1 pack x Rp 80.000'), findsOneWidget);
  });

  testWidgets('StoreListScreen shows only scheduled stores today and pulls off-schedule outlet via Deviasi', (tester) async {
    tester.view.physicalSize = const Size(360, 780);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);

    final mockStores = [
      {
        'id': 10,
        'user_id': 2,
        'store_code': 'JOG-001',
        'sales_name': 'Budi Pratama',
        'store_name': 'Toko Jadwal Selasa',
        'owner_name': 'Toko Jadwal Selasa',
        'phone_number': '',
        'address': 'Jl. Malioboro 1',
        'district': 'GONDOKUSUMAN',
        'latitude': -7.7892,
        'longitude': 110.3910,
        'has_coordinates': true,
        'visit_schedule': 'SELASA 13',
        'is_scheduled_today': true,
        'is_my_store': true,
      },
      {
        'id': 11,
        'user_id': 2,
        'store_code': 'JOG-002',
        'sales_name': 'Budi Pratama',
        'store_name': 'Toko Luar Jadwal Jumat',
        'owner_name': 'Toko Luar Jadwal Jumat',
        'phone_number': '',
        'address': 'Jl. Kaliurang 5',
        'district': 'DEPOK',
        'latitude': -7.7500,
        'longitude': 110.3800,
        'has_coordinates': true,
        'visit_schedule': 'JUMAT 24',
        'is_scheduled_today': false,
        'is_my_store': true,
      },
      {
        'id': 12,
        'user_id': 2,
        'store_code': 'JOG-003',
        'sales_name': 'Budi Pratama',
        'store_name': 'Toko Tanpa Koordinat',
        'owner_name': 'Toko Tanpa Koordinat',
        'phone_number': '',
        'address': 'Jl. Magelang 2',
        'district': 'MLATI',
        'latitude': null,
        'longitude': null,
        'has_coordinates': false,
        'visit_schedule': 'SELASA 13',
        'is_scheduled_today': true,
        'is_my_store': true,
      },
    ];

    await tester.pumpWidget(
      _wrapWithProviders(
        const StoreListScreen(),
        size: const Size(360, 780),
        textScale: 1.0,
        mockStores: mockStores,
        scheduleMeta: {
          'date': '2026-12-29',
          'day_label': 'Selasa',
          'week_of_month': 5,
          'cycle': '13',
          'schedule_code': 'SELASA 13',
          'is_sunday': false,
        },
      ),
    );
    await tester.pumpAndSettle();

    // Hanya 2 toko terjadwal hari ini tampil; toko JUMAT 24 disembunyikan
    expect(find.text('Jadwal (2)'), findsOneWidget);
    expect(find.text('Jadwal Hari Ini: SELASA 13'), findsOneWidget);
    expect(find.text('Toko Jadwal Selasa'), findsOneWidget);
    expect(find.text('Toko Tanpa Koordinat'), findsOneWidget);
    expect(find.text('Koordinat belum diatur'), findsOneWidget);
    expect(find.text('Toko Luar Jadwal Jumat'), findsNothing);

    // Buka Deviasi -> tarik Toko Luar Jadwal Jumat
    await tester.tap(find.text('Deviasi'));
    await tester.pumpAndSettle();

    expect(find.text('Deviasi Kunjungan'), findsOneWidget);
    expect(find.text('Toko Luar Jadwal Jumat'), findsOneWidget);
    await tester.tap(find.text('Tarik Deviasi'));
    await tester.pumpAndSettle();

    // Sekarang muncul di daftar kunjungan hari ini dengan label Deviasi
    expect(find.text('Jadwal (3)'), findsOneWidget);
    expect(find.text('Toko Luar Jadwal Jumat'), findsOneWidget);
    expect(find.text('Deviasi'), findsWidgets);
  });

  testWidgets('MapLocationPickerScreen search finds place and moves pin safely at 360px and 200% font scale', (tester) async {
    tester.view.physicalSize = const Size(360, 780);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);

    // 1. Direct coordinate paste works offline without hitting network
    final direct = await MapLocationPickerScreen.searchLocations('-7.7892845, 110.3910442');
    expect(direct, hasLength(1));
    expect(direct.first.latitude, closeTo(-7.7892845, 1e-6));
    expect(direct.first.longitude, closeTo(110.3910442, 1e-6));

    // 2. Search menu renders cleanly and updates pin + address when selecting a result
    await tester.pumpWidget(
      _wrapWithProviders(
        MapLocationPickerScreen(
          initialLatitude: -7.7956,
          initialLongitude: 110.3695,
          tileProvider: _OfflineTestTileProvider(),
          reverseGeocode: (lat, lon) async => lat < -7.78
              ? 'Pasar Beringharjo, Jl. Margo Mulyo, Yogyakarta'
              : 'Jl. Kaliurang KM 5, Sleman, DIY',
          placeSearch: (query) async => [
            const MapSearchResult(
              title: 'Pasar Beringharjo',
              subtitle: 'Pasar Beringharjo, Jl. Margo Mulyo, Yogyakarta',
              latitude: -7.7988,
              longitude: 110.3659,
            ),
          ],
        ),
        size: const Size(360, 780),
        textScale: 2.0,
      ),
    );
    await tester.pumpAndSettle();

    await tester.enterText(find.byType(TextField), 'Beringharjo');
    await tester.testTextInput.receiveAction(TextInputAction.search);
    await tester.pumpAndSettle();

    expect(find.text('Pasar Beringharjo'), findsOneWidget);
    await tester.tap(find.text('Pasar Beringharjo'));
    await tester.pumpAndSettle();

    expect(find.text('-7.798800, 110.365900'), findsOneWidget);
    expect(find.text('Pasar Beringharjo, Jl. Margo Mulyo, Yogyakarta'), findsOneWidget);
  });

  testWidgets('OrderListScreen displays PO value accumulation and filters by execution date', (tester) async {
    tester.view.physicalSize = const Size(360, 780);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);

    final now = DateTime.now();
    final yesterday = now.subtract(const Duration(days: 1));
    final mockOrders = [
      {
        'id': 201,
        'order_number': 'M21-TODAY-01',
        'user_id': 2,
        'store_id': 1,
        'store_name': 'Toko Hari Ini',
        'total_amount': 500000,
        'order_status': 'approved',
        'created_at': now.toUtc().toIso8601String(),
        'payment': {
          'id': 201,
          'order_id': 201,
          'payment_method': 'cash',
          'payment_status': 'paid',
          'paid_amount': 500000,
        },
        'items': [],
      },
      {
        'id': 202,
        'order_number': 'M21-TODAY-CANC',
        'user_id': 2,
        'store_id': 1,
        'store_name': 'Toko Batal Hari Ini',
        'total_amount': 250000,
        'order_status': 'cancelled',
        'created_at': now.toUtc().toIso8601String(),
        'payment': {
          'id': 202,
          'order_id': 202,
          'payment_method': 'cash',
          'payment_status': 'pending',
          'paid_amount': 0,
        },
        'items': [],
      },
      {
        'id': 203,
        'order_number': 'M21-YEST-01',
        'user_id': 2,
        'store_id': 1,
        'store_name': 'Toko Kemarin',
        'total_amount': 1200000,
        'order_status': 'approved',
        'created_at': yesterday.toUtc().toIso8601String(),
        'payment': {
          'id': 203,
          'order_id': 203,
          'payment_method': 'cash',
          'payment_status': 'paid',
          'paid_amount': 1200000,
        },
        'items': [],
      },
    ];

    await tester.pumpWidget(
      _wrapWithProviders(
        const OrderListScreen(),
        size: const Size(360, 780),
        textScale: 1.0,
        mockOrders: mockOrders,
      ),
    );
    await tester.pumpAndSettle();

    // Default menampilkan PO Hari Ini = Rp 500.000 (batal dikecualikan) + total semua periode Rp 1.700.000
    expect(find.textContaining('Akumulasi Value PO Hari Ini'), findsOneWidget);
    expect(find.text('Rp 500.000'), findsWidgets);
    expect(find.textContaining('Rp 1.700.000'), findsOneWidget);

    // Filter Kemarin -> hanya menampilkan transaksi kemarin & value PO Rp 1.200.000
    await tester.tap(find.text('Kemarin'));
    await tester.pumpAndSettle();

    expect(find.textContaining('Akumulasi Value PO ('), findsOneWidget);
    expect(find.text('Toko Kemarin'), findsOneWidget);
    expect(find.text('Toko Hari Ini'), findsNothing);
    expect(find.text('Rp 1.200.000'), findsWidgets);
  });

  testWidgets('StoreListScreen highlights already checked-in stores today and filters Belum / Sudah Check-in', (tester) async {
    tester.view.physicalSize = const Size(360, 780);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);

    final mockStores = [
      {
        'id': 31,
        'user_id': 2,
        'store_code': 'JOG-010',
        'sales_name': 'Andriana',
        'store_name': 'Toko Sudah Dikunjungi',
        'owner_name': 'Toko Sudah Dikunjungi',
        'phone_number': '',
        'address': 'Jl. Malioboro 10',
        'district': 'DANUREJAN',
        'latitude': -7.7928,
        'longitude': 110.3658,
        'has_coordinates': true,
        'visit_schedule': 'SELASA 13',
        'is_scheduled_today': true,
        'checked_in_today': true,
        'today_visit_count': 1,
        'last_checkin_today_at': DateTime.now().toUtc().toIso8601String(),
        'is_my_store': true,
      },
      {
        'id': 32,
        'user_id': 2,
        'store_code': 'JOG-011',
        'sales_name': 'Andriana',
        'store_name': 'Toko Belum Dikunjungi',
        'owner_name': 'Toko Belum Dikunjungi',
        'phone_number': '',
        'address': 'Jl. Solo 11',
        'district': 'DEPOK',
        'latitude': -7.7820,
        'longitude': 110.4050,
        'has_coordinates': true,
        'visit_schedule': 'SELASA 13',
        'is_scheduled_today': true,
        'checked_in_today': false,
        'today_visit_count': 0,
        'last_checkin_today_at': null,
        'is_my_store': true,
      },
    ];

    await tester.pumpWidget(
      _wrapWithProviders(
        const StoreListScreen(),
        size: const Size(360, 780),
        textScale: 1.0,
        mockStores: mockStores,
        scheduleMeta: {
          'date': '2026-12-29',
          'day_label': 'Selasa',
          'week_of_month': 5,
          'cycle': '13',
          'schedule_code': 'SELASA 13',
          'is_sunday': false,
        },
      ),
    );
    await tester.pumpAndSettle();

    expect(find.textContaining('1 sudah check-in'), findsOneWidget);
    expect(find.textContaining('Sudah Check-in ·'), findsOneWidget);
    expect(find.text('Check-in Ulang'), findsOneWidget);

    // Filter Belum (1)
    await tester.tap(find.text('Belum (1)'));
    await tester.pumpAndSettle();
    expect(find.text('Toko Belum Dikunjungi'), findsOneWidget);
    expect(find.text('Check-in Kunjungan'), findsOneWidget);
    expect(find.text('Toko Sudah Dikunjungi'), findsNothing);

    // Filter Sudah Check-in (1)
    await tester.tap(find.text('Sudah Check-in (1)'));
    await tester.pumpAndSettle();
    expect(find.text('Toko Sudah Dikunjungi'), findsOneWidget);
    expect(find.text('Toko Belum Dikunjungi'), findsNothing);
  });

  testWidgets('CreateOrderScreen sends optional order notes from payment step and OrderListScreen displays them', (tester) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);
    _MockApiAdapter.lastSubmittedNotes = null;

    await tester.pumpWidget(
      _wrapWithProviders(CreateOrderScreen(store: sampleStore), size: const Size(390, 844)),
    );
    await tester.pumpAndSettle();

    // Tambah 1 produk ke keranjang lalu lanjut ke langkah pembayaran
    await tester.tap(find.text('Pilih').first);
    await tester.pumpAndSettle();
    await tester.tap(find.text('Tambah ke Order'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Pilih Pembayaran'));
    await tester.pumpAndSettle();

    // Pilih metode Cash
    await tester.scrollUntilVisible(
      find.text('Cash (Tunai Langsung)'),
      200,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.pumpAndSettle();
    await tester.tap(find.text('Cash (Tunai Langsung)'));
    await tester.pumpAndSettle();

    // Scroll ke kolom Catatan untuk Admin, ketuk preset & tambah teks
    final preset = find.text('Toko tutup siang');
    await tester.scrollUntilVisible(
      preset,
      200,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.pumpAndSettle();
    await tester.tap(preset);
    await tester.pumpAndSettle();

    await tester.tap(find.text('Kirim Pesanan'));
    await tester.pumpAndSettle();

    expect(_MockApiAdapter.lastSubmittedNotes, 'Toko tutup siang');
    expect(find.text('Catatan: Toko tutup siang'), findsOneWidget);

    // Pastikan OrderListScreen menampilkan catatan pada kartu yang dibuka
    await tester.pumpWidget(const SizedBox.shrink());
    await tester.pumpWidget(
      _wrapWithProviders(
        const OrderListScreen(),
        size: const Size(360, 780),
        mockOrders: [
          {
            'id': 301,
            'order_number': 'M21-NOTE-01',
            'user_id': 2,
            'store_id': 1,
            'store_name': 'Toko Note',
            'total_amount': 140000,
            'order_status': 'approved',
            'notes': 'Toko tutup jam 14.00',
            'created_at': DateTime.now().toUtc().toIso8601String(),
            'payment': {
              'id': 301,
              'order_id': 301,
              'payment_method': 'cash',
              'payment_status': 'paid',
              'paid_amount': 140000,
            },
            'items': [],
          },
        ],
      ),
    );
    await tester.pumpAndSettle();
    await tester.tap(find.text('#M21-NOTE-01'));
    await tester.pumpAndSettle();
    expect(find.text('Catatan:'), findsOneWidget);
    expect(find.text('Toko tutup jam 14.00'), findsOneWidget);
  });

  testWidgets('SalesTimelineScreen manages shift lifecycle at 360px & 200% text scale', (tester) async {
    const viewport = Size(360, 780);
    tester.view.physicalSize = viewport;
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);

    await tester.pumpWidget(
      _wrapWithProviders(
        const SalesTimelineScreen(),
        size: viewport,
        textScale: 2.0,
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Linimasa Perjalanan'), findsOneWidget);
    expect(find.text('Belum Dimulai'), findsOneWidget);
    final startBtn = find.text('Mulai Perjalanan');
    await tester.scrollUntilVisible(
      startBtn,
      200,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.ensureVisible(startBtn);
    await tester.pumpAndSettle();
    await tester.tap(startBtn);
    await tester.pumpAndSettle();

    // Scroll kembali ke atas agar kartu status Perjalanan Aktif terlihat
    await tester.drag(find.byType(Scrollable).first, const Offset(0, 600));
    await tester.pumpAndSettle();
    expect(find.text('Perjalanan Aktif'), findsOneWidget);

    final pingBtn = find.text('Catat Posisi');
    await tester.scrollUntilVisible(
      pingBtn,
      150,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.ensureVisible(pingBtn);
    await tester.pumpAndSettle();
    expect(pingBtn, findsOneWidget);
    expect(find.text('Akhiri Perjalanan'), findsOneWidget);

    await tester.tap(pingBtn);
    await tester.pumpAndSettle();

    final pingFinder = find.text('Catat Posisi Manual');
    await tester.scrollUntilVisible(
      pingFinder,
      180,
      scrollable: find.byType(Scrollable).first,
    );
    expect(pingFinder, findsOneWidget);
  });

  testWidgets('HTTP 401 on protected endpoint auto-logs out and shows Indonesian notice on LoginScreen', (tester) async {
    const viewport = Size(360, 780);
    tester.view.physicalSize = viewport;
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);

    late AuthProvider authProvider;
    var forcedLogoutCalled = false;
    DioException? caught;
    String? tokenAfter401;

    await tester.runAsync(() async {
      await TokenStorage.writeToken('stale-token-123');
      final apiClient = ApiClient();
      apiClient.dio.httpClientAdapter = _UnauthTestAdapter();

      authProvider = AuthProvider(apiClient);
      authProvider.setForcedLogoutCallback(() {
        forcedLogoutCalled = true;
      });

      final loggedIn = await authProvider.login('andriana', 'andriana123');
      expect(loggedIn, isTrue);
      expect(authProvider.isAuthenticated, isTrue);

      try {
        await apiClient.dio.post(ApiEndpoints.checkIn, data: {'store_id': 4254});
      } on DioException catch (e) {
        caught = e;
      }
      tokenAfter401 = await TokenStorage.readToken();
    });

    expect(caught, isNotNull);
    expect(forcedLogoutCalled, isTrue);
    expect(authProvider.isAuthenticated, isFalse);
    expect(authProvider.sessionExpiredMessage, ApiClient.sessionExpiredMessage);
    expect(tokenAfter401, isNull);
    expect(
      ApiClient.extractErrorMessage(caught!, fallback: 'Gagal'),
      ApiClient.sessionExpiredMessage,
    );

    await tester.pumpWidget(
      MultiProvider(
        providers: [
          ChangeNotifierProvider(create: (_) => ThemeProvider()),
          ChangeNotifierProvider.value(value: authProvider),
        ],
        child: MaterialApp(
          theme: AppTheme.lightTheme,
          home: const LoginScreen(),
        ),
      ),
    );
    await tester.pumpAndSettle();
    expect(find.text(ApiClient.sessionExpiredMessage), findsOneWidget);
    expect(find.text('Unauthenticated.'), findsNothing);
    expect(
      find.textContaining('08:30 - 18:00 WIB'),
      findsOneWidget,
    );
  });

  test('TimelineProvider.ensureAutoShiftStarted respects 08:30-18:00 WIB and ended shift', () async {
    expect(TimelineProvider.isWithinWorkHoursWib(DateTime.utc(2026, 12, 30, 1, 29)), isFalse); // 08:29 WIB
    expect(TimelineProvider.isWithinWorkHoursWib(DateTime.utc(2026, 12, 30, 1, 30)), isTrue);  // 08:30 WIB
    expect(TimelineProvider.isWithinWorkHoursWib(DateTime.utc(2026, 12, 30, 10, 59)), isTrue); // 17:59 WIB
    expect(TimelineProvider.isWithinWorkHoursWib(DateTime.utc(2026, 12, 30, 11, 0)), isFalse); // 18:00 WIB

    final apiClient = ApiClient();
    apiClient.dio.httpClientAdapter = _MockApiAdapter();
    final provider = TimelineProvider(
      apiClient,
      enablePeriodicPing: false,
      positionFetcher: () async => null, // simulasi GPS mati
    );

    // Di luar jam kerja (19:00 WIB = 12:00 UTC) tidak auto-start
    await provider.ensureAutoShiftStarted(referenceTime: DateTime.utc(2026, 12, 30, 12, 0));
    expect(provider.hasActiveShift, isFalse);

    // Reset dan coba saat jam kerja (09:00 WIB = 02:00 UTC) -> auto-start aktif
    provider.reset();
    await provider.ensureAutoShiftStarted(referenceTime: DateTime.utc(2026, 12, 30, 2, 0));
    expect(provider.hasActiveShift, isTrue);
    expect(provider.gpsUnavailableWarning, isTrue);

    await provider.endShift();
    expect(provider.hasActiveShift, isFalse);

    // Panggilan kedua dalam sesi yang sama tidak memaksa start ulang
    await provider.ensureAutoShiftStarted(referenceTime: DateTime.utc(2026, 12, 30, 3, 0));
    expect(provider.hasActiveShift, isFalse);
  });

  test('checkAuthStatus keeps cached user on network error and ignores 401 without Bearer header', () async {
    TokenStorage.clearMemoryCache();
    SharedPreferences.setMockInitialValues({});
    FlutterSecureStorage.setMockInitialValues({});

    // 1. 401 saat tidak ada Bearer token (mis. Keystore read gagal sesaat) tidak boleh memicu auto-logout
    final noBearerClient = ApiClient();
    noBearerClient.dio.httpClientAdapter = _FakeStatusAdapter(401);
    var forcedLogout = false;
    final auth = AuthProvider(noBearerClient);
    auth.setForcedLogoutCallback(() => forcedLogout = true);

    DioException? err;
    try {
      await noBearerClient.dio.get(ApiEndpoints.stores);
    } on DioException catch (e) {
      err = e;
    }
    expect(err, isNotNull);
    expect(forcedLogout, isFalse);

    // 2. Saat login sukses lalu app dibuka ulang & jaringan timeout -> user tetap login dari cache
    final loginClient = ApiClient();
    loginClient.dio.httpClientAdapter = _UnauthTestAdapter();
    final resumeAuth = AuthProvider(loginClient);
    expect(await resumeAuth.login('andriana', 'andriana123'), isTrue);

    final offlineClient = ApiClient();
    offlineClient.dio.httpClientAdapter = _OfflineErrorAdapter();
    final reopenedAuth = AuthProvider(offlineClient);
    await reopenedAuth.checkAuthStatus();
    expect(reopenedAuth.isAuthenticated, isTrue);
    expect(reopenedAuth.currentUser?.username, 'andriana');
    expect(await TokenStorage.readToken(), isNotNull);
  });

  test('StoreProvider.registerStore immediately shows new NOO in activeRouteStores even when scheduled for another day', () async {
    final apiClient = ApiClient();
    apiClient.dio.httpClientAdapter = _CreateStoreTestAdapter();
    final provider = StoreProvider(apiClient);
    await provider.fetchStores();
    expect(provider.hasScheduledRoute, isTrue);

    final ok = await provider.registerStore(
      storeName: 'NOO Baru Bertho',
      ownerName: 'Rahmat',
      phoneNumber: '081234500099',
      address: 'Sorosutan, Yogyakarta',
      latitude: -7.8215,
      longitude: 110.3836,
      visitSchedule: 'SENIN 13',
    );
    expect(ok, isTrue);
    expect(
      provider.activeRouteStores.any((s) => s.storeName == 'NOO Baru Bertho'),
      isTrue,
    );
  });
}

class _CreateStoreTestAdapter implements HttpClientAdapter {
  @override
  Future<ResponseBody> fetch(
    RequestOptions options,
    Stream<List<int>>? requestStream,
    Future<void>? cancelFuture,
  ) async {
    if (options.method == 'POST' && options.path.endsWith('/stores')) {
      return ResponseBody.fromString(
        jsonEncode({
          'data': {
            'id': 9001,
            'user_id': 13,
            'store_code': 'JOG-0009001',
            'sales_name': 'Y ALBERTO FEBRIANTO',
            'store_name': 'NOO Baru Bertho',
            'owner_name': 'Rahmat',
            'phone_number': '081234500099',
            'address': 'Sorosutan, Yogyakarta',
            'latitude': -7.8215,
            'longitude': 110.3836,
            'visit_schedule': 'SENIN 13',
            'is_scheduled_today': false,
            'is_my_store': true,
          },
        }),
        201,
        headers: {
          Headers.contentTypeHeader: [Headers.jsonContentType],
        },
      );
    }
    return ResponseBody.fromString(
      jsonEncode({
        'schedule_meta': {
          'date': '2027-01-02',
          'day_label': 'Sabtu',
          'week_of_month': 1,
          'cycle': '24',
          'schedule_code': 'SABTU 24',
          'is_sunday': false,
        },
        'data': [
          {
            'id': 1,
            'user_id': 13,
            'store_code': 'JOG-0001001',
            'sales_name': 'Y ALBERTO FEBRIANTO',
            'store_name': 'Toko Existing',
            'owner_name': 'Owner',
            'phone_number': '0811111111',
            'address': 'Jogja',
            'latitude': -7.8,
            'longitude': 110.3,
            'visit_schedule': 'SABTU 24',
            'is_scheduled_today': true,
            'is_my_store': true,
          },
        ],
      }),
      200,
      headers: {
        Headers.contentTypeHeader: [Headers.jsonContentType],
      },
    );
  }

  @override
  void close({bool force = false}) {}
}

class _FakeStatusAdapter implements HttpClientAdapter {
  _FakeStatusAdapter(this.statusCode);
  final int statusCode;

  @override
  Future<ResponseBody> fetch(
    RequestOptions options,
    Stream<List<int>>? requestStream,
    Future<void>? cancelFuture,
  ) async {
    return ResponseBody.fromString(
      jsonEncode({'message': 'Unauthenticated.'}),
      statusCode,
      headers: {
        Headers.contentTypeHeader: [Headers.jsonContentType],
      },
    );
  }

  @override
  void close({bool force = false}) {}
}

class _OfflineErrorAdapter implements HttpClientAdapter {
  @override
  Future<ResponseBody> fetch(
    RequestOptions options,
    Stream<List<int>>? requestStream,
    Future<void>? cancelFuture,
  ) async {
    throw DioException.connectionTimeout(
      requestOptions: options,
      timeout: const Duration(seconds: 5),
    );
  }

  @override
  void close({bool force = false}) {}
}

class _UnauthTestAdapter implements HttpClientAdapter {
  @override
  Future<ResponseBody> fetch(
    RequestOptions options,
    Stream<List<int>>? requestStream,
    Future<void>? cancelFuture,
  ) async {
    if (options.path.endsWith('/login')) {
      return ResponseBody.fromString(
        jsonEncode({
          'token': 'fresh-token-1',
          'user': {
            'id': 18,
            'username': 'andriana',
            'name': 'ANDRIANA YULIASTUTI',
            'role': 'sales',
            'status': 'active',
          },
        }),
        200,
        headers: {
          Headers.contentTypeHeader: [Headers.jsonContentType],
        },
      );
    }
    return ResponseBody.fromString(
      jsonEncode({'message': 'Unauthenticated.'}),
      401,
      headers: {
        Headers.contentTypeHeader: [Headers.jsonContentType],
      },
    );
  }

  @override
  void close({bool force = false}) {}
}
