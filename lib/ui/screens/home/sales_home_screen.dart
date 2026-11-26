import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../../core/constants/api_endpoints.dart';
import '../../../core/constants/app_colors.dart';
import '../../../providers/auth_provider.dart';
import '../../../providers/order_provider.dart';
import '../../../providers/store_provider.dart';
import '../../../providers/visit_provider.dart';
import '../../widgets/server_config_dialog.dart';
import '../orders/order_list_screen.dart';
import '../stores/store_list_screen.dart';

class SalesHomeScreen extends StatefulWidget {
  const SalesHomeScreen({super.key});

  @override
  State<SalesHomeScreen> createState() => _SalesHomeScreenState();
}

class _SalesHomeScreenState extends State<SalesHomeScreen> {
  int _currentIndex = 0;

  final List<Widget> _screens = [
    const StoreListScreen(),
    const OrderListScreen(),
    const _SalesProfileTab(),
  ];

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: _screens[_currentIndex],
      bottomNavigationBar: BottomNavigationBar(
        currentIndex: _currentIndex,
        selectedItemColor: AppColors.primary,
        unselectedItemColor: AppColors.textMuted,
        onTap: (index) => setState(() => _currentIndex = index),
        items: const [
          BottomNavigationBarItem(
            icon: Icon(Icons.storefront),
            label: 'Toko & Teritori',
          ),
          BottomNavigationBarItem(
            icon: Icon(Icons.receipt_long),
            label: 'Pesanan',
          ),
          BottomNavigationBarItem(
            icon: Icon(Icons.person),
            label: 'Profil',
          ),
        ],
      ),
    );
  }
}

class _SalesProfileTab extends StatelessWidget {
  const _SalesProfileTab();

  @override
  Widget build(BuildContext context) {
    final authProvider = context.watch<AuthProvider>();
    final user = authProvider.currentUser;

    return Scaffold(
      appBar: AppBar(title: const Text('Profil Sales')),
      body: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          children: [
            const CircleAvatar(
              radius: 40,
              backgroundColor: AppColors.primary,
              child: Icon(Icons.person, size: 48, color: Colors.white),
            ),
            const SizedBox(height: 16),
            Text(
              user?.name ?? 'Nama Sales',
              style: const TextStyle(fontSize: 20, fontWeight: FontWeight.bold),
            ),
            Text(
              '@${user?.username ?? "username"} • Role: ${user?.role.toUpperCase() ?? "SALES"}',
              style: const TextStyle(color: AppColors.textSecondary, fontSize: 13),
            ),
            const SizedBox(height: 32),

            Card(
              child: Column(
                children: [
                  ListTile(
                    leading: const Icon(Icons.badge_outlined, color: AppColors.primary),
                    title: const Text('Identitas Akun'),
                    subtitle: Text(user?.name ?? '-'),
                  ),
                  const Divider(height: 1),
                  ListTile(
                    leading: const Icon(Icons.business_outlined, color: AppColors.primary),
                    title: const Text('Entitas'),
                    subtitle: const Text('PT M21 Corporation'),
                  ),
                  const Divider(height: 1),
                  ListTile(
                    leading: const Icon(Icons.security, color: AppColors.primary),
                    title: const Text('Sistem Keamanan'),
                    subtitle: const Text('Token Sanctum RBAC Aktif'),
                  ),
                  const Divider(height: 1),
                  ValueListenableBuilder<String>(
                    valueListenable: ApiEndpoints.hostNotifier,
                    builder: (context, host, _) {
                      return ListTile(
                        leading: const Icon(Icons.wifi_tethering, color: AppColors.primary),
                        title: const Text('Koneksi Server Backend'),
                        subtitle: Text(ApiEndpoints.connectionModeLabel),
                        trailing: const Text(
                          'Atur',
                          style: TextStyle(
                            color: AppColors.primary,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                        onTap: () => ServerConfigDialog.show(context),
                      );
                    },
                  ),
                ],
              ),
            ),
            const Spacer(),

            ElevatedButton.icon(
              style: ElevatedButton.styleFrom(
                backgroundColor: AppColors.danger,
                minimumSize: const Size.fromHeight(50),
              ),
              icon: const Icon(Icons.logout),
              label: const Text('Keluar dari Aplikasi'),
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
      ),
    );
  }
}
