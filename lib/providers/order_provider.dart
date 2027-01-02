import 'dart:convert';
import 'dart:io';
import 'package:flutter/material.dart';
import 'package:dio/dio.dart';
import '../core/constants/api_endpoints.dart';
import '../core/network/api_client.dart';
import '../data/models/product_model.dart';
import '../data/models/order_model.dart';
import '../data/models/order_return_model.dart';

class StoreDebtSummary {
  final int overdueCount;
  final double overdueRemaining;
  final int activeTempoCount;
  final double activeTempoRemaining;

  const StoreDebtSummary({
    this.overdueCount = 0,
    this.overdueRemaining = 0.0,
    this.activeTempoCount = 0,
    this.activeTempoRemaining = 0.0,
  });

  bool get hasOverdue => overdueCount > 0 && overdueRemaining > 0;
  bool get hasActiveTempo => activeTempoCount > 0 && activeTempoRemaining > 0;
  bool get hasUnpaidDebt => hasOverdue || hasActiveTempo;
  int get totalUnpaidCount => overdueCount + activeTempoCount;
  double get totalRemaining => overdueRemaining + activeTempoRemaining;
}

class OrderProvider extends ChangeNotifier {
  final ApiClient _apiClient;

  List<ProductModel> _products = [];
  final List<OrderItemModel> _cartItems = [];
  List<OrderModel> _orders = [];
  List<OrderReturnModel> _returns = [];

  bool _isLoading = false;
  bool _isLoadingReturns = false;
  bool _isSubmittingReturn = false;
  int? _settlingOrderId;
  String? _errorMessage;
  String? _lastSettlementMessage;
  String? _lastReturnMessage;
  String? _lastOrderWarningMessage;

  OrderProvider(this._apiClient);

  List<ProductModel> get products => _products;
  List<OrderItemModel> get cartItems => _cartItems;
  List<OrderModel> get orders => _orders;
  List<OrderReturnModel> get returns => _returns;
  bool get isLoading => _isLoading;
  bool get isLoadingReturns => _isLoadingReturns;
  bool get isSubmittingReturn => _isSubmittingReturn;
  int? get settlingOrderId => _settlingOrderId;
  bool isSettlingOrder(int orderId) => _settlingOrderId == orderId;
  String? get errorMessage => _errorMessage;
  String? get lastSettlementMessage => _lastSettlementMessage;
  String? get lastReturnMessage => _lastReturnMessage;
  String? get lastOrderWarningMessage => _lastOrderWarningMessage;
  int get pendingReturnsCount => _returns.where((r) => r.isPending).length;

  List<OrderModel> get overdueOrders =>
      _orders.where((o) => !o.isCancelled && (o.payment?.isOverdue ?? false)).toList();

  StoreDebtSummary debtSummaryForStore(int storeId) {
    var overdueCount = 0;
    var overdueRemaining = 0.0;
    var activeTempoCount = 0;
    var activeTempoRemaining = 0.0;

    for (final order in _orders) {
      if (order.storeId != storeId || order.isCancelled) continue;
      final payment = order.payment;
      if (payment == null || payment.isPaid) continue;
      final remaining = order.remainingAmount;
      if (remaining <= 0) continue;

      if (payment.isOverdue) {
        overdueCount++;
        overdueRemaining += remaining;
      } else if (payment.paymentMethod.toLowerCase() == 'tempo') {
        activeTempoCount++;
        activeTempoRemaining += remaining;
      }
    }

    return StoreDebtSummary(
      overdueCount: overdueCount,
      overdueRemaining: overdueRemaining,
      activeTempoCount: activeTempoCount,
      activeTempoRemaining: activeTempoRemaining,
    );
  }

  double get cartTotal {
    return _cartItems.fold(0.0, (sum, item) => sum + item.subtotal);
  }

  /// Mengambil katalog produk aktif dari admin
  Future<void> fetchProducts() async {
    _isLoading = true;
    _errorMessage = null;
    notifyListeners();

    try {
      final response = await _apiClient.dio.get(ApiEndpoints.products);
      if (response.statusCode == 200) {
        final List rawData = response.data['data'] ?? response.data;
        _products = rawData.map((e) => ProductModel.fromJson(Map<String, dynamic>.from(e as Map))).toList();
      }
    } on DioException catch (e) {
      _errorMessage = e.response?.data?['message'] ?? 'Gagal memuat produk.';
    } catch (e) {
      _errorMessage = 'Terjadi kesalahan: $e';
    } finally {
      _isLoading = false;
      notifyListeners();
    }
  }

