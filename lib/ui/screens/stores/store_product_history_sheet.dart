import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../../core/constants/app_colors.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/utils/formatters.dart';
import '../../../data/models/store_model.dart';
import '../../../data/models/store_product_history_model.dart';
import '../../../data/models/store_product_recommendation_model.dart';
import '../../../providers/store_provider.dart';
import '../../widgets/app_ui_components.dart';

class StoreProductHistorySheet extends StatefulWidget {
  final StoreModel store;
  final int initialTab;

  const StoreProductHistorySheet({
    super.key,
    required this.store,
    this.initialTab = 0,
  });

  static Future<void> show(
    BuildContext context,
    StoreModel store, {
    int initialTab = 0,
  }) {
    return showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      backgroundColor: Colors.transparent,
      builder: (_) => StoreProductHistorySheet(
        store: store,
        initialTab: initialTab,
      ),
    );
  }

  @override
  State<StoreProductHistorySheet> createState() => _StoreProductHistorySheetState();
}

class _StoreProductHistorySheetState extends State<StoreProductHistorySheet> {
  static const List<MapEntry<String, String>> _periodOptions = [
    MapEntry('all', 'Semua'),
    MapEntry('30d', '30 Hari'),
    MapEntry('90d', '90 Hari'),
  ];

  final TextEditingController _searchController = TextEditingController();
  late int _activeTab; // 0 = Riwayat Beli, 1 = Rekomendasi
  String _selectedPeriod = 'all';
  String _searchQuery = '';

