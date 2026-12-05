# Flutter Native Mobile Implementation Guide (`NAV-30`–`NAV-33`)

## 1. Pre-Implementation Inspection & Companion Scope

1. Inspect `pubspec.yaml` and the installed Flutter SDK version before adding packages or writing APIs.
2. Enforce **`DES-10` Companion Boundaries**:
   - **Included**: `Home` (`NAV-30`), `Tasks` (`NAV-31`), `Documents` (`NAV-32`), `More` (`NAV-33`), fieldwork checklists/notes, CAR verification assessments, corrective action responses, camera edge-detection scan/crop uploads, role-scoped physical-original presentation and verification, and persisted notifications.
   - **Excluded (Web-Only)**: Audit Plan publication, Closed-Door Caucus consolidation, Official CAR Closure recording, and Super Admin User/System Settings. Provide a clear `Open Full Web Workspace` action inside `More` (`SCR-129`).

---

## 2. Semantic Design Tokens & Accessible Material 3 Theme

```dart
import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';

@immutable
class CompliTrackTokens extends ThemeExtension<CompliTrackTokens> {
  const CompliTrackTokens({
    required this.bg,
    required this.surface,
    required this.surfaceSecondary,
    required this.surfaceElevated,
    required this.textPrimary,
    required this.textSecondary,
    required this.textMuted,
    required this.borderSubtle,
    required this.borderStrong,
    required this.borderControl,
    required this.accent,
    required this.accentFg,
    required this.accentSubtle,
    required this.success,
    required this.successSubtle,
    required this.warning,
    required this.warningSubtle,
    required this.error,
    required this.errorSubtle,
    required this.info,
    required this.infoSubtle,
  });

  final Color bg;
  final Color surface;
  final Color surfaceSecondary;
  final Color surfaceElevated;
  final Color textPrimary;
  final Color textSecondary;
  final Color textMuted;
  final Color borderSubtle;
  final Color borderStrong;
  final Color borderControl;
  final Color accent;
  final Color accentFg;
  final Color accentSubtle;
  final Color success;
  final Color successSubtle;
  final Color warning;
  final Color warningSubtle;
  final Color error;
  final Color errorSubtle;
  final Color info;
  final Color infoSubtle;

  static const light = CompliTrackTokens(
    bg: Color(0xFFF8FAFC),
    surface: Color(0xFFFFFFFF),
    surfaceSecondary: Color(0xFFF1F5F9),
    surfaceElevated: Color(0xFFFFFFFF),
    textPrimary: Color(0xFF0F172A),
    textSecondary: Color(0xFF334155),
    textMuted: Color(0xFF526071),
    borderSubtle: Color(0xFFE2E8F0),
    borderStrong: Color(0xFFCBD5E1),
    borderControl: Color(0xFF64748B),
    accent: Color(0xFF1B4965), // Provisional USTP institutional accent
    accentFg: Color(0xFFFFFFFF),
    accentSubtle: Color(0xFFEBF3F9),
    success: Color(0xFF15693B),
    successSubtle: Color(0xFFECFDF3),
    warning: Color(0xFF92400E),
    warningSubtle: Color(0xFFFFFBEB),
    error: Color(0xFFB91C1C),
    errorSubtle: Color(0xFFFEF2F2),
    info: Color(0xFF1D4ED8),
    infoSubtle: Color(0xFFEFF6FF),
  );

  static const dark = CompliTrackTokens(
    bg: Color(0xFF0F141A),
    surface: Color(0xFF161D26),
    surfaceSecondary: Color(0xFF1E2733),
    surfaceElevated: Color(0xFF232E3C),
    textPrimary: Color(0xFFF1F5F9),
    textSecondary: Color(0xFFCBD5E1),
    textMuted: Color(0xFF94A3B8),
    borderSubtle: Color(0xFF273342),
    borderStrong: Color(0xFF3B4B5E),
    borderControl: Color(0xFF7C8FA6),
    accent: Color(0xFF6BB5E0),
    accentFg: Color(0xFF091520),
    accentSubtle: Color(0xFF172C3D),
    success: Color(0xFF4ADE80),
    successSubtle: Color(0xFF102A1E),
    warning: Color(0xFFFBBF24),
    warningSubtle: Color(0xFF2E2009),
    error: Color(0xFFF87171),
    errorSubtle: Color(0xFF321518),
    info: Color(0xFF60A5FA),
    infoSubtle: Color(0xFF15253E),
  );

  @override
  CompliTrackTokens copyWith({
    Color? bg,
    Color? surface,
    Color? surfaceSecondary,
    Color? surfaceElevated,
    Color? textPrimary,
    Color? textSecondary,
    Color? textMuted,
    Color? borderSubtle,
    Color? borderStrong,
    Color? borderControl,
    Color? accent,
    Color? accentFg,
    Color? accentSubtle,
    Color? success,
    Color? successSubtle,
    Color? warning,
    Color? warningSubtle,
    Color? error,
    Color? errorSubtle,
    Color? info,
    Color? infoSubtle,
  }) => CompliTrackTokens(
    bg: bg ?? this.bg,
    surface: surface ?? this.surface,
    surfaceSecondary: surfaceSecondary ?? this.surfaceSecondary,
    surfaceElevated: surfaceElevated ?? this.surfaceElevated,
    textPrimary: textPrimary ?? this.textPrimary,
    textSecondary: textSecondary ?? this.textSecondary,
    textMuted: textMuted ?? this.textMuted,
    borderSubtle: borderSubtle ?? this.borderSubtle,
    borderStrong: borderStrong ?? this.borderStrong,
    borderControl: borderControl ?? this.borderControl,
    accent: accent ?? this.accent,
    accentFg: accentFg ?? this.accentFg,
    accentSubtle: accentSubtle ?? this.accentSubtle,
    success: success ?? this.success,
    successSubtle: successSubtle ?? this.successSubtle,
    warning: warning ?? this.warning,
    warningSubtle: warningSubtle ?? this.warningSubtle,
    error: error ?? this.error,
    errorSubtle: errorSubtle ?? this.errorSubtle,
    info: info ?? this.info,
    infoSubtle: infoSubtle ?? this.infoSubtle,
  );

  @override
  CompliTrackTokens lerp(ThemeExtension<CompliTrackTokens>? other, double t) {
    if (other is! CompliTrackTokens) return this;
    return CompliTrackTokens(
      bg: Color.lerp(bg, other.bg, t)!,
      surface: Color.lerp(surface, other.surface, t)!,
      surfaceSecondary: Color.lerp(surfaceSecondary, other.surfaceSecondary, t)!,
      surfaceElevated: Color.lerp(surfaceElevated, other.surfaceElevated, t)!,
      textPrimary: Color.lerp(textPrimary, other.textPrimary, t)!,
      textSecondary: Color.lerp(textSecondary, other.textSecondary, t)!,
      textMuted: Color.lerp(textMuted, other.textMuted, t)!,
      borderSubtle: Color.lerp(borderSubtle, other.borderSubtle, t)!,
      borderStrong: Color.lerp(borderStrong, other.borderStrong, t)!,
      borderControl: Color.lerp(borderControl, other.borderControl, t)!,
      accent: Color.lerp(accent, other.accent, t)!,
      accentFg: Color.lerp(accentFg, other.accentFg, t)!,
      accentSubtle: Color.lerp(accentSubtle, other.accentSubtle, t)!,
      success: Color.lerp(success, other.success, t)!,
      successSubtle: Color.lerp(successSubtle, other.successSubtle, t)!,
      warning: Color.lerp(warning, other.warning, t)!,
      warningSubtle: Color.lerp(warningSubtle, other.warningSubtle, t)!,
      error: Color.lerp(error, other.error, t)!,
      errorSubtle: Color.lerp(errorSubtle, other.errorSubtle, t)!,
      info: Color.lerp(info, other.info, t)!,
      infoSubtle: Color.lerp(infoSubtle, other.infoSubtle, t)!,
    );
  }
}

class AppSpacing {
  static const double xs = 4;
  static const double sm = 8;
  static const double md = 16;
  static const double lg = 24;
  static const double xl = 32;
  static const double minTouchTarget = 48;
}

ThemeData buildCompliTrackTheme(Brightness brightness) {
  final isDark = brightness == Brightness.dark;
  final t = isDark ? CompliTrackTokens.dark : CompliTrackTokens.light;

  final colorScheme = ColorScheme(
    brightness: brightness,
    primary: t.accent,
    onPrimary: t.accentFg,
    primaryContainer: t.accentSubtle,
    onPrimaryContainer: t.accent,
    secondary: t.info,
    onSecondary: isDark ? const Color(0xFF091933) : Colors.white,
    secondaryContainer: t.infoSubtle,
    onSecondaryContainer: t.info,
    error: t.error,
    onError: isDark ? const Color(0xFF2B090C) : Colors.white,
    errorContainer: t.errorSubtle,
    onErrorContainer: t.error,
    surface: t.surface,
    onSurface: t.textPrimary,
    onSurfaceVariant: t.textSecondary,
    surfaceContainerLow: t.bg,
    surfaceContainer: t.surfaceSecondary,
    surfaceContainerHigh: t.surfaceElevated,
    outline: t.borderControl,
    outlineVariant: t.borderSubtle,
  );

  final baseText = GoogleFonts.interTextTheme(ThemeData(brightness: brightness).textTheme);

  return ThemeData(
    useMaterial3: true,
    colorScheme: colorScheme,
    scaffoldBackgroundColor: t.bg,
    extensions: [t],
    textTheme: baseText.copyWith(
      bodyLarge: baseText.bodyLarge?.copyWith(fontSize: 16, height: 1.5, color: t.textPrimary),
      bodyMedium: baseText.bodyMedium?.copyWith(fontSize: 14, height: 1.43, color: t.textSecondary),
      titleMedium: baseText.titleMedium?.copyWith(fontSize: 18, fontWeight: FontWeight.w600, color: t.textPrimary),
      headlineSmall: baseText.headlineSmall?.copyWith(fontSize: 24, fontWeight: FontWeight.w600, color: t.textPrimary),
    ),
    inputDecorationTheme: InputDecorationTheme(
      filled: true,
      fillColor: t.surface,
      contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 14),
      border: OutlineInputBorder(
        borderRadius: BorderRadius.circular(8),
        borderSide: BorderSide(color: t.borderControl, width: 1.2),
      ),
      enabledBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(8),
        borderSide: BorderSide(color: t.borderControl, width: 1.2),
      ),
      focusedBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(8),
        borderSide: BorderSide(color: t.accent, width: 2),
      ),
    ),
    filledButtonTheme: FilledButtonThemeData(
      style: FilledButton.styleFrom(
        minimumSize: const Size(AppSpacing.minTouchTarget, AppSpacing.minTouchTarget),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(8)),
        textStyle: const TextStyle(fontSize: 16, fontWeight: FontWeight.w500),
      ),
    ),
    iconButtonTheme: IconButtonThemeData(
      style: IconButton.styleFrom(
        minimumSize: const Size(AppSpacing.minTouchTarget, AppSpacing.minTouchTarget),
      ),
    ),
  );
}
```

