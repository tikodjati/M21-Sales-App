import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:provider/provider.dart';
import '../../../core/constants/app_colors.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/utils/formatters.dart';
import '../../../data/models/sales_timeline_model.dart';
import '../../../providers/timeline_provider.dart';
import '../../widgets/app_ui_components.dart';

class SalesTimelineScreen extends StatefulWidget {
  const SalesTimelineScreen({super.key});

  @override
  State<SalesTimelineScreen> createState() => _SalesTimelineScreenState();
}

class _SalesTimelineScreenState extends State<SalesTimelineScreen> {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      context.read<TimelineProvider>().fetchTimeline();
    });
  }

  Color _dotColorFor(String eventType) {
    return switch (eventType) {
      'shift_start' => AppColors.success,
      'shift_end' => AppColors.textMuted,
      'checkin' => AppColors.primary,
      'deviation_checkin' => AppColors.warning,
      'order' => AppColors.success,
      'payment' => AppColors.primary,
      'return' => AppColors.danger,
      'new_store' => AppColors.primary,
      _ => AppColors.textMuted,
    };
  }

  Future<void> _handleStartShift(TimelineProvider provider) async {
    final ok = await provider.startShift();
    if (!mounted) return;
    HapticFeedback.lightImpact();
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(
          ok
              ? (provider.statusMessage ?? 'Perjalanan lapangan dimulai.')
              : (provider.errorMessage ?? 'Gagal memulai perjalanan.'),
        ),
        backgroundColor: ok ? AppColors.success : AppColors.danger,
      ),
    );
  }

  Future<void> _handleEndShift(TimelineProvider provider) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Akhiri Perjalanan?'),
        content: const Text(
          'Pencatatan lokasi otomatis akan berhenti setelah Anda mengakhiri perjalanan hari ini.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(ctx, false),
            child: const Text('Batal'),
          ),
          ElevatedButton(
            style: ElevatedButton.styleFrom(
              backgroundColor: AppColors.danger,
              foregroundColor: Colors.white,
            ),
            onPressed: () => Navigator.pop(ctx, true),
            child: const Text('Ya, Akhiri'),
          ),
        ],
      ),
    );
    if (confirmed != true || !mounted) return;

    final ok = await provider.endShift();
    if (!mounted) return;
    HapticFeedback.lightImpact();
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(
          ok
              ? (provider.statusMessage ?? 'Perjalanan hari ini diakhiri.')
              : (provider.errorMessage ?? 'Gagal mengakhiri perjalanan.'),
        ),
        backgroundColor: ok ? AppColors.success : AppColors.danger,
      ),
    );
  }

  Future<void> _handleManualPing(TimelineProvider provider) async {
    final ok = await provider.sendLocationPing(force: true);
    if (!mounted) return;
    HapticFeedback.selectionClick();
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(
          ok
              ? (provider.statusMessage ?? 'Posisi Anda berhasil dicatat.')
              : (provider.errorMessage ?? 'Gagal mencatat posisi saat ini.'),
        ),
        backgroundColor: ok ? AppColors.success : AppColors.danger,
      ),
    );
  }

  Future<void> _pickDate(TimelineProvider provider) async {
    final current = DateTime.tryParse(provider.selectedDate) ?? DateTime.now();
    final picked = await showDatePicker(
      context: context,
      initialDate: current,
      firstDate: DateTime(2025, 1, 1),
      lastDate: DateTime.now().add(const Duration(days: 1)),
    );
    if (picked == null || !mounted) return;
    final formatted =
        '${picked.year.toString().padLeft(4, '0')}-${picked.month.toString().padLeft(2, '0')}-${picked.day.toString().padLeft(2, '0')}';
    await provider.fetchTimeline(date: formatted);
  }

  Widget _buildShiftCard(TimelineProvider provider) {
    final isActive = provider.hasActiveShift;
    final summary = provider.summary;
    final activeShift = provider.activeShift;

    final String statusLabel;
    final Color statusColor;
    if (isActive) {
      statusLabel = 'Perjalanan Aktif';
      statusColor = AppColors.success;
    } else if (summary.shiftStatus == 'ended') {
      statusLabel = 'Perjalanan Selesai';
      statusColor = AppColors.primary;
    } else if (summary.shiftStatus == 'auto_closed') {
      statusLabel = 'Ditutup Otomatis';
      statusColor = AppColors.warning;
    } else {
      statusLabel = 'Belum Dimulai';
      statusColor = AppColors.textMuted;
    }

    return SculptedCard(
      radius: 12,
      color: isActive ? AppColors.successSurface : AppColors.surface,
      borderColor: isActive ? AppColors.success.withValues(alpha: 0.4) : null,
      padding: const EdgeInsets.all(14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Wrap(
            spacing: 8,
            runSpacing: 4,
            crossAxisAlignment: WrapCrossAlignment.center,
            alignment: WrapAlignment.spaceBetween,
            children: [
              Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Container(
                    width: 8,
                    height: 8,
                    decoration: BoxDecoration(
                      color: statusColor,
                      shape: BoxShape.circle,
                    ),
                  ),
                  const SizedBox(width: 8),
                  Flexible(
                    child: Text(
                      statusLabel,
                      style: TextStyle(
                        fontSize: 15,
                        fontWeight: FontWeight.w700,
                        color: isActive ? AppColors.success : AppColors.textPrimary,
                      ),
                    ),
                  ),
                ],
              ),
              if (activeShift?.startedTimeLabel != null)
                Text(
                  'Mulai ${activeShift!.startedTimeLabel} WIB',
                  style: TextStyle(
                    fontSize: 12,
                    fontWeight: FontWeight.w600,
                    color: AppColors.textSecondary,
                    fontFeatures: AppTheme.tabularFigures,
                  ),
                ),
            ],
          ),
          const SizedBox(height: 6),
          Text(
            isActive
                ? 'Jam kerja 08:30 - 18:00 WIB. Sesi & linimasa tetap aktif walau Anda pindah ke aplikasi lain (mis. WhatsApp), dan posisi dicatat otomatis tiap 3 menit saat aplikasi dibuka. Berhenti saat Logout, Akhiri Perjalanan, atau pukul 18:00 WIB.'
                : 'Sesi perjalanan dimulai otomatis pada jam kerja 08:30 - 18:00 WIB saat Anda membuka aplikasi. Anda juga dapat memulainya kembali secara manual di sini.',
            style: TextStyle(
              fontSize: 12.5,
              color: AppColors.textSecondary,
              height: 1.4,
            ),
          ),
          if (isActive && provider.gpsUnavailableWarning) ...[
            const SizedBox(height: 8),
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 7),
              decoration: BoxDecoration(
                color: AppColors.warningSurface,
                borderRadius: BorderRadius.circular(8),
                border: Border.all(color: AppColors.warning.withValues(alpha: 0.4)),
              ),
              child: Row(
                children: [
                  Icon(Icons.gps_off_rounded, size: 16, color: AppColors.warning),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      'GPS belum aktif atau izin lokasi ditolak. Aktifkan lokasi lalu tekan Catat Posisi.',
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
          ],
          const SizedBox(height: 12),
          Wrap(
            spacing: 12,
            runSpacing: 6,
            children: [
              _MetricChip(
                label: 'Kunjungan',
                value: summary.deviationCount > 0
                    ? '${summary.visitCount} (${summary.deviationCount} deviasi)'
                    : '${summary.visitCount}',
              ),
              _MetricChip(
                label: 'Pesanan',
                value: '${summary.orderCount} nota',
              ),
              _MetricChip(
                label: 'Jarak',
                value: '${summary.totalDistanceKm.toStringAsFixed(2)} km',
              ),
            ],
          ),
          if (summary.orderValue > 0) ...[
            const SizedBox(height: 6),
            Text(
              'Nilai PO: ${CurrencyFormatter.format(summary.orderValue)}',
              style: TextStyle(
                fontSize: 12.5,
                fontWeight: FontWeight.w700,
                color: AppColors.primary,
                fontFeatures: AppTheme.tabularFigures,
              ),
            ),
          ],
          const SizedBox(height: 14),
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              if (!isActive)
                ElevatedButton.icon(
                  onPressed: provider.isSubmittingShift ? null : () => _handleStartShift(provider),
                  icon: provider.isSubmittingShift
                      ? const SizedBox(
                          width: 16,
                          height: 16,
                          child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                        )
                      : const Icon(Icons.play_arrow_rounded, size: 18),
                  label: const Text('Mulai Perjalanan'),
                )
              else ...[
                OutlinedButton.icon(
                  onPressed: provider.isPinging ? null : () => _handleManualPing(provider),
                  icon: provider.isPinging
                      ? const SizedBox(
                          width: 15,
                          height: 15,
                          child: CircularProgressIndicator(strokeWidth: 2),
                        )
                      : const Icon(Icons.my_location_rounded, size: 16),
                  label: const Text('Catat Posisi'),
                ),
                ElevatedButton.icon(
                  style: ElevatedButton.styleFrom(
                    backgroundColor: AppColors.danger,
                    foregroundColor: Colors.white,
                  ),
                  onPressed: provider.isSubmittingShift ? null : () => _handleEndShift(provider),
                  icon: provider.isSubmittingShift
                      ? const SizedBox(
                          width: 15,
                          height: 15,
                          child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                        )
                      : const Icon(Icons.stop_rounded, size: 18),
                  label: const Text('Akhiri Perjalanan'),
                ),
              ],
            ],
          ),
        ],
      ),
    );
  }

  Widget _buildDateFilters(TimelineProvider provider) {
    final today = TimelineProvider.todayDateString();
    final yesterday = TimelineProvider.yesterdayDateString();
    final selected = provider.selectedDate;
    final isCustom = selected != today && selected != yesterday;

    return Wrap(
      spacing: 8,
      runSpacing: 8,
      children: [
        ChoiceChip(
          label: const Text('Hari Ini'),
          selected: selected == today,
          onSelected: (_) => provider.fetchTimeline(date: today),
        ),
        ChoiceChip(
          label: const Text('Kemarin'),
          selected: selected == yesterday,
          onSelected: (_) => provider.fetchTimeline(date: yesterday),
        ),
        ActionChip(
          avatar: Icon(Icons.calendar_today_outlined, size: 15, color: AppColors.primary),
          label: Text(isCustom ? selected : 'Pilih Tanggal'),
          onPressed: () => _pickDate(provider),
        ),
      ],
    );
  }

  Widget _buildTimelineRow(SalesTimelineEventModel event, {required bool isLast}) {
    final dotColor = _dotColorFor(event.eventType);

    return IntrinsicHeight(
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          SizedBox(
            width: 48,
            child: Padding(
              padding: const EdgeInsets.only(top: 2),
              child: Text(
                event.timeLabel,
                textAlign: TextAlign.right,
                style: TextStyle(
                  fontSize: 12,
                  fontWeight: FontWeight.w700,
                  color: AppColors.textMuted,
                  fontFeatures: AppTheme.tabularFigures,
                ),
              ),
            ),
          ),
          const SizedBox(width: 10),
          SizedBox(
            width: 14,
            child: Column(
              children: [
                const SizedBox(height: 5),
                Container(
                  width: 9,
                  height: 9,
                  decoration: BoxDecoration(
                    color: dotColor,
                    shape: BoxShape.circle,
                  ),
                ),
                if (!isLast)
                  Expanded(
                    child: Container(
                      width: 2,
                      margin: const EdgeInsets.only(top: 3),
                      color: AppColors.border,
                    ),
                  ),
              ],
            ),
          ),
          const SizedBox(width: 10),
          Expanded(
            child: Padding(
              padding: EdgeInsets.only(bottom: isLast ? 4 : 16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Wrap(
                    spacing: 8,
                    runSpacing: 2,
                    crossAxisAlignment: WrapCrossAlignment.center,
                    children: [
                      Text(
                        event.title,
                        style: TextStyle(
                          fontSize: 13.5,
                          fontWeight: FontWeight.w700,
                          color: AppColors.textPrimary,
                        ),
                      ),
                      if (event.amount != null && event.amount! > 0)
                        Text(
                          CurrencyFormatter.format(event.amount),
                          style: TextStyle(
                            fontSize: 12.5,
                            fontWeight: FontWeight.w700,
                            color: AppColors.success,
                            fontFeatures: AppTheme.tabularFigures,
                          ),
                        ),
                    ],
                  ),
                  if (event.description != null && event.description!.trim().isNotEmpty) ...[
                    const SizedBox(height: 2),
                    Text(
                      event.description!,
                      style: TextStyle(
                        fontSize: 12.5,
                        color: AppColors.textSecondary,
                        height: 1.35,
                      ),
                    ),
                  ],
                  const SizedBox(height: 4),
                  Wrap(
                    spacing: 8,
                    runSpacing: 2,
                    crossAxisAlignment: WrapCrossAlignment.center,
                    children: [
                      Text(
                        event.typeLabel,
                        style: TextStyle(
                          fontSize: 11.5,
                          fontWeight: FontWeight.w600,
                          color: AppColors.textMuted,
                        ),
                      ),
                      if (event.storeName != null && event.storeName!.isNotEmpty)
                        Text(
                          event.storeCode != null
                              ? '${event.storeCode} ${event.storeName}'
                              : event.storeName!,
                          style: TextStyle(
                            fontSize: 11.5,
                            color: AppColors.textMuted,
                          ),
                        ),
                      if (event.isDeviation)
                        Text(
                          'Deviasi',
                          style: TextStyle(
                            fontSize: 11.5,
                            fontWeight: FontWeight.w700,
                            color: AppColors.warning,
                          ),
                        ),
                    ],
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final provider = context.watch<TimelineProvider>();

    return Scaffold(
      appBar: AppBar(
        title: const Text('Linimasa Perjalanan'),
        actions: [
          IconButton(
            tooltip: 'Muat Ulang',
            onPressed: provider.isLoading ? null : () => provider.fetchTimeline(),
            icon: const Icon(Icons.refresh_rounded),
          ),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: () => provider.fetchTimeline(),
        child: CustomScrollView(
          physics: const AlwaysScrollableScrollPhysics(),
          slivers: [
            SliverPadding(
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
              sliver: SliverToBoxAdapter(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    _buildShiftCard(provider),
                    const SizedBox(height: 12),
                    _buildDateFilters(provider),
                    const SizedBox(height: 8),
                    if (provider.errorMessage != null && !provider.isLoading)
                      Padding(
                        padding: const EdgeInsets.only(top: 6),
                        child: Text(
                          provider.errorMessage!,
                          style: TextStyle(
                            fontSize: 12.5,
                            color: AppColors.danger,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                      ),
                  ],
                ),
              ),
            ),
            if (provider.isLoading && provider.events.isEmpty)
              const SliverFillRemaining(
                hasScrollBody: false,
                child: Center(child: CircularProgressIndicator()),
              )
            else if (provider.events.isEmpty)
              const SliverFillRemaining(
                hasScrollBody: false,
                child: StateFeedbackView(
                  icon: Icons.route_outlined,
                  title: 'Belum ada aktivitas tercatat',
                  description:
                      'Tekan Mulai Perjalanan atau lakukan check-in toko agar linimasa aktivitas hari ini muncul di sini.',
                ),
              )
            else
              SliverPadding(
                padding: const EdgeInsets.fromLTRB(16, 0, 16, 28),
                sliver: SliverList.builder(
                  itemCount: provider.events.length,
                  itemBuilder: (context, index) {
                    return _buildTimelineRow(
                      provider.events[index],
                      isLast: index == provider.events.length - 1,
                    );
                  },
                ),
              ),
          ],
        ),
      ),
    );
  }
}

class _MetricChip extends StatelessWidget {
  final String label;
  final String value;

  const _MetricChip({required this.label, required this.value});

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(8),
        border: Border.all(color: AppColors.border),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        mainAxisSize: MainAxisSize.min,
        children: [
          Text(
            label,
            style: TextStyle(
              fontSize: 11,
              color: AppColors.textMuted,
              fontWeight: FontWeight.w500,
            ),
          ),
          Text(
            value,
            style: TextStyle(
              fontSize: 13,
              color: AppColors.textPrimary,
              fontWeight: FontWeight.w700,
              fontFeatures: AppTheme.tabularFigures,
            ),
          ),
        ],
      ),
    );
  }
}
