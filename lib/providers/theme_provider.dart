import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';
import '../core/constants/app_colors.dart';

class ThemeProvider extends ChangeNotifier {
  static const String _prefKey = 'm21_theme_mode';

  ThemeMode _themeMode = ThemeMode.light;

  ThemeProvider({ThemeMode initialMode = ThemeMode.light}) : _themeMode = initialMode {
    AppColors.setDarkMode(_themeMode == ThemeMode.dark);
  }

  ThemeMode get themeMode => _themeMode;
  bool get isDarkMode => _themeMode == ThemeMode.dark;

  Future<void> loadSavedTheme() async {
    try {
      final prefs = await SharedPreferences.getInstance();
      final saved = prefs.getString(_prefKey);
      if (saved == 'dark' || saved == 'light') {
        final next = saved == 'dark' ? ThemeMode.dark : ThemeMode.light;
        if (next != _themeMode) {
          _themeMode = next;
          AppColors.setDarkMode(isDarkMode);
          notifyListeners();
        }
      }
    } catch (_) {
      // Tetap gunakan tema default bila SharedPreferences belum tersedia.
    }
  }

  Future<void> setDarkMode(bool dark) async {
    final next = dark ? ThemeMode.dark : ThemeMode.light;
    if (next == _themeMode) return;
    _themeMode = next;
    AppColors.setDarkMode(isDarkMode);
    notifyListeners();
    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString(_prefKey, dark ? 'dark' : 'light');
    } catch (_) {}
  }

  Future<void> toggleTheme() => setDarkMode(!isDarkMode);
}
