import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../../core/constants/app_colors.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/utils/formatters.dart';
import '../../../data/models/order_model.dart';
import '../../../providers/auth_provider.dart';
import '../../../providers/order_provider.dart';
import '../../../providers/store_provider.dart';
import '../../../providers/visit_provider.dart';
import '../../widgets/app_ui_components.dart';
import '../../widgets/server_config_dialog.dart';

class AdminHomeScreen extends StatefulWidget {
  const AdminHomeScreen({super.key});

  @override
  State<AdminHomeScreen> createState() => _AdminHomeScreenState();
}

class _AdminHomeScreenState extends State<AdminHomeScreen> {
  String _selectedFilter = 'all';

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      context.read<OrderProvider>().fetchOrders();
    });
  }

  List<OrderModel> _applyFilter(List<OrderModel> orders) {
    switch (_selectedFilter) {
      case 'overdue':
        return orders.where((o) => o.payment?.isOverdue == true && !o.isCancelled).toList();
      case 'transfer':
        return orders.where((o) => o.payment?.paymentMethod == 'transfer').toList();
      case 'cancelled':
        return orders.where((o) => o.isCancelled).toList();
      default:
        return orders;
    }
  }

  Widget _buildAdminOrderCard(OrderModel order) {
    final payment = order.payment;
    final isOverdue = payment?.isOverdue ?? false;

    return SculptedCard(
      radius: 20,
      child: ExpansionTile(
        tilePadding: const EdgeInsets.symmetric(horizontal: 18, vertical: 10),
        childrenPadding: const EdgeInsets.fromLTRB(18, 0, 18, 18),
        title: Row(
          children: [
            Expanded(
              child: Text(
                '#${order.orderNumber}',
                style: TextStyle(
                  fontWeight: FontWeight.w700,
                  fontSize: 14,
                  color: AppColors.textPrimary,
                ),
              ),
            ),
            const SizedBox(width: 8),
            StatusTag(
              label: order.isCancelled
                  ? 'DIBATALKAN'
                  : (isOverdue ? 'OVERDUE' : order.orderStatus.toUpperCase()),
              icon: order.isCancelled
                  ? Icons.cancel_outlined
                  : (isOverdue ? Icons.warning_amber_rounded : Icons.check_circle_outline),
              foreground: (order.isCancelled || isOverdue) ? AppColors.danger : AppColors.success,
              background: (order.isCancelled || isOverdue) ? AppColors.dangerSurface : AppColors.successSurface,
            ),
          ],
        ),
        subtitle: Padding(
          padding: const EdgeInsets.only(top: 6),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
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
              const SizedBox(height: 2),
              Text(
                'Sales: ${order.salesName ?? "Sales"} | ${DateFormatter.formatDateTime(order.createdAt)}',
                style: TextStyle(fontSize: 12, color: AppColors.textSecondary),
              ),
              const SizedBox(height: 10),
              SizedBox(
                width: double.infinity,
                child: Wrap(
                  alignment: WrapAlignment.spaceBetween,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  spacing: 8,
                  runSpacing: 4,
                  children: [
                    Text(
                      'Metode: ${(payment?.paymentMethod ?? "cash").toUpperCase()}',
                      style: TextStyle(fontSize: 12.5, color: AppColors.textMuted),
                    ),
                    Text(
                      CurrencyFormatter.format(order.totalAmount),
                      style: TextStyle(
                        fontWeight: FontWeight.w800,
                        fontSize: 16,
                        letterSpacing: -0.2,
                        color: AppColors.primary,
                        fontFeatures: AppTheme.tabularFigures,
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
        children: [
          const Divider(),
          const SizedBox(height: 12),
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
                            discountLabel: 'Minta Diskon',
                          ),
                        )
                        .toList(),
                  ),
          ),
          const SizedBox(height: 12),
          SizedBox(
            width: double.infinity,
            child: Wrap(
              alignment: WrapAlignment.spaceBetween,
              crossAxisAlignment: WrapCrossAlignment.center,
              spacing: 8,
              runSpacing: 4,
              children: [
                Text(
                  'Status Bayar: ${(payment?.paymentStatus ?? "pending").toUpperCase()}',
                  style: TextStyle(
                    fontSize: 12.5,
                    fontWeight: FontWeight.w700,
                    color: isOverdue ? AppColors.danger : AppColors.textPrimary,
                  ),
                ),
                if (order.isPartiallyPaid)
                  Text(
                    'Terbayar: ${CurrencyFormatter.format(order.paidAmount)} | Sisa: ${CurrencyFormatter.format(order.remainingAmount)}',
                    style: TextStyle(
                      fontSize: 12,
                      fontWeight: FontWeight.w600,
                      color: AppColors.accent,
                      fontFeatures: AppTheme.tabularFigures,
                    ),
                  ),
                if (payment?.paymentMethod == 'tempo' && payment?.dueDate != null)
                  Text(
                    'Tempo: ${DateFormatter.formatDate(payment!.dueDate)}',
                    style: TextStyle(
                      fontSize: 12,
                      fontWeight: isOverdue ? FontWeight.w700 : FontWeight.w500,
                      color: isOverdue ? AppColors.danger : AppColors.textSecondary,
                    ),
                  ),
                if (payment?.paymentMethod == 'transfer')
                  Text(
                    'BRI 300601003045505',
                    style: TextStyle(fontSize: 12, color: AppColors.textSecondary),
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
    final authProvider = context.watch<AuthProvider>();
    final orderProvider = context.watch<OrderProvider>();
    final user = authProvider.currentUser;

    final activeOrders = orderProvider.orders.where((o) => !o.isCancelled).toList();
    final totalOmzet = activeOrders.fold(0.0, (sum, o) => sum + o.totalAmount);
    final overdueOrders = activeOrders.where((o) => o.payment?.isOverdue == true).toList();
    final filteredOrders = _applyFilter(orderProvider.orders);

    return Scaffold(
      body: Column(
        children: [
          EditorialPageHeader(
            title: 'Admin Monitoring',
            actions: [
              const ThemeToggleButton(),
              TactileIconButton(
                icon: Icons.refresh_rounded,
                tooltip: 'Muat ulang pesanan',
                onPressed: () => orderProvider.fetchOrders(),
              ),
              TactileIconButton(
                icon: Icons.wifi_tethering_rounded,
                tooltip: 'Koneksi Server',
                onPressed: () => ServerConfigDialog.show(context),
              ),
              TactileIconButton(
                icon: Icons.logout_rounded,
                tooltip: 'Keluar dari Aplikasi',
                iconColor: AppColors.danger,
                onPressed: () async {
                  context.read<VisitProvider>().clearActiveVisit();
                  context.read<OrderProvider>().reset();
                  context.read<StoreProvider>().reset();
                  await authProvider.logout();
                  if (!context.mounted) return;
                  Navigator.of(context).popUntil((route) => route.isFirst);
                },
              ),
            ],
          ),
          Expanded(
            child: RefreshIndicator(
              onRefresh: () => orderProvider.fetchOrders(),
              child: ListView(
                padding: const EdgeInsets.fromLTRB(18, 4, 18, 28),
                children: [
                  ResponsiveConstrainedBody(
                    maxWidth: 1100,
                    padding: EdgeInsets.zero,
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Container(
                          padding: const EdgeInsets.all(24),
                          decoration: BoxDecoration(
                            color: AppColors.primaryButton,
                            borderRadius: BorderRadius.circular(12),
                            boxShadow: AppTheme.cardShadow,
                          ),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(
                                children: [
                                  Container(
                                    width: 24,
                                    height: 3,
                                    decoration: BoxDecoration(
                                      color: AppColors.accentBright,
                                      borderRadius: BorderRadius.circular(2),
                                    ),
                                  ),
                                  const SizedBox(width: 8),
                                  Expanded(
                                    child: Text(
                                      user?.name ?? 'Administrator M21',
                                      style: const TextStyle(
                                        color: Color(0xFFDCE7FF),
                                        fontSize: 13,
                                        fontWeight: FontWeight.w600,
                                      ),
                                    ),
                                  ),
                                ],
                              ),
                              const SizedBox(height: 14),
                              const Text(
                                'Total Omzet Aktif',
                                style: TextStyle(color: Colors.white, fontSize: 13.5),
                              ),
                              const SizedBox(height: 4),
                              SizedBox(
                                width: double.infinity,
                                child: Wrap(
                                  alignment: WrapAlignment.spaceBetween,
                                  crossAxisAlignment: WrapCrossAlignment.center,
                                  spacing: 12,
                                  runSpacing: 10,
                                  children: [
                                    Text(
                                      CurrencyFormatter.format(totalOmzet),
                                      style: const TextStyle(
                                        color: Colors.white,
                                        fontSize: 30,
                                        fontWeight: FontWeight.w800,
                                        letterSpacing: -0.7,
                                        fontFeatures: AppTheme.tabularFigures,
                                      ),
                                    ),
                                    StatusTag(
                                      label: '${overdueOrders.length} Jatuh Tempo',
                                      icon: overdueOrders.isNotEmpty
                                          ? Icons.warning_amber_rounded
                                          : Icons.check_circle_outline,
                                      foreground: overdueOrders.isNotEmpty
                                          ? AppColors.danger
                                          : AppColors.success,
                                      background: overdueOrders.isNotEmpty
                                          ? AppColors.dangerSurface
                                          : Colors.white,
                                    ),
                                  ],
                                ),
                              ),
                              const SizedBox(height: 12),
                              Divider(color: Colors.white.withValues(alpha: 0.16)),
                              const SizedBox(height: 10),
                              Text(
                                '${activeOrders.length} pesanan aktif dari total ${orderProvider.orders.length} transaksi tercatat',
                                style: const TextStyle(
                                  color: Color(0xFFDCE7FF),
                                  fontSize: 12.5,
                                ),
                              ),
                            ],
                          ),
                        ),
                        const SizedBox(height: 18),

                        SingleChildScrollView(
                          scrollDirection: Axis.horizontal,
                          child: Row(
                            children: [
                              TactileFilterChip(
                                label: 'Semua (${orderProvider.orders.length})',
                                selected: _selectedFilter == 'all',
                                onTap: () => setState(() => _selectedFilter = 'all'),
                              ),
                              const SizedBox(width: 8),
                              TactileFilterChip(
                                label: 'Jatuh Tempo (${overdueOrders.length})',
                                selected: _selectedFilter == 'overdue',
                                onTap: () => setState(() => _selectedFilter = 'overdue'),
                              ),
                              const SizedBox(width: 8),
                              TactileFilterChip(
                                label: 'Transfer BRI',
                                selected: _selectedFilter == 'transfer',
                                onTap: () => setState(() => _selectedFilter = 'transfer'),
                              ),
                              const SizedBox(width: 8),
                              TactileFilterChip(
                                label: 'Dibatalkan',
                                selected: _selectedFilter == 'cancelled',
                                onTap: () => setState(() => _selectedFilter = 'cancelled'),
                              ),
                            ],
                          ),
                        ),
                        const SizedBox(height: 16),

                        if (orderProvider.isLoading && orderProvider.orders.isEmpty)
                          const StateFeedbackView(
                            isLoading: true,
                            icon: Icons.hourglass_top,
                            title: 'Memuat data pesanan',
                            description: 'Mengambil seluruh transaksi lapangan dari server.',
                          )
                        else if (orderProvider.errorMessage != null && orderProvider.orders.isEmpty)
                          StateFeedbackView(
                            icon: Icons.cloud_off_outlined,
                            iconColor: AppColors.danger,
                            title: 'Gagal memuat pesanan',
                            description: orderProvider.errorMessage!,
                            actionLabel: 'Coba Lagi',
                            onAction: () => orderProvider.fetchOrders(),
                          )
                        else if (filteredOrders.isEmpty)
                          StateFeedbackView(
                            icon: Icons.receipt_long_outlined,
                            title: orderProvider.orders.isEmpty
                                ? 'Belum ada pesanan masuk'
                                : 'Tidak ada pesanan pada filter ini',
                            description: orderProvider.orders.isEmpty
                                ? 'Transaksi dari aplikasi Sales akan tampil di sini setelah order dikirim.'
                                : 'Pilih filter Semua untuk melihat seluruh transaksi.',
                            actionLabel: orderProvider.orders.isEmpty ? null : 'Tampilkan Semua',
                            onAction: orderProvider.orders.isEmpty
                                ? null
                                : () => setState(() => _selectedFilter = 'all'),
                          )
                        else
                          ResponsiveRowsBuilder(
                            minTwoColumnWidth: 720,
                            minThreeColumnWidth: 1120,
                            items: filteredOrders.map(_buildAdminOrderCard).toList(),
                          ),
                      ],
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
