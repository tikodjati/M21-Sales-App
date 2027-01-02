import 'payment_model.dart';

class OrderItemModel {
  final int? id;
  final int? orderId;
  final int productId;
  final String productName;
  final String unit; // 'pack', 'box' (riwayat lama bisa menyimpan 'pcs')
  int quantity;
  final int returnedQuantity;
  final int? returnableQuantityOverride;
  final double unitPrice;
  bool isDiscountRequested; // Toggle ON/OFF oleh Sales
  double discountPercentage; // Ditentukan oleh Admin
  double discountAmount;
  double subtotal;

  OrderItemModel({
    this.id,
    this.orderId,
    required this.productId,
    required this.productName,
    required this.unit,
    required this.quantity,
    this.returnedQuantity = 0,
    this.returnableQuantityOverride,
    required this.unitPrice,
    this.isDiscountRequested = false,
    this.discountPercentage = 0.0,
    this.discountAmount = 0.0,
    required this.subtotal,
  });

  int get returnableQuantity {
    if (returnableQuantityOverride != null) {
      return returnableQuantityOverride!.clamp(0, quantity);
    }
    return (quantity - returnedQuantity).clamp(0, quantity);
  }

  double get netUnitPrice {
    if (quantity <= 0) return unitPrice;
    return subtotal / quantity;
  }

  void recalculate() {
    final rawSubtotal = unitPrice * quantity;
    if (discountPercentage > 0) {
      discountAmount = rawSubtotal * (discountPercentage / 100);
    }
    subtotal = rawSubtotal - discountAmount;
  }

  factory OrderItemModel.fromJson(Map<String, dynamic> json) {
    final qty = json['quantity'] is int
        ? json['quantity']
        : (int.tryParse(json['quantity']?.toString() ?? '1') ?? 1);
    final returnedQty = json['returned_quantity'] is int
        ? json['returned_quantity']
        : (int.tryParse(json['returned_quantity']?.toString() ?? '0') ?? 0);
    final returnableRaw = json['returnable_quantity'] is int
        ? json['returnable_quantity']
        : int.tryParse(json['returnable_quantity']?.toString() ?? '');

    return OrderItemModel(
      id: json['id'] is int ? json['id'] : int.tryParse(json['id']?.toString() ?? ''),
      orderId: json['order_id'] is int ? json['order_id'] : int.tryParse(json['order_id']?.toString() ?? ''),
      productId: json['product_id'] is int ? json['product_id'] : (int.tryParse(json['product_id']?.toString() ?? '0') ?? 0),
      productName: json['product_name'] ?? json['product']?['product_name'] ?? 'Produk',
      unit: json['unit']?.toString() ?? 'pack',
      quantity: qty,
      returnedQuantity: returnedQty,
      returnableQuantityOverride: returnableRaw,
      unitPrice: (json['unit_price'] is num)
          ? (json['unit_price'] as num).toDouble()
          : (double.tryParse(json['unit_price']?.toString() ?? '0.0') ?? 0.0),
      isDiscountRequested: json['is_discount_requested'] == 1 || json['is_discount_requested'] == true,
      discountPercentage: (json['discount_percentage'] is num)
          ? (json['discount_percentage'] as num).toDouble()
          : (double.tryParse(json['discount_percentage']?.toString() ?? '0.0') ?? 0.0),
      discountAmount: (json['discount_amount'] is num)
          ? (json['discount_amount'] as num).toDouble()
          : (double.tryParse(json['discount_amount']?.toString() ?? '0.0') ?? 0.0),
      subtotal: (json['subtotal'] is num)
          ? (json['subtotal'] as num).toDouble()
          : (double.tryParse(json['subtotal']?.toString() ?? '0.0') ?? 0.0),
    );
  }

  Map<String, dynamic> toJson() {
    return {
      if (id != null) 'id': id,
      'product_id': productId,
      'product_name': productName,
      'unit': unit,
      'quantity': quantity,
      'unit_price': unitPrice,
      'is_discount_requested': isDiscountRequested,
      'discount_percentage': discountPercentage,
      'discount_amount': discountAmount,
      'subtotal': subtotal,
    };
  }
}

class OrderModel {
  final int id;
  final String orderNumber;
  final int userId;
  final String? salesName;
  final int storeId;
  final String? storeName;
  final int? visitId;
  final double totalAmount;
  final double approvedReturnAmount;
  final double approvedReturnDeduction;
  final double? approvedFinancialReturnTotalOverride;
  final double? poValueOverride;
  final double? netAmountOverride;
  final int pendingReturnCount;
  final int pendingSettlementCount;
  final double pendingSettlementAmount;
  final String orderStatus; // 'approved', 'processing', 'completed', 'cancelled'
  final String? notes;
  final DateTime createdAt;
  final List<OrderItemModel> items;
  final PaymentModel? payment;

  OrderModel({
    required this.id,
    required this.orderNumber,
    required this.userId,
    this.salesName,
    required this.storeId,
    this.storeName,
    this.visitId,
    required this.totalAmount,
    this.approvedReturnAmount = 0.0,
    this.approvedReturnDeduction = 0.0,
    this.approvedFinancialReturnTotalOverride,
    this.poValueOverride,
    this.netAmountOverride,
    this.pendingReturnCount = 0,
    this.pendingSettlementCount = 0,
    this.pendingSettlementAmount = 0.0,
    required this.orderStatus,
    this.notes,
    required this.createdAt,
    this.items = const [],
    this.payment,
  });

