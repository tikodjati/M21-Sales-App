import 'dart:io';
import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';
import 'package:provider/provider.dart';
import '../../../core/constants/app_colors.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/utils/formatters.dart';
import '../../../data/models/order_model.dart';
import '../../../data/models/order_return_model.dart';
import '../../../providers/order_provider.dart';
import '../../widgets/app_ui_components.dart';

class CreateReturnScreen extends StatefulWidget {
  final OrderModel order;
  final String initialReturnType; // 'delivery' atau 'billing'

  const CreateReturnScreen({
    super.key,
    required this.order,
    this.initialReturnType = 'delivery',
  });

  @override
  State<CreateReturnScreen> createState() => _CreateReturnScreenState();
}

class _CreateReturnScreenState extends State<CreateReturnScreen> {
  final ImagePicker _picker = ImagePicker();
  final TextEditingController _reasonController = TextEditingController();
  final TextEditingController _notesController = TextEditingController();
  final TextEditingController _refundAccountController = TextEditingController();
  final TextEditingController _adjustmentController = TextEditingController();

  late String _returnType;
  late String _resolution;
  final Map<int, int> _itemQuantities = {};
  final Map<int, String> _itemConditions = {};
  File? _photoFile;

  bool get _isOrderPaid => widget.order.payment?.isPaid == true;

  bool get _canDeductBill =>
      widget.order.payment != null &&
      !_isOrderPaid &&
      widget.order.remainingAmount > 0.01;

  bool get _canRefund =>
      widget.order.payment != null &&
      (_isOrderPaid || widget.order.paidAmount > 0.01);

  List<String> get _visibleResolutionKeys {
    if (_isOrderPaid) {
      return const ['replace_goods', 'refund_cash', 'refund_transfer'];
    }
    if (widget.order.paidAmount > 0.01) {
      return const ['deduct_bill', 'replace_goods', 'refund_cash', 'refund_transfer'];
    }
    return const ['deduct_bill', 'replace_goods'];
  }

  @override
  void initState() {
    super.initState();
    _returnType = widget.initialReturnType == 'billing' ? 'billing' : 'delivery';
    _resolution = _canDeductBill ? 'deduct_bill' : 'replace_goods';

    for (final item in widget.order.items) {
      if (item.id != null) {
        _itemQuantities[item.id!] = 0;
        _itemConditions[item.id!] = 'damaged';
      }
    }
  }

  @override
  void dispose() {
    _reasonController.dispose();
    _notesController.dispose();
    _refundAccountController.dispose();
    _adjustmentController.dispose();
    super.dispose();
  }

  int get _selectedItemsTotalQty =>
      _itemQuantities.values.fold(0, (sum, qty) => sum + qty);

  double get _itemsReturnSubtotal {
    double sum = 0.0;
    for (final item in widget.order.items) {
      final id = item.id;
      if (id == null) continue;
      final qty = _itemQuantities[id] ?? 0;
      if (qty > 0) {
        sum += item.netUnitPrice * qty;
      }
    }
    return sum;
  }

  double get _parsedAdjustmentAmount {
    final digits = _adjustmentController.text.replaceAll(RegExp(r'[^0-9]'), '');
    if (digits.isEmpty) return 0.0;
    return double.tryParse(digits) ?? 0.0;
  }

  double get _estimatedTotal {
    if (_selectedItemsTotalQty > 0) return _itemsReturnSubtotal;
    if (_returnType == 'billing') return _parsedAdjustmentAmount;
    return 0.0;
  }