  /// Tambah item ke keranjang pesanan
  void addToCart({
    required ProductModel product,
    required String unit, // 'pack', 'box'
    required int quantity,
    required bool isDiscountRequested, // Sesuai SRS: Toggle ON/OFF
  }) {
    final unitPrice = product.getPriceByUnit(unit);
    final existingIndex = _cartItems.indexWhere(
      (item) => item.productId == product.id && item.unit.toLowerCase() == unit.toLowerCase(),
    );

    if (existingIndex >= 0) {
      _cartItems[existingIndex].quantity += quantity;
      _cartItems[existingIndex].isDiscountRequested = isDiscountRequested;
      _cartItems[existingIndex].recalculate();
    } else {
      final newItem = OrderItemModel(
        productId: product.id,
        productName: product.productName,
        unit: unit,
        quantity: quantity,
        unitPrice: unitPrice,
        isDiscountRequested: isDiscountRequested,
        discountPercentage: 0.0,
        discountAmount: 0.0,
        subtotal: unitPrice * quantity,
      );
      _cartItems.add(newItem);
    }
    notifyListeners();
  }

  /// Toggle permintaan diskon pada item keranjang
  void toggleDiscountRequest(int index, bool value) {
    if (index >= 0 && index < _cartItems.length) {
      _cartItems[index].isDiscountRequested = value;
      notifyListeners();
    }
  }

  /// Ubah kuantitas item keranjang
  void updateQuantity(int index, int newQuantity) {
    if (index >= 0 && index < _cartItems.length) {
      if (newQuantity <= 0) {
        _cartItems.removeAt(index);
      } else {
        _cartItems[index].quantity = newQuantity;
        _cartItems[index].recalculate();
      }
      notifyListeners();
    }
  }

  /// Hapus item dari keranjang
  void removeFromCart(int index) {
    if (index >= 0 && index < _cartItems.length) {
      _cartItems.removeAt(index);
      notifyListeners();
    }
  }

  void clearCart() {
    _cartItems.clear();
    notifyListeners();
  }

  /// Mengambil daftar riwayat pesanan
  Future<void> fetchOrders() async {
    _isLoading = true;
    _errorMessage = null;
    notifyListeners();

    try {
      final response = await _apiClient.dio.get(ApiEndpoints.orders);
      if (response.statusCode == 200) {
        final List rawData = response.data['data'] ?? response.data;
        _orders = rawData.map((e) => OrderModel.fromJson(Map<String, dynamic>.from(e as Map))).toList();
      }
    } on DioException catch (e) {
      _errorMessage = e.response?.data?['message'] ?? 'Gagal memuat pesanan.';
    } catch (e) {
      _errorMessage = 'Terjadi kesalahan: $e';
    } finally {
      _isLoading = false;
      notifyListeners();
    }
  }

  /// Submit pesanan (Auto-approved)
  Future<bool> submitOrder({
    required int storeId,
    int? visitId,
    required String paymentMethod, // 'cash', 'tempo', 'transfer'
    File? proofOfTransferImage,
    String? notes,
  }) async {
    if (_isLoading) return false;

    if (_cartItems.isEmpty) {
      _errorMessage = 'Keranjang belanja masih kosong.';
      notifyListeners();
      return false;
    }

    _isLoading = true;
    _errorMessage = null;
    _lastOrderWarningMessage = null;
    notifyListeners();

    final trimmedNotes = notes?.trim() ?? '';

    try {
      dynamic data;
      if (paymentMethod == 'transfer' && proofOfTransferImage != null) {
        final formData = FormData();
        formData.fields.add(MapEntry('store_id', storeId.toString()));
        if (visitId != null) {
          formData.fields.add(MapEntry('visit_id', visitId.toString()));
        }
        formData.fields.add(MapEntry('payment_method', paymentMethod));
        if (trimmedNotes.isNotEmpty) {
          formData.fields.add(MapEntry('notes', trimmedNotes));
        }
        formData.fields.add(MapEntry(
          'items',
          jsonEncode(_cartItems.map((item) => item.toJson()).toList()),
        ));

        final fileName = proofOfTransferImage.path.split(RegExp(r'[/\\]')).last;
        formData.files.add(MapEntry(
          'proof_of_transfer',
          await MultipartFile.fromFile(
            proofOfTransferImage.path,
            filename: fileName,
          ),
        ));
        data = formData;
      } else {
        data = {
          'store_id': storeId,
          'visit_id': ?visitId,
          'payment_method': paymentMethod,
          if (trimmedNotes.isNotEmpty) 'notes': trimmedNotes,
          'items': _cartItems.map((item) => item.toJson()).toList(),
        };
      }

      final response = await _apiClient.dio.post(
        ApiEndpoints.orders,
        data: data,
      );

      if (response.statusCode == 200 || response.statusCode == 201) {
        _lastOrderWarningMessage = response.data is Map
            ? response.data['warning_message']?.toString()
            : null;
        clearCart();
        try {
          await fetchOrders();
        } catch (_) {}
        _isLoading = false;
        notifyListeners();
        return true;
      }

      _errorMessage = 'Gagal mengirimkan pesanan.';
      _isLoading = false;
      notifyListeners();
      return false;
    } on DioException catch (e) {
      _errorMessage = ApiClient.extractErrorMessage(
        e,
        fallback: 'Gagal mengirimkan pesanan.',
      );
      _isLoading = false;
      notifyListeners();
      return false;
    } catch (e) {
      _errorMessage = 'Kesalahan saat menyimpan pesanan: $e';
      _isLoading = false;
      notifyListeners();
      return false;
    }
  }

