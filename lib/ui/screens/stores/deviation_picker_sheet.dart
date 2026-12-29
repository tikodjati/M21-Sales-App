import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../../core/constants/app_colors.dart';
import '../../../core/theme/app_theme.dart';
import '../../../data/models/store_model.dart';
import '../../../providers/store_provider.dart';
import '../../widgets/app_ui_components.dart';

class DeviationPickerSheet extends StatefulWidget {
  const DeviationPickerSheet({super.key});

  static Future<StoreModel?> show(BuildContext context) {
    return showModalBottomSheet<StoreModel>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      backgroundColor: Colors.transparent,
      builder: (_) => const DeviationPickerSheet(),
    );
  }

  @override
  State<DeviationPickerSheet> createState() => _DeviationPickerSheetState();
}

class _DeviationPickerSheetState extends State<DeviationPickerSheet> {
  static const List<String> _presetReasons = [
    'Permintaan order mendadak dari toko',
    'Penagihan piutang / jatuh tempo',
    'Susulan kunjungan sebelumnya',
    'Penanganan retur / komplain',
    'Lainnya',
  ];

  final TextEditingController _searchController = TextEditingController();
  String _searchQuery = '';
  String _selectedReason = _presetReasons.first;

  @override
  void dispose() {
    _searchController.dispose();
    super.dispose();
  }

  List<StoreModel> _filterStores(List<StoreModel> stores) {
    final q = _searchQuery.trim().toLowerCase();
    if (q.isEmpty) return stores;
    return stores.where((s) {
      final haystack = [
        s.storeName,
        s.storeCode ?? '',
        s.district ?? '',
        s.visitSchedule ?? '',
        s.address,
      ].join(' ').toLowerCase();
      return haystack.contains(q);
    }).toList();
  }

  void _pickStore(StoreModel store) {
    context.read<StoreProvider>().addDeviationStore(store.id, _selectedReason);
    Navigator.of(context).pop(store);
  }

  @override
  Widget build(BuildContext context) {
    final storeProvider = context.watch<StoreProvider>();
    final candidates = storeProvider.offScheduleStores;
    final filtered = _filterStores(candidates);

    return DraggableScrollableSheet(
      initialChildSize: 0.84,
      minChildSize: 0.5,
      maxChildSize: 0.95,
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
                                'Deviasi Kunjungan',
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
                                'Tarik outlet di luar jadwal hari ini (${candidates.length} tersedia)',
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
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            'Alasan Deviasi',
                            style: TextStyle(
                              fontSize: 12,
                              fontWeight: FontWeight.w600,
                              color: AppColors.textSecondary,
                            ),
                          ),
                          const SizedBox(height: 6),
                          SingleChildScrollView(
                            scrollDirection: Axis.horizontal,
                            child: Row(
                              children: [
                                for (int i = 0; i < _presetReasons.length; i++) ...[
                                  if (i > 0) const SizedBox(width: 8),
                                  TactileFilterChip(
                                    label: _presetReasons[i],
                                    selected: _selectedReason == _presetReasons[i],
                                    onTap: () => setState(() => _selectedReason = _presetReasons[i]),
                                  ),
                                ],
                              ],
                            ),
                          ),
                          const SizedBox(height: 10),
                          TactileSearchField(
                            controller: _searchController,
                            hintText: 'Cari nama, kode, kecamatan, atau jadwal...',
                            query: _searchQuery,
                            onChanged: (value) => setState(() => _searchQuery = value),
                            onClear: () {
                              _searchController.clear();
                              setState(() => _searchQuery = '');
                            },
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
              Expanded(
                child: filtered.isEmpty
                    ? StateFeedbackView(
                        icon: Icons.search_off_outlined,
                        title: candidates.isEmpty
                            ? 'Semua outlet sudah terjadwal hari ini'
                            : 'Outlet tidak ditemukan',
                        description: candidates.isEmpty
                            ? 'Tidak ada outlet di luar jadwal yang tersisa untuk ditarik via Deviasi.'
                            : 'Tidak ada outlet di luar jadwal yang cocok dengan "$_searchQuery".',
                        actionLabel: _searchQuery.isNotEmpty ? 'Reset Pencarian' : null,
                        onAction: _searchQuery.isNotEmpty
                            ? () {
                                _searchController.clear();
                                setState(() => _searchQuery = '');
                              }
                            : null,
                      )
                    : ListView.builder(
                        controller: scrollController,
                        padding: const EdgeInsets.fromLTRB(16, 12, 16, 24),
                        itemCount: filtered.length,
                        itemBuilder: (context, index) {
                          final store = filtered[index];
                          final metaParts = <String>[
                            if (store.storeCode != null) store.storeCode!,
                            if (store.district != null) store.district!,
                            store.visitSchedule ?? 'Tanpa jadwal',
                          ];

                          return Padding(
                            padding: EdgeInsets.only(bottom: index == filtered.length - 1 ? 0 : 10),
                            child: SculptedCard(
                              radius: 10,
                              padding: const EdgeInsets.all(13),
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(
                                    store.storeName,
                                    style: TextStyle(
                                      fontFamily: AppTheme.displayFontFamily,
                                      fontSize: 14.5,
                                      fontWeight: FontWeight.w700,
                                      color: AppColors.textPrimary,
                                    ),
                                  ),
                                  const SizedBox(height: 3),
                                  Text(
                                    metaParts.join(' · '),
                                    style: TextStyle(
                                      fontSize: 12,
                                      fontWeight: FontWeight.w600,
                                      color: AppColors.textSecondary,
                                    ),
                                  ),
                                  const SizedBox(height: 4),
                                  Text(
                                    store.address,
                                    maxLines: 2,
                                    overflow: TextOverflow.ellipsis,
                                    style: TextStyle(
                                      fontSize: 12,
                                      color: AppColors.textMuted,
                                    ),
                                  ),
                                  const SizedBox(height: 10),
                                  SizedBox(
                                    width: double.infinity,
                                    child: Wrap(
                                      alignment: WrapAlignment.spaceBetween,
                                      crossAxisAlignment: WrapCrossAlignment.center,
                                      spacing: 8,
                                      runSpacing: 6,
                                      children: [
                                        if (!store.hasCoordinates)
                                          StatusDotLabel(
                                            label: 'Tanpa GPS',
                                            color: AppColors.warning,
                                          )
                                        else
                                          const SizedBox.shrink(),
                                        ElevatedButton.icon(
                                          style: ElevatedButton.styleFrom(
                                            backgroundColor: AppColors.primarySurface,
                                            foregroundColor: AppColors.primary,
                                            elevation: 0,
                                            padding: const EdgeInsets.symmetric(
                                              horizontal: 14,
                                              vertical: 9,
                                            ),
                                          ),
                                          icon: const Icon(Icons.add_location_alt_outlined, size: 16),
                                          label: const Text('Tarik Deviasi'),
                                          onPressed: () => _pickStore(store),
                                        ),
                                      ],
                                    ),
                                  ),
                                ],
                              ),
                            ),
                          );
                        },
                      ),
              ),
            ],
          ),
        );
      },
    );
  }
}
