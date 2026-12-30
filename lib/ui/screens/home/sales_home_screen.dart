import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../../core/constants/api_endpoints.dart';
import '../../../core/constants/app_colors.dart';
import '../../../core/theme/app_theme.dart';
import '../../../providers/auth_provider.dart';
import '../../../providers/order_provider.dart';
import '../../../providers/store_provider.dart';
import '../../../providers/theme_provider.dart';
import '../../../providers/timeline_provider.dart';
import '../../../providers/visit_provider.dart';
import '../../widgets/app_ui_components.dart';
import '../../widgets/server_config_dialog.dart';
import '../orders/collections_screen.dart';
import '../orders/order_list_screen.dart';
import '../stores/store_list_screen.dart';

class SalesHomeScreen extends StatefulWidget {
  const SalesHomeScreen({super.key});

  @override
  State<SalesHomeScreen> createState() => _SalesHomeScreenState();
}

class _SalesHomeScreenState extends State<SalesHomeScreen> {
  int _currentIndex = 0;
  int? _collectionFilterStoreId;
  String? _collectionFilterStatus;
  int _collectionFilterNonce = 0;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      final orderProvider = context.read<OrderProvider>();
      if (orderProvider.orders.isEmpty && !orderProvider.isLoading) {
        orderProvider.fetchOrders();
      }
    });
  }

  void _openCollections({int? storeId, String? statusFilter}) {
    setState(() {
      _collectionFilterStoreId = storeId;
      _collectionFilterStatus = statusFilter;
      _collectionFilterNonce++;
      _currentIndex = 2;
    });
  }

  Widget _buildTabStack() {
    return IndexedStack(
      index: _currentIndex,
      children: [
        StoreListScreen(
          onOpenCollections: _openCollections,
        ),
        const OrderListScreen(),
        CollectionsScreen(
          initialStoreId: _collectionFilterStoreId,
          initialStatusFilter: _collectionFilterStatus,
          filterRequestKey: _collectionFilterNonce,
        ),
        const _SalesProfileTab(),
      ],
    );
  }

  Widget _buildCollectionIcon({required bool selected, required int overdueCount}) {
    final icon = Icon(
      selected ? Icons.payments_rounded : Icons.payments_outlined,
    );
    if (overdueCount <= 0) return icon;
    return Badge.count(
      count: overdueCount,
      backgroundColor: AppColors.danger,
      textColor: Colors.white,
      child: icon,
    );
  }

  @override
  Widget build(BuildContext context) {
    final isWideLayout = MediaQuery.sizeOf(context).width >= 760;
    final overdueCount = context.select<OrderProvider, int>(
      (provider) => provider.overdueOrders.length,
    );

    if (isWideLayout) {
      return Scaffold(
        body: Row(
          children: [
            Container(
              decoration: BoxDecoration(
                color: AppColors.surface,
                border: Border(
                  right: BorderSide(color: AppColors.border.withValues(alpha: 0.85)),
                ),
                boxShadow: AppTheme.subtleShadow,
              ),
              child: NavigationRail(
                selectedIndex: _currentIndex,
                onDestinationSelected: (index) => setState(() => _currentIndex = index),
                backgroundColor: Colors.transparent,
                indicatorColor: AppColors.primarySurface,
                indicatorShape: RoundedRectangleBorder(
                  borderRadius: BorderRadius.circular(14),
                ),
                labelType: NavigationRailLabelType.all,
                selectedIconTheme: IconThemeData(color: AppColors.primary),
                unselectedIconTheme: IconThemeData(color: AppColors.textMuted),
                selectedLabelTextStyle: TextStyle(
                  fontFamily: AppTheme.fontFamily,
                  color: AppColors.primary,
                  fontSize: 12,
                  fontWeight: FontWeight.w700,
                ),
                unselectedLabelTextStyle: TextStyle(
                  fontFamily: AppTheme.fontFamily,
                  color: AppColors.textMuted,
                  fontSize: 12,
                  fontWeight: FontWeight.w500,
                ),
                destinations: [
                  const NavigationRailDestination(
                    icon: Icon(Icons.storefront_outlined),
                    selectedIcon: Icon(Icons.storefront_rounded),
                    label: Text('Toko'),
                  ),
                  const NavigationRailDestination(
                    icon: Icon(Icons.receipt_long_outlined),
                    selectedIcon: Icon(Icons.receipt_long_rounded),
                    label: Text('Pesanan'),
                  ),
                  NavigationRailDestination(
                    icon: _buildCollectionIcon(selected: false, overdueCount: overdueCount),
                    selectedIcon: _buildCollectionIcon(selected: true, overdueCount: overdueCount),
                    label: const Text('Tagihan'),
                  ),
                  const NavigationRailDestination(
                    icon: Icon(Icons.person_outline_rounded),
                    selectedIcon: Icon(Icons.person_rounded),
                    label: Text('Profil'),
                  ),
                ],
              ),
            ),
            Expanded(child: _buildTabStack()),
          ],
        ),
      );
    }

    return Scaffold(
      body: _buildTabStack(),
      bottomNavigationBar: Container(
        decoration: BoxDecoration(
          color: AppColors.surface,
          border: Border(
            top: BorderSide(color: AppColors.border),
          ),
        ),
        child: NavigationBar(
          selectedIndex: _currentIndex,
          onDestinationSelected: (index) => setState(() => _currentIndex = index),
          destinations: [
            const NavigationDestination(
              icon: Icon(Icons.storefront_outlined),
              selectedIcon: Icon(Icons.storefront_rounded),
              label: 'Toko',
            ),
            const NavigationDestination(
              icon: Icon(Icons.receipt_long_outlined),
              selectedIcon: Icon(Icons.receipt_long_rounded),
              label: 'Pesanan',
            ),
            NavigationDestination(
              icon: _buildCollectionIcon(selected: false, overdueCount: overdueCount),
              selectedIcon: _buildCollectionIcon(selected: true, overdueCount: overdueCount),
              label: 'Tagihan',
            ),
            const NavigationDestination(
              icon: Icon(Icons.person_outline_rounded),
              selectedIcon: Icon(Icons.person_rounded),
              label: 'Profil',
            ),
          ],
        ),
      ),
    );
  }
}

