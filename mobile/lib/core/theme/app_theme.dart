import 'package:flutter/material.dart';

/// Verified light palette from docs/design_tokens.md. Mobile component choices
/// not specified there are provisional until product screens are implemented.
abstract final class AppColors {
  static const brand = Color(0xFF315778);
  static const accent = Color(0xFFDD4728);
  static const primaryText = Color(0xFF0B2239);
  static const secondaryText = Color(0xFF4F6070);
  static const paper = Color(0xFFFBFCFD);
  static const white = Color(0xFFFFFFFF);
  static const mist = Color(0xFFE8F2F4);
  static const success = Color(0xFF3E8E6E);
  static const warning = Color(0xFFA8781C);
  static const error = Color(0xFFC0564F);
}

abstract final class AppTypography {
  static const arabicFamily = 'Tajawal';
  static const codeFamily = 'IBMPlexMono';
}

abstract final class AppTheme {
  static ThemeData get light {
    const scheme = ColorScheme.light(
      primary: AppColors.brand,
      onPrimary: AppColors.white,
      secondary: AppColors.accent,
      onSecondary: AppColors.white,
      surface: AppColors.white,
      onSurface: AppColors.primaryText,
      error: AppColors.error,
    );
    return ThemeData(
      useMaterial3: true,
      colorScheme: scheme,
      scaffoldBackgroundColor: AppColors.paper,
      fontFamily: AppTypography.arabicFamily,
      textTheme: const TextTheme(
        headlineMedium: TextStyle(
          fontFamily: AppTypography.arabicFamily,
          fontSize: 26,
          fontWeight: FontWeight.w800,
          color: AppColors.primaryText,
        ),
        bodyMedium: TextStyle(
          fontFamily: AppTypography.arabicFamily,
          fontSize: 14,
          fontWeight: FontWeight.w400,
          color: AppColors.primaryText,
        ),
      ),
      appBarTheme: const AppBarTheme(
        backgroundColor: AppColors.paper,
        foregroundColor: AppColors.primaryText,
        centerTitle: true,
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(
          minimumSize: const Size(0, 44),
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(12),
          ),
        ),
      ),
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: AppColors.white,
        border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
      ),
    );
  }
}
