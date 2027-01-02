import 'dart:io';
import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';
import 'package:provider/provider.dart';
import '../../../core/constants/app_colors.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/utils/formatters.dart';
import '../../../data/models/product_model.dart';
import '../../../data/models/store_model.dart';
import '../../../data/models/store_product_history_model.dart';
import '../../../data/models/store_product_recommendation_model.dart';
import '../../../providers/order_provider.dart';
import '../../../providers/store_provider.dart';
import '../../../providers/visit_provider.dart';
import '../../widgets/app_ui_components.dart';

class CreateOrderScreen extends StatefulWidget {
  final StoreModel store;

  const CreateOrderScreen({super.key, required this.store});

  @override
  State<CreateOrderScreen> createState() => _CreateOrderScreenState();
}

class _CreateOrderScreenState extends State<CreateOrderScreen> {
  int _currentStep = 0; // 0 = Pilih Produk, 1 = Metode Pembayaran
  String _catalogMode = 'all'; // 'all', 'recommended', 'history'
  String? _selectedPaymentMethod; // 'cash', 'tempo', 'transfer'
  File? _proofOfTransferImage;
  final ImagePicker _picker = ImagePicker();
  static const List<String> _notePresets = [
    'Toko tutup siang',
    'Buka sore / malam',
    'Kirim sebelum siang',
    'Hubungi PIC dulu',
  ];