class _SalesProfileTab extends StatelessWidget {
  const _SalesProfileTab();

  String _initialsFor(String name) {
    final parts = name.trim().split(RegExp(r'\s+')).where((e) => e.isNotEmpty).toList();
    if (parts.isEmpty) return 'S';
    if (parts.length == 1) return parts.first[0].toUpperCase();
    return '${parts[0][0]}${parts[1][0]}'.toUpperCase();
  }

  Widget _buildInfoRow({
    required IconData icon,
    required String title,
    required String subtitle,
    Widget? trailing,
    VoidCallback? onTap,
  }) {
    final content = Padding(
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 13),
      child: Row(
        children: [
          Icon(icon, size: 19, color: AppColors.textMuted),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  title,
                  style: TextStyle(
                    fontSize: 13.5,
                    fontWeight: FontWeight.w600,
                    color: AppColors.textPrimary,
                  ),
                ),
                const SizedBox(height: 1),
                Text(
                  subtitle,
                  style: TextStyle(
                    fontSize: 12.5,
                    color: AppColors.textMuted,
                  ),
                ),
              ],
            ),
          ),
          if (trailing != null) ...[
            const SizedBox(width: 10),
            trailing,
          ],
        ],
      ),
    );

    if (onTap == null) return content;
    return Material(
      color: Colors.transparent,
      child: InkWell(onTap: onTap, child: content),
    );
  }

  Widget _buildStatCell({
    required String label,
    required String value,
    Color? valueColor,
  }) {
    final resolvedColor = valueColor ?? AppColors.textPrimary;
    return Expanded(
      child: Column(
        children: [
          Text(
            value,
            style: TextStyle(
              fontSize: 19,
              fontWeight: FontWeight.w800,
              color: resolvedColor,
              fontFeatures: AppTheme.tabularFigures,
            ),
          ),
          const SizedBox(height: 2),
          Text(
            label,
            textAlign: TextAlign.center,
            style: TextStyle(
              fontSize: 11.5,
              fontWeight: FontWeight.w600,
              color: AppColors.textSecondary,
            ),
          ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final authProvider = context.watch<AuthProvider>();
    final storeCount = context.select<StoreProvider, int>((p) => p.myStores.length);
    final activeOrderCount = context.select<OrderProvider, int>(
      (p) => p.orders.where((o) => !o.isCancelled).length,
    );
    final overdueCount = context.select<OrderProvider, int>((p) => p.overdueOrders.length);
    final user = authProvider.currentUser;
    final displayName = user?.name ?? 'Sales M21';

    return Scaffold(
      body: Column(
        children: [
          const EditorialPageHeader(
            title: 'Profil Sales',
            maxWidth: 600,
          ),
          Expanded(
            child: SingleChildScrollView(
              child: ResponsiveConstrainedBody(
                maxWidth: 600,
                padding: const EdgeInsets.fromLTRB(18, 6, 18, 28),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    SculptedCard(
                      radius: 24,
                      padding: const EdgeInsets.all(22),
                      child: Column(
                        children: [
                          Row(
                            children: [
                              Container(
                                width: 60,
                                height: 60,
                                padding: const EdgeInsets.all(3),
                                decoration: BoxDecoration(
                                  shape: BoxShape.circle,
                                  border: Border.all(color: AppColors.accent, width: 1.8),
                                ),
                                child: Container(
                                  decoration: BoxDecoration(
                                    color: AppColors.primaryButton,
                                    shape: BoxShape.circle,
                                  ),
                                  alignment: Alignment.center,
                                  child: Text(
                                    _initialsFor(displayName),
                                    style: const TextStyle(
                                      fontSize: 19,
                                      fontWeight: FontWeight.w800,
                                      color: Colors.white,
                                    ),
                                  ),
                                ),
                              ),
                              const SizedBox(width: 16),
                              Expanded(
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Text(
                                      displayName,
                                      style: TextStyle(
                                        fontSize: 17,
                                        fontWeight: FontWeight.w800,
                                        letterSpacing: -0.3,
                                        color: AppColors.textPrimary,
                                      ),
                                    ),
                                    const SizedBox(height: 6),
                                    StatusTag(
                                      label: '@${user?.username ?? "username"} (${user?.role.toUpperCase() ?? "SALES"})',
                                      icon: Icons.badge_outlined,
                                      foreground: AppColors.primary,
                                      background: AppColors.primarySurface,
                                    ),
                                  ],
                                ),
                              ),
                            ],
                          ),
                          const SizedBox(height: 16),
                          const Divider(),
                          const SizedBox(height: 12),
                          Row(
                            children: [
                              _buildStatCell(
                                label: 'Toko Binaan',
                                value: '$storeCount',
                                valueColor: AppColors.primary,
                              ),
                              _buildStatCell(
                                label: 'Pesanan Aktif',
                                value: '$activeOrderCount',
                                valueColor: AppColors.textPrimary,
                              ),
                              _buildStatCell(
                                label: 'Overdue',
                                value: '$overdueCount',
                                valueColor: overdueCount > 0 ? AppColors.danger : AppColors.success,
                              ),
                            ],
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(height: 16),

                    SculptedCard(
                      radius: 22,
                      child: Column(
                        children: [
                          _buildInfoRow(
                            icon: Icons.business_outlined,
                            title: 'Perusahaan',
                            subtitle: 'PT M21 Corporation',
                          ),
                          const Divider(indent: 72),
                          _buildInfoRow(
                            icon: Icons.verified_user_outlined,
                            title: 'Status Akun',
                            subtitle: 'Aktif & Terhubung',
                          ),
                          const Divider(indent: 48),
                          Builder(
                            builder: (ctx) {
                              ThemeProvider? themeProvider;
                              try {
                                themeProvider = ctx.watch<ThemeProvider>();
                              } catch (_) {
                                return const SizedBox.shrink();
                              }
                              final isDark = themeProvider.isDarkMode;
                              return _buildInfoRow(
                                icon: isDark ? Icons.dark_mode_outlined : Icons.light_mode_outlined,
                                title: 'Tema Tampilan',
                                subtitle: isDark ? 'Mode Gelap aktif' : 'Mode Terang aktif',
                                trailing: Switch(
                                  value: isDark,
                                  onChanged: (val) => themeProvider!.setDarkMode(val),
                                ),
                                onTap: () => themeProvider!.toggleTheme(),
                              );
                            },
                          ),
                          const Divider(indent: 48),
                          ValueListenableBuilder<String>(
                            valueListenable: ApiEndpoints.hostNotifier,
                            builder: (context, host, _) {
                              return _buildInfoRow(
                                icon: Icons.wifi_tethering_rounded,
                                title: 'Koneksi Server Backend',
                                subtitle: ApiEndpoints.connectionModeLabel,
                                trailing: Container(
                                  padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
                                  decoration: BoxDecoration(
                                    color: AppColors.primarySurface,
                                    borderRadius: BorderRadius.circular(10),
                                  ),
                                  child: Text(
                                    'Atur',
                                    style: TextStyle(
                                      color: AppColors.primary,
                                      fontSize: 12,
                                      fontWeight: FontWeight.w700,
                                    ),
                                  ),
                                ),
                                onTap: () => ServerConfigDialog.show(context),
                              );
                            },
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(height: 22),

                    ElevatedButton.icon(
                      style: ElevatedButton.styleFrom(
                        backgroundColor: AppColors.dangerSurface,
                        foregroundColor: AppColors.danger,
                        side: BorderSide(color: AppColors.danger.withValues(alpha: 0.25)),
                      ),
                      icon: const Icon(Icons.logout_rounded, size: 19),
                      label: const Text('Keluar dari Aplikasi'),
                      onPressed: () async {
                        try {
                          await context.read<TimelineProvider>().stopShiftOnLogout();
                        } catch (_) {}
                        if (!context.mounted) return;
                        context.read<VisitProvider>().clearActiveVisit();
                        context.read<OrderProvider>().reset();
                        context.read<StoreProvider>().reset();
                        try {
                          context.read<TimelineProvider>().reset();
                        } catch (_) {}
                        await authProvider.logout();
                        if (!context.mounted) return;
                        Navigator.of(context).popUntil((route) => route.isFirst);
                      },
                    ),
                  ],
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}
