import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../../core/constants/app_colors.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/utils/formatters.dart';
import '../../../data/models/order_return_model.dart';
import '../../../providers/order_provider.dart';
import '../../widgets/app_ui_components.dart';

class ReturnListScreen extends StatefulWidget {
  const ReturnListScreen({super.key});

  @override
  State<ReturnListScreen> createState() => _ReturnListScreenState();
}

class _ReturnListScreenState extends State<ReturnListScreen> {
  final TextEditingController _searchController = TextEditingController();
  String _statusFilter = 'all'; // all, pending, approved, rejected
  String _searchQuery = '';

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      context.read<OrderProvider>().fetchReturns();
    });
  }

  @override
  void dispose() {
    _searchController.dispose();
    super.dispose();
  }

  List<OrderReturnModel> _filteredReturns(List<OrderReturnModel> all) {
    final q = _searchQuery.trim().toLowerCase();
    return all.where((r) {
      if (_statusFilter != 'all' && r.status != _statusFilter) {
        return false;
      }
      if (q.isEmpty) return true;
      return r.returnNumber.toLowerCase().contains(q) ||
          r.orderNumber.toLowerCase().contains(q) ||
          r.storeName.toLowerCase().contains(q) ||
          r.reason.toLowerCase().contains(q);
    }).toList();
  }

  Widget _buildReturnCard(OrderReturnModel ret) {
    final Color statusFg;
    final Color statusBg;
    final IconData statusIcon;

    if (ret.isApproved) {
      statusFg = AppColors.success;
      statusBg = AppColors.successSurface;
      statusIcon = Icons.check_circle_outline;
    } else if (ret.isRejected) {
      statusFg = AppColors.danger;
      statusBg = AppColors.dangerSurface;
      statusIcon = Icons.cancel_outlined;
    } else {
      statusFg = AppColors.warning;
      statusBg = AppColors.warningSurface;
      statusIcon = Icons.schedule_rounded;
    }

    return SculptedCard(
      padding: const EdgeInsets.all(16),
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
                  '#${ret.returnNumber}',
                  style: TextStyle(
                    fontWeight: FontWeight.w700,
                    fontSize: 14,
                    color: AppColors.textPrimary,
                  ),
                ),
                StatusTag(
                  label: ret.statusLabel.toUpperCase(),
                  icon: statusIcon,
                  foreground: statusFg,
                  background: statusBg,
                ),
              ],
            ),
          ),
          const SizedBox(height: 6),
          Text(
            ret.storeName,
            style: TextStyle(
              fontWeight: FontWeight.w700,
              fontSize: 15,
              color: AppColors.textPrimary,
            ),
          ),
          const SizedBox(height: 2),
          Text(
            'Nota #${ret.orderNumber} · ${DateFormatter.formatDateTime(ret.createdAt)}',
            style: TextStyle(fontSize: 12, color: AppColors.textMuted),
          ),
          const SizedBox(height: 10),
          Wrap(
            spacing: 6,
            runSpacing: 6,
            children: [
              StatusTag(
                label: ret.returnTypeLabel,
                icon: ret.isDelivery
                    ? Icons.local_shipping_outlined
                    : Icons.receipt_long_outlined,
                foreground: ret.isDelivery ? AppColors.primary : AppColors.warning,
                background: ret.isDelivery ? AppColors.primarySurface : AppColors.warningSurface,
              ),
              StatusTag(
                label: ret.resolutionLabel,
                icon: ret.resolution == 'replace_goods'
                    ? Icons.swap_horiz_rounded
                    : (ret.resolution == 'deduct_bill'
                        ? Icons.receipt_outlined
                        : Icons.payments_outlined),
                foreground: AppColors.textSecondary,
                background: AppColors.inputFill,
              ),
            ],
          ),
          const SizedBox(height: 10),
          Text(
            ret.reason,
            style: TextStyle(
              fontSize: 13,
              fontWeight: FontWeight.w600,
              color: AppColors.textPrimary,
            ),
          ),
          if (ret.notes != null && ret.notes!.trim().isNotEmpty) ...[
            const SizedBox(height: 3),
            Text(
              ret.notes!,
              style: TextStyle(fontSize: 12.5, color: AppColors.textSecondary),
            ),
          ],
          if (ret.items.isNotEmpty) ...[
            const SizedBox(height: 10),
            Container(
              width: double.infinity,
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
              decoration: BoxDecoration(
                color: AppColors.inputFill,
                borderRadius: BorderRadius.circular(8),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: ret.items.map((item) {
                  return Padding(
                    padding: const EdgeInsets.symmetric(vertical: 3),
                    child: Wrap(
                      alignment: WrapAlignment.spaceBetween,
                      spacing: 8,
                      runSpacing: 2,
                      children: [
                        Text(
                          '${item.productName} (${item.quantity} ${item.unit.toUpperCase()} · ${item.conditionLabel})',
                          style: TextStyle(fontSize: 12, color: AppColors.textPrimary),
                        ),
                        Text(
                          CurrencyFormatter.format(item.subtotal),
                          style: TextStyle(
                            fontSize: 12,
                            fontWeight: FontWeight.w700,
                            color: AppColors.textPrimary,
                            fontFeatures: AppTheme.tabularFigures,
                          ),
                        ),
                      ],
                    ),
                  );
                }).toList(),
              ),
            ),
          ],
          if (ret.adminNote != null && ret.adminNote!.trim().isNotEmpty) ...[
            const SizedBox(height: 10),
            Container(
              width: double.infinity,
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
              decoration: BoxDecoration(
                color: ret.isRejected ? AppColors.dangerSurface : AppColors.successSurface,
                borderRadius: BorderRadius.circular(8),
              ),
              child: Text(
                'Catatan Admin: ${ret.adminNote}',
                style: TextStyle(
                  fontSize: 12,
                  fontWeight: FontWeight.w600,
                  color: ret.isRejected ? AppColors.danger : AppColors.success,
                ),
              ),
            ),
          ],
          const SizedBox(height: 12),
          const Divider(),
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
                  'Total Nilai Retur',
                  style: TextStyle(fontSize: 12, color: AppColors.textMuted),
                ),
                Text(
                  CurrencyFormatter.format(ret.totalReturnAmount),
                  style: TextStyle(
                    fontFamily: AppTheme.displayFontFamily,
                    fontSize: 17,
                    fontWeight: FontWeight.w700,
                    color: AppColors.primary,
                    fontFeatures: AppTheme.tabularFigures,
                  ),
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
    final provider = context.watch<OrderProvider>();
    final all = provider.returns;
    final pendingCount = all.where((r) => r.isPending).length;
    final approvedCount = all.where((r) => r.isApproved).length;
    final rejectedCount = all.where((r) => r.isRejected).length;
    final visible = _filteredReturns(all);

    return Scaffold(
      appBar: AppBar(
        title: const Text('Riwayat Retur'),
        actions: [
          IconButton(
            tooltip: 'Muat ulang retur',
            icon: const Icon(Icons.refresh_rounded),
            onPressed: () => provider.fetchReturns(),
          ),
        ],
      ),
      body: provider.isLoadingReturns && all.isEmpty
          ? const StateFeedbackView(
              isLoading: true,
              icon: Icons.assignment_return_outlined,
              title: 'Memuat riwayat retur',
              description: 'Mengambil daftar pengajuan retur kiriman dan tagihan.',
            )
          : RefreshIndicator(
              onRefresh: () => provider.fetchReturns(),
              child: ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: const EdgeInsets.fromLTRB(16, 12, 16, 28),
                children: [
                  ResponsiveConstrainedBody(
                    maxWidth: 1100,
                    padding: EdgeInsets.zero,
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        if (all.isNotEmpty) ...[
                          TactileSearchField(
                            controller: _searchController,
                            hintText: 'Cari nomor retur, nota, atau toko...',
                            query: _searchQuery,
                            onChanged: (v) => setState(() => _searchQuery = v),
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
                                  label: 'Semua (${all.length})',
                                  selected: _statusFilter == 'all',
                                  onTap: () => setState(() => _statusFilter = 'all'),
                                ),
                                const SizedBox(width: 8),
                                TactileFilterChip(
                                  label: 'Menunggu ($pendingCount)',
                                  selected: _statusFilter == 'pending',
                                  onTap: () => setState(() => _statusFilter = 'pending'),
                                ),
                                const SizedBox(width: 8),
                                TactileFilterChip(
                                  label: 'Disetujui ($approvedCount)',
                                  selected: _statusFilter == 'approved',
                                  onTap: () => setState(() => _statusFilter = 'approved'),
                                ),
                                const SizedBox(width: 8),
                                TactileFilterChip(
                                  label: 'Ditolak ($rejectedCount)',
                                  selected: _statusFilter == 'rejected',
                                  onTap: () => setState(() => _statusFilter = 'rejected'),
                                ),
                              ],
                            ),
                          ),
                          const SizedBox(height: 14),
                        ],
                        if (visible.isEmpty)
                          StateFeedbackView(
                            icon: Icons.assignment_return_outlined,
                            title: all.isEmpty
                                ? 'Belum ada pengajuan retur'
                                : 'Tidak ada retur yang cocok',
                            description: all.isEmpty
                                ? 'Buka salah satu nota di Riwayat Pesanan atau Penagihan untuk mengajukan retur kiriman maupun tagihan.'
                                : 'Coba ubah filter status atau kata kunci pencarian.',
                            actionLabel: all.isEmpty ? null : 'Reset Filter',
                            onAction: all.isEmpty
                                ? null
                                : () {
                                    _searchController.clear();
                                    setState(() {
                                      _searchQuery = '';
                                      _statusFilter = 'all';
                                    });
                                  },
                          )
                        else
                          ResponsiveRowsBuilder(
                            minTwoColumnWidth: 720,
                            minThreeColumnWidth: 1120,
                            items: visible.map(_buildReturnCard).toList(),
                          ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
    );
  }
}
