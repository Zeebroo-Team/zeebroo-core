import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

import '../app_config.dart';
import '../theme/app_theme.dart';

/// Opens the privacy policy in the browser. Google Play requires the policy to be reachable
/// from inside the app as well as from the store listing.
Future<void> openPrivacyPolicy(BuildContext context) async {
  final messenger = ScaffoldMessenger.of(context);
  var opened = false;
  try {
    opened = await launchUrl(
      Uri.parse(AppConfig.privacyPolicyUrl),
      mode: LaunchMode.externalApplication,
    );
  } catch (_) {
    opened = false;
  }
  if (!opened) {
    messenger.showSnackBar(
      const SnackBar(
        content: Text(
          'Could not open the browser. Read the policy at ${AppConfig.privacyPolicyUrl}',
        ),
      ),
    );
  }
}

/// "By creating an account, you agree to our Privacy Policy." Shown on the last sign-up step.
class PrivacyPolicyNotice extends StatelessWidget {
  const PrivacyPolicyNotice({super.key});

  @override
  Widget build(BuildContext context) => Wrap(
    crossAxisAlignment: WrapCrossAlignment.center,
    children: [
      const Text(
        'By creating an account, you agree to our ',
        style: TextStyle(fontSize: 12.5, color: AppColors.textMuted),
      ),
      InkWell(
        onTap: () => openPrivacyPolicy(context),
        child: const Padding(
          padding: EdgeInsets.symmetric(vertical: 6),
          child: Text(
            'Privacy Policy',
            style: TextStyle(
              fontSize: 12.5,
              fontWeight: FontWeight.w700,
              color: AppColors.primaryDk,
              decoration: TextDecoration.underline,
            ),
          ),
        ),
      ),
      const Text(
        '.',
        style: TextStyle(fontSize: 12.5, color: AppColors.textMuted),
      ),
    ],
  );
}