  @override
  void initState() {
    super.initState();
    _activeTab = widget.initialTab.clamp(0, 1);
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      final storeProvider = context.read<StoreProvider>();
      storeProvider.fetchStoreProductHistory(
        widget.store.id,
        period: _selectedPeriod,
      );
      storeProvider.fetchStoreRecommendations(widget.store.id);
    });
  }

  @override
  void dispose() {
    _searchController.dispose();
    super.dispose();
  }

  void _selectPeriod(String period) {
    if (_selectedPeriod == period) return;
    setState(() => _selectedPeriod = period);
    context.read<StoreProvider>().fetchStoreProductHistory(
          widget.store.id,
          period: period,
        );
  }

  void _selectTab(int index) {
    if (_activeTab == index) return;
    setState(() => _activeTab = index);
    if (index == 1) {
      context.read<StoreProvider>().fetchStoreRecommendations(widget.store.id);
    }
  }

  List<StoreProductHistoryItem> _filterItems(List<StoreProductHistoryItem> items) {
    final q = _searchQuery.trim().toLowerCase();
    if (q.isEmpty) return items;
    return items.where((item) {
      final haystack = [
        item.productName,
        item.sku ?? '',
        item.principle ?? '',
        item.category ?? '',
        item.unit,
      ].join(' ').toLowerCase();
      return haystack.contains(q);
    }).toList();
  }

  Color _strategyColor(String strategy) {
    switch (strategy) {
      case 'restock':
        return AppColors.primary;
      case 'cross_sell':
        return AppColors.success;
      case 'category_fit':
        return AppColors.warning;
      default:
        return AppColors.textSecondary;
    }
  }

  Widget _buildProductCard(StoreProductHistoryItem item) {
    final qtyMeta = item.returnedQuantity > 0
        ? '${item.orderCount}x pesan · Netto ${item.netQuantity} ${item.unitLabel} · Retur ${item.returnedQuantity}'
        : '${item.orderCount}x pesan · Total ${item.netQuantity} ${item.unitLabel}';

    return SculptedCard(
      radius: 10,
      padding: const EdgeInsets.all(13),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(
            width: double.infinity,
            child: Wrap(
              alignment: WrapAlignment.spaceBetween,
              crossAxisAlignment: WrapCrossAlignment.center,
              spacing: 8,
              runSpacing: 4,
              children: [
                Text(
                  item.productName,
                  style: TextStyle(
                    fontFamily: AppTheme.displayFontFamily,
                    fontSize: 14.5,
                    fontWeight: FontWeight.w700,
                    color: AppColors.textPrimary,
                  ),
                ),
                if (!item.isActive)
                  StatusDotLabel(
                    label: 'Nonaktif',
                    color: AppColors.textMuted,
                  ),
              ],
            ),
          ),
          const SizedBox(height: 4),
          Text(
            qtyMeta,
            style: TextStyle(
              fontSize: 12.5,
              color: AppColors.textSecondary,
              fontFeatures: AppTheme.tabularFigures,
            ),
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
                  'Terakhir ${DateFormatter.formatDate(item.lastPurchasedAt)} (${item.lastQuantity} ${item.unitLabel})',
                  style: TextStyle(
                    fontSize: 12,
                    color: AppColors.textMuted,
                    fontFeatures: AppTheme.tabularFigures,
                  ),
                ),
                Text(
                  CurrencyFormatter.format(item.totalSpent),
                  style: TextStyle(
                    fontSize: 13.5,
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

  Widget _buildRecommendationCard(StoreProductRecommendationItem item) {
    final strategyColor = _strategyColor(item.strategy);

    return SculptedCard(
      radius: 10,
      padding: const EdgeInsets.all(13),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(
            width: double.infinity,
            child: Wrap(
              alignment: WrapAlignment.spaceBetween,
              crossAxisAlignment: WrapCrossAlignment.center,
              spacing: 8,
              runSpacing: 4,
              children: [
                Text(
                  item.productName,
                  style: TextStyle(
                    fontFamily: AppTheme.displayFontFamily,
                    fontSize: 14.5,
                    fontWeight: FontWeight.w700,
                    color: AppColors.textPrimary,
                  ),
                ),
                Text(
                  'Skor ${item.score}',
                  style: TextStyle(
                    fontSize: 12,
                    fontWeight: FontWeight.w700,
                    color: strategyColor,
                    fontFeatures: AppTheme.tabularFigures,
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(height: 5),
          StatusDotLabel(
            label: item.strategyLabel,
            color: strategyColor,
          ),
          if (item.reason.isNotEmpty) ...[
            const SizedBox(height: 6),
            Text(
              item.reason,
              style: TextStyle(
                fontSize: 12.5,
                height: 1.4,
                color: AppColors.textSecondary,
              ),
            ),
          ],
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
                  'Saran: ${item.suggestedQuantity} ${item.suggestedUnitLabel}',
                  style: TextStyle(
                    fontSize: 12,
                    fontWeight: FontWeight.w600,
                    color: AppColors.textMuted,
                    fontFeatures: AppTheme.tabularFigures,
                  ),
                ),
                Text(
                  '${CurrencyFormatter.format(item.currentPrice)}/${item.suggestedUnitLabel}',
                  style: TextStyle(
                    fontSize: 13,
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
    final storeProvider = context.watch<StoreProvider>();
    final history = storeProvider.historyForStore(widget.store.id, period: _selectedPeriod);
    final isLoadingHistory =
        storeProvider.isLoadingHistory(widget.store.id, period: _selectedPeriod);
    final historyError =
        storeProvider.historyErrorForStore(widget.store.id, period: _selectedPeriod);
    final allItems = history?.products ?? const <StoreProductHistoryItem>[];
    final filteredItems = _filterItems(allItems);

    final recResult = storeProvider.recommendationsForStore(widget.store.id);
    final isLoadingRecs = storeProvider.isLoadingRecommendations(widget.store.id);
    final recError = storeProvider.recommendationErrorForStore(widget.store.id);
    final recItems = recResult?.recommendations ?? const <StoreProductRecommendationItem>[];

    return DraggableScrollableSheet(
      initialChildSize: 0.78,
      minChildSize: 0.45,
      maxChildSize: 0.94,
      expand: false,
      builder: (context, scrollController) {
        return Container(
          decoration: BoxDecoration(
            color: AppColors.background,
            borderRadius: const BorderRadius.vertical(top: Radius.circular(18)),
            border: Border(top: BorderSide(color: AppColors.border)),
          ),
          child: Column(
            children: [
              Padding(
                padding: const EdgeInsets.only(top: 10, bottom: 6),
                child: Container(
                  width: 38,
                  height: 4,
                  decoration: BoxDecoration(
                    color: AppColors.border,
                    borderRadius: BorderRadius.circular(999),
                  ),
                ),
              ),
              Container(
                width: double.infinity,
                padding: const EdgeInsets.fromLTRB(16, 4, 8, 12),
                decoration: BoxDecoration(
                  color: AppColors.background,
                  border: Border(bottom: BorderSide(color: AppColors.border)),
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                widget.store.storeName,
                                style: TextStyle(
                                  fontFamily: AppTheme.displayFontFamily,
                                  fontSize: 18,
                                  fontWeight: FontWeight.w700,
                                  letterSpacing: -0.3,
                                  color: AppColors.textPrimary,
                                ),
                              ),
                              const SizedBox(height: 2),
                              Text(
                                _activeTab == 0
                                    ? 'Riwayat Produk Pernah Dibeli'
                                    : 'Rekomendasi Penawaran Cerdas',
                                style: TextStyle(
                                  fontSize: 12.5,
                                  color: AppColors.textMuted,
                                ),
                              ),
                            ],
                          ),
                        ),
                        IconButton(
                          tooltip: 'Tutup',
                          icon: Icon(Icons.close_rounded, color: AppColors.textSecondary),
                          onPressed: () => Navigator.of(context).pop(),
                        ),
                      ],
                    ),
                    const SizedBox(height: 10),
                    Padding(
                      padding: const EdgeInsets.only(right: 8),
                      child: TactileSegmentedControl(
                        labels: const ['Riwayat Beli', 'Rekomendasi'],
                        selectedIndex: _activeTab,
                        onChanged: _selectTab,
                      ),
                    ),
                    if (_activeTab == 0) ...[
                      const SizedBox(height: 10),
                      SingleChildScrollView(
                        scrollDirection: Axis.horizontal,
                        child: Row(
                          children: [
                            for (int i = 0; i < _periodOptions.length; i++) ...[
                              if (i > 0) const SizedBox(width: 8),
                              TactileFilterChip(
                                label: _periodOptions[i].value,
                                selected: _selectedPeriod == _periodOptions[i].key,
                                onTap: () => _selectPeriod(_periodOptions[i].key),
                              ),
                            ],
                          ],
                        ),
                      ),
                      if (history != null && history.summary.totalOrders > 0) ...[
                        const SizedBox(height: 10),
                        Padding(
                          padding: const EdgeInsets.only(right: 8),
                          child: Text(
                            '${history.summary.uniqueProducts} produk · ${history.summary.totalOrders} nota · ${CurrencyFormatter.format(history.summary.totalSpent)}',
                            style: TextStyle(
                              fontSize: 12.5,
                              fontWeight: FontWeight.w600,
                              color: AppColors.textSecondary,
                              fontFeatures: AppTheme.tabularFigures,
                            ),
                          ),
                        ),
                      ],
                      if (allItems.length > 3) ...[
                        const SizedBox(height: 10),
                        Padding(
                          padding: const EdgeInsets.only(right: 8),
                          child: TactileSearchField(
                            controller: _searchController,
                            hintText: 'Cari nama produk atau SKU...',
                            query: _searchQuery,
                            onChanged: (value) => setState(() => _searchQuery = value),
                            onClear: () {
                              _searchController.clear();
                              setState(() => _searchQuery = '');
                            },
                          ),
                        ),
                      ],
                    ] else if (recResult != null && recItems.isNotEmpty) ...[
                      const SizedBox(height: 10),
                      Padding(
                        padding: const EdgeInsets.only(right: 8),
                        child: Text(
                          '${recResult.meta.modeLabel} · ${recItems.length} saran',
                          style: TextStyle(
                            fontSize: 12.5,
                            fontWeight: FontWeight.w600,
                            color: AppColors.textSecondary,
                          ),
                        ),
                      ),
                    ],
                  ],
                ),
              ),
              Expanded(
                child: _activeTab == 0
                    ? _buildHistoryBody(
                        scrollController: scrollController,
                        storeProvider: storeProvider,
                        isLoading: isLoadingHistory,
                        error: historyError,
                        allItems: allItems,
                        filteredItems: filteredItems,
                      )
                    : _buildRecommendationsBody(
                        scrollController: scrollController,
                        storeProvider: storeProvider,
                        isLoading: isLoadingRecs,
                        error: recError,
                        items: recItems,
                      ),
              ),
            ],
          ),
        );
      },
    );
  }

  Widget _buildHistoryBody({
    required ScrollController scrollController,
    required StoreProvider storeProvider,
    required bool isLoading,
    required String? error,
    required List<StoreProductHistoryItem> allItems,
    required List<StoreProductHistoryItem> filteredItems,
  }) {
    if (isLoading && allItems.isEmpty) {
      return const StateFeedbackView(
        isLoading: true,
        icon: Icons.history_rounded,
        title: 'Memuat riwayat produk',
        description: 'Mengambil daftar produk yang pernah dipesan toko ini.',
      );
    }

    if (error != null && allItems.isEmpty) {
      return StateFeedbackView(
        icon: Icons.cloud_off_outlined,
        iconColor: AppColors.danger,
        title: 'Gagal memuat riwayat',
        description: error,
        actionLabel: 'Coba Lagi',
        onAction: () => storeProvider.fetchStoreProductHistory(
          widget.store.id,
          period: _selectedPeriod,
          forceRefresh: true,
        ),
      );
    }

    if (allItems.isEmpty) {
      final isFilteredPeriod = _selectedPeriod != 'all';
      return StateFeedbackView(
        icon: Icons.inventory_2_outlined,
        title: isFilteredPeriod ? 'Belum ada transaksi di periode ini' : 'Belum ada riwayat pembelian',
        description: isFilteredPeriod
            ? 'Coba pilih rentang Semua untuk melihat pembelian sebelumnya.'
            : 'Produk yang pernah dipesan oleh ${widget.store.storeName} akan tampil di sini.',
        actionLabel: isFilteredPeriod ? 'Tampilkan Semua' : null,
        onAction: isFilteredPeriod ? () => _selectPeriod('all') : null,
      );
    }

    if (filteredItems.isEmpty) {
      return StateFeedbackView(
        icon: Icons.search_off_outlined,
        title: 'Produk tidak ditemukan',
        description: 'Tidak ada riwayat produk yang cocok dengan "$_searchQuery".',
        actionLabel: 'Reset Pencarian',
        onAction: () {
          _searchController.clear();
          setState(() => _searchQuery = '');
        },
      );
    }

    return ListView.builder(
      controller: scrollController,
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 24),
      itemCount: filteredItems.length,
      itemBuilder: (context, index) {
        return Padding(
          padding: EdgeInsets.only(bottom: index == filteredItems.length - 1 ? 0 : 10),
          child: _buildProductCard(filteredItems[index]),
        );
      },
    );
  }

  Widget _buildRecommendationsBody({
    required ScrollController scrollController,
    required StoreProvider storeProvider,
    required bool isLoading,
    required String? error,
    required List<StoreProductRecommendationItem> items,
  }) {
    if (isLoading && items.isEmpty) {
      return const StateFeedbackView(
        isLoading: true,
        icon: Icons.auto_graph_rounded,
        title: 'Menganalisis rekomendasi produk',
        description: 'Menghitung pola restock dan kecocokan produk untuk toko ini.',
      );
    }

    if (error != null && items.isEmpty) {
      return StateFeedbackView(
        icon: Icons.cloud_off_outlined,
        iconColor: AppColors.danger,
        title: 'Gagal memuat rekomendasi',
        description: error,
        actionLabel: 'Coba Lagi',
        onAction: () => storeProvider.fetchStoreRecommendations(
          widget.store.id,
          forceRefresh: true,
        ),
      );
    }

    if (items.isEmpty) {
      return StateFeedbackView(
        icon: Icons.inventory_2_outlined,
        title: 'Belum ada saran produk',
        description: 'Rekomendasi akan muncul setelah produk aktif tersedia di katalog.',
      );
    }

    return ListView.builder(
      controller: scrollController,
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 24),
      itemCount: items.length,
      itemBuilder: (context, index) {
        return Padding(
          padding: EdgeInsets.only(bottom: index == items.length - 1 ? 0 : 10),
          child: _buildRecommendationCard(items[index]),
        );
      },
    );
  }
}
