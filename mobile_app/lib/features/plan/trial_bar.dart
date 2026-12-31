import 'package:flutter/material.dart';

import '../../core/plan/plan_state.dart';
import '../../core/theme/app_theme.dart';

/// "Free trial - 6 days left" strip on Home. Hidden when not on a trial.
class TrialBar extends StatelessWidget {
  const TrialBar({super.key});

  static String label(int days) => days <= 0
      ? 'Free trial - last day'
      : 'Free trial - $days ${days == 1 ? 'day' : 'days'} left';

  @override
  Widget build(BuildContext context) => ListenableBuilder(
    listenable: PlanState.instance,
    builder: (context, _) {
      final days = PlanState.instance.trialDaysLeft;
      if (days == null) return const SizedBox.shrink();
      final color = days <= 1 ? AppColors.warning : AppColors.success;
      return Container(
        width: double.infinity,
        color: color.withValues(alpha: .12),
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 9),
        child: Row(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            Icon(Icons.card_giftcard_rounded, size: 16, color: color),
            const SizedBox(width: 8),
            Flexible(
              child: Text(
                label(days),
                style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w700, color: AppColors.textDark),
              ),
            ),
          ],
        ),
      );
    },
  );
}