  /// Membatalkan pesanan (sesuai hak sales BR-06)
  Future<bool> cancelOrder(int orderId) async {
    _isLoading = true;
    _errorMessage = null;
    notifyListeners();

    try {
      final response = await _apiClient.dio.post(ApiEndpoints.cancelOrder(orderId));
      if (response.statusCode == 200) {
        await fetchOrders();
        _isLoading = false;
        notifyListeners();
        return true;
      }
      _errorMessage = 'Gagal membatalkan pesanan.';
      _isLoading = false;
      notifyListeners();
      return false;
    } on DioException catch (e) {
      _errorMessage = ApiClient.extractErrorMessage(
        e,
        fallback: 'Gagal membatalkan order.',
      );
      _isLoading = false;
      notifyListeners();
      return false;
    } catch (e) {
      _errorMessage = 'Gagal membatalkan order: $e';
      _isLoading = false;
      notifyListeners();
      return false;
    }
  }

  /// Mencatat cicilan atau pelunasan penuh tagihan overdue/tempo oleh Sales
  Future<bool> markOrderPaid({
    required int orderId,
    double? paidAmount,
    String settlementMethod = 'cash',
    String? settlementNote,
    File? proofOfTransferImage,
  }) async {
    if (_settlingOrderId != null) return false;
    _settlingOrderId = orderId;
    _errorMessage = null;
    _lastSettlementMessage = null;
    notifyListeners();

    try {
      dynamic data;
      final trimmedNote = settlementNote?.trim();
      if (settlementMethod == 'transfer' && proofOfTransferImage != null) {
        final formData = FormData();
        formData.fields.add(MapEntry('settlement_method', settlementMethod));
        if (paidAmount != null && paidAmount > 0) {
          formData.fields.add(MapEntry('paid_amount', paidAmount.toStringAsFixed(0)));
        }
        if (trimmedNote != null && trimmedNote.isNotEmpty) {
          formData.fields.add(MapEntry('settlement_note', trimmedNote));
        }
        final fileName = proofOfTransferImage.path.split(RegExp(r'[/\\]')).last;
        formData.files.add(MapEntry(
          'proof_of_transfer',
          await MultipartFile.fromFile(
            proofOfTransferImage.path,
            filename: fileName,
          ),
        ));
        data = formData;
      } else {
        data = {
          'settlement_method': settlementMethod,
          if (paidAmount != null && paidAmount > 0) 'paid_amount': paidAmount,
          if (trimmedNote != null && trimmedNote.isNotEmpty) 'settlement_note': trimmedNote,
        };
      }

      final response = await _apiClient.dio.post(
        ApiEndpoints.markOrderPaid(orderId),
        data: data,
      );

      if (response.statusCode == 200 || response.statusCode == 201 || response.statusCode == 202) {
        _lastSettlementMessage = response.data?['message']?.toString();
        await fetchOrders();
        return true;
      }
      _errorMessage = response.data?['message'] ?? 'Gagal memproses pembayaran tagihan.';
      return false;
    } on DioException catch (e) {
      _errorMessage = ApiClient.extractErrorMessage(
        e,
        fallback: 'Gagal memproses pembayaran tagihan.',
      );
      return false;
    } catch (e) {
      _errorMessage = 'Gagal memproses pembayaran: $e';
      return false;
    } finally {
      _settlingOrderId = null;
      notifyListeners();
    }
  }

