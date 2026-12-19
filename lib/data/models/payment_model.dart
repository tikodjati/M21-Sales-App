class PaymentModel {
  final int id;
  final int orderId;
  final String paymentMethod; // 'cash', 'tempo', 'transfer'
  final String paymentStatus; // 'pending', 'paid', 'overdue'
  final double paidAmount;
  final double? remainingAmount;
  final DateTime? dueDate;
  final String? bankAccountDestination;
  final String? proofOfTransferUrl;

  PaymentModel({
    required this.id,
    required this.orderId,
    required this.paymentMethod,
    required this.paymentStatus,
    this.paidAmount = 0.0,
    this.remainingAmount,
    this.dueDate,
    this.bankAccountDestination,
    this.proofOfTransferUrl,
  });

  bool get isPaid => paymentStatus.toLowerCase() == 'paid';

  bool get hasPartialPayment => !isPaid && paidAmount > 0;

  bool get isOverdue {
    if (isPaid) return false;
    if (paymentStatus.toLowerCase() == 'overdue') return true;
    if (paymentMethod.toLowerCase() == 'tempo' && dueDate != null) {
      final now = DateTime.now();
      final today = DateTime(now.year, now.month, now.day);
      final dueDay = DateTime(dueDate!.year, dueDate!.month, dueDate!.day);
      return today.isAfter(dueDay);
    }
    return false;
  }

  int get overdueDays {
    if (!isOverdue || dueDate == null) return 0;
    final now = DateTime.now();
    final today = DateTime(now.year, now.month, now.day);
    final dueDay = DateTime(dueDate!.year, dueDate!.month, dueDate!.day);
    final diff = today.difference(dueDay).inDays;
    return diff > 0 ? diff : 0;
  }

  factory PaymentModel.fromJson(Map<String, dynamic> json) {
    final rawPaid = json['paid_amount'];
    final parsedPaid = (rawPaid is num)
        ? rawPaid.toDouble()
        : (double.tryParse(rawPaid?.toString() ?? '0') ?? 0.0);
    final rawRem = json['remaining_amount'];
    final parsedRem = rawRem == null
        ? null
        : ((rawRem is num) ? rawRem.toDouble() : double.tryParse(rawRem.toString()));

    return PaymentModel(
      id: json['id'] is int ? json['id'] : (int.tryParse(json['id']?.toString() ?? '0') ?? 0),
      orderId: json['order_id'] is int ? json['order_id'] : (int.tryParse(json['order_id']?.toString() ?? '0') ?? 0),
      paymentMethod: json['payment_method']?.toString() ?? 'cash',
      paymentStatus: json['payment_status']?.toString() ?? 'pending',
      paidAmount: parsedPaid < 0 ? 0.0 : parsedPaid,
      remainingAmount: parsedRem != null ? (parsedRem < 0 ? 0.0 : parsedRem) : null,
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
      'paid_amount': paidAmount,
      if (remainingAmount != null) 'remaining_amount': remainingAmount,
      'due_date': dueDate?.toIso8601String(),
      'bank_account_destination': bankAccountDestination,
      'proof_of_transfer_url': proofOfTransferUrl,
    };
  }
}
