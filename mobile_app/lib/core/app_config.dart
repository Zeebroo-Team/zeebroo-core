import 'package:flutter/foundation.dart';

/// Build-time switches. Release builds (`flutter build appbundle`) are the store builds.
class AppConfig {
  AppConfig._();

  /// Whether the Billing screen may open the website (Stripe) checkout - "Pay", "Pay Now" and
  /// "Keep subscription" (undo a cancellation).
  ///
  /// Google Play's payments policy doesn't let an app send users to an outside payment for the
  /// app's own subscription, so store (release) builds hide those buttons: subscribers still see
  /// their plan, payment history and receipts, and can cancel, but pay on the website.
  /// Debug runs keep them. Override with `--dart-define=IN_APP_PAYMENTS=true|false`.
  static const bool inAppPayments = bool.fromEnvironment(
    'IN_APP_PAYMENTS',
    defaultValue: !kReleaseMode,
  );

  /// Public privacy policy (also set in Play Console > App content > Privacy policy).
  static const String privacyPolicyUrl = 'https://platform.zeebroo.com/privacy-policy';
}
