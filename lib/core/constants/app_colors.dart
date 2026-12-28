import 'package:flutter/material.dart';

/// M21 Adaptive Light/Dark Design Tokens
/// Brand primary: #162B5B (PT M21 Corporation)
class AppColors {
  static bool _isDark = false;
  static bool get isDarkMode => _isDark;
  static void setDarkMode(bool value) => _isDark = value;

  // Brand Primary
  static Color get primary => _isDark ? const Color(0xFF8AB4F8) : const Color(0xFF162B5B);
  static Color get primaryButton => _isDark ? const Color(0xFF214585) : const Color(0xFF162B5B);
  static Color get primaryLight => _isDark ? const Color(0xFFBFDBFE) : const Color(0xFF1E3A8A);
  static Color get primaryDark => const Color(0xFF0F1F44);
  static Color get primarySurface => _isDark ? const Color(0xFF1A2639) : const Color(0xFFEDF2FA);

  // Semantic Accent
  static Color get accent => _isDark ? const Color(0xFFF5B74F) : const Color(0xFFB45309);
  static Color get accentBright => const Color(0xFFD97706);
  static Color get accentSurface => _isDark ? const Color(0xFF231C11) : const Color(0xFFFFFBEB);

  // Semantic Status Colors (verified WCAG AA/AAA on light & dark surfaces)
  static Color get success => _isDark ? const Color(0xFF4ADE80) : const Color(0xFF15803D);
  static Color get successSurface => _isDark ? const Color(0xFF11261C) : const Color(0xFFECFDF5);
  static Color get warning => _isDark ? const Color(0xFFF5B74F) : const Color(0xFFB45309);
  static Color get warningSurface => _isDark ? const Color(0xFF231C11) : const Color(0xFFFFFBEB);
  static Color get danger => _isDark ? const Color(0xFFF87171) : const Color(0xFFB91C1C);
  static Color get dangerSurface => _isDark ? const Color(0xFF2A1518) : const Color(0xFFFEF2F2);
  static Color get info => _isDark ? const Color(0xFF67E8F9) : const Color(0xFF0E7490);
  static Color get infoSurface => _isDark ? const Color(0xFF12262E) : const Color(0xFFECFEFF);

  // Tiered Neutral Surfaces (calm canvas -> crisp elevated card)
  static Color get background => _isDark ? const Color(0xFF0D1117) : const Color(0xFFF3F5F8);
  static Color get surface => _isDark ? const Color(0xFF161B22) : const Color(0xFFFFFFFF);
  static Color get inputFill => _isDark ? const Color(0xFF1E2530) : const Color(0xFFEDF1F6);
  static Color get surfaceVariant => _isDark ? const Color(0xFF262F3D) : const Color(0xFFE2E8F0);
  static Color get border => _isDark ? const Color(0xFF262E3A) : const Color(0xFFE2E8F0);
  static Color get controlBorder => _isDark ? const Color(0xFF3E4A5C) : const Color(0xFFCBD5E1);

  // Crisp Ink Text
  static Color get textPrimary => _isDark ? const Color(0xFFF1F5F9) : const Color(0xFF0F172A);
  static Color get textSecondary => _isDark ? const Color(0xFFCBD5E1) : const Color(0xFF334155);
  static Color get textMuted => _isDark ? const Color(0xFF8B98A8) : const Color(0xFF526071);

  // Territory Pin Colors
  static Color get myStorePin => _isDark ? const Color(0xFF8AB4F8) : const Color(0xFF162B5B);
  static Color get otherStorePin => _isDark ? const Color(0xFF8B98A8) : const Color(0xFF526071);
}