---

## 3. Navigation Shell, Connectivity & Evidence Capture Rules

1. **4-Tab Bottom Navigation (`NAV-30`–`NAV-33`)**:
   - Use Material 3 `NavigationBar` (`height: 80`) with persistent text labels (`Home`, `Tasks`, `Documents`, `More`) and `LucideIcons` (`layoutDashboard`, `listChecks`, `folderOpen`, `menu`). Never hide tab labels.
2. **Connectivity & Reauthorization Banner**:
   - Render a persistent top banner inside `SafeArea` whenever offline or reconnecting:
     - `Offline — Encrypted App-Private Draft Mode`: Show this only if authorized encrypted temporary storage is implemented; otherwise show offline/unavailable. Never queue restricted scans or sync before authorization is revalidated (`NAV-32`).
     - `Session Revalidation Required`: Prompts re-authentication on reconnect before uploading queued drafts (`VER-02`).
3. **Dual-Role Task Cards (`AUDD-01`)**:
   - Every task card on `Home` and `Tasks` displays an explicit role pill (`Auditor`, `Auditee` or `Process Owner` using dedicated role-context aliases and explicit labels), unit/DPM code, exact due date (`Dec 01, 2026`), and a minimum `48dp` interactive hit area.
4. **Evidence Capture & Physical-Original Option (`SCR-127`, `SCR-128`)**:
   - Bind camera edge-detection scan/crop directly to an active evidence request or CAR task (never an unattached gallery dump).
   - Provide an equally accessible **`Physical original available/presented`** action for Auditees and distinct **`Confirm Physical Original Verified On Site`** action only for authorized Auditors/verifiers so restricted or wet-signed originals are never forcibly photographed (`QMS-19`).
5. **Sign-Out & Revocation Cache Wipe (`SCR-130`, `UM-220`)**:
   - On sign-out clear protected app-private drafts, thumbnails and auth tokens. On received session/account revocation clear affected session data; on grant revocation purge affected scope only and retain unrelated authorized work. A disconnected device cannot receive immediate revocation; revalidate before reconnect access or upload. Do not claim forensic erasure.

## 4. Implementation verification

The sample ThemeExtension now implements copyWith and interpolation for its declared fields. It remains an illustrative subset, not full generated token parity: extend with missing focus, foreground/status, chart, role, interaction and spacing tokens before production; use the canonical design token reference. Inspect SDK APIs, bundle fonts for offline usage, test theme mode/system changes and keyboard focus. Verify actual touch sizes, text scaling, document scanning quality, authorization and cache cleanup on real devices. Do not claim the sample compiles until tested with the installed SDK.
