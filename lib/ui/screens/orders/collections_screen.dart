import 'dart:io';
import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';
import 'package:provider/provider.dart';
import '../../../core/constants/app_colors.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/utils/formatters.dart';
import '../../../data/models/order_model.dart';
import '../../../providers/order_provider.dart';
import '../../widgets/app_ui_components.dart';
import 'create_return_screen.dart';
import 'return_list_screen.dart';

/// Halaman khusus Sales untuk memantau, memfilter, mencatat cicilan, dan melunasi tagihan toko.
class CollectionsScreen extends StatefulWidget {
  final int? initialStoreId;
  final String? initialStatusFilter;
  final int filterRequestKey;

  const CollectionsScreen({
    super.key,
    this.initialStoreId,
    this.initialStatusFilter,
    this.filterRequestKey = 0,
  });

  @override
  State<CollectionsScreen> createState() => _CollectionsScreenState();
}

class _CollectionsScreenState extends State<CollectionsScreen> {
  final TextEditingController _searchController = TextEditingController();
  final ImagePicker _picker = ImagePicker();

  String _statusFilter = 'overdue'; // 'overdue', 'upcoming', 'paid'
  int? _selectedStoreId;
  String _searchQuery = '';
  final Set<int> _expandedOrderIds = <int>{};

  @override
  void initState() {
    super.initState();
    _applyInitialFilter();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      final provider = context.read<OrderProvider>();
      if (provider.orders.isEmpty && !provider.isLoading) {
        provider.fetchOrders();
      }
    });
  }

  @override
  void didUpdateWidget(covariant CollectionsScreen oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (widget.filterRequestKey != oldWidget.filterRequestKey) {
      setState(() {
        _applyInitialFilter();
      });
    }
  }

  void _applyInitialFilter() {
    if (widget.initialStatusFilter != null &&
        const ['overdue', 'upcoming', 'paid'].contains(widget.initialStatusFilter)) {
      _statusFilter = widget.initialStatusFilter!;
    }
    _selectedStoreId = widget.initialStoreId;
    if (widget.initialStoreId != null) {
      _searchController.clear();
      _searchQuery = '';
    }
  }

  @override
  void dispose() {
    _searchController.dispose();
    super.dispose();
  }

  List<OrderModel> _ordersByStatus(List<OrderModel> allOrders, String status) {
    final active = allOrders.where((o) => !o.isCancelled).toList();
    switch (status) {
      case 'overdue':
        return active.where((o) => o.payment?.isOverdue == true).toList();
      case 'upcoming':
        return active.where((o) {
          final p = o.payment;
          return p != null && !p.isPaid && !p.isOverdue && p.paymentMethod == 'tempo';
        }).toList();
      case 'paid':
        return active.where((o) => o.payment?.isPaid == true).toList();
      default:
        return active;
    }
  }

  List<OrderModel> _applySearchAndStore(List<OrderModel> statusOrders, int? activeStoreId) {
    final q = _searchQuery.trim().toLowerCase();
    return statusOrders.where((o) {
      if (activeStoreId != null && o.storeId != activeStoreId) {
        return false;
      }
      if (q.isEmpty) return true;
      final storeName = (o.storeName ?? '').toLowerCase();
      final orderNo = o.orderNumber.toLowerCase();
      return storeName.contains(q) || orderNo.contains(q);
    }).toList();
  }

  void _resetFilters() {
    _searchController.clear();
    setState(() {
      _searchQuery = '';
      _selectedStoreId = null;
    });
  }

  Future<void> _showSettleDialog(OrderModel order) async {
    final result = await showDialog<_SettlementDialogResult>(
      context: context,
      builder: (_) => _SettlePaymentDialog(
        order: order,
        picker: _picker,
      ),
    );

    if (result == null || result.amount <= 0 || !mounted) return;

    final orderProvider = context.read<OrderProvider>();
    final success = await orderProvider.markOrderPaid(
      orderId: order.id,
      paidAmount: result.amount,
      settlementMethod: result.method,
      settlementNote: result.note,
      proofOfTransferImage: result.proofImage,
    );

    if (!mounted) return;

    if (success) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            orderProvider.lastSettlementMessage ??
                'Pembayaran tagihan #${order.orderNumber} berhasil dicatat.',
          ),
          backgroundColor: AppColors.success,
        ),
      );
    } else {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(orderProvider.errorMessage ?? 'Gagal memproses pembayaran tagihan.'),
          backgroundColor: AppColors.danger,
        ),
      );
    }
  }

  Widget _buildSummaryCard({
    required List<OrderModel> overdueOrders,
    required List<OrderModel> upcomingOrders,
  }) {
    final overdueTotal = overdueOrders.fold(0.0, (sum, o) => sum + o.remainingAmount);
    final overdueStoreCount = overdueOrders.map((o) => o.storeId).toSet().length;
    final hasOverdue = overdueOrders.isNotEmpty;

    if (hasOverdue) {
      return SculptedCard(
        radius: 10,
        color: AppColors.surface,
        borderColor: AppColors.danger.withValues(alpha: 0.35),
        padding: const EdgeInsets.all(14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            StatusTag(
              label: 'Total Tagihan Overdue',
              icon: Icons.warning_amber_rounded,
              foreground: AppColors.danger,
              background: AppColors.dangerSurface,
            ),
            const SizedBox(height: 8),
            Text(
              CurrencyFormatter.format(overdueTotal),
              style: TextStyle(
                fontFamily: AppTheme.displayFontFamily,
                fontSize: 24,
                fontWeight: FontWeight.w700,
                letterSpacing: -0.5,
                color: AppColors.danger,
                fontFeatures: AppTheme.tabularFigures,
              ),
            ),
            const SizedBox(height: 4),
            Text(
              '${overdueOrders.length} jatuh tempo ($overdueStoreCount toko) · ${upcomingOrders.length} tempo aktif',
              style: TextStyle(fontSize: 12, color: AppColors.textMuted),
            ),
          ],
        ),
      );
    }

    return SculptedCard(
      radius: 10,
      color: AppColors.successSurface,
      borderColor: AppColors.success.withValues(alpha: 0.28),
      padding: const EdgeInsets.all(14),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                StatusTag(
                  label: 'Tidak Ada Tagihan Overdue',
                  icon: Icons.verified_outlined,
                  foreground: AppColors.success,
                  background: AppColors.surface,
                ),
                const SizedBox(height: 6),
                Text(
                  '${upcomingOrders.length} tempo aktif berjalan',
                  style: TextStyle(fontSize: 12, color: AppColors.textSecondary),
                ),
              ],
            ),
          ),
          Text(
            CurrencyFormatter.format(0),
            style: TextStyle(
              fontFamily: AppTheme.displayFontFamily,
              fontSize: 22,
              fontWeight: FontWeight.w700,
              color: AppColors.success,
              fontFeatures: AppTheme.tabularFigures,
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildCollectionCard(OrderModel order, OrderProvider orderProvider) {
    final payment = order.payment;
    final isPaid = payment?.isPaid ?? false;
    final isOverdue = payment?.isOverdue ?? false;
    final isPartiallyPaid = order.isPartiallyPaid;
    final isSettling = orderProvider.isSettlingOrder(order.id);
    final isExpanded = _expandedOrderIds.contains(order.id);

    final statusLabel = isPaid
        ? 'LUNAS'
        : (isOverdue ? 'OVERDUE' : 'TEMPO AKTIF');
    final statusFg = isPaid
        ? AppColors.success
        : (isOverdue ? AppColors.danger : AppColors.accent);

    final delayText = (isOverdue && (payment?.overdueDays ?? 0) > 0)
        ? 'Terlambat ${payment!.overdueDays} hari'
        : null;
    final progressRatio = order.netAmount > 0
        ? (order.paidAmount / order.netAmount).clamp(0.0, 1.0)
        : 0.0;

    return SculptedCard(
      radius: 22,
      padding: const EdgeInsets.all(18),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(
            width: double.infinity,
            child: Wrap(
              alignment: WrapAlignment.spaceBetween,
              crossAxisAlignment: WrapCrossAlignment.center,
              spacing: 8,
              runSpacing: 6,
              children: [
                Text(
                  order.storeName ?? 'Toko',
                  style: TextStyle(
                    fontWeight: FontWeight.w700,
                    fontSize: 16,
                    letterSpacing: -0.25,
                    color: AppColors.textPrimary,
                  ),
                ),
                StatusDotLabel(
                  label: statusLabel,
                  color: statusFg,
                ),
              ],
            ),
          ),
          const SizedBox(height: 4),
          Text(
            '#${order.orderNumber} · ${DateFormatter.formatDate(order.createdAt)}',
            style: TextStyle(fontSize: 12.5, color: AppColors.textMuted),
          ),
          if (order.hasReturnDeduction || order.pendingReturnCount > 0 || order.hasPendingSettlement) ...[
            const SizedBox(height: 8),
            Wrap(
              spacing: 6,
              runSpacing: 4,
              children: [
                if (order.hasPendingSettlement)
                  StatusTag(
                    label: 'Menunggu Verifikasi ${CurrencyFormatter.format(order.pendingSettlementAmount)}',
                    icon: Icons.hourglass_top_rounded,
                    foreground: AppColors.warning,
                    background: AppColors.warningSurface,
                  ),
                if (order.hasReturnDeduction)
                  StatusTag(
                    label: 'Potongan Retur -${CurrencyFormatter.format(order.approvedReturnDeduction)}',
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
          if (payment?.dueDate != null) ...[
            const SizedBox(height: 8),
            Row(
              children: [
                Icon(
                  isOverdue ? Icons.event_busy_outlined : Icons.event_outlined,
                  size: 14,
                  color: isOverdue ? AppColors.danger : AppColors.textMuted,
                ),
                const SizedBox(width: 5),
                Expanded(
                  child: Text(
                    delayText != null
                        ? '$delayText · JT ${DateFormatter.formatDate(payment!.dueDate)}'
                        : 'Jatuh Tempo ${DateFormatter.formatDate(payment!.dueDate)}',
                    style: TextStyle(
                      fontSize: 12,
                      fontWeight: isOverdue ? FontWeight.w700 : FontWeight.w500,
                      color: isOverdue ? AppColors.danger : AppColors.textSecondary,
                    ),
                  ),
                ),
              ],
            ),
          ],
          if (isPartiallyPaid) ...[
            const SizedBox(height: 10),
            Container(
              width: double.infinity,
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
              decoration: BoxDecoration(
                color: AppColors.inputFill,
                borderRadius: BorderRadius.circular(12),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  SizedBox(
                    width: double.infinity,
                    child: Wrap(
                      alignment: WrapAlignment.spaceBetween,
                      spacing: 8,
                      runSpacing: 4,
                      children: [
                        Text(
                          'Tagihan: ${CurrencyFormatter.format(order.netAmount)}',
                          style: TextStyle(
                            fontSize: 12,
                            color: AppColors.textSecondary,
                            fontFeatures: AppTheme.tabularFigures,
                          ),
                        ),
                        Text(
                          'Terbayar: ${CurrencyFormatter.format(order.paidAmount)}',
                          style: TextStyle(
                            fontSize: 12,
                            fontWeight: FontWeight.w700,
                            color: AppColors.success,
                            fontFeatures: AppTheme.tabularFigures,
                          ),
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(height: 7),
                  ClipRRect(
                    borderRadius: BorderRadius.circular(4),
                    child: LinearProgressIndicator(
                      value: progressRatio,
                      minHeight: 5,
                      backgroundColor: AppColors.surfaceVariant,
                      valueColor: AlwaysStoppedAnimation<Color>(AppColors.success),
                    ),
                  ),
                ],
              ),
            ),
          ],
          if (order.items.isNotEmpty || (order.notes != null && order.notes!.trim().isNotEmpty)) ...[
            const SizedBox(height: 10),
            InkWell(
              borderRadius: BorderRadius.circular(8),
              onTap: () {
                setState(() {
                  if (isExpanded) {
                    _expandedOrderIds.remove(order.id);
                  } else {
                    _expandedOrderIds.add(order.id);
                  }
                });
              },
              child: Padding(
                padding: const EdgeInsets.symmetric(vertical: 4),
                child: Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Flexible(
                      child: Text(
                        isExpanded
                            ? 'Sembunyikan rincian (${order.items.length} item)'
                            : 'Lihat rincian (${order.items.length} item)',
                        style: TextStyle(
                          fontSize: 12.5,
                          fontWeight: FontWeight.w700,
                          color: AppColors.primary,
                        ),
                      ),
                    ),
                    const SizedBox(width: 4),
                    Icon(
                      isExpanded ? Icons.expand_less_rounded : Icons.expand_more_rounded,
                      size: 18,
                      color: AppColors.primary,
                    ),
                  ],
                ),
              ),
            ),
            if (isExpanded) ...[
              const SizedBox(height: 6),
              Container(
                width: double.infinity,
                padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                decoration: BoxDecoration(
                  color: AppColors.inputFill,
                  borderRadius: BorderRadius.circular(8),
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    ...order.items.map((item) => OrderItemBreakdownTile(item: item)),
                    if (order.notes != null && order.notes!.trim().isNotEmpty) ...[
                      if (order.items.isNotEmpty) const Divider(height: 14),
                      Text(
                        order.notes!,
                        style: TextStyle(fontSize: 12, color: AppColors.textSecondary),
                      ),
                    ],
                  ],
                ),
              ),
            ],
          ],
          const SizedBox(height: 14),
          const Divider(),
          const SizedBox(height: 14),
          SizedBox(
            width: double.infinity,
            child: Wrap(
              alignment: WrapAlignment.spaceBetween,
              crossAxisAlignment: WrapCrossAlignment.center,
              spacing: 12,
              runSpacing: 10,
              children: [
                Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      (!isPaid && (isPartiallyPaid || order.hasReturnDeduction))
                          ? 'Sisa Tagihan'
                          : 'Total Tagihan',
                      style: TextStyle(fontSize: 11.5, color: AppColors.textMuted),
                    ),
                    Text(
                      CurrencyFormatter.format(isPaid ? order.netAmount : order.remainingAmount),
                      style: TextStyle(
                        fontWeight: FontWeight.w800,
                        fontSize: 18,
                        letterSpacing: -0.3,
                        color: AppColors.primary,
                        fontFeatures: AppTheme.tabularFigures,
                      ),
                    ),
                  ],
                ),
                if (!isPaid)
                  Wrap(
                    spacing: 8,
                    runSpacing: 8,
                    children: [
                      OutlinedButton.icon(
                        icon: const Icon(Icons.assignment_return_outlined, size: 16),
                        label: const Text('Retur'),
                        onPressed: () {
                          Navigator.push(
                            context,
                            MaterialPageRoute(
                              builder: (_) => CreateReturnScreen(
                                order: order,
                                initialReturnType: 'billing',
                              ),
                            ),
                          );
                        },
                      ),
                      ElevatedButton.icon(
                        style: ElevatedButton.styleFrom(
                          backgroundColor: AppColors.isDarkMode
                              ? const Color(0xFF166534)
                              : AppColors.success,
                          foregroundColor: Colors.white,
                        ),
                        icon: isSettling
                            ? const SizedBox(
                                width: 16,
                                height: 16,
                                child: CircularProgressIndicator(color: Colors.white, strokeWidth: 2),
                              )
                            : Icon(
                                order.hasPendingSettlement && order.availableToClaimAmount <= 0.01
                                    ? Icons.hourglass_top_rounded
                                    : Icons.payments_outlined,
                                size: 18,
                              ),
                        label: Text(
                          order.hasPendingSettlement && order.availableToClaimAmount <= 0.01
                              ? 'Menunggu Verifikasi'
                              : 'Bayar / Cicil',
                        ),
                        onPressed: (isSettling ||
                                orderProvider.settlingOrderId != null ||
                                (order.hasPendingSettlement && order.availableToClaimAmount <= 0.01))
                            ? null
                            : () => _showSettleDialog(order),
                      ),
                    ],
                  )
                else
                  Wrap(
                    spacing: 8,
                    runSpacing: 8,
                    crossAxisAlignment: WrapCrossAlignment.center,
                    children: [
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
                      StatusTag(
                        label: 'Sudah Lunas',
                        icon: Icons.verified_outlined,
                        foreground: AppColors.success,
                        background: AppColors.successSurface,
                      ),
                    ],
                  ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final orderProvider = context.watch<OrderProvider>();
    final overdueOrders = _ordersByStatus(orderProvider.orders, 'overdue');
    final upcomingOrders = _ordersByStatus(orderProvider.orders, 'upcoming');
    final paidOrders = _ordersByStatus(orderProvider.orders, 'paid');

    final currentBucket = _statusFilter == 'overdue'
        ? overdueOrders
        : (_statusFilter == 'upcoming' ? upcomingOrders : paidOrders);

    final storeOptions = <int, String>{};
    final storeCounts = <int, int>{};
    for (final order in currentBucket) {
      storeOptions[order.storeId] = order.storeName ?? 'Toko #${order.storeId}';
      storeCounts[order.storeId] = (storeCounts[order.storeId] ?? 0) + 1;
    }

    final effectiveStoreId =
        (_selectedStoreId != null && storeOptions.containsKey(_selectedStoreId))
            ? _selectedStoreId
            : null;
    final visibleOrders = _applySearchAndStore(currentBucket, effectiveStoreId);

    final isSingleColumn = MediaQuery.sizeOf(context).width < 756;

    return Scaffold(
      body: Column(
        children: [
          EditorialPageHeader(
            title: 'Penagihan & Jatuh Tempo',
            actions: [
              TactileIconButton(
                tooltip: 'Riwayat Retur',
                icon: Icons.assignment_return_outlined,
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
            child: RefreshIndicator(
              onRefresh: () => orderProvider.fetchOrders(),
              child: CustomScrollView(
                physics: const AlwaysScrollableScrollPhysics(),
                slivers: [
                  SliverPadding(
                    padding: const EdgeInsets.fromLTRB(16, 10, 16, 12),
                    sliver: SliverToBoxAdapter(
                      child: ResponsiveConstrainedBody(
                        maxWidth: 1100,
                        padding: EdgeInsets.zero,
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            _buildSummaryCard(
                              overdueOrders: overdueOrders,
                              upcomingOrders: upcomingOrders,
                            ),
                            const SizedBox(height: 12),
                            TactileSearchField(
                              controller: _searchController,
                              hintText: 'Cari toko atau nomor nota...',
                              query: _searchQuery,
                              onChanged: (val) => setState(() => _searchQuery = val),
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
                                    label: 'Overdue (${overdueOrders.length})',
                                    selected: _statusFilter == 'overdue',
                                    onTap: () => setState(() {
                                      _statusFilter = 'overdue';
                                      _selectedStoreId = null;
                                    }),
                                  ),
                                  const SizedBox(width: 8),
                                  TactileFilterChip(
                                    label: 'Tempo Aktif (${upcomingOrders.length})',
                                    selected: _statusFilter == 'upcoming',
                                    onTap: () => setState(() {
                                      _statusFilter = 'upcoming';
                                      _selectedStoreId = null;
                                    }),
                                  ),
                                  const SizedBox(width: 8),
                                  TactileFilterChip(
                                    label: 'Lunas (${paidOrders.length})',
                                    selected: _statusFilter == 'paid',
                                    onTap: () => setState(() {
                                      _statusFilter = 'paid';
                                      _selectedStoreId = null;
                                    }),
                                  ),
                                ],
                              ),
                            ),
                            if (storeOptions.isNotEmpty) ...[
                              const SizedBox(height: 8),
                              SingleChildScrollView(
                                scrollDirection: Axis.horizontal,
                                child: Row(
                                  children: [
                                    TactileFilterChip(
                                      label: 'Semua Toko (${currentBucket.length})',
                                      selected: effectiveStoreId == null,
                                      onTap: () => setState(() => _selectedStoreId = null),
                                    ),
                                    ...storeOptions.entries.map((entry) {
                                      return Padding(
                                        padding: const EdgeInsets.only(left: 8),
                                        child: TactileFilterChip(
                                          label: '${entry.value} (${storeCounts[entry.key]})',
                                          selected: effectiveStoreId == entry.key,
                                          onTap: () => setState(() => _selectedStoreId = entry.key),
                                        ),
                                      );
                                    }),
                                  ],
                                ),
                              ),
                            ],
                          ],
                        ),
                      ),
                    ),
                  ),
                  if (orderProvider.isLoading && orderProvider.orders.isEmpty)
                    const SliverPadding(
                      padding: EdgeInsets.fromLTRB(16, 8, 16, 28),
                      sliver: SliverToBoxAdapter(
                        child: StateFeedbackView(
                          isLoading: true,
                          icon: Icons.hourglass_top,
                          title: 'Memuat daftar tagihan',
                          description: 'Mengambil status pembayaran terbaru.',
                        ),
                      ),
                    )
                  else if (orderProvider.errorMessage != null && orderProvider.orders.isEmpty)
                    SliverPadding(
                      padding: const EdgeInsets.fromLTRB(16, 8, 16, 28),
                      sliver: SliverToBoxAdapter(
                        child: StateFeedbackView(
                          icon: Icons.cloud_off_outlined,
                          iconColor: AppColors.danger,
                          title: 'Gagal memuat tagihan',
                          description: orderProvider.errorMessage!,
                          actionLabel: 'Coba Lagi',
                          onAction: () => orderProvider.fetchOrders(),
                        ),
                      ),
                    )
                  else if (visibleOrders.isEmpty)
                    SliverPadding(
                      padding: const EdgeInsets.fromLTRB(16, 8, 16, 28),
                      sliver: SliverToBoxAdapter(
                        child: StateFeedbackView(
                          icon: _statusFilter == 'overdue'
                              ? Icons.verified_outlined
                              : Icons.receipt_long_outlined,
                          iconColor: _statusFilter == 'overdue'
                              ? AppColors.success
                              : AppColors.textMuted,
                          title: currentBucket.isEmpty
                              ? (_statusFilter == 'overdue'
                                  ? 'Tidak ada tagihan overdue'
                                  : 'Belum ada tagihan di kategori ini')
                              : 'Tagihan tidak ditemukan',
                          description: currentBucket.isEmpty
                              ? (_statusFilter == 'overdue'
                                  ? 'Seluruh tagihan jatuh tempo sudah lunas.'
                                  : 'Pilih kategori lain di atas.')
                              : 'Coba ubah filter pencarian.',
                          actionLabel: currentBucket.isEmpty ? null : 'Reset Filter',
                          onAction: currentBucket.isEmpty ? null : _resetFilters,
                        ),
                      ),
                    )
                  else if (isSingleColumn)
                    SliverPadding(
                      padding: const EdgeInsets.fromLTRB(16, 0, 16, 28),
                      sliver: SliverList.builder(
                        itemCount: visibleOrders.length,
                        itemBuilder: (context, index) => Padding(
                          padding: EdgeInsets.only(bottom: index == visibleOrders.length - 1 ? 0 : 12),
                          child: _buildCollectionCard(visibleOrders[index], orderProvider),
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
                            minTwoColumnWidth: 720,
                            minThreeColumnWidth: 1120,
                            items: visibleOrders
                                .map((order) => _buildCollectionCard(order, orderProvider))
                                .toList(),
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

class _SettlementDialogResult {
  final double amount;
  final String method;
  final String? note;
  final File? proofImage;

  const _SettlementDialogResult({
    required this.amount,
    required this.method,
    this.note,
    this.proofImage,
  });
}

class _SettlePaymentDialog extends StatefulWidget {
  final OrderModel order;
  final ImagePicker picker;

  const _SettlePaymentDialog({
    required this.order,
    required this.picker,
  });

  @override
  State<_SettlePaymentDialog> createState() => _SettlePaymentDialogState();
}

class _SettlePaymentDialogState extends State<_SettlePaymentDialog> {
  late final double _remaining;
  late final int _fullRemainingInt;
  late final TextEditingController _amountController;
  final TextEditingController _noteController = TextEditingController();

  String _paymentType = 'full';
  String _settlementMethod = 'cash';
  File? _proofImage;

  @override
  void initState() {
    super.initState();
    _remaining = widget.order.hasPendingSettlement
        ? widget.order.availableToClaimAmount
        : (widget.order.remainingAmount > 0
            ? widget.order.remainingAmount
            : widget.order.netAmount);
    _fullRemainingInt = _remaining.round();
    _amountController = TextEditingController(
      text: CurrencyFormatter.formatDigits(_fullRemainingInt),
    );
  }

  Future<void> _confirmAndSubmit({
    required double parsedAmount,
    required double afterRemaining,
    required bool willBeFullyPaid,
    required bool isSuspiciouslySmall,
  }) async {
    final order = widget.order;
    final words = CurrencyFormatter.toIndonesianWords(parsedAmount.round());
    final methodLabel = _settlementMethod == 'transfer' ? 'Transfer BRI' : 'Tunai (Cash)';

    final confirmed = await showDialog<bool>(
      context: context,
      builder: (ctx) {
        return AlertDialog(
          title: Row(
            children: [
              Icon(Icons.verified_outlined, color: AppColors.primary),
              SizedBox(width: 10),
              Expanded(child: Text('Pastikan Nominal Benar')),
            ],
          ),
          content: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(
                  '${order.storeName ?? "Toko"} (#${order.orderNumber})',
                  style: TextStyle(fontSize: 13, color: AppColors.textSecondary),
                ),
                const SizedBox(height: 12),
                Container(
                  padding: const EdgeInsets.all(14),
                  decoration: BoxDecoration(
                    color: AppColors.inputFill,
                    borderRadius: BorderRadius.circular(14),
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        'Nominal Disetor',
                        style: TextStyle(fontSize: 12, color: AppColors.textMuted),
                      ),
                      const SizedBox(height: 2),
                      Text(
                        CurrencyFormatter.format(parsedAmount),
                        style: TextStyle(
                          fontSize: 24,
                          fontWeight: FontWeight.w800,
                          letterSpacing: -0.5,
                          color: AppColors.primary,
                          fontFeatures: AppTheme.tabularFigures,
                        ),
                      ),
                      const SizedBox(height: 4),
                      Text(
                        words,
                        style: TextStyle(
                          fontSize: 13,
                          fontWeight: FontWeight.w700,
                          color: AppColors.textPrimary,
                        ),
                      ),
                      const SizedBox(height: 8),
                      Text(
                        'Metode: $methodLabel',
                        style: TextStyle(fontSize: 12.5, color: AppColors.textSecondary),
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 10),
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                  decoration: BoxDecoration(
                    color: willBeFullyPaid ? AppColors.successSurface : AppColors.accentSurface,
                    borderRadius: BorderRadius.circular(12),
                  ),
                  child: Text(
                    willBeFullyPaid
                        ? 'Pengajuan pelunasan menunggu verifikasi Admin sebelum status berubah LUNAS.'
                        : 'Setoran menunggu verifikasi Admin. Sisa tagihan setelah disetujui: ${CurrencyFormatter.format(afterRemaining)}.',
                    style: TextStyle(
                      fontSize: 12.5,
                      fontWeight: FontWeight.w700,
                      fontFeatures: AppTheme.tabularFigures,
                      color: willBeFullyPaid ? AppColors.warning : AppColors.accent,
                    ),
                  ),
                ),
                if (isSuspiciouslySmall) ...[
                  const SizedBox(height: 10),
                  Container(
                    padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                    decoration: BoxDecoration(
                      color: AppColors.dangerSurface,
                      borderRadius: BorderRadius.circular(12),
                    ),
                    child: Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Icon(Icons.warning_amber_rounded, size: 17, color: AppColors.danger),
                        SizedBox(width: 8),
                        Expanded(
                          child: Text(
                            'Nominal ini di bawah 10% sisa tagihan. Periksa kembali jumlah angka nol sebelum menyimpan.',
                            style: TextStyle(
                              fontSize: 12,
                              fontWeight: FontWeight.w700,
                              color: AppColors.danger,
                            ),
                          ),
                        ),
                      ],
                    ),
                  ),
                ],
              ],
            ),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(ctx, false),
              child: const Text('Periksa Ulang'),
            ),
            ElevatedButton.icon(
              style: ElevatedButton.styleFrom(
                backgroundColor: AppColors.primary,
                foregroundColor: Colors.white,
              ),
              icon: const Icon(Icons.check_rounded, size: 18),
              label: const Text('Ya, Ajukan Setoran'),
              onPressed: () => Navigator.pop(ctx, true),
            ),
          ],
        );
      },
    );

    if (confirmed != true || !mounted) return;

    final trimmedNote = _noteController.text.trim();
    Navigator.pop(
      context,
      _SettlementDialogResult(
        amount: parsedAmount,
        method: _settlementMethod,
        note: trimmedNote.isNotEmpty ? trimmedNote : null,
        proofImage: _proofImage,
      ),
    );
  }

  @override
  void dispose() {
    _amountController.dispose();
    _noteController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final order = widget.order;
    final digits = _amountController.text.replaceAll(RegExp(r'[^0-9]'), '');
    final parsedAmount = double.tryParse(digits) ?? 0.0;
    final isNoAvailableAmount = _remaining <= 0.01;
    final isExceeding = parsedAmount > _remaining + 0.01;
    final isInvalid = isNoAvailableAmount || parsedAmount <= 0 || isExceeding;
    final isMissingProof = _settlementMethod == 'transfer' && _proofImage == null;
    final afterRemaining = (_remaining - parsedAmount).clamp(0.0, _remaining);
    final willBeFullyPaid = !isInvalid && afterRemaining <= 0.01;
    final isSuspiciouslySmall =
        !isInvalid && !willBeFullyPaid && _remaining >= 100000 && parsedAmount < (_remaining * 0.10);

    return AlertDialog(
      title: Row(
        children: [
          Icon(Icons.payments_outlined, color: AppColors.primary),
          SizedBox(width: 10),
          Expanded(child: Text('Pembayaran & Cicilan')),
        ],
      ),
      content: SingleChildScrollView(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text(
              order.storeName ?? 'Toko',
              style: TextStyle(
                fontWeight: FontWeight.w700,
                fontSize: 15,
                color: AppColors.textPrimary,
              ),
            ),
            const SizedBox(height: 2),
            Text(
              '#${order.orderNumber}',
              style: TextStyle(fontSize: 12, color: AppColors.textSecondary),
            ),
            if (order.isPartiallyPaid || order.hasPendingSettlement) ...[
              const SizedBox(height: 6),
              Text(
                order.hasPendingSettlement
                    ? 'Sisa: ${CurrencyFormatter.format(order.remainingAmount)} · Menunggu verifikasi: ${CurrencyFormatter.format(order.pendingSettlementAmount)}'
                    : 'Tagihan: ${CurrencyFormatter.format(order.netAmount)} · Terbayar: ${CurrencyFormatter.format(order.paidAmount)}',
                style: TextStyle(
                  fontSize: 12,
                  color: order.hasPendingSettlement ? AppColors.warning : AppColors.textSecondary,
                  fontFeatures: AppTheme.tabularFigures,
                ),
              ),
            ],
            const SizedBox(height: 8),
            Text(
              order.hasPendingSettlement
                  ? 'Sisa Dapat Diajukan'
                  : (order.isPartiallyPaid ? 'Sisa Tagihan Saat Ini' : 'Total Tagihan'),
              style: TextStyle(fontSize: 11.5, color: AppColors.textMuted),
            ),
            Text(
              CurrencyFormatter.format(_remaining),
              style: TextStyle(
                fontWeight: FontWeight.w800,
                fontSize: 24,
                letterSpacing: -0.5,
                color: AppColors.primary,
                fontFeatures: AppTheme.tabularFigures,
              ),
            ),
            const SizedBox(height: 14),
            const Divider(),
            const SizedBox(height: 14),

            const Text(
              'Skema Pembayaran:',
              style: TextStyle(fontWeight: FontWeight.w700, fontSize: 13),
            ),
            const SizedBox(height: 8),
            Wrap(
              spacing: 8,
              runSpacing: 8,
              children: [
                TactileFilterChip(
                  label: 'Bayar Lunas',
                  selected: _paymentType == 'full',
                  onTap: () {
                    setState(() {
                      _paymentType = 'full';
                      final formatted = CurrencyFormatter.formatDigits(_fullRemainingInt);
                      _amountController.value = TextEditingValue(
                        text: formatted,
                        selection: TextSelection.collapsed(offset: formatted.length),
                      );
                    });
                  },
                ),
                TactileFilterChip(
                  label: 'Cicil Sebagian',
                  selected: _paymentType == 'partial',
                  onTap: () {
                    setState(() {
                      _paymentType = 'partial';
                      if (parsedAmount >= _remaining - 0.01) {
                        _amountController.clear();
                      }
                    });
                  },
                ),
              ],
            ),
            const SizedBox(height: 12),

            TextField(
              controller: _amountController,
              keyboardType: TextInputType.number,
              inputFormatters: [RupiahThousandsInputFormatter()],
              style: const TextStyle(
                fontWeight: FontWeight.w700,
                fontFeatures: AppTheme.tabularFigures,
              ),
              onChanged: (val) {
                setState(() {
                  final v = double.tryParse(val.replaceAll(RegExp(r'[^0-9]'), '')) ?? 0.0;
                  _paymentType = (v > 0 && v < _remaining - 0.01) ? 'partial' : 'full';
                });
              },
              decoration: const InputDecoration(
                labelText: 'Nominal Dibayar (Rp)',
                hintText: 'Contoh: 500.000',
                prefixText: 'Rp ',
              ),
            ),
            if (!isInvalid) ...[
              const SizedBox(height: 6),
              Text(
                'Terbilang: ${CurrencyFormatter.toIndonesianWords(parsedAmount.round())}',
                style: TextStyle(
                  fontSize: 12,
                  fontWeight: FontWeight.w600,
                  color: AppColors.primary,
                ),
              ),
            ],
            const SizedBox(height: 10),

            Container(
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
              decoration: BoxDecoration(
                color: isExceeding
                    ? AppColors.dangerSurface
                    : (isInvalid
                        ? AppColors.inputFill
                        : (willBeFullyPaid
                            ? AppColors.successSurface
                            : AppColors.accentSurface)),
                borderRadius: BorderRadius.circular(12),
              ),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Icon(
                    isExceeding
                        ? Icons.error_outline_rounded
                        : (isInvalid
                            ? Icons.info_outline_rounded
                            : (willBeFullyPaid
                                ? Icons.check_circle_outline_rounded
                                : Icons.calculate_outlined)),
                    size: 17,
                    color: isExceeding
                        ? AppColors.danger
                        : (isInvalid
                            ? AppColors.textMuted
                            : (willBeFullyPaid
                                ? AppColors.success
                                : AppColors.accent)),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      isNoAvailableAmount
                          ? 'Seluruh sisa tagihan sedang menunggu verifikasi Admin.'
                          : (isExceeding
                              ? 'Nominal melebihi sisa yang dapat diajukan (${CurrencyFormatter.format(_remaining)}).'
                              : (isInvalid
                                  ? 'Masukkan nominal cicilan atau pilih Bayar Lunas.'
                                  : (willBeFullyPaid
                                      ? 'Setoran menunggu verifikasi Admin sebelum piutang berkurang atau berstatus LUNAS.'
                                      : 'Setoran menunggu verifikasi Admin. Sisa tagihan setelah disetujui: ${CurrencyFormatter.format(afterRemaining)}'))),
                      style: TextStyle(
                        fontSize: 12.5,
                        fontWeight: FontWeight.w700,
                        fontFeatures: AppTheme.tabularFigures,
                        color: isExceeding
                            ? AppColors.danger
                            : (isInvalid
                                ? AppColors.textSecondary
                                : (willBeFullyPaid
                                    ? AppColors.warning
                                    : AppColors.accent)),
                      ),
                    ),
                  ),
                ],
              ),
            ),
            if (isSuspiciouslySmall) ...[
              const SizedBox(height: 8),
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                decoration: BoxDecoration(
                  color: AppColors.dangerSurface,
                  borderRadius: BorderRadius.circular(12),
                ),
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Icon(Icons.warning_amber_rounded, size: 17, color: AppColors.danger),
                    SizedBox(width: 8),
                    Expanded(
                      child: Text(
                        'Nominal di bawah 10% sisa tagihan. Pastikan jumlah angka nol sudah benar.',
                        style: TextStyle(
                          fontSize: 12,
                          fontWeight: FontWeight.w700,
                          color: AppColors.danger,
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ],
            const SizedBox(height: 14),

            const Text(
              'Metode Pembayaran Diterima:',
              style: TextStyle(fontWeight: FontWeight.w700, fontSize: 13),
            ),
            const SizedBox(height: 8),
            Wrap(
              spacing: 8,
              runSpacing: 8,
              children: [
                TactileFilterChip(
                  label: 'Tunai (Cash)',
                  selected: _settlementMethod == 'cash',
                  onTap: () => setState(() => _settlementMethod = 'cash'),
                ),
                TactileFilterChip(
                  label: 'Transfer BRI',
                  selected: _settlementMethod == 'transfer',
                  onTap: () => setState(() => _settlementMethod = 'transfer'),
                ),
              ],
            ),
            if (_settlementMethod == 'transfer') ...[
              const SizedBox(height: 10),
              OutlinedButton.icon(
                icon: Icon(
                  _proofImage != null ? Icons.check_circle_outline : Icons.upload_file,
                  size: 18,
                  color: _proofImage != null ? AppColors.success : AppColors.danger,
                ),
                label: Text(
                  _proofImage != null
                      ? 'Bukti: ${_proofImage!.path.split(RegExp(r'[/\\]')).last}'
                      : 'Unggah Bukti Transfer (Wajib)',
                ),
                onPressed: () async {
                  try {
                    final picked = await widget.picker.pickImage(
                      source: ImageSource.camera,
                      maxWidth: 1024,
                      maxHeight: 1024,
                      imageQuality: 68,
                    );
                    if (picked != null && mounted) {
                      setState(() => _proofImage = File(picked.path));
                    }
                  } catch (_) {}
                },
              ),
              if (isMissingProof) ...[
                const SizedBox(height: 6),
                Text(
                  'Wajib melampirkan foto bukti transfer BRI.',
                  style: TextStyle(
                    fontSize: 12,
                    fontWeight: FontWeight.w600,
                    color: AppColors.danger,
                  ),
                ),
              ],
            ],
            const SizedBox(height: 12),
            TextField(
              controller: _noteController,
              maxLines: 2,
              decoration: const InputDecoration(
                labelText: 'Catatan Penagihan (Opsional)',
                hintText: 'Contoh: Cicilan tahap 1 dari pemilik toko',
              ),
            ),
          ],
        ),
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.pop(context),
          child: const Text('Batal'),
        ),
        ElevatedButton.icon(
          style: ElevatedButton.styleFrom(
            backgroundColor: willBeFullyPaid ? AppColors.success : AppColors.primary,
            foregroundColor: Colors.white,
          ),
          icon: Icon(
            willBeFullyPaid ? Icons.check_circle_outline : Icons.savings_outlined,
            size: 18,
          ),
          label: Text(willBeFullyPaid ? 'Ajukan Pelunasan' : 'Ajukan Cicilan'),
          onPressed: (isInvalid || isMissingProof)
              ? null
              : () => _confirmAndSubmit(
                    parsedAmount: parsedAmount,
                    afterRemaining: afterRemaining,
                    willBeFullyPaid: willBeFullyPaid,
                    isSuspiciouslySmall: isSuspiciouslySmall,
                  ),
        ),
      ],
    );
  }
}
