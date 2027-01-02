import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../../core/constants/app_colors.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/utils/formatters.dart';
import '../../../data/models/order_model.dart';
import '../../../providers/order_provider.dart';
import '../../widgets/app_ui_components.dart';
import 'create_return_screen.dart';
import 'return_list_screen.dart';

class OrderListScreen extends StatefulWidget {
  const OrderListScreen({super.key});

  @override
  State<OrderListScreen> createState() => _OrderListScreenState();
}

class _OrderListScreenState extends State<OrderListScreen> {
  final TextEditingController _searchController = TextEditingController();
  String _selectedFilter = 'all';
  String _searchQuery = '';
  DateTime? _selectedDate;

  DateTime _dateOnly(DateTime dt) => DateTime(dt.year, dt.month, dt.day);

  bool _isSameDay(DateTime? a, DateTime b) {
    if (a == null) return false;
    final local = a.toLocal();
    return local.year == b.year && local.month == b.month && local.day == b.day;
  }

  List<OrderModel> _ordersByDate(List<OrderModel> orders, DateTime? targetDate) {
    if (targetDate == null) return orders;
    return orders.where((o) => _isSameDay(o.createdAt, targetDate)).toList();
  }

  Future<void> _pickFilterDate() async {
    final now = DateTime.now();
    final picked = await showDatePicker(
      context: context,
      initialDate: _selectedDate ?? now,
      firstDate: DateTime(2024, 1, 1),
      lastDate: DateTime(now.year + 1, 12, 31),
      helpText: 'Pilih Tanggal Eksekusi PO',
      cancelText: 'Batal',
      confirmText: 'Terapkan',
    );
    if (picked != null && mounted) {
      setState(() => _selectedDate = _dateOnly(picked));
    }
  }

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      final provider = context.read<OrderProvider>();
      provider.fetchOrders();
      provider.fetchReturns();
    });
  }

  @override
  void dispose() {
    _searchController.dispose();
    super.dispose();
  }

  List<OrderModel> _ordersByCategory(List<OrderModel> orders, String filter) {
    switch (filter) {
      case 'approved':
        return orders.where((o) => !o.isCancelled).toList();
      case 'tempo':
        return orders.where((o) => o.payment?.paymentMethod == 'tempo' && !o.isCancelled).toList();
      case 'cancelled':
        return orders.where((o) => o.isCancelled).toList();
      default:
        return orders;
    }
  }

  List<OrderModel> _applyFilter(List<OrderModel> orders) {
    final byDate = _ordersByDate(orders, _selectedDate);
    final byCategory = _ordersByCategory(byDate, _selectedFilter);
    final q = _searchQuery.trim().toLowerCase();
    if (q.isEmpty) return byCategory;
    return byCategory.where((o) {
      final storeName = (o.storeName ?? '').toLowerCase();
      final orderNo = o.orderNumber.toLowerCase();
      return storeName.contains(q) || orderNo.contains(q);
    }).toList();
  }

  Widget _buildPoSummaryCard({
    required List<OrderModel> allOrders,
    required List<OrderModel> dateOrders,
    required DateTime today,
  }) {
    final todayOrders = _ordersByDate(allOrders, today);
    final activeToday = todayOrders.where((o) => !o.isCancelled).toList();
    final todayPoValue = activeToday.fold(0.0, (sum, o) => sum + o.netAmount);

    final activeInSelected = dateOrders.where((o) => !o.isCancelled).toList();
    final cancelledInSelected = dateOrders.where((o) => o.isCancelled).length;
    final selectedPoValue = activeInSelected.fold(0.0, (sum, o) => sum + o.netAmount);

    final isDateFiltered = _selectedDate != null;
    final headerLabel = isDateFiltered
        ? 'Akumulasi Value PO (${DateFormatter.formatDate(_selectedDate)})'
        : 'Akumulasi Value PO Hari Ini (${DateFormatter.formatDate(today)})';
    final mainValue = isDateFiltered ? selectedPoValue : todayPoValue;
    final mainCount = isDateFiltered ? activeInSelected.length : activeToday.length;

    final allActive = allOrders.where((o) => !o.isCancelled).toList();
    final allActiveValue = allActive.fold(0.0, (sum, o) => sum + o.netAmount);

    return SculptedCard(
      radius: 10,
      color: AppColors.surface,
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            headerLabel,
            style: TextStyle(
              fontSize: 12,
              fontWeight: FontWeight.w600,
              color: AppColors.textMuted,
            ),
          ),
          const SizedBox(height: 4),
          SizedBox(
            width: double.infinity,
            child: Wrap(
              alignment: WrapAlignment.spaceBetween,
              crossAxisAlignment: WrapCrossAlignment.center,
              spacing: 8,
              runSpacing: 2,
              children: [
                Text(
                  CurrencyFormatter.format(mainValue),
                  style: TextStyle(
                    fontFamily: AppTheme.displayFontFamily,
                    fontSize: 20,
                    fontWeight: FontWeight.w700,
                    color: AppColors.primary,
                    fontFeatures: AppTheme.tabularFigures,
                  ),
                ),
                Text(
                  cancelledInSelected > 0 && isDateFiltered
                      ? '$mainCount nota aktif · $cancelledInSelected batal'
                      : '$mainCount nota aktif',
                  style: TextStyle(
                    fontSize: 12,
                    fontWeight: FontWeight.w600,
                    color: AppColors.textSecondary,
                    fontFeatures: AppTheme.tabularFigures,
                  ),
                ),
              ],
            ),
          ),
          if (!isDateFiltered && allActive.length > activeToday.length) ...[
            const SizedBox(height: 4),
            Text(
              'Total semua periode: ${CurrencyFormatter.format(allActiveValue)} (${allActive.length} nota aktif)',
              style: TextStyle(
                fontSize: 11.5,
                color: AppColors.textMuted,
                fontFeatures: AppTheme.tabularFigures,
              ),
            ),
          ],
        ],
      ),
    );
  }

  void _confirmCancelOrder(OrderModel order) {
    showDialog(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Batalkan Pesanan?'),
        content: Text(
          'Apakah Anda yakin ingin membatalkan pesanan #${order.orderNumber} untuk ${order.storeName}?',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(ctx),
            child: const Text('Kembali'),
          ),
          ElevatedButton(
            style: ElevatedButton.styleFrom(
              backgroundColor: AppColors.danger,
              foregroundColor: Colors.white,
            ),
            onPressed: () async {
              Navigator.pop(ctx);
              final provider = context.read<OrderProvider>();
              final success = await provider.cancelOrder(order.id);
              if (!mounted) return;

              if (success) {
                ScaffoldMessenger.of(context).showSnackBar(
                  SnackBar(
                    content: Text('Pesanan berhasil dibatalkan.'),
                    backgroundColor: AppColors.success,
                  ),
                );
              } else {
                ScaffoldMessenger.of(context).showSnackBar(
                  SnackBar(
                    content: Text(provider.errorMessage ?? 'Gagal membatalkan pesanan.'),
                    backgroundColor: AppColors.danger,
                  ),
                );
              }
            },
            child: const Text('Ya, Batalkan'),
          ),
        ],
      ),
    );
  }

  String _paymentStatusLabel(OrderModel order) {
    final payment = order.payment;
    if (order.isCancelled) return 'Dibatalkan';
    if (payment == null) return 'Menunggu Pembayaran';
    if (payment.isPaid) return 'Lunas';
    if (payment.isOverdue) {
      return order.isPartiallyPaid ? 'Overdue (Cicilan)' : 'Overdue (Belum Dibayar)';
    }
    if (order.isPartiallyPaid) return 'Cicilan (Belum Lunas)';
    if (payment.paymentMethod.toLowerCase() == 'tempo') return 'Belum Lunas (Tempo)';
    return 'Menunggu Verifikasi';
  }

  Widget _buildOrderCard(OrderModel order) {
    final payment = order.payment;
    final isOverdue = payment?.isOverdue ?? false;
    final isPaid = payment?.isPaid ?? false;
    final hasReceivedPayment = isPaid || order.paidAmount > 0;

    final String headerBadgeLabel;
    final Color headerBadgeFg;

    if (order.isCancelled) {
      headerBadgeLabel = 'DIBATALKAN';
      headerBadgeFg = AppColors.danger;
    } else if (isOverdue) {
      headerBadgeLabel = 'OVERDUE';
      headerBadgeFg = AppColors.danger;
    } else if (order.isPartiallyPaid) {
      headerBadgeLabel = 'CICILAN';
      headerBadgeFg = AppColors.warning;
    } else if (isPaid) {
      headerBadgeLabel = 'LUNAS';
      headerBadgeFg = AppColors.success;
    } else if (payment?.paymentMethod.toLowerCase() == 'tempo') {
      headerBadgeLabel = 'BELUM LUNAS';
      headerBadgeFg = AppColors.warning;
    } else {
      headerBadgeLabel = 'DIPROSES';
      headerBadgeFg = AppColors.primary;
    }

    final paymentStatusText = _paymentStatusLabel(order);
    final Color paymentStatusColor = order.isCancelled || isOverdue
        ? AppColors.danger
        : isPaid
            ? AppColors.success
            : order.isPartiallyPaid
                ? AppColors.warning
                : AppColors.textPrimary;

    return SculptedCard(
      radius: 10,
      child: ExpansionTile(
        expandedCrossAxisAlignment: CrossAxisAlignment.start,
        expandedAlignment: Alignment.centerLeft,
        tilePadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
        childrenPadding: const EdgeInsets.fromLTRB(14, 0, 14, 14),
        title: Wrap(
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
                letterSpacing: -0.2,
                color: AppColors.textPrimary,
              ),
            ),
            StatusDotLabel(
              label: headerBadgeLabel,
              color: headerBadgeFg,
            ),
          ],
        ),
        subtitle: Padding(
          padding: const EdgeInsets.only(top: 4),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Wrap(
                spacing: 6,
                runSpacing: 2,
                crossAxisAlignment: WrapCrossAlignment.center,
                children: [
                  Text(
                    '#${order.orderNumber}',
                    style: TextStyle(
                      fontSize: 12,
                      fontWeight: FontWeight.w600,
                      color: AppColors.textSecondary,
                    ),
                  ),
                  Text(
                    '· ${DateFormatter.formatDateTime(order.createdAt)}',
                    style: TextStyle(fontSize: 12, color: AppColors.textMuted),
                  ),
                ],
              ),
              const SizedBox(height: 8),
              SizedBox(
                width: double.infinity,
                child: Wrap(
                  alignment: WrapAlignment.spaceBetween,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  spacing: 8,
                  runSpacing: 4,
                  children: [
                    Text(
                      (payment?.paymentMethod ?? 'cash').toUpperCase(),
                      style: TextStyle(
                        fontSize: 11.5,
                        fontWeight: FontWeight.w600,
                        color: AppColors.textMuted,
                      ),
                    ),
                    Text(
                      CurrencyFormatter.format(order.netAmount),
                      style: TextStyle(
                        fontWeight: FontWeight.w800,
                        fontSize: 15.5,
                        letterSpacing: -0.2,
                        color: AppColors.primary,
                        fontFeatures: AppTheme.tabularFigures,
                      ),
                    ),
                  ],
                ),
              ),
              if (!order.isCancelled &&
                  (order.hasReturnDeduction || order.pendingReturnCount > 0 || order.hasPendingSettlement)) ...[
                const SizedBox(height: 6),
                Wrap(
                  spacing: 6,
                  runSpacing: 4,
                  children: [
                    if (order.hasPendingSettlement)
                      StatusTag(
                        label: 'Verifikasi Setoran ${CurrencyFormatter.format(order.pendingSettlementAmount)}',
                        icon: Icons.hourglass_top_rounded,
                        foreground: AppColors.warning,
                        background: AppColors.warningSurface,
                      ),
                    if (order.hasReturnDeduction)
                      StatusTag(
                        label: 'Retur -${CurrencyFormatter.format(order.approvedReturnDeduction)}',
                        icon: Icons.assignment_return_outlined,
                        foreground: AppColors.warning,
                        background: AppColors.warningSurface,
                      ),
                    if (order.pendingReturnCount > 0)
                      StatusTag(
                        label: '${order.pendingReturnCount} Retur Menunggu',
                        icon: Icons.schedule_rounded,
                        foreground: AppColors.primary,
                        background: AppColors.primarySurface,
                      ),
                  ],
                ),
              ],
              if (!order.isCancelled && order.isPartiallyPaid) ...[
                const SizedBox(height: 6),
                Wrap(
                  alignment: WrapAlignment.spaceBetween,
                  spacing: 10,
                  runSpacing: 2,
                  children: [
                    Text(
                      'Dicicil ${CurrencyFormatter.format(order.paidAmount)}',
                      style: TextStyle(
                        fontSize: 12,
                        fontWeight: FontWeight.w600,
                        color: isOverdue ? AppColors.danger : AppColors.warning,
                        fontFeatures: AppTheme.tabularFigures,
                      ),
                    ),
                    Text(
                      'Sisa ${CurrencyFormatter.format(order.remainingAmount)}',
                      style: TextStyle(
                        fontSize: 12,
                        fontWeight: FontWeight.w700,
                        color: isOverdue ? AppColors.danger : AppColors.warning,
                        fontFeatures: AppTheme.tabularFigures,
                      ),
                    ),
                  ],
                ),
              ],
            ],
          ),
        ),
        children: [
          const Divider(),
          const SizedBox(height: 12),
          Align(
            alignment: Alignment.centerLeft,
            child: Text(
              'Rincian Item Produk',
              style: TextStyle(fontWeight: FontWeight.w700, fontSize: 13, color: AppColors.textPrimary),
            ),
          ),
          const SizedBox(height: 8),
          Container(
            width: double.infinity,
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
            decoration: BoxDecoration(
              color: AppColors.inputFill,
              borderRadius: BorderRadius.circular(12),
            ),
            child: order.items.isEmpty
                ? Text('Tidak ada rincian item.', style: TextStyle(fontSize: 12, color: AppColors.textMuted))
                : Column(
                    children: order.items
                        .map(
                          (item) => OrderItemBreakdownTile(
                            item: item,
                            discountLabel: 'Diskon Diminta',
                          ),
                        )
                        .toList(),
                  ),
          ),
          const SizedBox(height: 12),
          Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                'Status Pembayaran: $paymentStatusText',
                style: TextStyle(
                  fontSize: 12.5,
                  fontWeight: FontWeight.w700,
                  color: paymentStatusColor,
                ),
              ),
              if (order.hasReturnDeduction) ...[
                const SizedBox(height: 3),
                Text(
                  'Nota Awal: ${CurrencyFormatter.format(order.totalAmount)} · Potongan Retur: -${CurrencyFormatter.format(order.approvedReturnDeduction)}',
                  style: TextStyle(
                    fontSize: 12,
                    fontWeight: FontWeight.w600,
                    color: AppColors.warning,
                    fontFeatures: AppTheme.tabularFigures,
                  ),
                ),
              ],
              if (order.isPartiallyPaid) ...[
                const SizedBox(height: 3),
                Text(
                  'Terbayar: ${CurrencyFormatter.format(order.paidAmount)} · Sisa: ${CurrencyFormatter.format(order.remainingAmount)}',
                  style: TextStyle(
                    fontSize: 12,
                    fontWeight: FontWeight.w600,
                    color: isOverdue ? AppColors.danger : AppColors.warning,
                    fontFeatures: AppTheme.tabularFigures,
                  ),
                ),
              ],
              if (payment?.paymentMethod == 'tempo' && payment?.dueDate != null) ...[
                const SizedBox(height: 3),
                Text(
                  'Jatuh Tempo: ${DateFormatter.formatDate(payment!.dueDate)}',
                  style: TextStyle(
                    fontSize: 12,
                    color: isOverdue ? AppColors.danger : AppColors.textSecondary,
                    fontWeight: isOverdue ? FontWeight.w700 : FontWeight.w500,
                  ),
                ),
              ],
              if (payment?.paymentMethod == 'transfer') ...[
                const SizedBox(height: 3),
                Text(
                  'Rekening Tujuan: BRI 300601003045505',
                  style: TextStyle(fontSize: 12, color: AppColors.textSecondary),
                ),
              ],
              if (order.notes != null && order.notes!.trim().isNotEmpty) ...[
                const SizedBox(height: 8),
                Container(
                  width: double.infinity,
                  padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
                  decoration: BoxDecoration(
                    color: AppColors.inputFill,
                    borderRadius: BorderRadius.circular(8),
                    border: Border.all(color: AppColors.border),
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        'Catatan:',
                        style: TextStyle(
                          fontSize: 11.5,
                          fontWeight: FontWeight.w700,
                          color: AppColors.textPrimary,
                        ),
                      ),
                      const SizedBox(height: 2),
                      Text(
                        order.notes!.trim(),
                        style: TextStyle(
                          fontSize: 12,
                          height: 1.4,
                          color: AppColors.textSecondary,
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ],
          ),
          if (!order.isCancelled) ...[
            const SizedBox(height: 14),
            SizedBox(
              width: double.infinity,
              child: Wrap(
                alignment: WrapAlignment.spaceBetween,
                spacing: 8,
                runSpacing: 8,
                children: [
                  if (!hasReceivedPayment && !order.hasActiveReturnActivity && !order.hasPendingSettlement)
                    OutlinedButton.icon(
                      style: OutlinedButton.styleFrom(
                        backgroundColor: AppColors.dangerSurface,
                        foregroundColor: AppColors.danger,
                        side: BorderSide(color: AppColors.danger.withValues(alpha: 0.3)),
                      ),
                      icon: const Icon(Icons.cancel_outlined, size: 16),
                      label: const Text('Batalkan Pesanan'),
                      onPressed: () => _confirmCancelOrder(order),
                    ),
                  OutlinedButton.icon(
                    icon: const Icon(Icons.assignment_return_outlined, size: 16),
                    label: const Text('Ajukan Retur'),
                    onPressed: () {
                      Navigator.push(
                        context,
                        MaterialPageRoute(
                          builder: (_) => CreateReturnScreen(
                            order: order,
                            initialReturnType: 'delivery',
                          ),
                        ),
                      );
                    },
                  ),
                ],
              ),
            ),
            if (hasReceivedPayment || order.hasActiveReturnActivity || order.hasPendingSettlement) ...[
              const SizedBox(height: 10),
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Padding(
                    padding: const EdgeInsets.only(top: 1),
                    child: Icon(Icons.lock_outline, size: 14, color: AppColors.textMuted),
                  ),
                  const SizedBox(width: 6),
                  Expanded(
                    child: Text(
                      hasReceivedPayment
                          ? 'Pesanan yang sudah dibayar atau dicicil tidak dapat dibatalkan.'
                          : (order.hasPendingSettlement
                              ? 'Pesanan yang memiliki pengajuan setoran menunggu verifikasi tidak dapat dibatalkan.'
                              : 'Pesanan yang memiliki pengajuan retur tidak dapat dibatalkan.'),
                      style: TextStyle(fontSize: 12, color: AppColors.textMuted),
                    ),
                  ),
                ],
              ),
            ],
          ],
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final orderProvider = context.watch<OrderProvider>();
    final allOrders = orderProvider.orders;
    final today = _dateOnly(DateTime.now());
    final yesterday = today.subtract(const Duration(days: 1));
    final dateOrders = _ordersByDate(allOrders, _selectedDate);
    final isTodaySelected = _selectedDate != null && _isSameDay(_selectedDate, today);
    final isYesterdaySelected = _selectedDate != null && _isSameDay(_selectedDate, yesterday);
    final isCustomDateSelected =
        _selectedDate != null && !isTodaySelected && !isYesterdaySelected;

    final activeCount = _ordersByCategory(dateOrders, 'approved').length;
    final tempoCount = _ordersByCategory(dateOrders, 'tempo').length;
    final cancelledCount = _ordersByCategory(dateOrders, 'cancelled').length;
    final filtered = _applyFilter(allOrders);

    final isSingleColumn = MediaQuery.sizeOf(context).width < 736;

    return Scaffold(
      body: Column(
        children: [
          EditorialPageHeader(
            title: 'Riwayat Pesanan',
            actions: [
              TactileIconButton(
                tooltip: 'Riwayat Retur',
                icon: Icons.assignment_return_outlined,
                iconColor: orderProvider.pendingReturnsCount > 0 ? AppColors.warning : null,
                backgroundColor:
                    orderProvider.pendingReturnsCount > 0 ? AppColors.warningSurface : null,
                onPressed: () {
                  Navigator.push(
                    context,
                    MaterialPageRoute(builder: (_) => const ReturnListScreen()),
                  );
                },
              ),
            ],
          ),
          Expanded(
            child: orderProvider.isLoading && allOrders.isEmpty
                ? const StateFeedbackView(
                    isLoading: true,
                    icon: Icons.receipt_long_outlined,
                    title: 'Memuat riwayat pesanan',
                    description: 'Mengambil daftar transaksi pesanan Anda dari server.',
                  )
                : orderProvider.errorMessage != null && allOrders.isEmpty
                    ? StateFeedbackView(
                        icon: Icons.cloud_off_outlined,
                        iconColor: AppColors.danger,
                        title: 'Gagal memuat pesanan',
                        description: orderProvider.errorMessage!,
                        actionLabel: 'Coba Lagi',
                        onAction: () => orderProvider.fetchOrders(),
                      )
                    : RefreshIndicator(
                        onRefresh: () async {
                          await Future.wait([
                            orderProvider.fetchOrders(),
                            orderProvider.fetchReturns(),
                          ]);
                        },
                        child: CustomScrollView(
                          physics: const AlwaysScrollableScrollPhysics(),
                          slivers: [
                            if (allOrders.isNotEmpty)
                              SliverPadding(
                                padding: const EdgeInsets.fromLTRB(16, 10, 16, 12),
                                sliver: SliverToBoxAdapter(
                                  child: ResponsiveConstrainedBody(
                                    maxWidth: 1100,
                                    padding: EdgeInsets.zero,
                                    child: Column(
                                      crossAxisAlignment: CrossAxisAlignment.stretch,
                                      children: [
                                        _buildPoSummaryCard(
                                          allOrders: allOrders,
                                          dateOrders: dateOrders,
                                          today: today,
                                        ),
                                        const SizedBox(height: 10),
                                        Wrap(
                                          spacing: 8,
                                          runSpacing: 8,
                                          children: [
                                            TactileFilterChip(
                                              label: 'Semua Tgl',
                                              selected: _selectedDate == null,
                                              onTap: () => setState(() => _selectedDate = null),
                                            ),
                                            TactileFilterChip(
                                              label: 'Hari Ini',
                                              selected: isTodaySelected,
                                              onTap: () => setState(() => _selectedDate = today),
                                            ),
                                            TactileFilterChip(
                                              label: 'Kemarin',
                                              selected: isYesterdaySelected,
                                              onTap: () => setState(() => _selectedDate = yesterday),
                                            ),
                                            TactileFilterChip(
                                              label: isCustomDateSelected
                                                  ? DateFormatter.formatDate(_selectedDate)
                                                  : 'Pilih Tanggal',
                                              selected: isCustomDateSelected,
                                              onTap: _pickFilterDate,
                                            ),
                                          ],
                                        ),
                                        const SizedBox(height: 10),
                                        TactileSearchField(
                                          controller: _searchController,
                                          hintText: 'Cari toko atau nomor nota...',
                                          query: _searchQuery,
                                          onChanged: (value) => setState(() => _searchQuery = value),
                                          onClear: () {
                                            _searchController.clear();
                                            setState(() => _searchQuery = '');
                                          },
                                        ),
                                        const SizedBox(height: 10),
                                        SingleChildScrollView(
                                          scrollDirection: Axis.horizontal,
                                          child: Row(
                                            children: [
                                              TactileFilterChip(
                                                label: 'Semua (${dateOrders.length})',
                                                selected: _selectedFilter == 'all',
                                                onTap: () => setState(() => _selectedFilter = 'all'),
                                              ),
                                              const SizedBox(width: 8),
                                              TactileFilterChip(
                                                label: 'Aktif ($activeCount)',
                                                selected: _selectedFilter == 'approved',
                                                onTap: () => setState(() => _selectedFilter = 'approved'),
                                              ),
                                              const SizedBox(width: 8),
                                              TactileFilterChip(
                                                label: 'Tempo ($tempoCount)',
                                                selected: _selectedFilter == 'tempo',
                                                onTap: () => setState(() => _selectedFilter = 'tempo'),
                                              ),
                                              const SizedBox(width: 8),
                                              TactileFilterChip(
                                                label: 'Dibatalkan ($cancelledCount)',
                                                selected: _selectedFilter == 'cancelled',
                                                onTap: () => setState(() => _selectedFilter = 'cancelled'),
                                              ),
                                            ],
                                          ),
                                        ),
                                      ],
                                    ),
                                  ),
                                ),
                              ),
                            if (filtered.isEmpty)
                              SliverPadding(
                                padding: const EdgeInsets.fromLTRB(16, 8, 16, 28),
                                sliver: SliverToBoxAdapter(
                                  child: StateFeedbackView(
                                    icon: Icons.receipt_long_outlined,
                                    title: allOrders.isEmpty
                                        ? 'Belum ada transaksi pesanan'
                                        : 'Tidak ada pesanan yang cocok',
                                    description: allOrders.isEmpty
                                        ? 'Check-in di toko binaan untuk mulai mencatat pesanan.'
                                        : 'Coba ubah filter atau kata kunci pencarian.',
                                    actionLabel: allOrders.isEmpty ? null : 'Reset Filter',
                                    onAction: allOrders.isEmpty
                                        ? null
                                        : () {
                                            _searchController.clear();
                                            setState(() {
                                              _searchQuery = '';
                                              _selectedFilter = 'all';
                                              _selectedDate = null;
                                            });
                                          },
                                  ),
                                ),
                              )
                            else if (isSingleColumn)
                              SliverPadding(
                                padding: const EdgeInsets.fromLTRB(16, 0, 16, 28),
                                sliver: SliverList.builder(
                                  itemCount: filtered.length,
                                  itemBuilder: (context, index) => Padding(
                                    padding: EdgeInsets.only(bottom: index == filtered.length - 1 ? 0 : 12),
                                    child: _buildOrderCard(filtered[index]),
                                  ),
                                ),
                              )
                            else
                              SliverPadding(
                                padding: const EdgeInsets.fromLTRB(16, 0, 16, 28),
                                sliver: SliverToBoxAdapter(
                                  child: ResponsiveConstrainedBody(
                                    maxWidth: 1100,
                                    padding: EdgeInsets.zero,
                                    child: ResponsiveRowsBuilder(
                                      minTwoColumnWidth: 700,
                                      minThreeColumnWidth: 1120,
                                      items: filtered.map(_buildOrderCard).toList(),
                                    ),
                                  ),
                                ),
                              ),
                          ],
                        ),
                      ),
          ),
        ],
      ),
    );
  }
}