  final TextEditingController _productSearchController = TextEditingController();
  final TextEditingController _notesController = TextEditingController();
  final ScrollController _scrollController = ScrollController();
  String _productSearchQuery = '';

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      context.read<OrderProvider>().fetchProducts();
      try {
        final storeProvider = context.read<StoreProvider>();
        storeProvider.fetchStoreProductHistory(widget.store.id);
        storeProvider.fetchStoreRecommendations(widget.store.id);
      } catch (_) {}
    });
  }

  @override
  void dispose() {
    _productSearchController.dispose();
    _notesController.dispose();
    _scrollController.dispose();
    super.dispose();
  }

  String _paymentMethodLabel(String? method) {
    switch (method) {
      case 'cash':
        return 'Cash (Tunai Langsung)';
      case 'tempo':
        return 'Tempo 14 Hari (Kredit)';
      case 'transfer':
        return 'Transfer Bank BRI';
      default:
        return 'Belum dipilih';
    }
  }

  void _proceedToPayment(OrderProvider orderProvider) {
    if (orderProvider.cartItems.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text('Pilih minimal 1 produk ke dalam pesanan.'),
          backgroundColor: AppColors.danger,
        ),
      );
      return;
    }

    setState(() => _currentStep = 1);
    if (_scrollController.hasClients) {
      _scrollController.jumpTo(0);
    }
  }

  void _backToProducts() {
    setState(() => _currentStep = 0);
    if (_scrollController.hasClients) {
      _scrollController.jumpTo(0);
    }
  }

  List<ProductModel> _filterProducts(List<ProductModel> products) {
    final normalized = _productSearchQuery.trim().toLowerCase();
    if (normalized.isEmpty) return products;
    final terms = normalized.split(RegExp(r'\s+'));
    return products.where((p) {
      final haystack = '${p.productName} ${p.description ?? ''}'.toLowerCase();
      return terms.every((term) => haystack.contains(term));
    }).toList();
  }

  List<StoreProductHistoryItem> _filterHistoryItems(List<StoreProductHistoryItem> items) {
    final normalized = _productSearchQuery.trim().toLowerCase();
    if (normalized.isEmpty) return items;
    final terms = normalized.split(RegExp(r'\s+'));
    return items.where((item) {
      final haystack = [
        item.productName,
        item.sku ?? '',
        item.principle ?? '',
        item.category ?? '',
        item.unit,
      ].join(' ').toLowerCase();
      return terms.every((term) => haystack.contains(term));
    }).toList();
  }

  List<StoreProductRecommendationItem> _filterRecommendationItems(
    List<StoreProductRecommendationItem> items,
  ) {
    final normalized = _productSearchQuery.trim().toLowerCase();
    if (normalized.isEmpty) return items;
    final terms = normalized.split(RegExp(r'\s+'));
    return items.where((item) {
      final haystack = [
        item.productName,
        item.sku ?? '',
        item.principle ?? '',
        item.category ?? '',
        item.strategyLabel,
        item.reason,
      ].join(' ').toLowerCase();
      return terms.every((term) => haystack.contains(term));
    }).toList();
  }

  Color _recommendationStrategyColor(String strategy) {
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

  void _resetProductSearch() {
    _productSearchController.clear();
    setState(() => _productSearchQuery = '');
  }

  Future<void> _pickProofImageFrom(ImageSource source) async {
    try {
      final XFile? file = await _picker.pickImage(
        source: source,
        maxWidth: 1024,
        maxHeight: 1024,
        imageQuality: 68,
      );
      if (file != null && mounted) {
        setState(() {
          _proofOfTransferImage = File(file.path);
        });
      }
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text('Gagal mengambil foto bukti transfer: $e'),
          backgroundColor: AppColors.danger,
        ),
      );
    }
  }

  void _pickProofImage() {
    showModalBottomSheet(
      context: context,
      builder: (ctx) => SafeArea(
        child: Wrap(
          children: [
            ListTile(
              leading: const Icon(Icons.camera_alt),
              title: const Text('Ambil Foto Struk dengan Kamera'),
              onTap: () {
                Navigator.pop(ctx);
                _pickProofImageFrom(ImageSource.camera);
              },
            ),
            ListTile(
              leading: const Icon(Icons.photo_library),
              title: const Text('Pilih Foto Bukti dari Galeri'),
              onTap: () {
                Navigator.pop(ctx);
                _pickProofImageFrom(ImageSource.gallery);
              },
            ),
          ],
        ),
      ),
    );
  }

  void _showAddProductDialog(
    ProductModel product, {
    String? initialUnit,
    int initialQuantity = 1,
  }) {
    final units = product.availableUnits;
    final normalizedInitial = initialUnit?.trim().toLowerCase();
    String selectedUnit =
        (normalizedInitial != null && units.contains(normalizedInitial))
            ? normalizedInitial
            : units.first;
    int quantity = initialQuantity > 0 ? initialQuantity : 1;
    bool isDiscountRequested = false;

    showDialog(
      context: context,
      builder: (ctx) {
        return StatefulBuilder(
          builder: (context, setDialogState) {
            final price = product.getPriceByUnit(selectedUnit);
            final subtotal = price * quantity;

            return AlertDialog(
              title: Text(product.productName, style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w700)),
              content: SingleChildScrollView(
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    const Text('Pilih Satuan:', style: TextStyle(fontSize: 13, fontWeight: FontWeight.w700)),
                    const SizedBox(height: 8),
                    Wrap(
                      spacing: 8,
                      runSpacing: 8,
                      children: units.map((unit) {
                        final isSelected = selectedUnit == unit;
                        return ChoiceChip(
                          label: Text(unit.toUpperCase()),
                          selected: isSelected,
                          onSelected: (val) {
                            if (val) {
                              setDialogState(() => selectedUnit = unit);
                            }
                          },
                        );
                      }).toList(),
                    ),
                    const SizedBox(height: 12),
                    Text(
                      'Harga per ${selectedUnit.toUpperCase()}: ${CurrencyFormatter.format(price)}',
                      style: TextStyle(
                        color: AppColors.textSecondary,
                        fontSize: 13,
                        fontFeatures: AppTheme.tabularFigures,
                      ),
                    ),
                    const SizedBox(height: 16),

                    const Text('Kuantitas (Qty):', style: TextStyle(fontSize: 13, fontWeight: FontWeight.w700)),
                    const SizedBox(height: 8),
                    Row(
                      children: [
                        IconButton.outlined(
                          tooltip: 'Kurangi kuantitas',
                          icon: const Icon(Icons.remove, size: 18),
                          onPressed: quantity > 1
                              ? () => setDialogState(() => quantity--)
                              : null,
                        ),
                        Container(
                          constraints: const BoxConstraints(minWidth: 48),
                          alignment: Alignment.center,
                          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                          child: Text(
                            '$quantity',
                            style: const TextStyle(
                              fontSize: 16,
                              fontWeight: FontWeight.w700,
                              fontFeatures: AppTheme.tabularFigures,
                            ),
                          ),
                        ),
                        IconButton.outlined(
                          tooltip: 'Tambah kuantitas',
                          icon: const Icon(Icons.add, size: 18),
                          onPressed: () => setDialogState(() => quantity++),
                        ),
                      ],
                    ),
                    const SizedBox(height: 16),
                    const Divider(),
                    const SizedBox(height: 12),

                    Container(
                      padding: const EdgeInsets.all(12),
                      decoration: BoxDecoration(
                        color: AppColors.surfaceVariant,
                        borderRadius: BorderRadius.circular(10),
                        border: Border.all(color: AppColors.border),
                      ),
                      child: Row(
                        children: [
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  'Permintaan Diskon',
                                  style: TextStyle(fontWeight: FontWeight.w700, fontSize: 13),
                                ),
                                SizedBox(height: 2),
                                Text(
                                  'Tandai untuk evaluasi admin',
                                  style: TextStyle(fontSize: 12, color: AppColors.textSecondary),
                                ),
                              ],
                            ),
                          ),
                          Switch(
                            value: isDiscountRequested,
                            activeThumbColor: Colors.white,
                            activeTrackColor: AppColors.accent,
                            onChanged: (val) {
                              setDialogState(() => isDiscountRequested = val);
                            },
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(height: 16),

                    SizedBox(
                      width: double.infinity,
                      child: Wrap(
                        alignment: WrapAlignment.spaceBetween,
                        crossAxisAlignment: WrapCrossAlignment.center,
                        spacing: 8,
                        runSpacing: 4,
                        children: [
                          const Text('Subtotal:', style: TextStyle(fontWeight: FontWeight.w600)),
                          Text(
                            CurrencyFormatter.format(subtotal),
                            style: TextStyle(
                              fontSize: 16,
                              fontWeight: FontWeight.w800,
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
              actions: [
                TextButton(
                  onPressed: () => Navigator.pop(ctx),
                  child: const Text('Batal'),
                ),
                ElevatedButton(
                  onPressed: () {
                    context.read<OrderProvider>().addToCart(
                          product: product,
                          unit: selectedUnit,
                          quantity: quantity,
                          isDiscountRequested: isDiscountRequested,
                        );
                    Navigator.pop(ctx);
                  },
                  child: const Text('Tambah ke Order'),
                ),
              ],
            );
          },
        );
      },
    );
  }

  Future<void> _submitOrder() async {
    final orderProvider = context.read<OrderProvider>();
    final visitProvider = context.read<VisitProvider>();

    if (orderProvider.cartItems.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text('Pilih minimal 1 produk ke dalam pesanan.'),
          backgroundColor: AppColors.danger,
        ),
      );
      _backToProducts();
      return;
    }

    final paymentMethod = _selectedPaymentMethod;
    if (paymentMethod == null) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text('Pilih metode pembayaran terlebih dahulu.'),
          backgroundColor: AppColors.danger,
        ),
      );
      return;
    }

    if (paymentMethod == 'transfer' && _proofOfTransferImage == null) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text('Wajib mengunggah foto bukti transfer bank BRI!'),
          backgroundColor: AppColors.danger,
        ),
      );
      return;
    }

    final storeDebt = orderProvider.debtSummaryForStore(widget.store.id);
    if (paymentMethod == 'tempo' && storeDebt.hasOverdue) {
      final proceed = await showDialog<bool>(
        context: context,
        builder: (ctx) => AlertDialog(
          title: Row(
            children: [
              Icon(Icons.warning_amber_rounded, color: AppColors.warning),
              const SizedBox(width: 8),
              const Expanded(child: Text('Toko Memiliki Tagihan Overdue')),
            ],
          ),
          content: Text(
            '${widget.store.storeName} masih memiliki ${storeDebt.overdueCount} tagihan jatuh tempo sebesar ${CurrencyFormatter.format(storeDebt.overdueRemaining)}. Pastikan sudah ada persetujuan sebelum menambah pesanan tempo baru.',
            style: const TextStyle(fontSize: 13.5, height: 1.4),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(ctx, false),
              child: const Text('Batal'),
            ),
            ElevatedButton(
              style: ElevatedButton.styleFrom(
                backgroundColor: AppColors.warning,
                foregroundColor: Colors.white,
              ),
              onPressed: () => Navigator.pop(ctx, true),
              child: const Text('Tetap Kirim Tempo'),
            ),
          ],
        ),
      );
      if (proceed != true || !mounted) return;
    }

    final orderTotalSnapshot = orderProvider.cartTotal;
    final paymentLabelSnapshot = _paymentMethodLabel(paymentMethod);
    final notesSnapshot = _notesController.text.trim();

    final success = await orderProvider.submitOrder(
      storeId: widget.store.id,
      visitId: visitProvider.activeVisitId,
      paymentMethod: paymentMethod,
      proofOfTransferImage: _proofOfTransferImage,
      notes: notesSnapshot.isEmpty ? null : notesSnapshot,
    );

    if (!mounted) return;

    if (success) {
      visitProvider.clearActiveVisit();
      try {
        context.read<StoreProvider>().invalidateStoreHistory(widget.store.id);
      } catch (_) {}
      showDialog(
        context: context,
        barrierDismissible: false,
        builder: (ctx) => AlertDialog(
          title: Row(
            children: [
              Icon(Icons.check_circle, color: AppColors.success),
              SizedBox(width: 8),
              Expanded(child: Text('Pesanan Berhasil')),
            ],
          ),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                'Pesanan untuk ${widget.store.storeName} telah terkirim dan disetujui (Auto-Approved) untuk diproses Admin.',
                style: const TextStyle(fontSize: 13.5, height: 1.4),
              ),
              const SizedBox(height: 12),
              Container(
                width: double.infinity,
                padding: const EdgeInsets.all(12),
                decoration: BoxDecoration(
                  color: AppColors.inputFill,
                  borderRadius: BorderRadius.circular(12),
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'Metode: $paymentLabelSnapshot',
                      style: TextStyle(
                        fontSize: 12.5,
                        fontWeight: FontWeight.w700,
                        color: AppColors.textPrimary,
                      ),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      'Total: ${CurrencyFormatter.format(orderTotalSnapshot)}',
                      style: TextStyle(
                        fontSize: 13,
                        fontWeight: FontWeight.w800,
                        color: AppColors.primary,
                        fontFeatures: AppTheme.tabularFigures,
                      ),
                    ),
                    if (notesSnapshot.isNotEmpty) ...[
                      const SizedBox(height: 6),
                      Text(
                        'Catatan: $notesSnapshot',
                        style: TextStyle(
                          fontSize: 12,
                          color: AppColors.textSecondary,
                        ),
                      ),
                    ],
                    if (orderProvider.lastOrderWarningMessage != null &&
                        orderProvider.lastOrderWarningMessage!.isNotEmpty) ...[
                      const SizedBox(height: 8),
                      Container(
                        width: double.infinity,
                        padding: const EdgeInsets.all(8),
                        decoration: BoxDecoration(
                          color: AppColors.warningSurface,
                          borderRadius: BorderRadius.circular(8),
                        ),
                        child: Text(
                          orderProvider.lastOrderWarningMessage!,
                          style: TextStyle(
                            fontSize: 12,
                            fontWeight: FontWeight.w600,
                            color: AppColors.warning,
                          ),
                        ),
                      ),
                    ],
                  ],
                ),
              ),
            ],
          ),
          actions: [
            ElevatedButton(
              onPressed: () {
                Navigator.pop(ctx);
                Navigator.pop(context);
              },
              child: const Text('Selesai'),
            ),
          ],
        ),
      );
    } else {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(orderProvider.errorMessage ?? 'Gagal membuat pesanan.'),
          backgroundColor: AppColors.danger,
        ),
      );
    }
  }

  Widget _buildCatalogSection(OrderProvider orderProvider) {
    if (orderProvider.isLoading && orderProvider.products.isEmpty) {
      return const StateFeedbackView(
        isLoading: true,
        icon: Icons.inventory_2_outlined,
        title: 'Memuat katalog produk',
        description: 'Mengambil daftar produk aktif dan harga satuan.',
      );
    }

    if (orderProvider.errorMessage != null && orderProvider.products.isEmpty) {
      return StateFeedbackView(
        icon: Icons.cloud_off_outlined,
        iconColor: AppColors.danger,
        title: 'Gagal memuat produk',
        description: orderProvider.errorMessage!,
        actionLabel: 'Muat Ulang',
        onAction: () => orderProvider.fetchProducts(),
      );
    }

    if (orderProvider.products.isEmpty) {
      return const StateFeedbackView(
        icon: Icons.inventory_2_outlined,
        title: 'Belum ada produk aktif',
        description: 'Katalog produk dari admin belum tersedia.',
      );
    }

    StoreProvider? storeProvider;
    try {
      storeProvider = context.watch<StoreProvider>();
    } catch (_) {
      storeProvider = null;
    }

    final historyResult = storeProvider?.historyForStore(widget.store.id);
    final historyItems = historyResult?.products ?? const <StoreProductHistoryItem>[];
    final hasHistory = historyItems.isNotEmpty;

    final recResult = storeProvider?.recommendationsForStore(widget.store.id);
    final recItems = recResult?.recommendations ?? const <StoreProductRecommendationItem>[];
    final hasRecommendations = recItems.isNotEmpty;

    String effectiveMode = _catalogMode;
    if (effectiveMode == 'recommended' && !hasRecommendations) effectiveMode = 'all';
    if (effectiveMode == 'history' && !hasHistory) effectiveMode = 'all';

    final filteredProducts = _filterProducts(orderProvider.products);
    final filteredHistory = _filterHistoryItems(historyItems);
    final filteredRecs = _filterRecommendationItems(recItems);
    final isFiltering = _productSearchQuery.trim().isNotEmpty;
    final activeProductsById = <int, ProductModel>{
      for (final product in orderProvider.products) product.id: product,
    };

    final shownCount = effectiveMode == 'recommended'
        ? filteredRecs.length
        : (effectiveMode == 'history' ? filteredHistory.length : filteredProducts.length);
    final totalCount = effectiveMode == 'recommended'
        ? recItems.length
        : (effectiveMode == 'history' ? historyItems.length : orderProvider.products.length);

    final sectionHeading = effectiveMode == 'recommended'
        ? 'Rekomendasi Penawaran Cerdas'
        : (effectiveMode == 'history'
            ? 'Produk Pernah Dibeli Toko Ini'
            : 'Katalog Produk Tersedia');

    final searchHint = effectiveMode == 'recommended'
        ? 'Cari produk rekomendasi...'
        : (effectiveMode == 'history'
            ? 'Cari produk pernah dibeli...'
            : 'Cari nama produk...');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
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
                sectionHeading,
                style: TextStyle(fontWeight: FontWeight.w700, fontSize: 15, color: AppColors.textPrimary),
              ),
              Text(
                isFiltering ? '$shownCount / $totalCount produk' : '$totalCount produk',
                style: TextStyle(
                  fontSize: 12,
                  color: AppColors.textMuted,
                  fontFeatures: AppTheme.tabularFigures,
                ),
              ),
            ],
          ),
        ),
        if (hasRecommendations || hasHistory) ...[
          const SizedBox(height: 10),
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              TactileFilterChip(
                label: 'Semua Produk',
                selected: effectiveMode == 'all',
                onTap: () => setState(() => _catalogMode = 'all'),
              ),
              if (hasRecommendations)
                TactileFilterChip(
                  label: 'Rekomendasi (${recItems.length})',
                  selected: effectiveMode == 'recommended',
                  onTap: () => setState(() => _catalogMode = 'recommended'),
                ),
              if (hasHistory)
                TactileFilterChip(
                  label: 'Pernah Dibeli (${historyItems.length})',
                  selected: effectiveMode == 'history',
                  onTap: () => setState(() => _catalogMode = 'history'),
                ),
            ],
          ),
        ],
        const SizedBox(height: 10),
        TactileSearchField(
          controller: _productSearchController,
          hintText: searchHint,
          query: _productSearchQuery,
          onChanged: (value) => setState(() => _productSearchQuery = value),
          onClear: _resetProductSearch,
        ),
        if (effectiveMode == 'recommended' && recResult != null) ...[
          const SizedBox(height: 8),
          Text(
            recResult.meta.modeLabel,
            style: TextStyle(
              fontSize: 12,
              fontWeight: FontWeight.w500,
              color: AppColors.textMuted,
            ),
          ),
        ],
        const SizedBox(height: 14),
        if (effectiveMode == 'recommended') ...[
          if (filteredRecs.isEmpty)
            StateFeedbackView(
              icon: Icons.search_off_outlined,
              title: 'Rekomendasi tidak ditemukan',
              description: 'Tidak ada saran produk yang cocok dengan "$_productSearchQuery".',
              actionLabel: 'Reset Pencarian',
              onAction: _resetProductSearch,
            )
          else
            ResponsiveRowsBuilder(
              minTwoColumnWidth: 580,
              minThreeColumnWidth: 1080,
              items: filteredRecs.map((rec) {
                final activeProduct = activeProductsById[rec.productId];
                final currentPrice = activeProduct != null
                    ? activeProduct.getPriceByUnit(rec.suggestedUnit)
                    : rec.currentPrice;
                final strategyColor = _recommendationStrategyColor(rec.strategy);

                return SculptedCard(
                  radius: 10,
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
                          runSpacing: 4,
                          children: [
                            Text(
                              rec.productName,
                              style: TextStyle(
                                fontFamily: AppTheme.displayFontFamily,
                                fontWeight: FontWeight.w700,
                                fontSize: 14.5,
                                color: AppColors.textPrimary,
                              ),
                            ),
                            Text(
                              'Skor ${rec.score}',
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
                        label: rec.strategyLabel,
                        color: strategyColor,
                      ),
                      if (rec.reason.isNotEmpty) ...[
                        const SizedBox(height: 6),
                        Text(
                          rec.reason,
                          style: TextStyle(
                            fontSize: 12,
                            height: 1.4,
                            color: AppColors.textSecondary,
                          ),
                        ),
                      ],
                      const SizedBox(height: 8),
                      Container(
                        width: double.infinity,
                        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 9),
                        decoration: BoxDecoration(
                          color: AppColors.inputFill,
                          borderRadius: BorderRadius.circular(6),
                        ),
                        child: Wrap(
                          alignment: WrapAlignment.spaceBetween,
                          crossAxisAlignment: WrapCrossAlignment.center,
                          spacing: 8,
                          runSpacing: 2,
                          children: [
                            Text(
                              'Saran: ${rec.suggestedQuantity} ${rec.suggestedUnitLabel}',
                              style: TextStyle(
                                fontSize: 12,
                                fontWeight: FontWeight.w600,
                                color: AppColors.textSecondary,
                                fontFeatures: AppTheme.tabularFigures,
                              ),
                            ),
                            Text(
                              '${CurrencyFormatter.format(currentPrice)}/${rec.suggestedUnitLabel}',
                              style: TextStyle(
                                fontSize: 13,
                                fontWeight: FontWeight.w700,
                                color: AppColors.textPrimary,
                                fontFeatures: AppTheme.tabularFigures,
                              ),
                            ),
                          ],
                        ),
                      ),
                      if (activeProduct != null) ...[
                        const SizedBox(height: 12),
                        Align(
                          alignment: Alignment.centerRight,
                          child: ElevatedButton.icon(
                            style: ElevatedButton.styleFrom(
                              backgroundColor: AppColors.primarySurface,
                              foregroundColor: AppColors.primary,
                              elevation: 0,
                              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
                            ),
                            icon: const Icon(Icons.add_shopping_cart_rounded, size: 16),
                            label: Text(rec.isRestock ? 'Restock' : 'Tawarkan'),
                            onPressed: () => _showAddProductDialog(
                              activeProduct,
                              initialUnit: rec.suggestedUnit,
                              initialQuantity: rec.suggestedQuantity,
                            ),
                          ),
                        ),
                      ],
                    ],
                  ),
                );
              }).toList(),
            ),
        ] else if (effectiveMode == 'history') ...[
          if (filteredHistory.isEmpty)
            StateFeedbackView(
              icon: Icons.search_off_outlined,
              title: 'Riwayat produk tidak ditemukan',
              description: 'Tidak ada produk pernah dibeli yang cocok dengan "$_productSearchQuery".',
              actionLabel: 'Reset Pencarian',
              onAction: _resetProductSearch,
            )
          else
            ResponsiveRowsBuilder(
              minTwoColumnWidth: 580,
              minThreeColumnWidth: 1080,
              items: filteredHistory.map((item) {
                final activeProduct = activeProductsById[item.productId];
                final canReorder = activeProduct != null && item.isActive;
                final currentPrice = activeProduct != null
                    ? activeProduct.getPriceByUnit(item.unit)
                    : item.currentPrice;

                return SculptedCard(
                  radius: 10,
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
                          runSpacing: 4,
                          children: [
                            Text(
                              item.productName,
                              style: TextStyle(
                                fontFamily: AppTheme.displayFontFamily,
                                fontWeight: FontWeight.w700,
                                fontSize: 14.5,
                                color: AppColors.textPrimary,
                              ),
                            ),
                            if (!canReorder)
                              StatusDotLabel(
                                label: 'Nonaktif',
                                color: AppColors.textMuted,
                              ),
                          ],
                        ),
                      ),
                      const SizedBox(height: 4),
                      Text(
                        '${item.orderCount}x pesan · Terakhir ${item.lastQuantity} ${item.unitLabel} (${DateFormatter.formatDate(item.lastPurchasedAt)})',
                        style: TextStyle(
                          fontSize: 12,
                          color: AppColors.textSecondary,
                          fontFeatures: AppTheme.tabularFigures,
                        ),
                      ),
                      const SizedBox(height: 8),
                      Container(
                        width: double.infinity,
                        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 9),
                        decoration: BoxDecoration(
                          color: AppColors.inputFill,
                          borderRadius: BorderRadius.circular(6),
                        ),
                        child: canReorder
                            ? Wrap(
                                alignment: WrapAlignment.spaceBetween,
                                crossAxisAlignment: WrapCrossAlignment.center,
                                spacing: 8,
                                runSpacing: 2,
                                children: [
                                  Text(
                                    'Harga ${item.unitLabel} saat ini',
                                    style: TextStyle(
                                      fontSize: 12,
                                      fontWeight: FontWeight.w600,
                                      color: AppColors.textSecondary,
                                    ),
                                  ),
                                  Text(
                                    CurrencyFormatter.format(currentPrice),
                                    style: TextStyle(
                                      fontSize: 13,
                                      fontWeight: FontWeight.w700,
                                      color: AppColors.textPrimary,
                                      fontFeatures: AppTheme.tabularFigures,
                                    ),
                                  ),
                                ],
                              )
                            : Text(
                                'Produk tidak lagi tersedia di katalog aktif',
                                style: TextStyle(
                                  fontSize: 12,
                                  color: AppColors.textMuted,
                                ),
                              ),
                      ),
                      if (canReorder) ...[
                        const SizedBox(height: 12),
                        Align(
                          alignment: Alignment.centerRight,
                          child: ElevatedButton.icon(
                            style: ElevatedButton.styleFrom(
                              backgroundColor: AppColors.primarySurface,
                              foregroundColor: AppColors.primary,
                              elevation: 0,
                              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
                            ),
                            icon: const Icon(Icons.replay_rounded, size: 16),
                            label: const Text('Pesan Lagi'),
                            onPressed: () => _showAddProductDialog(
                              activeProduct,
                              initialUnit: item.unit,
                              initialQuantity: item.lastQuantity,
                            ),
                          ),
                        ),
                      ],
                    ],
                  ),
                );
              }).toList(),
            ),
        ] else if (filteredProducts.isEmpty)
          StateFeedbackView(
            icon: Icons.search_off_outlined,
            title: 'Produk tidak ditemukan',
            description: 'Tidak ada produk yang cocok dengan "$_productSearchQuery".',
            actionLabel: 'Reset Pencarian',
            onAction: _resetProductSearch,
          )
        else
          ResponsiveRowsBuilder(
            minTwoColumnWidth: 580,
            minThreeColumnWidth: 1080,
            items: filteredProducts.map((product) {
              return SculptedCard(
                radius: 10,
                padding: const EdgeInsets.all(14),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      product.productName,
                      style: TextStyle(
                        fontFamily: AppTheme.displayFontFamily,
                        fontWeight: FontWeight.w700,
                        fontSize: 14.5,
                        color: AppColors.textPrimary,
                      ),
                    ),
                    const SizedBox(height: 8),
                    Container(
                      width: double.infinity,
                      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 9),
                      decoration: BoxDecoration(
                        color: AppColors.inputFill,
                        borderRadius: BorderRadius.circular(6),
                      ),
                      child: Table(
                        columnWidths: const {
                          0: IntrinsicColumnWidth(),
                          1: IntrinsicColumnWidth(),
                          2: FlexColumnWidth(),
                        },
                        defaultVerticalAlignment: TableCellVerticalAlignment.baseline,
                        textBaseline: TextBaseline.alphabetic,
                        children: [
                          if (product.hasPackPrice)
                            TableRow(
                              children: [
                                Padding(
                                  padding: EdgeInsets.only(bottom: product.hasBoxPrice ? 4 : 0),
                                  child: Text(
                                    'Pack',
                                    style: TextStyle(
                                      fontSize: 12.5,
                                      fontWeight: FontWeight.w600,
                                      color: AppColors.textSecondary,
                                    ),
                                  ),
                                ),
                                Padding(
                                  padding: EdgeInsets.fromLTRB(4, 0, 6, product.hasBoxPrice ? 4 : 0),
                                  child: Text(
                                    ':',
                                    style: TextStyle(
                                      fontSize: 12.5,
                                      fontWeight: FontWeight.w600,
                                      color: AppColors.textSecondary,
                                    ),
                                  ),
                                ),
                                Padding(
                                  padding: EdgeInsets.only(bottom: product.hasBoxPrice ? 4 : 0),
                                  child: Text(
                                    CurrencyFormatter.format(product.pricePack),
                                    style: TextStyle(
                                      fontSize: 13,
                                      fontWeight: FontWeight.w700,
                                      color: AppColors.textPrimary,
                                      fontFeatures: AppTheme.tabularFigures,
                                    ),
                                  ),
                                ),
                              ],
                            ),
                          if (product.hasBoxPrice || !product.hasPackPrice)
                            TableRow(
                              children: [
                                Text(
                                  'Box',
                                  style: TextStyle(
                                    fontSize: 12.5,
                                    fontWeight: FontWeight.w600,
                                    color: AppColors.textSecondary,
                                  ),
                                ),
                                Padding(
                                  padding: EdgeInsets.fromLTRB(4, 0, 6, 0),
                                  child: Text(
                                    ':',
                                    style: TextStyle(
                                      fontSize: 12.5,
                                      fontWeight: FontWeight.w600,
                                      color: AppColors.textSecondary,
                                    ),
                                  ),
                                ),
                                Text(
                                  CurrencyFormatter.format(product.priceBox),
                                  style: TextStyle(
                                    fontSize: 13,
                                    fontWeight: FontWeight.w700,
                                    color: AppColors.textPrimary,
                                    fontFeatures: AppTheme.tabularFigures,
                                  ),
                                ),
                              ],
                            ),
                        ],
                      ),
                    ),
                    const SizedBox(height: 12),
                    Align(
                      alignment: Alignment.centerRight,
                      child: ElevatedButton.icon(
                        style: ElevatedButton.styleFrom(
                          backgroundColor: AppColors.primarySurface,
                          foregroundColor: AppColors.primary,
                          elevation: 0,
                          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
                        ),
                        icon: const Icon(Icons.add_shopping_cart_rounded, size: 16),
                        label: const Text('Pilih'),
                        onPressed: () => _showAddProductDialog(product),
                      ),
                    ),
                  ],
                ),
              );
            }).toList(),
          ),
      ],
    );
  }

  Widget _buildCartSection(OrderProvider orderProvider) {
    if (orderProvider.cartItems.isEmpty) {
      return const SizedBox.shrink();
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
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
                'Item Pesanan (${orderProvider.cartItems.length})',
                style: TextStyle(fontWeight: FontWeight.w700, fontSize: 15, color: AppColors.textPrimary),
              ),
              TextButton.icon(
                icon: Icon(Icons.delete_sweep_outlined, size: 16, color: AppColors.danger),
                label: Text('Kosongkan', style: TextStyle(color: AppColors.danger)),
                onPressed: () => orderProvider.clearCart(),
              ),
            ],
          ),
        ),
        const SizedBox(height: 6),
        ...orderProvider.cartItems.asMap().entries.map((entry) {
          final idx = entry.key;
          final item = entry.value;

          return Padding(
            padding: const EdgeInsets.only(bottom: 8),
            child: Card(
              child: Padding(
                padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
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
                                item.productName,
                                style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 14),
                              ),
                              const SizedBox(height: 2),
                              Text(
                                '${item.quantity} ${item.unit} x ${CurrencyFormatter.format(item.unitPrice)}',
                                style: TextStyle(
                                  fontSize: 12,
                                  color: AppColors.textSecondary,
                                  fontFeatures: AppTheme.tabularFigures,
                                ),
                              ),
                            ],
                          ),
                        ),
                        IconButton(
                          tooltip: 'Hapus item',
                          icon: Icon(Icons.delete_outline, size: 20, color: AppColors.danger),
                          onPressed: () => orderProvider.removeFromCart(idx),
                        ),
                      ],
                    ),
                    const SizedBox(height: 6),
                    SizedBox(
                      width: double.infinity,
                      child: Wrap(
                        alignment: WrapAlignment.spaceBetween,
                        crossAxisAlignment: WrapCrossAlignment.center,
                        spacing: 8,
                        runSpacing: 4,
                        children: [
                          if (item.isDiscountRequested)
                            StatusTag(
                              label: 'Permintaan diskon aktif',
                              icon: Icons.local_offer_outlined,
                              foreground: AppColors.accent,
                              background: AppColors.accentSurface,
                            )
                          else
                            const SizedBox.shrink(),
                          Text(
                            CurrencyFormatter.format(item.subtotal),
                            style: TextStyle(
                              fontWeight: FontWeight.w800,
                              fontSize: 14,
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
            ),
          );
        }),
        const SizedBox(height: 16),
      ],
    );
  }

  Widget _buildStoreContextBanner() {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(10),
        border: Border.all(color: AppColors.border),
      ),
      child: Row(
        children: [
          Icon(Icons.storefront, color: AppColors.primary, size: 22),
          const SizedBox(width: 10),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  widget.store.storeName,
                  style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 14),
                ),
                Text(
                  '${widget.store.ownerName} · ${widget.store.phoneNumber}',
                  style: TextStyle(fontSize: 12, color: AppColors.textSecondary),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildStepIndicator(OrderProvider orderProvider) {
    final isProductStep = _currentStep == 0;
    final hasCartItems = orderProvider.cartItems.isNotEmpty;

    Widget buildStepChip({
      required int stepNumber,
      required String label,
      required bool isActive,
      required bool isCompleted,
      VoidCallback? onTap,
    }) {
      final bgColor = isActive
          ? AppColors.primary
          : isCompleted
              ? AppColors.successSurface
              : AppColors.inputFill;
      final fgColor = isActive
          ? Colors.white
          : isCompleted
              ? AppColors.success
              : AppColors.textSecondary;

      return InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(999),
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 7),
          decoration: BoxDecoration(
            color: bgColor,
            borderRadius: BorderRadius.circular(999),
          ),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Icon(
                isCompleted ? Icons.check_circle_rounded : Icons.circle_outlined,
                size: 14,
                color: fgColor,
              ),
              const SizedBox(width: 6),
              Flexible(
                child: Text(
                  '$stepNumber. $label',
                  style: TextStyle(
                    fontSize: 12.5,
                    fontWeight: FontWeight.w700,
                    color: fgColor,
                  ),
                ),
              ),
            ],
          ),
        ),
      );
    }

    return Wrap(
      spacing: 8,
      runSpacing: 8,
      crossAxisAlignment: WrapCrossAlignment.center,
      children: [
        buildStepChip(
          stepNumber: 1,
          label: 'Pilih Produk',
          isActive: isProductStep,
          isCompleted: !isProductStep && hasCartItems,
          onTap: isProductStep ? null : _backToProducts,
        ),
        Icon(Icons.chevron_right_rounded, size: 18, color: AppColors.textMuted),
        buildStepChip(
          stepNumber: 2,
          label: 'Pembayaran',
          isActive: !isProductStep,
          isCompleted: false,
          onTap: isProductStep ? () => _proceedToPayment(orderProvider) : null,
        ),
      ],
    );
  }

  Widget _buildOrderSummaryCard(OrderProvider orderProvider) {
    return SculptedCard(
      radius: 20,
      padding: const EdgeInsets.all(16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Wrap(
            alignment: WrapAlignment.spaceBetween,
            crossAxisAlignment: WrapCrossAlignment.center,
            spacing: 8,
            runSpacing: 4,
            children: [
              Text(
                'Ringkasan Pesanan (${orderProvider.cartItems.length} item)',
                style: TextStyle(
                  fontWeight: FontWeight.w700,
                  fontSize: 15,
                  color: AppColors.textPrimary,
                ),
              ),
              TextButton.icon(
                onPressed: _backToProducts,
                icon: const Icon(Icons.edit_outlined, size: 16),
                label: const Text('Ubah Produk'),
              ),
            ],
          ),
          const SizedBox(height: 8),
          ...orderProvider.cartItems.map(
            (item) => Padding(
              padding: const EdgeInsets.only(bottom: 8),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          item.productName,
                          style: TextStyle(
                            fontWeight: FontWeight.w600,
                            fontSize: 13.5,
                            color: AppColors.textPrimary,
                          ),
                        ),
                        Text(
                          '${item.quantity} ${item.unit} x ${CurrencyFormatter.format(item.unitPrice)}',
                          style: TextStyle(
                            fontSize: 12,
                            color: AppColors.textSecondary,
                            fontFeatures: AppTheme.tabularFigures,
                          ),
                        ),
                        if (item.isDiscountRequested)
                          Padding(
                            padding: EdgeInsets.only(top: 4),
                            child: StatusTag(
                              label: 'Permintaan diskon aktif',
                              icon: Icons.local_offer_outlined,
                              foreground: AppColors.accent,
                              background: AppColors.accentSurface,
                            ),
                          ),
                      ],
                    ),
                  ),
                  const SizedBox(width: 10),
                  Text(
                    CurrencyFormatter.format(item.subtotal),
                    style: TextStyle(
                      fontWeight: FontWeight.w700,
                      fontSize: 13.5,
                      color: AppColors.primary,
                      fontFeatures: AppTheme.tabularFigures,
                    ),
                  ),
                ],
              ),
            ),
          ),
          const Divider(height: 18),
          Wrap(
            alignment: WrapAlignment.spaceBetween,
            crossAxisAlignment: WrapCrossAlignment.center,
            spacing: 8,
            runSpacing: 4,
            children: [
              Text(
                'Total Pembelian',
                style: TextStyle(
                  fontSize: 13.5,
                  fontWeight: FontWeight.w600,
                  color: AppColors.textSecondary,
                ),
              ),
              Text(
                CurrencyFormatter.format(orderProvider.cartTotal),
                style: TextStyle(
                  fontSize: 17,
                  fontWeight: FontWeight.w800,
                  color: AppColors.primary,
                  fontFeatures: AppTheme.tabularFigures,
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _buildPaymentSection() {
    final storeDebt = context.watch<OrderProvider>().debtSummaryForStore(widget.store.id);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(
          'Pilih Metode Pembayaran',
          style: TextStyle(fontWeight: FontWeight.w700, fontSize: 15, color: AppColors.textPrimary),
        ),
        const SizedBox(height: 4),
        Text(
          'Tentukan metode pembayaran yang disepakati dengan toko sebelum mengirim pesanan.',
          style: TextStyle(fontSize: 12.5, color: AppColors.textSecondary),
        ),
        const SizedBox(height: 10),
        if (_selectedPaymentMethod == null)
          Container(
            margin: const EdgeInsets.only(bottom: 12),
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
            decoration: BoxDecoration(
              color: AppColors.warningSurface,
              borderRadius: BorderRadius.circular(12),
            ),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Icon(Icons.info_outline_rounded, size: 18, color: AppColors.warning),
                SizedBox(width: 8),
                Expanded(
                  child: Text(
                    'Silakan pilih Cash, Tempo 14 Hari, atau Transfer Bank BRI di bawah ini.',
                    style: TextStyle(
                      fontSize: 12.5,
                      fontWeight: FontWeight.w600,
                      color: AppColors.warning,
                    ),
                  ),
                ),
              ],
            ),
          ),
        Card(
          child: RadioGroup<String>(
            groupValue: _selectedPaymentMethod,
            onChanged: (val) {
              if (val != null) {
                setState(() => _selectedPaymentMethod = val);
              }
            },
            child: Column(
              children: [
                const RadioListTile<String>(
                  value: 'cash',
                  title: Text('Cash (Tunai Langsung)', style: TextStyle(fontWeight: FontWeight.w600)),
                  subtitle: Text('Pembayaran lunas di tempat'),
                ),
                const Divider(),
                const RadioListTile<String>(
                  value: 'tempo',
                  title: Text('Tempo 14 Hari (Kredit)', style: TextStyle(fontWeight: FontWeight.w600)),
                  subtitle: Text('Jatuh tempo 14 hari kalender'),
                ),
                if (_selectedPaymentMethod == 'tempo' && storeDebt.hasOverdue) ...[
                  Padding(
                    padding: const EdgeInsets.fromLTRB(16, 0, 16, 12),
                    child: Container(
                      width: double.infinity,
                      padding: const EdgeInsets.all(12),
                      decoration: BoxDecoration(
                        color: AppColors.warningSurface,
                        borderRadius: BorderRadius.circular(10),
                        border: Border.all(color: AppColors.warning.withValues(alpha: 0.4)),
                      ),
                      child: Row(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Icon(Icons.warning_amber_rounded, size: 18, color: AppColors.warning),
                          const SizedBox(width: 8),
                          Expanded(
                            child: Text(
                              'Perhatian: toko masih memiliki ${storeDebt.overdueCount} tagihan overdue (${CurrencyFormatter.format(storeDebt.overdueRemaining)}). Pertimbangkan pembayaran tunai atau transfer.',
                              style: TextStyle(
                                fontSize: 12,
                                fontWeight: FontWeight.w600,
                                color: AppColors.warning,
                              ),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                ],
                const Divider(),
                const RadioListTile<String>(
                  value: 'transfer',
                  title: Text('Transfer Bank BRI', style: TextStyle(fontWeight: FontWeight.w600)),
                  subtitle: Text('Rekening: 300601003045505 (Wajib unggah bukti)'),
                ),
                if (_selectedPaymentMethod == 'transfer') ...[
                  const Divider(),
                  Padding(
                    padding: const EdgeInsets.all(16),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Container(
                          padding: const EdgeInsets.all(14),
                          decoration: BoxDecoration(
                            color: AppColors.primarySurface,
                            borderRadius: BorderRadius.circular(10),
                          ),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text('Tujuan Transfer:', style: TextStyle(fontSize: 12, color: AppColors.textSecondary)),
                              SizedBox(height: 2),
                              Text(
                                'Bank BRI · 300601003045505',
                                style: TextStyle(
                                  fontWeight: FontWeight.w700,
                                  fontSize: 14,
                                  color: AppColors.primary,
                                  fontFeatures: AppTheme.tabularFigures,
                                ),
                              ),
                              Text('a.n. PT M21 Corporation', style: TextStyle(fontSize: 12, color: AppColors.textPrimary)),
                            ],
                          ),
                        ),
                        const SizedBox(height: 10),
                        OutlinedButton.icon(
                          icon: const Icon(Icons.upload_file),
                          label: Text(
                            _proofOfTransferImage != null
                                ? 'Bukti: ${_proofOfTransferImage!.path.split(RegExp(r'[/\\]')).last}'
                                : 'Unggah Foto Bukti Transfer *',
                          ),
                          onPressed: _pickProofImage,
                        ),
                      ],
                    ),
                  ),
                ],
              ],
            ),
          ),
        ),
      ],
    );
  }

  Widget _buildProductSelectionStep(OrderProvider orderProvider, bool isWideWorkspace) {
    if (isWideWorkspace) {
      return Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Expanded(
            flex: 6,
            child: ListView(
              controller: _scrollController,
              padding: const EdgeInsets.all(16),
              children: [
                _buildStoreContextBanner(),
                const SizedBox(height: 12),
                _buildStepIndicator(orderProvider),
                const SizedBox(height: 16),
                _buildCatalogSection(orderProvider),
              ],
            ),
          ),
          const VerticalDivider(width: 1),
          Expanded(
            flex: 4,
            child: ListView(
              padding: const EdgeInsets.all(16),
              children: [
                if (orderProvider.cartItems.isEmpty)
                  const StateFeedbackView(
                    icon: Icons.shopping_cart_outlined,
                    title: 'Keranjang masih kosong',
                    description: 'Pilih produk dari katalog di sebelah kiri, lalu lanjut ke metode pembayaran.',
                  )
                else
                  _buildCartSection(orderProvider),
              ],
            ),
          ),
        ],
      );
    }

    return ListView(
      controller: _scrollController,
      padding: const EdgeInsets.fromLTRB(16, 14, 16, 32),
      children: [
        ResponsiveConstrainedBody(
          maxWidth: 780,
          padding: EdgeInsets.zero,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              _buildStoreContextBanner(),
              const SizedBox(height: 12),
              _buildStepIndicator(orderProvider),
              const SizedBox(height: 14),
              _buildCartSection(orderProvider),
              _buildCatalogSection(orderProvider),
            ],
          ),
        ),
      ],
    );
  }

  void _appendNotePreset(String preset) {
    final current = _notesController.text.trim();
    if (current.toLowerCase().contains(preset.toLowerCase())) return;
    final next = current.isEmpty ? preset : '$current, $preset';
    _notesController.value = TextEditingValue(
      text: next,
      selection: TextSelection.collapsed(offset: next.length),
    );
    setState(() {});
  }

  Widget _buildOrderNotesSection() {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          'Catatan untuk Admin (Opsional)',
          style: TextStyle(fontWeight: FontWeight.w700, fontSize: 15, color: AppColors.textPrimary),
        ),
        const SizedBox(height: 4),
        Text(
          'Info jadwal buka/tutup toko, permintaan kirim, atau pesan penting lain.',
          style: TextStyle(fontSize: 12, color: AppColors.textMuted),
        ),
        const SizedBox(height: 10),
        SculptedCard(
          radius: 10,
          padding: const EdgeInsets.all(14),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Wrap(
                spacing: 8,
                runSpacing: 8,
                children: _notePresets.map((preset) {
                  final alreadyAdded =
                      _notesController.text.toLowerCase().contains(preset.toLowerCase());
                  return TactileFilterChip(
                    label: preset,
                    selected: alreadyAdded,
                    onTap: () => _appendNotePreset(preset),
                  );
                }).toList(),
              ),
              const SizedBox(height: 12),
              TextField(
                controller: _notesController,
                maxLines: 3,
                minLines: 2,
                maxLength: 1000,
                textInputAction: TextInputAction.newline,
                onChanged: (_) => setState(() {}),
                decoration: InputDecoration(
                  hintText: 'Contoh: Toko tutup jam 14.00, titip ke karyawan depan...',
                  filled: true,
                  fillColor: AppColors.inputFill,
                  contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                  enabledBorder: OutlineInputBorder(
                    borderRadius: BorderRadius.circular(8),
                    borderSide: BorderSide(color: AppColors.border),
                  ),
                  focusedBorder: OutlineInputBorder(
                    borderRadius: BorderRadius.circular(8),
                    borderSide: BorderSide(color: AppColors.primary, width: 1.5),
                  ),
                ),
              ),
            ],
          ),
        ),
      ],
    );
  }

  Widget _buildPaymentStep(OrderProvider orderProvider) {
    return ListView(
      controller: _scrollController,
      padding: const EdgeInsets.fromLTRB(16, 14, 16, 32),
      children: [
        ResponsiveConstrainedBody(
          maxWidth: 780,
          padding: EdgeInsets.zero,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              _buildStoreContextBanner(),
              const SizedBox(height: 12),
              _buildStepIndicator(orderProvider),
              const SizedBox(height: 14),
              _buildOrderSummaryCard(orderProvider),
              const SizedBox(height: 18),
              _buildPaymentSection(),
              const SizedBox(height: 18),
              _buildOrderNotesSection(),
            ],
          ),
        ),
      ],
    );
  }

  @override
  Widget build(BuildContext context) {
    final orderProvider = context.watch<OrderProvider>();
    final isWideWorkspace = MediaQuery.sizeOf(context).width >= 880;
    final isPaymentStep = _currentStep == 1;

    return PopScope(
      canPop: !isPaymentStep,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop && isPaymentStep) {
          _backToProducts();
        }
      },
      child: Scaffold(
        appBar: AppBar(
          leading: isPaymentStep
              ? IconButton(
                  tooltip: 'Kembali ke Pilih Produk',
                  icon: const Icon(Icons.arrow_back),
                  onPressed: _backToProducts,
                )
              : null,
          title: Text(
            isPaymentStep
                ? 'Metode Pembayaran'
                : 'Order: ${widget.store.storeName}',
          ),
        ),
        body: Column(
          children: [
            Expanded(
              child: isPaymentStep
                  ? _buildPaymentStep(orderProvider)
                  : _buildProductSelectionStep(orderProvider, isWideWorkspace),
            ),

            Container(
              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
              decoration: BoxDecoration(
                color: AppColors.surface,
                border: Border(top: BorderSide(color: AppColors.border)),
              ),
              child: SafeArea(
                top: false,
                child: ResponsiveConstrainedBody(
                  maxWidth: 1100,
                  padding: EdgeInsets.zero,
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
                              isPaymentStep && _selectedPaymentMethod != null
                                  ? 'Total (${_paymentMethodLabel(_selectedPaymentMethod)})'
                                  : 'Total Pembelian',
                              style: TextStyle(fontSize: 12, color: AppColors.textSecondary),
                            ),
                            Text(
                              CurrencyFormatter.format(orderProvider.cartTotal),
                              style: TextStyle(
                                fontSize: 20,
                                fontWeight: FontWeight.w800,
                                color: AppColors.primary,
                                fontFeatures: AppTheme.tabularFigures,
                              ),
                            ),
                          ],
                        ),
                        if (!isPaymentStep)
                          ElevatedButton.icon(
                            onPressed: orderProvider.isLoading
                                ? null
                                : () => _proceedToPayment(orderProvider),
                            icon: const Icon(Icons.arrow_forward_rounded, size: 18),
                            label: const Text('Pilih Pembayaran'),
                          )
                        else
                          ElevatedButton.icon(
                            onPressed: orderProvider.isLoading ? null : _submitOrder,
                            icon: orderProvider.isLoading
                                ? const SizedBox(
                                    width: 18,
                                    height: 18,
                                    child: CircularProgressIndicator(color: Colors.white, strokeWidth: 2),
                                  )
                                : const Icon(Icons.send_outlined, size: 18),
                            label: const Text('Kirim Pesanan'),
                          ),
                      ],
                    ),
                  ),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
