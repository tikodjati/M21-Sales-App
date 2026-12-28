class StoreProductHistorySummary {
  final int totalOrders;
  final int uniqueProducts;
  final int totalUnits;
  final int totalReturnedUnits;
  final double totalSpent;
  final DateTime? lastOrderAt;

  const StoreProductHistorySummary({
    required this.totalOrders,
    required this.uniqueProducts,
    required this.totalUnits,
    required this.totalReturnedUnits,
    required this.totalSpent,
    this.lastOrderAt,
  });

  const StoreProductHistorySummary.empty()
      : totalOrders = 0,
        uniqueProducts = 0,
        totalUnits = 0,
        totalReturnedUnits = 0,
        totalSpent = 0,
        lastOrderAt = null;

  factory StoreProductHistorySummary.fromJson(Map<String, dynamic> json) {
    return StoreProductHistorySummary(
      totalOrders: _parseInt(json['total_orders']),
      uniqueProducts: _parseInt(json['unique_products']),
      totalUnits: _parseInt(json['total_units']),
      totalReturnedUnits: _parseInt(json['total_returned_units']),
      totalSpent: _parseDouble(json['total_spent']),
      lastOrderAt: _parseDate(json['last_order_at']),
    );
  }
}

class StoreProductHistoryItem {
  final int productId;
  final String productName;
  final String? sku;
  final String? principle;
  final String? category;
  final String unit;
  final bool isActive;
  final double currentPrice;
  final int orderCount;
  final int totalQuantity;
  final int returnedQuantity;
  final int netQuantity;
  final double totalSpent;
  final int lastQuantity;
  final double lastUnitPrice;
  final int lastOrderId;
  final String lastOrderNumber;
  final DateTime? lastPurchasedAt;

  const StoreProductHistoryItem({
    required this.productId,
    required this.productName,
    this.sku,
    this.principle,
    this.category,
    required this.unit,
    required this.isActive,
    required this.currentPrice,
    required this.orderCount,
    required this.totalQuantity,
    required this.returnedQuantity,
    required this.netQuantity,
    required this.totalSpent,
    required this.lastQuantity,
    required this.lastUnitPrice,
    required this.lastOrderId,
    required this.lastOrderNumber,
    this.lastPurchasedAt,
  });

  String get unitLabel => unit.toUpperCase();

  factory StoreProductHistoryItem.fromJson(Map<String, dynamic> json) {
    final totalQty = _parseInt(json['total_quantity']);
    final returnedQty = _parseInt(json['returned_quantity']);
    final netQty = json.containsKey('net_quantity')
        ? _parseInt(json['net_quantity'])
        : (totalQty - returnedQty).clamp(0, totalQty);

    return StoreProductHistoryItem(
      productId: _parseInt(json['product_id']),
      productName: (json['product_name'] ?? 'Produk').toString(),
      sku: json['sku']?.toString(),
      principle: json['principle']?.toString(),
      category: json['category']?.toString(),
      unit: (json['unit'] ?? 'pack').toString().toLowerCase(),
      isActive: _parseBool(json['is_active'], fallback: true),
      currentPrice: _parseDouble(json['current_price']),
      orderCount: _parseInt(json['order_count']),
      totalQuantity: totalQty,
      returnedQuantity: returnedQty,
      netQuantity: netQty,
      totalSpent: _parseDouble(json['total_spent']),
      lastQuantity: _parseInt(json['last_quantity'], fallback: 1),
      lastUnitPrice: _parseDouble(json['last_unit_price']),
      lastOrderId: _parseInt(json['last_order_id']),
      lastOrderNumber: (json['last_order_number'] ?? '').toString(),
      lastPurchasedAt: _parseDate(json['last_purchased_at']),
    );
  }
}

class StoreProductHistoryResult {
  final String period;
  final StoreProductHistorySummary summary;
  final List<StoreProductHistoryItem> products;

  const StoreProductHistoryResult({
    required this.period,
    required this.summary,
    required this.products,
  });

  bool get isEmpty => products.isEmpty;

  factory StoreProductHistoryResult.fromJson(Map<String, dynamic> json) {
    final rawSummary = json['summary'];
    final summary = rawSummary is Map
        ? StoreProductHistorySummary.fromJson(Map<String, dynamic>.from(rawSummary))
        : const StoreProductHistorySummary.empty();

    final rawList = json['data'] ?? json['products'] ?? const [];
    final items = rawList is List
        ? rawList
            .whereType<Map>()
            .map((e) => StoreProductHistoryItem.fromJson(Map<String, dynamic>.from(e)))
            .toList()
        : <StoreProductHistoryItem>[];

    return StoreProductHistoryResult(
      period: (json['period'] ?? 'all').toString(),
      summary: summary,
      products: items,
    );
  }
}

int _parseInt(dynamic value, {int fallback = 0}) {
  if (value == null) return fallback;
  if (value is int) return value;
  if (value is num) return value.toInt();
  return int.tryParse(value.toString()) ?? fallback;
}

double _parseDouble(dynamic value, {double fallback = 0.0}) {
  if (value == null) return fallback;
  if (value is double) return value;
  if (value is num) return value.toDouble();
  return double.tryParse(value.toString()) ?? fallback;
}

bool _parseBool(dynamic value, {bool fallback = false}) {
  if (value == null) return fallback;
  if (value is bool) return value;
  if (value is num) return value != 0;
  final normalized = value.toString().trim().toLowerCase();
  if (normalized == 'true' || normalized == '1') return true;
  if (normalized == 'false' || normalized == '0') return false;
  return fallback;
}

DateTime? _parseDate(dynamic value) {
  if (value == null) return null;
  if (value is DateTime) return value.toLocal();
  final parsed = DateTime.tryParse(value.toString());
  return parsed?.toLocal();
}
