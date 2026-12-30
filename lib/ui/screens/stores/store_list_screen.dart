import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:provider/provider.dart';
import '../../../core/constants/app_colors.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/utils/formatters.dart';
import '../../../data/models/store_model.dart';
import '../../../providers/auth_provider.dart';
import '../../../providers/order_provider.dart';
import '../../../providers/store_provider.dart';
import '../../../providers/timeline_provider.dart';
import '../../../providers/visit_provider.dart';
import '../../widgets/app_ui_components.dart';
import '../orders/create_order_screen.dart';
import '../timeline/sales_timeline_screen.dart';
import 'add_store_screen.dart';
import 'deviation_picker_sheet.dart';
import 'store_product_history_sheet.dart';

class StoreListScreen extends StatefulWidget {
  final void Function({int? storeId, String? statusFilter})? onOpenCollections;

  const StoreListScreen({
    super.key,
    this.onOpenCollections,
  });

  @override
  State<StoreListScreen> createState() => _StoreListScreenState();
}

class _StoreListScreenState extends State<StoreListScreen> with SingleTickerProviderStateMixin {
  late TabController _tabController;
  final TextEditingController _searchController = TextEditingController();
  String _searchQuery = '';
  int _selectedTabIndex = 0;
  bool _onlyWithDebt = false;
  String _visitFilter = 'all'; // 'all', 'pending', 'checked_in'

  @override
  void initState() {
    super.initState();
    _tabController = TabController(length: 2, vsync: this);
    _tabController.addListener(() {
      if (_tabController.index != _selectedTabIndex && mounted) {
        setState(() => _selectedTabIndex = _tabController.index);
      }
    });
    WidgetsBinding.instance.addPostFrameCallback((_) {
      final user = context.read<AuthProvider>().currentUser;
      context.read<StoreProvider>().fetchStores(currentUserId: user?.id);
      final orderProvider = context.read<OrderProvider>();
      if (orderProvider.orders.isEmpty && !orderProvider.isLoading) {
        orderProvider.fetchOrders();
      }
      try {
        final timelineProvider = context.read<TimelineProvider>();
        if (user == null || !user.isAdmin) {
          timelineProvider.ensureAutoShiftStarted();
        }
      } catch (_) {}
    });
  }

  @override
  void dispose() {
    _tabController.dispose();
    _searchController.dispose();
    super.dispose();
  }

  List<StoreModel> _filterStores(List<StoreModel> list) {
    final q = _searchQuery.trim().toLowerCase();
    if (q.isEmpty) return list;
    return list.where((s) {
      return s.storeName.toLowerCase().contains(q) ||
          (s.storeCode?.toLowerCase().contains(q) ?? false) ||
          (s.district?.toLowerCase().contains(q) ?? false) ||
          s.ownerName.toLowerCase().contains(q) ||
          s.address.toLowerCase().contains(q);
    }).toList();
  }

  Future<void> _refreshStores() async {
    final user = context.read<AuthProvider>().currentUser;
    await Future.wait([
      context.read<StoreProvider>().fetchStores(currentUserId: user?.id),
      context.read<OrderProvider>().fetchOrders(),
    ]);
  }