  Future<void> _pickPhoto(ImageSource source) async {
    try {
      final picked = await _picker.pickImage(
        source: source,
        maxWidth: 1600,
        imageQuality: 82,
      );
      if (picked != null && mounted) {
        setState(() => _photoFile = File(picked.path));
      }
    } catch (_) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: const Text('Gagal mengambil foto bukti retur.'),
          backgroundColor: AppColors.danger,
        ),
      );
    }
  }

  Future<void> _handleSubmit() async {
    final reason = _reasonController.text.trim();
    if (reason.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: const Text('Pilih atau tulis alasan retur terlebih dahulu.'),
          backgroundColor: AppColors.warning,
        ),
      );
      return;
    }

    final selectedItemsPayload = <Map<String, dynamic>>[];
    for (final item in widget.order.items) {
      final id = item.id;
      if (id == null) continue;
      final qty = _itemQuantities[id] ?? 0;
      if (qty > 0) {
        selectedItemsPayload.add({
          'order_item_id': id,
          'quantity': qty,
          'item_condition': _itemConditions[id] ?? 'damaged',
        });
      }
    }

    if (_returnType == 'delivery' && selectedItemsPayload.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: const Text('Pilih minimal 1 item barang untuk Retur Kiriman.'),
          backgroundColor: AppColors.warning,
        ),
      );
      return;
    }

    final adjustment = selectedItemsPayload.isEmpty ? _parsedAdjustmentAmount : null;
    if (_returnType == 'billing' &&
        selectedItemsPayload.isEmpty &&
        (adjustment == null || adjustment <= 0)) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: const Text('Pilih item barang atau isi nominal penyesuaian tagihan.'),
          backgroundColor: AppColors.warning,
        ),
      );
      return;
    }

    final totalEstimate = _estimatedTotal;
    if (_resolution == 'deduct_bill' &&
        totalEstimate > widget.order.remainingAmount + 0.01) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            'Nilai retur melebihi sisa tagihan (${CurrencyFormatter.format(widget.order.remainingAmount)}). Pilih Tukar Barang atau Refund.',
          ),
          backgroundColor: AppColors.danger,
        ),
      );
      return;
    }

    if ((_resolution == 'refund_cash' || _resolution == 'refund_transfer') &&
        (!_canRefund || totalEstimate > widget.order.paidAmount + 0.01)) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            'Nominal refund melebihi jumlah yang sudah dibayar toko (${CurrencyFormatter.format(widget.order.paidAmount)}).',
          ),
          backgroundColor: AppColors.danger,
        ),
      );
      return;
    }

    final refundAccount = _refundAccountController.text.trim();
    if (_resolution == 'refund_transfer' && refundAccount.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: const Text('Isi rekening tujuan transfer toko untuk Refund Transfer.'),
          backgroundColor: AppColors.warning,
        ),
      );
      return;
    }

    final confirmed = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Konfirmasi Pengajuan Retur'),
        content: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text(
                '${widget.order.storeName ?? "Toko"} (#${widget.order.orderNumber})',
                style: TextStyle(fontSize: 13, color: AppColors.textSecondary),
              ),
              const SizedBox(height: 12),
              Container(
                padding: const EdgeInsets.all(14),
                decoration: BoxDecoration(
                  color: AppColors.inputFill,
                  borderRadius: BorderRadius.circular(10),
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'Estimasi Nilai Retur',
                      style: TextStyle(fontSize: 12, color: AppColors.textMuted),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      CurrencyFormatter.format(totalEstimate),
                      style: TextStyle(
                        fontFamily: AppTheme.displayFontFamily,
                        fontSize: 22,
                        fontWeight: FontWeight.w700,
                        color: AppColors.primary,
                        fontFeatures: AppTheme.tabularFigures,
                      ),
                    ),
                    const SizedBox(height: 4),
                    Text(
                      CurrencyFormatter.toIndonesianWords(totalEstimate.round()),
                      style: TextStyle(
                        fontSize: 12,
                        fontStyle: FontStyle.italic,
                        color: AppColors.textSecondary,
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 12),
              Text(
                'Jenis: ${OrderReturnModel.typeLabels[_returnType]}',
                style: TextStyle(fontSize: 13, color: AppColors.textPrimary),
              ),
              const SizedBox(height: 4),
              Text(
                'Penyelesaian: ${OrderReturnModel.resolutionLabels[_resolution]}',
                style: TextStyle(fontSize: 13, color: AppColors.textPrimary),
              ),
              if (_resolution == 'refund_transfer' && refundAccount.isNotEmpty) ...[
                const SizedBox(height: 4),
                Text(
                  'Rekening Refund: $refundAccount',
                  style: TextStyle(fontSize: 13, color: AppColors.textPrimary),
                ),
              ],
              const SizedBox(height: 4),
              Text(
                'Alasan: $reason',
                style: TextStyle(fontSize: 13, color: AppColors.textSecondary),
              ),
              const SizedBox(height: 10),
              Text(
                'Pengajuan wajib mendapat persetujuan (approval) Admin terlebih dahulu sebelum diproses.',
                style: TextStyle(fontSize: 12, color: AppColors.textMuted),
              ),
            ],
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(ctx, false),
            child: const Text('Periksa Lagi'),
          ),
          ElevatedButton(
            style: ElevatedButton.styleFrom(
              backgroundColor: AppColors.primaryButton,
              foregroundColor: Colors.white,
            ),
            onPressed: () => Navigator.pop(ctx, true),
            child: const Text('Kirim Pengajuan'),
          ),
        ],
      ),
    );

    if (confirmed != true || !mounted) return;

    final rawNotes = _notesController.text.trim();
    final combinedNotes = (_resolution == 'refund_transfer' && refundAccount.isNotEmpty)
        ? (rawNotes.isNotEmpty
            ? 'Rekening Refund: $refundAccount\n$rawNotes'
            : 'Rekening Refund: $refundAccount')
        : rawNotes;

    final provider = context.read<OrderProvider>();
    final success = await provider.submitReturn(
      orderId: widget.order.id,
      returnType: _returnType,
      resolution: _resolution,
      reason: reason,
      notes: combinedNotes,
      adjustmentAmount: adjustment,
      items: selectedItemsPayload,
      photoFile: _photoFile,
    );

    if (!mounted) return;
    if (success) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            provider.lastReturnMessage ??
                'Pengajuan retur berhasil dikirim dan menunggu persetujuan Admin.',
          ),
          backgroundColor: AppColors.success,
        ),
      );
      Navigator.pop(context, true);
    } else {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(provider.errorMessage ?? 'Gagal mengirim pengajuan retur.'),
          backgroundColor: AppColors.danger,
        ),
      );
    }
  }

  Widget _buildItemRow(OrderItemModel item) {
    final itemId = item.id;
    final qty = itemId != null ? (_itemQuantities[itemId] ?? 0) : 0;
    final condition = itemId != null ? (_itemConditions[itemId] ?? 'damaged') : 'damaged';
    final maxQty = item.returnableQuantity;
    final disabled = itemId == null || maxQty <= 0;

    return Container(
      padding: const EdgeInsets.all(12),
      margin: const EdgeInsets.only(bottom: 10),
      decoration: BoxDecoration(
        color: qty > 0 ? AppColors.primarySurface : AppColors.inputFill,
        borderRadius: BorderRadius.circular(10),
        border: Border.all(
          color: qty > 0 ? AppColors.primary.withValues(alpha: 0.4) : AppColors.border,
        ),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            item.productName,
            style: TextStyle(
              fontWeight: FontWeight.w700,
              fontSize: 13.5,
              color: AppColors.textPrimary,
            ),
          ),
          const SizedBox(height: 4),
          Wrap(
            spacing: 8,
            runSpacing: 4,
            children: [
              Text(
                'Dipesan: ${item.quantity} ${item.unit.toUpperCase()}',
                style: TextStyle(fontSize: 12, color: AppColors.textMuted),
              ),
              Text(
                'Tersedia retur: $maxQty',
                style: TextStyle(
                  fontSize: 12,
                  fontWeight: FontWeight.w600,
                  color: maxQty > 0 ? AppColors.success : AppColors.danger,
                ),
              ),
              Text(
                '${CurrencyFormatter.format(item.netUnitPrice)}/${item.unit.toUpperCase()}',
                style: TextStyle(
                  fontSize: 12,
                  color: AppColors.textSecondary,
                  fontFeatures: AppTheme.tabularFigures,
                ),
              ),
            ],
          ),
          const SizedBox(height: 10),
          Wrap(
            alignment: WrapAlignment.spaceBetween,
            crossAxisAlignment: WrapCrossAlignment.center,
            spacing: 12,
            runSpacing: 8,
            children: [
              Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  _StepperButton(
                    icon: Icons.remove_rounded,
                    enabled: !disabled && qty > 0,
                    onTap: () => setState(() => _itemQuantities[itemId!] = qty - 1),
                  ),
                  SizedBox(
                    width: 44,
                    child: Text(
                      '$qty',
                      textAlign: TextAlign.center,
                      style: TextStyle(
                        fontSize: 15,
                        fontWeight: FontWeight.w700,
                        color: AppColors.textPrimary,
                        fontFeatures: AppTheme.tabularFigures,
                      ),
                    ),
                  ),
                  _StepperButton(
                    icon: Icons.add_rounded,
                    enabled: !disabled && qty < maxQty,
                    onTap: () => setState(() => _itemQuantities[itemId!] = qty + 1),
                  ),
                ],
              ),
              if (qty > 0)
                Text(
                  CurrencyFormatter.format(item.netUnitPrice * qty),
                  style: TextStyle(
                    fontWeight: FontWeight.w700,
                    fontSize: 14,
                    color: AppColors.primary,
                    fontFeatures: AppTheme.tabularFigures,
                  ),
                ),
            ],
          ),
          if (qty > 0 && itemId != null) ...[
            const SizedBox(height: 10),
            Wrap(
              spacing: 6,
              runSpacing: 6,
              children: OrderReturnModel.conditionLabels.entries.map((entry) {
                final selected = condition == entry.key;
                return TactileFilterChip(
                  label: entry.value,
                  selected: selected,
                  onTap: () => setState(() => _itemConditions[itemId] = entry.key),
                );
              }).toList(),
            ),
          ],
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final order = widget.order;
    final orderProvider = context.watch<OrderProvider>();
    final presetReasons = _returnType == 'delivery'
        ? OrderReturnModel.deliveryReasons
        : OrderReturnModel.billingReasons;
    final estimated = _estimatedTotal;

    return Scaffold(
      appBar: AppBar(
        title: const Text('Ajukan Retur'),
      ),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(16, 14, 16, 28),
        children: [
          ResponsiveConstrainedBody(
            maxWidth: 760,
            padding: EdgeInsets.zero,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                // Order Summary Card
                SculptedCard(
                  padding: const EdgeInsets.all(14),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Wrap(
                        alignment: WrapAlignment.spaceBetween,
                        crossAxisAlignment: WrapCrossAlignment.center,
                        spacing: 8,
                        runSpacing: 4,
                        children: [
                          Text(
                            order.storeName ?? 'Toko',
                            style: TextStyle(
                              fontWeight: FontWeight.w700,
                              fontSize: 15,
                              color: AppColors.textPrimary,
                            ),
                          ),
                          StatusTag(
                            label: '#${order.orderNumber}',
                            icon: Icons.receipt_long_outlined,
                            foreground: AppColors.primary,
                            background: AppColors.primarySurface,
                          ),
                        ],
                      ),
                      const SizedBox(height: 8),
                      Wrap(
                        spacing: 14,
                        runSpacing: 4,
                        children: [
                          Text(
                            'Tagihan Bersih: ${CurrencyFormatter.format(order.netAmount)}',
                            style: TextStyle(
                              fontSize: 12.5,
                              color: AppColors.textSecondary,
                              fontFeatures: AppTheme.tabularFigures,
                            ),
                          ),
                          Text(
                            _isOrderPaid
                                ? 'Status: Lunas'
                                : 'Sisa: ${CurrencyFormatter.format(order.remainingAmount)}',
                            style: TextStyle(
                              fontSize: 12.5,
                              fontWeight: FontWeight.w700,
                              color: _isOrderPaid ? AppColors.success : AppColors.danger,
                              fontFeatures: AppTheme.tabularFigures,
                            ),
                          ),
                        ],
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 14),

                // Jenis Retur & Penyelesaian
                SculptedCard(
                  padding: const EdgeInsets.all(14),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        'Jenis Retur',
                        style: TextStyle(
                          fontWeight: FontWeight.w700,
                          fontSize: 13.5,
                          color: AppColors.textPrimary,
                        ),
                      ),
                      const SizedBox(height: 10),
                      TactileSegmentedControl(
                        labels: const ['Retur Kiriman', 'Retur Tagihan'],
                        selectedIndex: _returnType == 'delivery' ? 0 : 1,
                        onChanged: (idx) {
                          setState(() {
                            _returnType = idx == 0 ? 'delivery' : 'billing';
                          });
                        },
                      ),
                      const SizedBox(height: 8),
                      Text(
                        _returnType == 'delivery'
                            ? 'Untuk barang rusak, kemasan bocor, kadaluwarsa, salah kirim, atau kurang kirim.'
                            : 'Untuk koreksi nominal tagihan nota atau barang dikembalikan saat penagihan.',
                        style: TextStyle(fontSize: 12, color: AppColors.textMuted),
                      ),
                      const SizedBox(height: 14),
                      Text(
                        'Opsi Penyelesaian',
                        style: TextStyle(
                          fontWeight: FontWeight.w700,
                          fontSize: 13.5,
                          color: AppColors.textPrimary,
                        ),
                      ),
                      const SizedBox(height: 8),
                      Wrap(
                        spacing: 8,
                        runSpacing: 8,
                        children: _visibleResolutionKeys.map((resKey) {
                          final label = OrderReturnModel.resolutionLabels[resKey] ?? resKey;
                          final selected = _resolution == resKey;
                          return TactileFilterChip(
                            label: label,
                            selected: selected,
                            onTap: () => setState(() => _resolution = resKey),
                          );
                        }).toList(),
                      ),
                      const SizedBox(height: 8),
                      Text(
                        _isOrderPaid
                            ? 'Nota sudah lunas: pilih Tukar Barang, Refund Tunai, atau Refund Transfer. Wajib approval Admin.'
                            : 'Nota belum lunas: pilih Potong Tagihan atau Tukar Barang. Wajib approval Admin.',
                        style: TextStyle(fontSize: 12, color: AppColors.textMuted),
                      ),
                      if (_resolution == 'refund_transfer') ...[
                        const SizedBox(height: 12),
                        TextField(
                          controller: _refundAccountController,
                          decoration: const InputDecoration(
                            labelText: 'Rekening Tujuan Refund Toko',
                            hintText: 'Contoh: BRI 1234-01-000123 a.n. Toko Makmur',
                          ),
                        ),
                      ],
                    ],
                  ),
                ),
                const SizedBox(height: 14),

                // Items Selection
                SculptedCard(
                  padding: const EdgeInsets.all(14),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        _returnType == 'delivery'
                            ? 'Pilih Barang Diretur'
                            : 'Pilih Barang (Opsional untuk Retur Tagihan)',
                        style: TextStyle(
                          fontWeight: FontWeight.w700,
                          fontSize: 13.5,
                          color: AppColors.textPrimary,
                        ),
                      ),
                      const SizedBox(height: 10),
                      if (order.items.isEmpty)
                        Text(
                          'Tidak ada rincian item pada nota ini.',
                          style: TextStyle(fontSize: 12.5, color: AppColors.textMuted),
                        )
                      else
                        ...order.items.map(_buildItemRow),
                    ],
                  ),
                ),

                // Direct Billing Adjustment (billing mode & no items selected)
                if (_returnType == 'billing' && _selectedItemsTotalQty == 0) ...[
                  const SizedBox(height: 14),
                  SculptedCard(
                    padding: const EdgeInsets.all(14),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          'Nominal Penyesuaian Tagihan',
                          style: TextStyle(
                            fontWeight: FontWeight.w700,
                            fontSize: 13.5,
                            color: AppColors.textPrimary,
                          ),
                        ),
                        const SizedBox(height: 4),
                        Text(
                          'Isi nominal potongan jika koreksi tagihan tidak merujuk item tertentu.',
                          style: TextStyle(fontSize: 12, color: AppColors.textMuted),
                        ),
                        const SizedBox(height: 10),
                        TextField(
                          controller: _adjustmentController,
                          keyboardType: TextInputType.number,
                          inputFormatters: [RupiahThousandsInputFormatter()],
                          onChanged: (_) => setState(() {}),
                          decoration: const InputDecoration(
                            prefixText: 'Rp ',
                            hintText: 'contoh: 50.000',
                          ),
                        ),
                        if (_parsedAdjustmentAmount > 0) ...[
                          const SizedBox(height: 6),
                          Text(
                            CurrencyFormatter.toIndonesianWords(_parsedAdjustmentAmount.round()),
                            style: TextStyle(
                              fontSize: 12,
                              fontStyle: FontStyle.italic,
                              color: AppColors.primary,
                            ),
                          ),
                        ],
                      ],
                    ),
                  ),
                ],
                const SizedBox(height: 14),

                // Reason, Notes & Photo
                SculptedCard(
                  padding: const EdgeInsets.all(14),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        'Alasan Retur',
                        style: TextStyle(
                          fontWeight: FontWeight.w700,
                          fontSize: 13.5,
                          color: AppColors.textPrimary,
                        ),
                      ),
                      const SizedBox(height: 8),
                      Wrap(
                        spacing: 6,
                        runSpacing: 6,
                        children: presetReasons.map((preset) {
                          final active = _reasonController.text.trim() == preset;
                          return TactileFilterChip(
                            label: preset,
                            selected: active,
                            onTap: () => setState(() => _reasonController.text = preset),
                          );
                        }).toList(),
                      ),
                      const SizedBox(height: 10),
                      TextField(
                        controller: _reasonController,
                        onChanged: (_) => setState(() {}),
                        decoration: const InputDecoration(
                          labelText: 'Alasan utama',
                          hintText: 'Tulis alasan retur secara singkat...',
                        ),
                      ),
                      const SizedBox(height: 12),
                      TextField(
                        controller: _notesController,
                        maxLines: 3,
                        decoration: const InputDecoration(
                          labelText: 'Kronologi / Catatan (Opsional)',
                          hintText: 'Contoh: 2 pack kardus basah saat tiba di toko',
                        ),
                      ),
                      const SizedBox(height: 14),
                      Text(
                        'Foto Bukti Barang / Nota (Opsional)',
                        style: TextStyle(
                          fontWeight: FontWeight.w700,
                          fontSize: 13,
                          color: AppColors.textPrimary,
                        ),
                      ),
                      const SizedBox(height: 8),
                      Wrap(
                        spacing: 8,
                        runSpacing: 8,
                        children: [
                          OutlinedButton.icon(
                            icon: const Icon(Icons.camera_alt_outlined, size: 17),
                            label: const Text('Kamera'),
                            onPressed: () => _pickPhoto(ImageSource.camera),
                          ),
                          OutlinedButton.icon(
                            icon: const Icon(Icons.photo_library_outlined, size: 17),
                            label: const Text('Galeri'),
                            onPressed: () => _pickPhoto(ImageSource.gallery),
                          ),
                          if (_photoFile != null)
                            OutlinedButton.icon(
                              icon: Icon(Icons.delete_outline, size: 17, color: AppColors.danger),
                              label: Text('Hapus', style: TextStyle(color: AppColors.danger)),
                              onPressed: () => setState(() => _photoFile = null),
                            ),
                        ],
                      ),
                      if (_photoFile != null) ...[
                        const SizedBox(height: 10),
                        ClipRRect(
                          borderRadius: BorderRadius.circular(8),
                          child: Image.file(
                            _photoFile!,
                            height: 160,
                            width: double.infinity,
                            fit: BoxFit.cover,
                          ),
                        ),
                      ],
                    ],
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
      bottomNavigationBar: SafeArea(
        top: false,
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
          decoration: BoxDecoration(
            color: AppColors.surface,
            border: Border(top: BorderSide(color: AppColors.border)),
          ),
          child: Align(
            alignment: Alignment.center,
            heightFactor: 1.0,
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 760),
              child: SizedBox(
                width: double.infinity,
                child: Wrap(
                  alignment: WrapAlignment.spaceBetween,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  spacing: 12,
                  runSpacing: 10,
                  children: [
                    Column(
                      mainAxisSize: MainAxisSize.min,
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          'Estimasi Nilai Retur',
                          style: TextStyle(fontSize: 11.5, color: AppColors.textMuted),
                        ),
                        Text(
                          CurrencyFormatter.format(estimated),
                          style: TextStyle(
                            fontFamily: AppTheme.displayFontFamily,
                            fontSize: 18,
                            fontWeight: FontWeight.w700,
                            color: AppColors.primary,
                            fontFeatures: AppTheme.tabularFigures,
                          ),
                        ),
                      ],
                    ),
                    ElevatedButton.icon(
                      style: ElevatedButton.styleFrom(
                        backgroundColor: AppColors.primaryButton,
                        foregroundColor: Colors.white,
                      ),
                      icon: orderProvider.isSubmittingReturn
                          ? const SizedBox(
                              width: 16,
                              height: 16,
                              child: CircularProgressIndicator(color: Colors.white, strokeWidth: 2),
                            )
                          : const Icon(Icons.assignment_return_outlined, size: 18),
                      label: const Text('Ajukan Retur'),
                      onPressed: orderProvider.isSubmittingReturn ? null : _handleSubmit,
                    ),
                  ],
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class _StepperButton extends StatelessWidget {
  final IconData icon;
  final bool enabled;
  final VoidCallback onTap;

  const _StepperButton({
    required this.icon,
    required this.enabled,
    required this.onTap,
  });

  @override
  Widget build(BuildContext context) {
    return Material(
      color: enabled ? AppColors.surface : AppColors.surfaceVariant,
      borderRadius: BorderRadius.circular(8),
      child: InkWell(
        borderRadius: BorderRadius.circular(8),
        onTap: enabled ? onTap : null,
        child: Container(
          width: 38,
          height: 38,
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(8),
            border: Border.all(color: AppColors.border),
          ),
          child: Icon(
            icon,
            size: 18,
            color: enabled ? AppColors.textPrimary : AppColors.textMuted,
          ),
        ),
      ),
    );
  }
}