  /// Mengambil daftar riwayat retur kiriman & tagihan
  Future<void> fetchReturns({String? status, int? orderId}) async {
    _isLoadingReturns = true;
    _errorMessage = null;
    notifyListeners();

    try {
      final queryParams = <String, dynamic>{
        if (status != null && status.isNotEmpty) 'status': status,
        'order_id': ?orderId,
      };
      final response = await _apiClient.dio.get(
        ApiEndpoints.returns,
        queryParameters: queryParams.isEmpty ? null : queryParams,
      );
      if (response.statusCode == 200) {
        final List rawData = response.data['data'] ?? response.data;
        _returns = rawData
            .map((e) => OrderReturnModel.fromJson(Map<String, dynamic>.from(e as Map)))
            .toList();
      }
    } on DioException catch (e) {
      _errorMessage = ApiClient.extractErrorMessage(
        e,
        fallback: 'Gagal memuat riwayat retur.',
      );
    } catch (e) {
      _errorMessage = 'Terjadi kesalahan memuat retur: $e';
    } finally {
      _isLoadingReturns = false;
      notifyListeners();
    }
  }

  /// Mengirim pengajuan retur kiriman atau retur tagihan oleh Sales (status awal: pending)
  Future<bool> submitReturn({
    required int orderId,
    required String returnType, // 'delivery' | 'billing'
    required String resolution, // 'deduct_bill' | 'replace_goods' | 'store_credit' | 'refund'
    required String reason,
    String? notes,
    double? adjustmentAmount,
    List<Map<String, dynamic>> items = const [],
    File? photoFile,
  }) async {
    if (_isSubmittingReturn) return false;
    _isSubmittingReturn = true;
    _errorMessage = null;
    _lastReturnMessage = null;
    notifyListeners();

    try {
      dynamic data;
      final trimmedNotes = notes?.trim();

      if (photoFile != null) {
        final formData = FormData();
        formData.fields.add(MapEntry('order_id', orderId.toString()));
        formData.fields.add(MapEntry('return_type', returnType));
        formData.fields.add(MapEntry('resolution', resolution));
        formData.fields.add(MapEntry('reason', reason.trim()));
        if (trimmedNotes != null && trimmedNotes.isNotEmpty) {
          formData.fields.add(MapEntry('notes', trimmedNotes));
        }
        if (adjustmentAmount != null && adjustmentAmount > 0) {
          formData.fields.add(MapEntry('adjustment_amount', adjustmentAmount.toStringAsFixed(0)));
        }
        if (items.isNotEmpty) {
          formData.fields.add(MapEntry('items', jsonEncode(items)));
        }
        final fileName = photoFile.path.split(RegExp(r'[/\\]')).last;
        formData.files.add(MapEntry(
          'photo',
          await MultipartFile.fromFile(photoFile.path, filename: fileName),
        ));
        data = formData;
      } else {
        data = {
          'order_id': orderId,
          'return_type': returnType,
          'resolution': resolution,
          'reason': reason.trim(),
          if (trimmedNotes != null && trimmedNotes.isNotEmpty) 'notes': trimmedNotes,
          if (adjustmentAmount != null && adjustmentAmount > 0) 'adjustment_amount': adjustmentAmount,
          if (items.isNotEmpty) 'items': items,
        };
      }

      final response = await _apiClient.dio.post(ApiEndpoints.returns, data: data);
      if (response.statusCode == 200 || response.statusCode == 201) {
        _lastReturnMessage = response.data?['message']?.toString() ??
            'Pengajuan retur berhasil dikirim dan menunggu persetujuan Admin.';
        try {
          await Future.wait([fetchOrders(), fetchReturns()]);
        } catch (_) {}
        return true;
      }

      _errorMessage = response.data?['message']?.toString() ?? 'Gagal mengirim pengajuan retur.';
      return false;
    } on DioException catch (e) {
      _errorMessage = ApiClient.extractErrorMessage(
        e,
        fallback: 'Gagal mengirim pengajuan retur.',
      );
      return false;
    } catch (e) {
      _errorMessage = 'Terjadi kesalahan saat mengirim retur: $e';
      return false;
    } finally {
      _isSubmittingReturn = false;
      notifyListeners();
    }
  }

  void reset() {
    _products = [];
    _cartItems.clear();
    _orders = [];
    _returns = [];
    _isLoading = false;
    _isLoadingReturns = false;
    _isSubmittingReturn = false;
    _settlingOrderId = null;
    _errorMessage = null;
    _lastSettlementMessage = null;
    _lastReturnMessage = null;
    _lastOrderWarningMessage = null;
    notifyListeners();
  }
}
