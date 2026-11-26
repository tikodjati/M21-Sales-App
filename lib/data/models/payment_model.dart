class PaymentModel {
  final int id;
  final int orderId;
  final String paymentMethod; // 'cash', 'tempo', 'transfer'
  final String paymentStatus; // 'pending', 'paid', 'overdue'
  final DateTime? dueDate;
  final String? bankAccountDestination;
  final String? proofOfTransferUrl;

  PaymentModel({
    required this.id,
    required this.orderId,
    required this.paymentMethod,
    required this.paymentStatus,
    this.dueDate,
    this.bankAccountDestination,
    this.proofOfTransferUrl,
  });

  bool get isOverdue {
    if (paymentStatus.toLowerCase() == 'overdue') return true;
    if (paymentMethod.toLowerCase() == 'tempo' && dueDate != null) {
      final now = DateTime.now();
      final today = DateTime(now.year, now.month, now.day);
      final dueDay = DateTime(dueDate!.year, dueDate!.month, dueDate!.day);
      return today.isAfter(dueDay) && paymentStatus.toLowerCase() != 'paid';
    }
    return false;
  }

  factory PaymentModel.fromJson(Map<String, dynamic> json) {
    return PaymentModel(
      id: json['id'] is int ? json['id'] : (int.tryParse(json['id']?.toString() ?? '0') ?? 0),
      orderId: json['order_id'] is int ? json['order_id'] : (int.tryParse(json['order_id']?.toString() ?? '0') ?? 0),
      paymentMethod: json['payment_method']?.toString() ?? 'cash',
      paymentStatus: json['payment_status']?.toString() ?? 'pending',
      dueDate: json['due_date'] != null ? DateTime.tryParse(json['due_date'].toString()) : null,
      bankAccountDestination: json['bank_account_destination']?.toString(),
      proofOfTransferUrl: json['proof_of_transfer_url']?.toString(),
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'order_id': orderId,
      'payment_method': paymentMethod,
      'payment_status': paymentStatus,
      'due_date': dueDate?.toIso8601String(),
      'bank_account_destination': bankAccountDestination,
      'proof_of_transfer_url': proofOfTransferUrl,
    };
  }
}
