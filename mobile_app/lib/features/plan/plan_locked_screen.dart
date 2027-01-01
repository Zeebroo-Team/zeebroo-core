import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../core/api/api_client.dart';
import '../../core/api/api_endpoints.dart';
import '../../core/app_config.dart';
import '../../core/auth/auth_state.dart';
import '../../core/business/business_state.dart';
import '../../core/plan/plan_state.dart';
import '../../core/theme/app_theme.dart';
import '../../core/widgets/app_button.dart';
import '../billing/screens/billing_screen.dart';
import '../business/screens/select_business_screen.dart';

/// Shown instead of Home while the server refuses the business: no plan yet,
/// trial over, or a subscription that isn't paid. Offers the free trial and
/// free plans; paid plans only where [AppConfig.inAppPayments] allows it.
class PlanLockedScreen extends StatefulWidget {
  const PlanLockedScreen({super.key});

  @override
  State<PlanLockedScreen> createState() => _PlanLockedScreenState();
}

class _PlanLockedScreenState extends State<PlanLockedScreen> with WidgetsBindingObserver {
  final _plan = PlanState.instance;
  bool _loading = true;
  Object? _busy; // 'trial' or the id of the package being chosen
  bool _awaitingCheckout = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _load();
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed && _awaitingCheckout) _tryAgain();
  }

  Future<void> _load() async {
    try {
      await _plan.load();
    } catch (e) {
      _error = apiErrorMessage(e);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  /// Goes back to Home; if the business is still locked the server says so
  /// and the router returns here.
  void _tryAgain() {
    _plan.reset();
    _plan.loadQuietly();
  }

  Future<void> _run(Object key, Future<void> Function() action) async {
    setState(() {
      _busy = key;
      _error = null;
    });
    try {
      await action();
    } catch (e) {
      if (mounted) setState(() => _error = apiErrorMessage(e));
    } finally {
      if (mounted) setState(() => _busy = null);
    }
  }

  Future<void> _startTrial() => _run('trial', () async {
    await ApiClient.instance.post(ApiEndpoints.planTrial, data: {'platform': 'mobile'});
    _tryAgain();
  });

  Future<void> _choose(Map package) => _run(package['id'] as Object, () async {
    final id = (package['id'] as num).toInt();
    final res = await ApiClient.instance.get(
      ApiEndpoints.planPreview(id),
      params: {'platform': 'mobile'},
      bypassCache: true,
    );
    final preview = res.data['data'] as Map;
    final lost = (preview['lost_features'] as List? ?? const [])
        .whereType<Map>()
        .map((f) => f['label'].toString())
        .toList();
    final seats = preview['seats'] as Map? ?? const {};
    if (lost.isNotEmpty || seats['needs_selection'] == true) {
      if (!mounted) return;
      final ok = await _confirm(package['name'].toString(), lost, seats);
      if (ok != true) return;
    }
    final changed = await ApiClient.instance.post(
      ApiEndpoints.planChange(id),
      data: {'platform': 'mobile', if (lost.isNotEmpty) 'confirm_text': 'CONFIRM'},
    );
    final url = (changed.data['data'] as Map)['checkout_url'] as String?;
    if (url == null) {
      _tryAgain();
      return;
    }
    final opened = await launchUrl(Uri.parse(url), mode: LaunchMode.externalApplication);
    if (!opened) throw 'Could not open the browser.';
    if (mounted) setState(() => _awaitingCheckout = true);
  });

  Future<bool?> _confirm(String name, List<String> lost, Map seats) => showDialog<bool>(
    context: context,
    builder: (ctx) => AlertDialog(
      title: Text('Move to $name?'),
      content: Text([
        if (lost.isNotEmpty)
          '$name does not include ${lost.join(', ')}. That data is hidden, not deleted, and comes back if you upgrade.',
        if (seats['needs_selection'] == true)
          'Only ${seats['limit']} users can stay active, including you. The longest-standing team members are kept.',
      ].join('\n\n')),
      actions: [
        TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
        FilledButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Continue')),
      ],
    ),
  );

  ({String title, String text}) _copy(bool hasOffer) => switch (_plan.lockCode) {
    'package_required' => (
      title: hasOffer ? 'Start your free trial' : 'Choose a plan to start',
      text: hasOffer
          ? 'Your account is ready. Start the free trial to begin selling.'
          : 'This business does not have a plan yet.',
    ),
    'trial_expired' => (
      title: 'Your free trial has ended',
      text: 'Your data is safe. Choose a plan to pick up where you left off.',
    ),
    'subscription_ended' => (
      title: 'Your subscription has ended',
      text: 'Your data is safe. Renew the subscription to continue.',
    ),
    _ => (
      title: 'Payment overdue',
      text: 'Your data is safe. Settle the subscription payment to continue.',
    ),
  };

  @override
  Widget build(BuildContext context) => Scaffold(
    backgroundColor: AppColors.surface,
    body: SafeArea(
      child: ListenableBuilder(
        listenable: _plan,
        builder: (context, _) => _loading
            ? const Center(child: CircularProgressIndicator())
            : Center(
                child: SingleChildScrollView(
                  padding: const EdgeInsets.all(24),
                  child: ConstrainedBox(
                    constraints: const BoxConstraints(maxWidth: 440),
                    child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: _content()),
                  ),
                ),
              ),
      ),
    ),
  );

  List<Widget> _content() {
    final info = _plan.info;
    final offer = info?['trial_offer'] as Map?;
    final canChange = info?['can_change'] == true;
    final packages = !canChange
        ? const <Map>[]
        : (info?['packages'] as List? ?? const [])
              .whereType<Map>()
              .where((p) => AppConfig.inAppPayments || _isFree(p))
              .toList();
    final copy = _copy(offer != null);
    final choosing = _plan.lockCode == 'package_required' || _plan.lockCode == 'trial_expired';

    return [
      Center(
        child: CircleAvatar(
          radius: 34,
          backgroundColor: AppColors.primaryLt,
          child: Icon(
            offer != null ? Icons.card_giftcard_rounded : Icons.lock_outline_rounded,
            size: 32,
            color: AppColors.primaryDk,
          ),
        ),
      ),
      const SizedBox(height: 20),
      Text(
        copy.title,
        textAlign: TextAlign.center,
        style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w800, color: AppColors.textDark),
      ),
      const SizedBox(height: 8),
      Text(
        copy.text,
        textAlign: TextAlign.center,
        style: const TextStyle(fontSize: 14.5, height: 1.45, color: AppColors.textMuted),
      ),
      const SizedBox(height: 24),
      if (_error != null) ...[
        Text(_error!, textAlign: TextAlign.center, style: const TextStyle(color: AppColors.error, fontSize: 13.5)),
        const SizedBox(height: 16),
      ],
      if (offer != null) ...[
        AppButton(
          label: 'Start free trial',
          loading: _busy == 'trial',
          onPressed: _busy == null ? _startTrial : null,
        ),
        const SizedBox(height: 8),
        Text(
          'Free for ${offer['days']} days. No card needed.',
          textAlign: TextAlign.center,
          style: const TextStyle(fontSize: 12.5, color: AppColors.textMuted),
        ),
        const SizedBox(height: 16),
      ],
      for (final p in packages) ...[_packageTile(p), const SizedBox(height: 10)],
      if (offer == null && packages.isEmpty && info != null) ...[
        Text(
          choosing && !canChange
              ? 'Ask the business owner to choose a plan.'
              : choosing
              ? 'Paid plans can\'t be chosen in this app. Once your Zeebroo account has a plan, tap Check again.'
              : 'The business owner can settle this from the Zeebroo account. Once it is done, tap Check again.',
          textAlign: TextAlign.center,
          style: const TextStyle(fontSize: 13.5, height: 1.45, color: AppColors.textMid),
        ),
        const SizedBox(height: 16),
      ],
      OutlinedButton(
        style: OutlinedButton.styleFrom(minimumSize: const Size.fromHeight(48)),
        onPressed: _busy == null ? _tryAgain : null,
        child: const Text('Check again'),
      ),
      const SizedBox(height: 12),
      Wrap(
        alignment: WrapAlignment.center,
        children: [
          TextButton(onPressed: () => _push(const BillingScreen()), child: const Text('Billing')),
          TextButton(onPressed: () => _push(const SelectBusinessScreen()), child: const Text('Switch business')),
          TextButton(
            onPressed: () => context.read<AuthState>().logout(),
            child: const Text('Sign out'),
          ),
        ],
      ),
      if (context.watch<BusinessState>().businessName case final name?)
        Text(name, textAlign: TextAlign.center, style: const TextStyle(fontSize: 12.5, color: AppColors.textHint)),
    ];
  }

  void _push(Widget screen) => Navigator.of(context).push(MaterialPageRoute(builder: (_) => screen));

  static bool _isFree(Map p) => p['is_free'] == true || ((p['effective_price'] as num?) ?? 0) <= 0;

  Widget _packageTile(Map p) => OutlinedButton(
    style: OutlinedButton.styleFrom(
      padding: const EdgeInsets.all(16),
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
    ),
    onPressed: _busy == null ? () => _choose(p) : null,
    child: Row(
      children: [
        Expanded(
          child: Text(
            p['name'].toString(),
            style: const TextStyle(fontWeight: FontWeight.w700, color: AppColors.textDark),
          ),
        ),
        _busy == p['id']
            ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2))
            : Text(_isFree(p) ? 'Free' : '${p['currency_symbol']}${p['effective_price']}/mo'),
      ],
    ),
  );
}
