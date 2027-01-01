import 'package:flutter/foundation.dart';

import '../api/api_cache.dart';
import '../api/api_client.dart';
import '../api/api_endpoints.dart';

/// Whether the current business may be used, and how much of its free trial is
/// left. The server answers 402 with one of [lockCodes] when it may not;
/// [ApiClient] reports that here and the router then shows the plan screen.
class PlanState extends ChangeNotifier {
  PlanState._();
  static final PlanState instance = PlanState._();

  static const lockCodes = {
    'package_required',
    'trial_expired',
    'subscription_payment_overdue',
    'subscription_ended',
  };

  String? _lockCode;
  Map<String, dynamic>? _info;
  int _generation = 0;

  String? get lockCode => _lockCode;
  bool get isLocked => _lockCode != null;

  /// `GET auth/plan` for the current business, null until loaded.
  Map<String, dynamic>? get info => _info;

  /// Days left on a running trial, null when the business isn't on one.
  int? get trialDaysLeft {
    final trial = _info?['trial'];
    if (trial is! Map || trial['active'] != true || trial['expired'] == true) return null;
    return (trial['days_left'] as num?)?.toInt();
  }

  /// A request for the current business was refused with [code].
  void reportLocked(String code) {
    if (_lockCode == code || !lockCodes.contains(code)) return;
    _lockCode = code;
    // Saved answers would keep a locked business looking usable.
    ApiCache.instance.invalidateAll();
    notifyListeners();
  }

  /// Another business, sign-out, or trying again after a plan change.
  /// [notify] false: the caller notifies the router itself.
  void reset({bool notify = true}) {
    _generation++;
    _lockCode = null;
    _info = null;
    if (notify) notifyListeners();
  }

  Future<void> load() async {
    final generation = _generation;
    final res = await ApiClient.instance.get(
      ApiEndpoints.plan,
      params: {'platform': 'mobile'},
      bypassCache: true,
    );
    final data = res.data is Map ? res.data['data'] : null;
    if (generation != _generation || data is! Map) return;
    _info = Map<String, dynamic>.from(data);
    notifyListeners();
  }

  /// [load] for places where the plan is only extra information.
  Future<void> loadQuietly() async {
    try {
      await load();
    } catch (_) {
      // Offline, or an older server: the trial bar just stays hidden.
    }
  }
}
