class ProductModel {
  final int id;
  final String productName;
  final String? description;
  final double pricePcs;
  final double pricePack;
  final double priceBox;
  final bool isActive;

  ProductModel({
    required this.id,
    required this.productName,
    this.description,
    required this.pricePcs,
    required this.pricePack,
    required this.priceBox,
    this.isActive = true,
  });

  bool get hasPackPrice => pricePack > 0;
  bool get hasBoxPrice => priceBox > 0;

  List<String> get availableUnits {
    final units = <String>[];
    if (hasPackPrice) units.add('pack');
    if (hasBoxPrice) units.add('box');
    return units.isEmpty ? ['box'] : units;
  }

  double getPriceByUnit(String unit) {
    switch (unit.toLowerCase()) {
      case 'box':
        return priceBox;
      case 'pack':
      default:
        return pricePack;
    }
  }

  factory ProductModel.fromJson(Map<String, dynamic> json) {
    return ProductModel(
      id: json['id'] is int ? json['id'] : (int.tryParse(json['id']?.toString() ?? '0') ?? 0),
      productName: json['product_name']?.toString() ?? '',
      description: json['description']?.toString(),
      pricePcs: (json['price_pcs'] is num)
          ? (json['price_pcs'] as num).toDouble()
          : double.tryParse(json['price_pcs']?.toString() ?? '0.0') ?? 0.0,
      pricePack: (json['price_pack'] is num)
          ? (json['price_pack'] as num).toDouble()
          : double.tryParse(json['price_pack']?.toString() ?? '0.0') ?? 0.0,
      priceBox: (json['price_box'] is num)
          ? (json['price_box'] as num).toDouble()
          : double.tryParse(json['price_box']?.toString() ?? '0.0') ?? 0.0,
      isActive: json['is_active'] == 1 || json['is_active'] == true,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'product_name': productName,
      'description': description,
      'price_pcs': pricePcs,
      'price_pack': pricePack,
      'price_box': priceBox,
      'is_active': isActive,
    };
  }
}