  Future<void> _handleCheckIn(
    VisitProvider visitProvider,
    StoreProvider storeProvider,
    StoreModel store,
  ) async {
    if (visitProvider.isLoading) return;
    final isDeviation = storeProvider.isDeviationStore(store.id);
    final deviationReason = storeProvider.deviationReasonFor(store.id);
    final success = await visitProvider.checkIn(
      store,
      isDeviation: isDeviation,
      deviationReason: deviationReason,
    );
    if (!mounted) return;

    if (success) {
      storeProvider.markCheckedInToday(store.id);
      HapticFeedback.lightImpact();
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            isDeviation
                ? 'Check-in deviasi berhasil di ${store.storeName}.'
                : 'Check-in berhasil di ${store.storeName}.',
          ),
          backgroundColor: AppColors.success,
        ),
      );
    } else {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(visitProvider.errorMessage ?? 'Check-in gagal.'),
          backgroundColor: AppColors.danger,
        ),
      );
    }
  }

  Future<void> _openDeviationPicker() async {
    final picked = await DeviationPickerSheet.show(context);
    if (!mounted || picked == null) return;
    HapticFeedback.selectionClick();
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text('${picked.storeName} ditambahkan sebagai Deviasi hari ini.'),
        backgroundColor: AppColors.primary,
      ),
    );
  }

  Future<void> _confirmCancelCheckIn(VisitProvider visitProvider, StoreModel store) async {
    if (visitProvider.isCancelling) return;
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Batalkan Check-in?'),
        content: Text(
          'Akhiri sesi kunjungan aktif di ${store.storeName}? '
          'Anda perlu check-in ulang di lokasi toko jika ingin mencatat kunjungan baru.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(ctx, false),
            child: const Text('Kembali'),
          ),
          ElevatedButton(
            style: ElevatedButton.styleFrom(
              backgroundColor: AppColors.danger,
              foregroundColor: Colors.white,
            ),
            onPressed: () => Navigator.pop(ctx, true),
            child: const Text('Ya, Batalkan'),
          ),
        ],
      ),
    );
    if (confirmed != true || !mounted) return;

    final success = await visitProvider.cancelCheckIn();
    if (!mounted) return;

    if (success) {
      context.read<StoreProvider>().unmarkCheckedInToday(store.id);
      HapticFeedback.lightImpact();
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text('Check-in di ${store.storeName} dibatalkan.'),
          backgroundColor: AppColors.success,
        ),
      );
    } else {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(visitProvider.errorMessage ?? 'Gagal membatalkan check-in.'),
          backgroundColor: AppColors.danger,
        ),
      );
    }
  }

  String _greetingTitle(String? fullName) {
    final trimmed = (fullName ?? '').trim();
    if (trimmed.isEmpty) return 'Kunjungan Toko';
    final first = trimmed.split(RegExp(r'\s+')).first;
    return 'Halo, $first';
  }

  void _openAddStore() {
    Navigator.of(context).push(
      MaterialPageRoute(builder: (_) => const AddStoreScreen()),
    );
  }

  void _openTimeline() {
    Navigator.of(context).push(
      MaterialPageRoute(builder: (_) => const SalesTimelineScreen()),
    );
  }

  Widget _buildDailyOverviewStrip({
    required int myStoreCount,
    required OrderProvider orderProvider,
  }) {
    final overdueOrders = orderProvider.overdueOrders;
    final overdueTotal = overdueOrders.fold(0.0, (sum, o) => sum + o.remainingAmount);
    final activeTempoOrders = orderProvider.orders.where((o) {
      final p = o.payment;
      return !o.isCancelled &&
          p != null &&
          !p.isPaid &&
          !p.isOverdue &&
          p.paymentMethod.toLowerCase() == 'tempo' &&
          o.remainingAmount > 0;
    }).toList();
    final activeTempoTotal = activeTempoOrders.fold(0.0, (sum, o) => sum + o.remainingAmount);

    final hasOverdue = overdueOrders.isNotEmpty;
    final hasTempo = activeTempoOrders.isNotEmpty;

    // Jika tidak ada tagihan berjalan, tidak perlu menambah kotak ringkasan yang tidak berguna
    if (!hasOverdue && !hasTempo) {
      return const SizedBox.shrink();
    }

    final Color billBg = hasOverdue ? AppColors.dangerSurface : AppColors.warningSurface;
    final Color billFg = hasOverdue ? AppColors.danger : AppColors.warning;
    final IconData billIcon = hasOverdue ? Icons.warning_amber_rounded : Icons.schedule_rounded;
    final String billTitle = hasOverdue
        ? '${overdueOrders.length} Overdue'
        : '${activeTempoOrders.length} Tempo Aktif';
    final String billAmount = CurrencyFormatter.format(hasOverdue ? overdueTotal : activeTempoTotal);
    final VoidCallback? onBillTap = widget.onOpenCollections == null
        ? null
        : () => widget.onOpenCollections!(
              statusFilter: hasOverdue ? 'overdue' : 'upcoming',
            );

    return Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: Material(
        color: billBg,
        borderRadius: BorderRadius.circular(10),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: onBillTap,
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 11),
            child: Row(
              children: [
                Icon(billIcon, size: 17, color: billFg),
                const SizedBox(width: 9),
                Expanded(
                  child: Wrap(
                    alignment: WrapAlignment.spaceBetween,
                    crossAxisAlignment: WrapCrossAlignment.center,
                    spacing: 8,
                    runSpacing: 2,
                    children: [
                      Text(
                        billTitle,
                        style: TextStyle(
                          fontSize: 13,
                          fontWeight: FontWeight.w600,
                          color: billFg,
                        ),
                      ),
                      Text(
                        billAmount,
                        style: TextStyle(
                          fontFamily: AppTheme.displayFontFamily,
                          fontSize: 15,
                          fontWeight: FontWeight.w700,
                          color: billFg,
                          fontFeatures: AppTheme.tabularFigures,
                        ),
                      ),
                    ],
                  ),
                ),
                if (onBillTap != null) ...[
                  const SizedBox(width: 6),
                  Icon(Icons.chevron_right_rounded, size: 18, color: billFg),
                ],
              ],
            ),
          ),
        ),
      ),
    );
  }

  Widget _buildStoreDebtStrip(StoreModel store, StoreDebtSummary debt) {
    if (!debt.hasUnpaidDebt) return const SizedBox.shrink();

    final isOverdue = debt.hasOverdue;
    final fgColor = isOverdue ? AppColors.danger : AppColors.warning;
    final bgColor = isOverdue ? AppColors.dangerSurface : AppColors.warningSurface;

    final label = isOverdue
        ? (debt.hasActiveTempo
            ? 'Overdue (${debt.overdueCount} nota) + ${debt.activeTempoCount} tempo'
            : 'Overdue (${debt.overdueCount} nota)')
        : 'Tempo Aktif (${debt.activeTempoCount} nota)';

    final amountLabel = isOverdue && debt.hasActiveTempo
        ? 'Total sisa ${CurrencyFormatter.format(debt.totalRemaining)}'
        : 'Sisa ${CurrencyFormatter.format(isOverdue ? debt.overdueRemaining : debt.activeTempoRemaining)}';

    final canJumpToCollections = widget.onOpenCollections != null;

    final content = Padding(
      padding: const EdgeInsets.symmetric(horizontal: 11, vertical: 8),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.center,
        children: [
          Container(
            width: 7,
            height: 7,
            decoration: BoxDecoration(color: fgColor, shape: BoxShape.circle),
          ),
          const SizedBox(width: 8),
          Expanded(
            child: Wrap(
              alignment: WrapAlignment.spaceBetween,
              crossAxisAlignment: WrapCrossAlignment.center,
              spacing: 8,
              runSpacing: 2,
              children: [
                Text(
                  label,
                  style: TextStyle(
                    fontSize: 12,
                    fontWeight: FontWeight.w600,
                    color: fgColor,
                  ),
                ),
                Text(
                  amountLabel,
                  style: TextStyle(
                    fontSize: 12.5,
                    fontWeight: FontWeight.w700,
                    color: fgColor,
                    fontFeatures: AppTheme.tabularFigures,
                  ),
                ),
              ],
            ),
          ),
          if (canJumpToCollections) ...[
            const SizedBox(width: 4),
            Icon(Icons.chevron_right_rounded, size: 16, color: fgColor),
          ],
        ],
      ),
    );

    return Padding(
      padding: const EdgeInsets.only(top: 10),
      child: Material(
        color: bgColor,
        borderRadius: BorderRadius.circular(8),
        clipBehavior: Clip.antiAlias,
        child: canJumpToCollections
            ? InkWell(
                onTap: () => widget.onOpenCollections!(
                  storeId: store.id,
                  statusFilter: isOverdue ? 'overdue' : 'upcoming',
                ),
                child: content,
              )
            : content,
      ),
    );
  }

  Widget _buildMyStoreCard(
    StoreModel store,
    StoreProvider storeProvider,
    VisitProvider visitProvider,
    StoreDebtSummary debtSummary,
  ) {
    final isCheckedIn = visitProvider.activeStore?.id == store.id;
    final isVisitedToday = store.checkedInToday && !isCheckedIn;
    final isCheckingInThisStore = visitProvider.isCheckingInStore(store.id);
    final isCancellingThisStore = visitProvider.isCancellingStore(store.id);
    final isDeviation = storeProvider.isDeviationStore(store.id);
    final deviationReason = storeProvider.deviationReasonFor(store.id);

    final lastVisitTime = store.lastCheckinTodayAt;
    final visitTimeLabel = lastVisitTime != null
        ? '${lastVisitTime.hour.toString().padLeft(2, '0')}:${lastVisitTime.minute.toString().padLeft(2, '0')}'
        : null;

    final subtitleParts = <String>[
      if (store.storeCode != null) store.storeCode!,
      if (store.district != null) store.district!,
      if (store.visitSchedule != null) store.visitSchedule!,
      if (store.storeCode == null && store.ownerName.isNotEmpty) store.ownerName,
      if (store.phoneNumber.isNotEmpty) store.phoneNumber,
    ];

    final Color cardBg = isCheckedIn
        ? AppColors.successSurface
        : (isVisitedToday ? AppColors.primarySurface : AppColors.surface);
    final Color? cardBorder = isCheckedIn
        ? AppColors.success.withValues(alpha: 0.45)
        : (isVisitedToday
            ? AppColors.primary.withValues(alpha: 0.4)
            : (isDeviation ? AppColors.warning.withValues(alpha: 0.45) : null));
    final double cardBorderWidth = (isCheckedIn || isVisitedToday || isDeviation) ? 1.25 : 1;

    return SculptedCard(
      radius: 10,
      color: cardBg,
      borderColor: cardBorder,
      borderWidth: cardBorderWidth,
      padding: const EdgeInsets.all(14),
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
                  store.storeName,
                  style: TextStyle(
                    fontFamily: AppTheme.displayFontFamily,
                    fontSize: 15.5,
                    fontWeight: FontWeight.w700,
                    letterSpacing: -0.2,
                    color: AppColors.textPrimary,
                  ),
                ),
                Wrap(
                  spacing: 6,
                  runSpacing: 4,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  children: [
                    if (isDeviation)
                      StatusDotLabel(
                        label: 'Deviasi',
                        color: AppColors.warning,
                      ),
                    if (isCheckedIn)
                      StatusTag(
                        label: 'Sesi Check-in Aktif',
                        icon: Icons.check_circle,
                        foreground: AppColors.success,
                        background: AppColors.surface,
                      )
                    else if (isVisitedToday)
                      StatusTag(
                        label: visitTimeLabel != null
                            ? 'Sudah Check-in · $visitTimeLabel'
                            : 'Sudah Check-in',
                        icon: Icons.task_alt_rounded,
                        foreground: AppColors.primary,
                        background: AppColors.surface,
                      ),
                    TextButton.icon(
                      style: TextButton.styleFrom(
                        foregroundColor: AppColors.primary,
                        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                        minimumSize: const Size(44, 40),
                        tapTargetSize: MaterialTapTargetSize.padded,
                      ),
                      icon: const Icon(Icons.history_rounded, size: 16),
                      label: const Text(
                        'Riwayat',
                        style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.w600),
                      ),
                      onPressed: () => StoreProductHistorySheet.show(context, store),
                    ),
                    if (isDeviation && !isCheckedIn)
                      IconButton(
                        tooltip: 'Keluarkan dari Deviasi',
                        iconSize: 18,
                        constraints: const BoxConstraints(minWidth: 36, minHeight: 36),
                        icon: Icon(Icons.close_rounded, color: AppColors.textMuted),
                        onPressed: () => storeProvider.removeDeviationStore(store.id),
                      ),
                  ],
                ),
              ],
            ),
          ),
          const SizedBox(height: 2),
          Text(
            subtitleParts.join(' · '),
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: TextStyle(fontSize: 12, color: AppColors.textMuted),
          ),
          if (isDeviation && deviationReason != null && deviationReason.isNotEmpty) ...[
            const SizedBox(height: 4),
            Text(
              'Alasan deviasi: $deviationReason',
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: TextStyle(
                fontSize: 11.5,
                fontWeight: FontWeight.w500,
                color: AppColors.warning,
              ),
            ),
          ],
          const SizedBox(height: 8),
          Row(
            crossAxisAlignment: CrossAxisAlignment.center,
            children: [
              Icon(Icons.location_on_outlined, size: 14, color: AppColors.textMuted),
              const SizedBox(width: 5),
              Expanded(
                child: Text(
                  store.address,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(
                    fontSize: 12,
                    color: AppColors.textSecondary,
                  ),
                ),
              ),
            ],
          ),
          _buildStoreDebtStrip(store, debtSummary),
          const SizedBox(height: 12),
          if (!isCheckedIn)
            SizedBox(
              width: double.infinity,
              child: OutlinedButton.icon(
                style: OutlinedButton.styleFrom(
                  backgroundColor: AppColors.inputFill,
                  foregroundColor: AppColors.textPrimary,
                  minimumSize: const Size(48, 42),
                  side: BorderSide(color: AppColors.border),
                  shape: RoundedRectangleBorder(
                    borderRadius: BorderRadius.circular(8),
                  ),
                ),
                icon: isCheckingInThisStore
                    ? SizedBox(
                        width: 16,
                        height: 16,
                        child: CircularProgressIndicator(strokeWidth: 2, color: AppColors.primary),
                      )
                    : Icon(
                        store.hasCoordinates ? Icons.gps_fixed : Icons.location_off_outlined,
                        size: 16,
                        color: store.hasCoordinates ? AppColors.primary : AppColors.textMuted,
                      ),
                label: Text(
                  !store.hasCoordinates
                      ? 'Koordinat belum diatur'
                      : (isVisitedToday ? 'Check-in Ulang' : 'Check-in Kunjungan'),
                ),
                onPressed: (!store.hasCoordinates || isCheckingInThisStore)
                    ? null
                    : () => _handleCheckIn(visitProvider, storeProvider, store),
              ),
            )
          else
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                ElevatedButton.icon(
                  icon: const Icon(Icons.shopping_cart_checkout, size: 17),
                  label: const Text('Buat Order'),
                  onPressed: isCancellingThisStore
                      ? null
                      : () {
                          Navigator.of(context).push(
                            MaterialPageRoute(builder: (_) => CreateOrderScreen(store: store)),
                          );
                        },
                ),
                const SizedBox(height: 8),
                Wrap(
                  alignment: WrapAlignment.spaceBetween,
                  spacing: 8,
                  runSpacing: 8,
                  children: [
                    if (debtSummary.hasUnpaidDebt && widget.onOpenCollections != null)
                      OutlinedButton.icon(
                        style: OutlinedButton.styleFrom(
                          backgroundColor: AppColors.surface,
                          foregroundColor:
                              debtSummary.hasOverdue ? AppColors.danger : AppColors.warning,
                          side: BorderSide(
                            color: (debtSummary.hasOverdue
                                    ? AppColors.danger
                                    : AppColors.warning)
                                .withValues(alpha: 0.45),
                          ),
                        ),
                        icon: const Icon(Icons.payments_outlined, size: 16),
                        label: const Text('Tagih'),
                        onPressed: isCancellingThisStore
                            ? null
                            : () => widget.onOpenCollections!(
                                  storeId: store.id,
                                  statusFilter:
                                      debtSummary.hasOverdue ? 'overdue' : 'upcoming',
                                ),
                      ),
                    OutlinedButton.icon(
                      style: OutlinedButton.styleFrom(
                        backgroundColor: AppColors.surface,
                        foregroundColor: AppColors.danger,
                        side: BorderSide(color: AppColors.danger.withValues(alpha: 0.35)),
                      ),
                      icon: isCancellingThisStore
                          ? const SizedBox(
                              width: 15,
                              height: 15,
                              child: CircularProgressIndicator(strokeWidth: 2),
                            )
                          : const Icon(Icons.cancel_outlined, size: 16),
                      label: const Text('Batalkan Check-in'),
                      onPressed: isCancellingThisStore
                          ? null
                          : () => _confirmCancelCheckIn(visitProvider, store),
                    ),
                  ],
                ),
              ],
            ),
        ],
      ),
    );
  }

  Widget _buildOtherStoreCard(StoreModel store) {
    final otherMeta = <String>[
      if (store.storeCode != null) store.storeCode!,
      if (store.district != null) store.district!,
      if (store.visitSchedule != null) store.visitSchedule!,
    ];

    return SculptedCard(
      radius: 10,
      color: AppColors.surface,
      elevated: false,
      padding: const EdgeInsets.all(14),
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
                  store.storeName,
                  style: TextStyle(
                    fontSize: 15,
                    fontWeight: FontWeight.w700,
                    color: AppColors.textPrimary,
                  ),
                ),
                StatusTag(
                  label: store.salesName ?? 'Sales Lain',
                  icon: Icons.lock_outline,
                  foreground: AppColors.textSecondary,
                  background: AppColors.inputFill,
                ),
              ],
            ),
          ),
          if (otherMeta.isNotEmpty) ...[
            const SizedBox(height: 3),
            Text(
              otherMeta.join(' · '),
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: TextStyle(fontSize: 12, color: AppColors.textMuted),
            ),
          ],
          const SizedBox(height: 6),
          Row(
            children: [
              Icon(Icons.location_on_outlined, size: 14, color: AppColors.textMuted),
              const SizedBox(width: 5),
              Expanded(
                child: Text(
                  store.address,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(fontSize: 12.5, color: AppColors.textSecondary),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _buildMyStoresTab(
    StoreProvider storeProvider,
    VisitProvider visitProvider,
    OrderProvider orderProvider,
  ) {
    final allMyStores = storeProvider.myStores;
    final hasScheduledRoute = storeProvider.hasScheduledRoute;
    final activeRouteStores = storeProvider.activeRouteStores;
    final offScheduleCount = storeProvider.offScheduleStores.length;
    final scheduleMeta = storeProvider.scheduleMeta;

    final checkedInTodayCount =
        activeRouteStores.where((s) => s.checkedInToday || visitProvider.activeStore?.id == s.id).length;
    final notCheckedInCount = activeRouteStores.length - checkedInTodayCount;
    final storesWithDebtCount = activeRouteStores
        .where((s) => orderProvider.debtSummaryForStore(s.id).hasUnpaidDebt)
        .length;
    final effectiveVisitFilter = checkedInTodayCount > 0 ? _visitFilter : 'all';
    final effectiveOnlyDebt = _onlyWithDebt && storesWithDebtCount > 0;

    final visitFiltered = effectiveVisitFilter == 'checked_in'
        ? activeRouteStores
            .where((s) => s.checkedInToday || visitProvider.activeStore?.id == s.id)
            .toList()
        : (effectiveVisitFilter == 'pending'
            ? activeRouteStores
                .where((s) => !s.checkedInToday && visitProvider.activeStore?.id != s.id)
                .toList()
            : activeRouteStores);

    final debtFiltered = effectiveOnlyDebt
        ? visitFiltered
            .where((s) => orderProvider.debtSummaryForStore(s.id).hasUnpaidDebt)
            .toList()
        : visitFiltered;
    final filtered = _filterStores(debtFiltered);

    if (allMyStores.isEmpty) {
      return StateFeedbackView(
        icon: Icons.store_mall_directory_outlined,
        title: 'Belum ada toko binaan',
        description: 'Daftarkan toko pertama Anda untuk mulai check-in kunjungan dan mengambil pesanan.',
        actionLabel: 'Tambah Toko Baru',
        onAction: _openAddStore,
      );
    }

    if (hasScheduledRoute && activeRouteStores.isEmpty) {
      final isSunday = scheduleMeta?.isSunday == true;
      return RefreshIndicator(
        onRefresh: _refreshStores,
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.fromLTRB(16, 40, 16, 88),
          children: [
            StateFeedbackView(
              icon: isSunday ? Icons.weekend_outlined : Icons.event_available_outlined,
              title: isSunday
                  ? 'Hari Minggu tidak ada jadwal rutin'
                  : 'Tidak ada jadwal kunjungan (${scheduleMeta?.scheduleCode ?? 'Hari Ini'})',
              description:
                  'Gunakan tombol Deviasi bila Anda perlu mengunjungi outlet di luar jadwal hari ini.',
              actionLabel: offScheduleCount > 0 ? 'Deviasi ($offScheduleCount Outlet)' : null,
              onAction: offScheduleCount > 0 ? _openDeviationPicker : null,
            ),
          ],
        ),
      );
    }

    final isSingleColumn = MediaQuery.sizeOf(context).width < 656;

    return RefreshIndicator(
      onRefresh: _refreshStores,
      child: CustomScrollView(
        physics: const AlwaysScrollableScrollPhysics(),
        slivers: [
          SliverPadding(
            padding: const EdgeInsets.fromLTRB(16, 6, 16, 12),
            sliver: SliverToBoxAdapter(
              child: ResponsiveConstrainedBody(
                maxWidth: 1100,
                padding: EdgeInsets.zero,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    _buildDailyOverviewStrip(
                      myStoreCount: allMyStores.length,
                      orderProvider: orderProvider,
                    ),
                    if (hasScheduledRoute) ...[
                      Padding(
                        padding: const EdgeInsets.only(bottom: 10),
                        child: SculptedCard(
                          radius: 10,
                          color: AppColors.surface,
                          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                          child: Wrap(
                            alignment: WrapAlignment.spaceBetween,
                            crossAxisAlignment: WrapCrossAlignment.center,
                            spacing: 10,
                            runSpacing: 8,
                            children: [
                              Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                mainAxisSize: MainAxisSize.min,
                                children: [
                                  Text(
                                    scheduleMeta?.scheduleCode != null
                                        ? 'Jadwal Hari Ini: ${scheduleMeta!.scheduleCode}'
                                        : 'Jadwal Hari Ini: Libur',
                                    style: TextStyle(
                                      fontSize: 13,
                                      fontWeight: FontWeight.w700,
                                      color: AppColors.textPrimary,
                                    ),
                                  ),
                                  const SizedBox(height: 1),
                                  Text(
                                    checkedInTodayCount > 0
                                        ? '${storeProvider.todayScheduledStores.length} terjadwal · $checkedInTodayCount sudah check-in'
                                        : (storeProvider.deviationStores.isNotEmpty
                                            ? '${storeProvider.todayScheduledStores.length} terjadwal · ${storeProvider.deviationStores.length} deviasi'
                                            : '${storeProvider.todayScheduledStores.length} outlet terjadwal dari ${allMyStores.length} toko binaan'),
                                    style: TextStyle(
                                      fontSize: 11.5,
                                      color: checkedInTodayCount > 0 ? AppColors.primary : AppColors.textMuted,
                                      fontWeight: checkedInTodayCount > 0 ? FontWeight.w600 : FontWeight.w400,
                                      fontFeatures: AppTheme.tabularFigures,
                                    ),
                                  ),
                                ],
                              ),
                              OutlinedButton.icon(
                                style: OutlinedButton.styleFrom(
                                  foregroundColor: AppColors.warning,
                                  backgroundColor: AppColors.warningSurface,
                                  side: BorderSide(color: AppColors.warning.withValues(alpha: 0.45)),
                                  minimumSize: const Size(44, 40),
                                  padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                                ),
                                icon: const Icon(Icons.alt_route_rounded, size: 16),
                                label: const Text(
                                  'Deviasi',
                                  style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700),
                                ),
                                onPressed: offScheduleCount > 0 ? _openDeviationPicker : null,
                              ),
                            ],
                          ),
                        ),
                      ),
                    ],
                    TactileSearchField(
                      controller: _searchController,
                      hintText: 'Cari nama, kode, kecamatan, atau alamat...',
                      query: _searchQuery,
                      onChanged: (value) => setState(() => _searchQuery = value),
                      onClear: () {
                        _searchController.clear();
                        setState(() => _searchQuery = '');
                      },
                    ),
                    if (checkedInTodayCount > 0 || storesWithDebtCount > 0) ...[
                      const SizedBox(height: 10),
                      Wrap(
                        spacing: 8,
                        runSpacing: 8,
                        children: [
                          TactileFilterChip(
                            label: 'Semua (${activeRouteStores.length})',
                            selected: !effectiveOnlyDebt && effectiveVisitFilter == 'all',
                            onTap: () => setState(() {
                              _onlyWithDebt = false;
                              _visitFilter = 'all';
                            }),
                          ),
                          if (checkedInTodayCount > 0) ...[
                            TactileFilterChip(
                              label: 'Belum ($notCheckedInCount)',
                              selected: effectiveVisitFilter == 'pending',
                              onTap: () => setState(() {
                                _visitFilter = 'pending';
                                _onlyWithDebt = false;
                              }),
                            ),
                            TactileFilterChip(
                              label: 'Sudah Check-in ($checkedInTodayCount)',
                              selected: effectiveVisitFilter == 'checked_in',
                              onTap: () => setState(() {
                                _visitFilter = 'checked_in';
                                _onlyWithDebt = false;
                              }),
                            ),
                          ],
                          if (storesWithDebtCount > 0)
                            TactileFilterChip(
                              label: 'Ada Tagihan ($storesWithDebtCount)',
                              selected: effectiveOnlyDebt,
                              onTap: () => setState(() {
                                _onlyWithDebt = !effectiveOnlyDebt;
                                if (_onlyWithDebt) _visitFilter = 'all';
                              }),
                            ),
                        ],
                      ),
                    ],
                  ],
                ),
              ),
            ),
          ),
          if (filtered.isEmpty)
            SliverPadding(
              padding: const EdgeInsets.fromLTRB(16, 0, 16, 88),
              sliver: SliverToBoxAdapter(
                child: StateFeedbackView(
                  icon: Icons.search_off_outlined,
                  title: 'Toko tidak ditemukan',
                  description: 'Tidak ada toko yang cocok dengan "$_searchQuery".',
                  actionLabel: 'Reset Pencarian',
                  onAction: () {
                    _searchController.clear();
                    setState(() {
                      _searchQuery = '';
                      _onlyWithDebt = false;
                    });
                  },
                ),
              ),
            )
          else if (isSingleColumn)
            SliverPadding(
              padding: const EdgeInsets.fromLTRB(16, 0, 16, 88),
              sliver: SliverList.builder(
                itemCount: filtered.length,
                itemBuilder: (context, index) {
                  final store = filtered[index];
                  return Padding(
                    padding: EdgeInsets.only(bottom: index == filtered.length - 1 ? 0 : 12),
                    child: _buildMyStoreCard(
                      store,
                      storeProvider,
                      visitProvider,
                      orderProvider.debtSummaryForStore(store.id),
                    ),
                  );
                },
              ),
            )
          else
            SliverPadding(
              padding: const EdgeInsets.fromLTRB(16, 0, 16, 88),
              sliver: SliverToBoxAdapter(
                child: ResponsiveConstrainedBody(
                  maxWidth: 1100,
                  padding: EdgeInsets.zero,
                  child: ResponsiveRowsBuilder(
                    minTwoColumnWidth: 620,
                    minThreeColumnWidth: 1080,
                    items: filtered
                        .map(
                          (store) => _buildMyStoreCard(
                            store,
                            storeProvider,
                            visitProvider,
                            orderProvider.debtSummaryForStore(store.id),
                          ),
                        )
                        .toList(),
                  ),
                ),
              ),
            ),
        ],
      ),
    );
  }

  Widget _buildOtherStoresTab(StoreProvider storeProvider) {
    final allOther = storeProvider.otherStores;
    final filtered = _filterStores(allOther);

    if (allOther.isEmpty) {
      return const StateFeedbackView(
        icon: Icons.map_outlined,
        title: 'Tidak ada toko rekan lain',
        description: 'Daftar toko milik sales lain akan muncul di sini sebagai penanda teritori.',
      );
    }

    final isSingleColumn = MediaQuery.sizeOf(context).width < 656;

    return RefreshIndicator(
      onRefresh: _refreshStores,
      child: CustomScrollView(
        physics: const AlwaysScrollableScrollPhysics(),
        slivers: [
          SliverPadding(
            padding: const EdgeInsets.fromLTRB(16, 6, 16, 12),
            sliver: SliverToBoxAdapter(
              child: ResponsiveConstrainedBody(
                maxWidth: 1100,
                padding: EdgeInsets.zero,
                child: TactileSearchField(
                  controller: _searchController,
                  hintText: 'Cari toko rekan, kode, atau kecamatan...',
                  query: _searchQuery,
                  onChanged: (value) => setState(() => _searchQuery = value),
                  onClear: () {
                    _searchController.clear();
                    setState(() => _searchQuery = '');
                  },
                ),
              ),
            ),
          ),
          if (filtered.isEmpty)
            SliverPadding(
              padding: const EdgeInsets.fromLTRB(16, 0, 16, 28),
              sliver: SliverToBoxAdapter(
                child: StateFeedbackView(
                  icon: Icons.search_off_outlined,
                  title: 'Toko rekan tidak ditemukan',
                  description: 'Tidak ada toko rekan yang cocok dengan kata kunci "$_searchQuery".',
                  actionLabel: 'Reset Pencarian',
                  onAction: () {
                    _searchController.clear();
                    setState(() => _searchQuery = '');
                  },
                ),
              ),
            )
          else if (isSingleColumn)
            SliverPadding(
              padding: const EdgeInsets.fromLTRB(16, 0, 16, 28),
              sliver: SliverList.builder(
                itemCount: filtered.length,
                itemBuilder: (context, index) {
                  return Padding(
                    padding: EdgeInsets.only(bottom: index == filtered.length - 1 ? 0 : 10),
                    child: _buildOtherStoreCard(filtered[index]),
                  );
                },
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
                    minTwoColumnWidth: 620,
                    minThreeColumnWidth: 1080,
                    items: filtered.map(_buildOtherStoreCard).toList(),
                  ),
                ),
              ),
            ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final authProvider = context.watch<AuthProvider>();
    final storeProvider = context.watch<StoreProvider>();
    final visitProvider = context.watch<VisitProvider>();
    final orderProvider = context.watch<OrderProvider>();

    final showFab = _selectedTabIndex == 0 && storeProvider.myStores.isNotEmpty;

    return Scaffold(
      floatingActionButton: showFab
          ? FloatingActionButton(
              heroTag: 'add_store_fab',
              tooltip: 'Tambah Toko Baru',
              backgroundColor: AppColors.primaryButton,
              foregroundColor: Colors.white,
              elevation: 2,
              onPressed: _openAddStore,
              child: const Icon(Icons.add_business_rounded, size: 22),
            )
          : null,
      body: Column(
        children: [
          EditorialPageHeader(
            title: _greetingTitle(authProvider.currentUser?.name),
            actions: [
              IconButton(
                tooltip: 'Linimasa Perjalanan',
                onPressed: _openTimeline,
                icon: Icon(
                  Icons.route_rounded,
                  color: AppColors.primary,
                ),
              ),
              const ThemeToggleButton(),
            ],
          ),
          Builder(
            builder: (ctx) {
              TimelineProvider? timeline;
              try {
                timeline = ctx.watch<TimelineProvider>();
              } catch (_) {
                return const SizedBox.shrink();
              }
              if (!timeline.hasActiveShift) return const SizedBox.shrink();
              final shift = timeline.activeShift!;
              final gpsWarning = timeline.gpsUnavailableWarning;
              final stripBg = gpsWarning ? AppColors.warningSurface : AppColors.successSurface;
              final stripFg = gpsWarning ? AppColors.warning : AppColors.success;
              final stripText = gpsWarning
                  ? 'Perjalanan aktif · GPS belum aktif (ketuk untuk cek)'
                  : 'Perjalanan aktif sejak ${shift.startedTimeLabel ?? '-'} WIB · ${timeline.summary.totalDistanceKm.toStringAsFixed(2)} km';

              return ResponsiveConstrainedBody(
                maxWidth: 1100,
                padding: const EdgeInsets.fromLTRB(16, 0, 16, 8),
                child: Material(
                  color: stripBg,
                  borderRadius: BorderRadius.circular(8),
                  clipBehavior: Clip.antiAlias,
                  child: InkWell(
                    onTap: _openTimeline,
                    child: Padding(
                      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                      child: Row(
                        children: [
                          Container(
                            width: 8,
                            height: 8,
                            decoration: BoxDecoration(
                              color: stripFg,
                              shape: BoxShape.circle,
                            ),
                          ),
                          const SizedBox(width: 8),
                          Expanded(
                            child: Text(
                              stripText,
                              style: TextStyle(
                                fontSize: 12,
                                fontWeight: FontWeight.w600,
                                color: stripFg,
                                fontFeatures: AppTheme.tabularFigures,
                              ),
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                            ),
                          ),
                          const SizedBox(width: 6),
                          Icon(Icons.chevron_right_rounded, size: 16, color: stripFg),
                        ],
                      ),
                    ),
                  ),
                ),
              );
            },
          ),
          ResponsiveConstrainedBody(
            maxWidth: 1100,
            padding: const EdgeInsets.fromLTRB(16, 6, 16, 6),
            child: TactileSegmentedControl(
              labels: [
                storeProvider.hasScheduledRoute
                    ? 'Jadwal (${storeProvider.activeRouteStores.length})'
                    : 'Toko Saya (${storeProvider.myStores.length})',
                'Rekan (${storeProvider.otherStores.length})',
              ],
              selectedIndex: _selectedTabIndex,
              onChanged: (idx) {
                setState(() => _selectedTabIndex = idx);
                _tabController.animateTo(idx);
              },
            ),
          ),
          Expanded(
            child: storeProvider.isLoading && storeProvider.stores.isEmpty
                ? const StateFeedbackView(
                    isLoading: true,
                    icon: Icons.storefront,
                    title: 'Memuat data toko',
                    description: 'Mengambil daftar toko binaan dan teritori dari server.',
                  )
                : storeProvider.errorMessage != null && storeProvider.stores.isEmpty
                    ? StateFeedbackView(
                        icon: Icons.cloud_off_outlined,
                        iconColor: AppColors.danger,
                        title: 'Gagal memuat daftar toko',
                        description: storeProvider.errorMessage!,
                        actionLabel: 'Coba Lagi',
                        onAction: _refreshStores,
                      )
                    : TabBarView(
                        controller: _tabController,
                        children: [
                          _buildMyStoresTab(storeProvider, visitProvider, orderProvider),
                          _buildOtherStoresTab(storeProvider),
                        ],
                      ),
          ),
        ],
      ),
    );
  }
}