  bool get isCancelled => orderStatus.toLowerCase() == 'cancelled';
  bool get hasReturnDeduction => approvedReturnDeduction > 0.01;
  bool get hasPendingSettlement =>
      pendingSettlementCount > 0 || pendingSettlementAmount > 0.01;
  bool get hasActiveReturnActivity =>
      pendingReturnCount > 0 || approvedReturnAmount > 0.01 || approvedReturnDeduction > 0.01;
  bool get hasReturnableItems => items.any((item) => item.returnableQuantity > 0);

  double get netAmount {
    if (netAmountOverride != null) {
      return netAmountOverride!.clamp(0.0, totalAmount).toDouble();
    }
    return (totalAmount - approvedReturnDeduction).clamp(0.0, totalAmount).toDouble();
  }

  /// Nilai PO bersih yang selaras dengan Web Admin (total dikurangi deduct_bill, refund_cash, & refund_transfer).
  double get poValue {
    if (poValueOverride != null) {
      return poValueOverride!.clamp(0.0, totalAmount).toDouble();
    }
    final financialReturns =
        approvedFinancialReturnTotalOverride ?? approvedReturnDeduction;
    return (totalAmount - financialReturns).clamp(0.0, totalAmount).toDouble();
  }

  double get paidAmount {
    final effectiveTotal = netAmount;
    if (payment?.isPaid == true) return effectiveTotal;
    final raw = payment?.paidAmount ?? 0.0;
    return raw.clamp(0.0, effectiveTotal).toDouble();
  }

  double get remainingAmount {
    if (isCancelled || payment?.isPaid == true) return 0.0;
    final effectiveTotal = netAmount;
    if (payment?.remainingAmount != null) {
      return payment!.remainingAmount!.clamp(0.0, effectiveTotal).toDouble();
    }
    return (effectiveTotal - paidAmount).clamp(0.0, effectiveTotal).toDouble();
  }

  double get availableToClaimAmount {
    if (isCancelled || payment?.isPaid == true) return 0.0;
    return (remainingAmount - pendingSettlementAmount)
        .clamp(0.0, remainingAmount)
        .toDouble();
  }

  bool get isPartiallyPaid =>
      !(payment?.isPaid ?? false) && paidAmount > 0 && remainingAmount > 0;

  factory OrderModel.fromJson(Map<String, dynamic> json) {
    var rawItems = json['items'] as List? ?? json['order_items'] as List? ?? [];
    List<OrderItemModel> itemsList = [];
    for (var item in rawItems) {
      if (item is Map) {
        itemsList.add(OrderItemModel.fromJson(Map<String, dynamic>.from(item)));
      }
    }

    return OrderModel(
      id: json['id'] is int ? json['id'] : (int.tryParse(json['id']?.toString() ?? '0') ?? 0),
      orderNumber: json['order_number']?.toString() ?? '',
      userId: json['user_id'] is int ? json['user_id'] : (int.tryParse(json['user_id']?.toString() ?? '0') ?? 0),
      salesName: json['sales_name'] ?? json['user']?['name'],
      storeId: json['store_id'] is int ? json['store_id'] : (int.tryParse(json['store_id']?.toString() ?? '0') ?? 0),
      storeName: json['store_name'] ?? json['store']?['store_name'] ?? 'Toko',
      visitId: json['visit_id'] is int ? json['visit_id'] : int.tryParse(json['visit_id']?.toString() ?? ''),
      totalAmount: (json['total_amount'] is num)
          ? (json['total_amount'] as num).toDouble()
          : (double.tryParse(json['total_amount']?.toString() ?? '0.0') ?? 0.0),
      approvedReturnAmount: (json['approved_return_amount'] is num)
          ? (json['approved_return_amount'] as num).toDouble()
          : (double.tryParse(json['approved_return_amount']?.toString() ?? '0.0') ?? 0.0),
      approvedReturnDeduction: (json['approved_return_deduction'] is num)
          ? (json['approved_return_deduction'] as num).toDouble()
          : (double.tryParse(json['approved_return_deduction']?.toString() ?? '0.0') ?? 0.0),
      approvedFinancialReturnTotalOverride: (json['approved_financial_return_total'] is num)
          ? (json['approved_financial_return_total'] as num).toDouble()
          : double.tryParse(json['approved_financial_return_total']?.toString() ?? ''),
      poValueOverride: (json['po_value'] is num)
          ? (json['po_value'] as num).toDouble()
          : double.tryParse(json['po_value']?.toString() ?? ''),
      netAmountOverride: (json['net_amount'] is num)
          ? (json['net_amount'] as num).toDouble()
          : double.tryParse(json['net_amount']?.toString() ?? ''),
      pendingReturnCount: json['pending_return_count'] is int
          ? json['pending_return_count']
          : (int.tryParse(json['pending_return_count']?.toString() ?? '0') ?? 0),
      pendingSettlementCount: json['pending_settlement_count'] is int
          ? json['pending_settlement_count']
          : (int.tryParse(json['pending_settlement_count']?.toString() ?? '0') ?? 0),
      pendingSettlementAmount: (json['pending_settlement_amount'] is num)
          ? (json['pending_settlement_amount'] as num).toDouble()
          : (double.tryParse(json['pending_settlement_amount']?.toString() ?? '0.0') ?? 0.0),
      orderStatus: json['order_status']?.toString() ?? 'approved',
      notes: json['notes']?.toString(),
      createdAt: json['created_at'] != null
          ? (DateTime.tryParse(json['created_at'].toString())?.toLocal() ?? DateTime.now())
          : DateTime.now(),
      items: itemsList,
      payment: (json['payment'] is Map)
          ? PaymentModel.fromJson(Map<String, dynamic>.from(json['payment'] as Map))
          : null,
    );
  }
}
