import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import 'core/constants/api_endpoints.dart';
import 'core/constants/app_colors.dart';
import 'core/network/api_client.dart';
import 'core/theme/app_theme.dart';
import 'providers/auth_provider.dart';
import 'providers/order_provider.dart';
import 'providers/store_provider.dart';
import 'providers/theme_provider.dart';
import 'providers/timeline_provider.dart';
import 'providers/visit_provider.dart';
import 'ui/screens/auth/login_screen.dart';
import 'ui/screens/home/admin_home_screen.dart';
import 'ui/screens/home/sales_home_screen.dart';

void main() async {
  WidgetsFlutterBinding.ensureInitialized();
  await ApiEndpoints.autoDetectHost();
  final apiClient = ApiClient();
  final themeProvider = ThemeProvider();
  await themeProvider.loadSavedTheme();

  runApp(
    MultiProvider(
      providers: [
        ChangeNotifierProvider.value(value: themeProvider),
        ChangeNotifierProvider(create: (_) => AuthProvider(apiClient)),
        ChangeNotifierProvider(create: (_) => StoreProvider(apiClient)),
        ChangeNotifierProvider(create: (_) => VisitProvider(apiClient)),
        ChangeNotifierProvider(create: (_) => OrderProvider(apiClient)),
        ChangeNotifierProvider(create: (_) => TimelineProvider(apiClient)),
      ],
      child: const M21SalesApp(),
    ),
  );
}

class M21SalesApp extends StatefulWidget {
  const M21SalesApp({super.key});

  @override
  State<M21SalesApp> createState() => _M21SalesAppState();
}

class _M21SalesAppState extends State<M21SalesApp> with WidgetsBindingObserver {
  final GlobalKey<NavigatorState> _navigatorKey = GlobalKey<NavigatorState>();

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      final authProvider = context.read<AuthProvider>();
      authProvider.setForcedLogoutCallback(() {
        if (!mounted) return;
        context.read<VisitProvider>().clearActiveVisit();
        context.read<OrderProvider>().reset();
        context.read<StoreProvider>().reset();
        context.read<TimelineProvider>().reset();
        _navigatorKey.currentState?.popUntil((route) => route.isFirst);
      });
      authProvider.checkAuthStatus();
    });
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    // Saat sales pindah ke aplikasi lain (mis. WhatsApp) dan kembali lagi,
    // sesi & linimasa tetap berjalan tanpa auto-logout.
    if (state == AppLifecycleState.resumed && mounted) {
      final auth = context.read<AuthProvider>();
      if (auth.isAuthenticated && auth.currentUser?.isAdmin != true) {
        context.read<TimelineProvider>().onAppResumed();
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final themeProvider = context.watch<ThemeProvider>();
    AppColors.setDarkMode(themeProvider.isDarkMode);

    return MaterialApp(
      navigatorKey: _navigatorKey,
      title: 'M21 Sales App',
      debugShowCheckedModeBanner: false,
      theme: AppTheme.lightTheme,
      darkTheme: AppTheme.darkTheme,
      themeMode: themeProvider.themeMode,
      builder: (context, child) {
        return KeyedSubtree(
          key: ValueKey<bool>(themeProvider.isDarkMode),
          child: child ?? const SizedBox.shrink(),
        );
      },
      home: Consumer<AuthProvider>(
        builder: (context, auth, _) {
          if (auth.isInitializing) {
            return const Scaffold(
              body: Center(child: CircularProgressIndicator()),
            );
          }

          if (auth.isAuthenticated) {
            if (auth.currentUser?.isAdmin == true) {
              return const AdminHomeScreen();
            }
            return const SalesHomeScreen();
          }

          return const LoginScreen();
        },
      ),
    );
  }
}
