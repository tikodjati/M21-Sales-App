class OrderReturnItemModel {
  final int? id;
  final int? orderItemId;
  final int productId;
  final String productName;
  final String unit;
  final int quantity;
  final double unitPrice;
  final String itemCondition;
  final String conditionLabel;
  final double subtotal;

  const OrderReturnItemModel({
    this.id,
    this.orderItemId,
    required this.productId,
    required this.productName,
    required this.unit,
    required this.quantity,
    required this.unitPrice,
    required this.itemCondition,
    required this.conditionLabel,
    required this.subtotal,
  });

  factory OrderReturnItemModel.fromJson(Map<String, dynamic> json) {
    final condition = json['item_condition']?.toString() ?? 'damaged';
    return OrderReturnItemModel(
      id: json['id'] is int ? json['id'] : int.tryParse(json['id']?.toString() ?? ''),
      orderItemId: json['order_item_id'] is int
          ? json['order_item_id']
          : int.tryParse(json['order_item_id']?.toString() ?? ''),
      productId: json['product_id'] is int
          ? json['product_id']
          : (int.tryParse(json['product_id']?.toString() ?? '0') ?? 0),
      productName: json['product_name']?.toString() ??
          json['product']?['product_name']?.toString() ??
          'Produk',
      unit: json['unit']?.toString() ?? 'pack',
      quantity: json['quantity'] is int
          ? json['quantity']
          : (int.tryParse(json['quantity']?.toString() ?? '1') ?? 1),
      unitPrice: (json['unit_price'] is num)
          ? (json['unit_price'] as num).toDouble()
          : (double.tryParse(json['unit_price']?.toString() ?? '0.0') ?? 0.0),
      itemCondition: condition,
      conditionLabel: json['condition_label']?.toString() ??
          OrderReturnModel.conditionLabels[condition] ??
          condition,
      subtotal: (json['subtotal'] is num)
          ? (json['subtotal'] as num).toDouble()
          : (double.tryParse(json['subtotal']?.toString() ?? '0.0') ?? 0.0),
    );
  }
}

class OrderReturnModel {
  static const Map<String, String> typeLabels = {
    'delivery': 'Retur Kiriman',
    'billing': 'Retur Tagihan',
  };

  static const Map<String, String> resolutionLabels = {
    'deduct_bill': 'Potong Tagihan',
    'replace_goods': 'Tukar Barang',
    'refund_cash': 'Refund Tunai',
    'refund_transfer': 'Refund Transfer',
  };

  static const Map<String, String> conditionLabels = {
    'damaged': 'Rusak / Bocor',
    'expired': 'Kadaluwarsa',
    'good': 'Baik (Salah Kirim)',
    'missing': 'Kurang Kirim',
  };

  static const List<String> deliveryReasons = [
    'Barang rusak / kemasan bocor saat pengiriman',
    'Produk mendekati atau lewat tanggal kadaluwarsa',
    'Salah kirim item atau satuan',
    'Jumlah kiriman kurang dari nota',
  ];

  static const List<String> billingReasons = [
    'Selisih harga / salah hitung tagihan',
    'Penyesuaian diskon / potongan tagihan',
    'Barang dikembalikan saat penagihan',
  ];

  final int id;
  final String returnNumber;
  final int orderId;
  final String orderNumber;
  final int storeId;
  final String storeName;
  final int userId;
  final String submittedBy;
  final String returnType; // 'delivery' | 'billing'
  final String returnTypeLabel;
  final String resolution; // 'deduct_bill' | 'replace_goods' | 'store_credit' | 'refund'
  final String resolutionLabel;
  final String status; // 'pending' | 'approved' | 'rejected'
  final String statusLabel;
  final double totalReturnAmount;
  final String reason;
  final String? notes;
  final String? adminNote;
  final String? photoUrl;
  final String? approvedByName;
  final DateTime? approvedAt;
  final DateTime createdAt;
  final List<OrderReturnItemModel> items;

  const OrderReturnModel({
    required this.id,
    required this.returnNumber,
    required this.orderId,
    required this.orderNumber,
    required this.storeId,
    required this.storeName,
    required this.userId,
    required this.submittedBy,
    required this.returnType,
    required this.returnTypeLabel,
    required this.resolution,
    required this.resolutionLabel,
    required this.status,
    required this.statusLabel,
    required this.totalReturnAmount,
    required this.reason,
    this.notes,
    this.adminNote,
    this.photoUrl,
    this.approvedByName,
    this.approvedAt,
    required this.createdAt,
    this.items = const [],
  });

  bool get isPending => status == 'pending';
  bool get isApproved => status == 'approved';
  bool get isRejected => status == 'rejected';
  bool get isDelivery => returnType == 'delivery';

  factory OrderReturnModel.fromJson(Map<String, dynamic> json) {
    final rawItems = json['items'] as List? ?? [];
    final parsedItems = rawItems
        .whereType<Map>()
        .map((m) => OrderReturnItemModel.fromJson(Map<String, dynamic>.from(m)))
        .toList();

    final type = json['return_type']?.toString() ?? 'delivery';
    final res = json['resolution']?.toString() ?? 'deduct_bill';
    final st = json['status']?.toString() ?? 'pending';

    return OrderReturnModel(
      id: json['id'] is int ? json['id'] : (int.tryParse(json['id']?.toString() ?? '0') ?? 0),
      returnNumber: json['return_number']?.toString() ?? '',
      orderId: json['order_id'] is int
          ? json['order_id']
          : (int.tryParse(json['order_id']?.toString() ?? '0') ?? 0),
      orderNumber: json['order_number']?.toString() ?? '-',
      storeId: json['store_id'] is int
          ? json['store_id']
          : (int.tryParse(json['store_id']?.toString() ?? '0') ?? 0),
      storeName: json['store_name']?.toString() ?? 'Toko',
      userId: json['user_id'] is int
          ? json['user_id']
          : (int.tryParse(json['user_id']?.toString() ?? '0') ?? 0),
      submittedBy: json['submitted_by']?.toString() ?? 'Sales',
      returnType: type,
      returnTypeLabel: json['return_type_label']?.toString() ?? typeLabels[type] ?? type,
      resolution: res,
      resolutionLabel: json['resolution_label']?.toString() ?? resolutionLabels[res] ?? res,
      status: st,
      statusLabel: json['status_label']?.toString() ??
          (st == 'approved' ? 'Disetujui' : (st == 'rejected' ? 'Ditolak' : 'Menunggu')),
      totalReturnAmount: (json['total_return_amount'] is num)
          ? (json['total_return_amount'] as num).toDouble()
          : (double.tryParse(json['total_return_amount']?.toString() ?? '0.0') ?? 0.0),
      reason: json['reason']?.toString() ?? '',
      notes: json['notes']?.toString(),
      adminNote: json['admin_note']?.toString(),
      photoUrl: json['photo_url']?.toString(),
      approvedByName: json['approved_by_name']?.toString(),
      approvedAt: json['approved_at'] != null
          ? DateTime.tryParse(json['approved_at'].toString())?.toLocal()
          : null,
      createdAt: json['created_at'] != null
          ? (DateTime.tryParse(json['created_at'].toString())?.toLocal() ?? DateTime.now())
          : DateTime.now(),
      items: parsedItems,
    );
  }
}
