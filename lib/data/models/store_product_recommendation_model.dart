class StoreProductRecommendationMeta {
  final String mode;
  final String modeLabel;
  final List<String> signalsUsed;
  final int restockCount;
  final int newOfferCount;

  const StoreProductRecommendationMeta({
    required this.mode,
    required this.modeLabel,
    required this.signalsUsed,
    required this.restockCount,
    required this.newOfferCount,
  });

  const StoreProductRecommendationMeta.empty()
      : mode = 'cold_start',
        modeLabel = 'Rekomendasi Penawaran',
        signalsUsed = const [],
        restockCount = 0,
        newOfferCount = 0;

  factory StoreProductRecommendationMeta.fromJson(Map<String, dynamic> json) {
    final rawSignals = json['signals_used'];
    final signals = rawSignals is List
        ? rawSignals.map((e) => e.toString()).where((s) => s.trim().isNotEmpty).toList()
        : <String>[];

    return StoreProductRecommendationMeta(
      mode: (json['mode'] ?? 'cold_start').toString(),
      modeLabel: (json['mode_label'] ?? 'Rekomendasi Penawaran').toString(),
      signalsUsed: signals,
      restockCount: _parseInt(json['restock_count']),
      newOfferCount: _parseInt(json['new_offer_count']),
    );
  }
}

class StoreProductRecommendationItem {
  final int productId;
  final String productName;
  final String? sku;
  final String? principle;
  final String? category;
  final String strategy;
  final String strategyLabel;
  final int score;
  final String priority;
  final String priorityLabel;
  final String reason;
  final String suggestedUnit;
  final int suggestedQuantity;
  final double currentPrice;

  const StoreProductRecommendationItem({
    required this.productId,
    required this.productName,
    this.sku,
    this.principle,
    this.category,
    required this.strategy,
    required this.strategyLabel,
    required this.score,
    required this.priority,
    required this.priorityLabel,
    required this.reason,
    required this.suggestedUnit,
    required this.suggestedQuantity,
    required this.currentPrice,
  });

  String get suggestedUnitLabel => suggestedUnit.toUpperCase();
  bool get isRestock => strategy == 'restock';
  bool get isHighPriority => priority == 'high';

  factory StoreProductRecommendationItem.fromJson(Map<String, dynamic> json) {
    return StoreProductRecommendationItem(
      productId: _parseInt(json['product_id']),
      productName: (json['product_name'] ?? 'Produk').toString(),
      sku: json['sku']?.toString(),
      principle: json['principle']?.toString(),
      category: json['category']?.toString(),
      strategy: (json['strategy'] ?? 'trending').toString(),
      strategyLabel: (json['strategy_label'] ?? 'Rekomendasi').toString(),
      score: _parseInt(json['score'], fallback: 50),
      priority: (json['priority'] ?? 'explore').toString(),
      priorityLabel: (json['priority_label'] ?? 'Peluang Baru').toString(),
      reason: (json['reason'] ?? '').toString(),
      suggestedUnit: (json['suggested_unit'] ?? 'pack').toString().toLowerCase(),
      suggestedQuantity: _parseInt(json['suggested_quantity'], fallback: 1).clamp(1, 9999),
      currentPrice: _parseDouble(json['current_price']),
    );
  }
}

class StoreProductRecommendationResult {
  final StoreProductRecommendationMeta meta;
  final List<StoreProductRecommendationItem> recommendations;

  const StoreProductRecommendationResult({
    required this.meta,
    required this.recommendations,
  });

  bool get isEmpty => recommendations.isEmpty;

  factory StoreProductRecommendationResult.fromJson(Map<String, dynamic> json) {
    final rawMeta = json['meta'];
    final meta = rawMeta is Map
        ? StoreProductRecommendationMeta.fromJson(Map<String, dynamic>.from(rawMeta))
        : const StoreProductRecommendationMeta.empty();

    final rawList = json['data'] ?? json['recommendations'] ?? const [];
    final items = rawList is List
        ? rawList
            .whereType<Map>()
            .map((e) => StoreProductRecommendationItem.fromJson(Map<String, dynamic>.from(e)))
            .toList()
        : <StoreProductRecommendationItem>[];

    return StoreProductRecommendationResult(
      meta: meta,
      recommendations: items,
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
