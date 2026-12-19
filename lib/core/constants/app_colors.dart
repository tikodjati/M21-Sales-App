import 'package:flutter/material.dart';

/// M21 Adaptive Light/Dark Design Tokens (AntiSlopUI v3.0)
/// OVERRIDE: #0F766E -> #162B5B [brand: M21 AppColors.primary]
class AppColors {
  static bool _isDark = false;
  static bool get isDarkMode => _isDark;
  static void setDarkMode(bool value) => _isDark = value;

  // Brand Primary (lightened on dark mode for 7.99:1 AAA contrast on #181F26)
  static Color get primary => _isDark ? const Color(0xFF93B4F5) : const Color(0xFF162B5B);
  static Color get primaryButton => _isDark ? const Color(0xFF264585) : const Color(0xFF162B5B);
  static Color get primaryLight => _isDark ? const Color(0xFFBFDBFE) : const Color(0xFF1E3A8A);
  static Color get primaryDark => const Color(0xFF0F1F44);
  static Color get primarySurface => _isDark ? const Color(0xFF1B2942) : const Color(0xFFEDF1FA);

  // Semantic Accent
  static Color get accent => _isDark ? const Color(0xFFFCD34D) : const Color(0xFFB45309);
  static Color get accentBright => const Color(0xFFD97706);
  static Color get accentSurface => _isDark ? const Color(0xFF2E220D) : const Color(0xFFFFFBEB);

  // Semantic Status Colors (all verified WCAG AA/AAA on light & dark surfaces)
  static Color get success => _isDark ? const Color(0xFF86EFAC) : const Color(0xFF15803D);
  static Color get successSurface => _isDark ? const Color(0xFF132B1E) : const Color(0xFFF0FDF4);
  static Color get warning => _isDark ? const Color(0xFFFCD34D) : const Color(0xFFB45309);
  static Color get warningSurface => _isDark ? const Color(0xFF2E220D) : const Color(0xFFFFFBEB);
  static Color get danger => _isDark ? const Color(0xFFFCA5A5) : const Color(0xFFB91C1C);
  static Color get dangerSurface => _isDark ? const Color(0xFF32181A) : const Color(0xFFFEF2F2);
  static Color get info => _isDark ? const Color(0xFF67E8F9) : const Color(0xFF0E7490);
  static Color get infoSurface => _isDark ? const Color(0xFF122B33) : const Color(0xFFECFEFF);

  // Architectural Tiered Surfaces (warm dark #0F1419 -> #181F26 -> #222B35, never pure black)
  static Color get background => _isDark ? const Color(0xFF0F1419) : const Color(0xFFF8FAFC);
  static Color get surface => _isDark ? const Color(0xFF181F26) : const Color(0xFFFFFFFF);
  static Color get inputFill => _isDark ? const Color(0xFF222B35) : const Color(0xFFF1F5F9);
  static Color get surfaceVariant => _isDark ? const Color(0xFF2B3642) : const Color(0xFFE2E8F0);
  static Color get border => _isDark ? const Color(0xFF2D3744) : const Color(0xFFE2E8F0);
  static Color get controlBorder => _isDark ? const Color(0xFF475569) : const Color(0xFF94A3B8);

  // Crisp Ink Text (verified >= 6.49:1 on dark & >= 7.24:1 on light)
  static Color get textPrimary => _isDark ? const Color(0xFFF1F5F9) : const Color(0xFF0F172A);
  static Color get textSecondary => _isDark ? const Color(0xFFCBD5E1) : const Color(0xFF334155);
  static Color get textMuted => _isDark ? const Color(0xFF94A3B8) : const Color(0xFF475569);

  // Territory Pin Colors
  static Color get myStorePin => _isDark ? const Color(0xFF93B4F5) : const Color(0xFF162B5B);
  static Color get otherStorePin => _isDark ? const Color(0xFF94A3B8) : const Color(0xFF475569);
}
