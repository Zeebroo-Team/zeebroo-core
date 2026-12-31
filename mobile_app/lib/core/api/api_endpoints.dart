import 'package:flutter/foundation.dart';

/// All API endpoint paths.
///
/// Debug / profile runs (default):  http://localhost:8000/api
/// Release builds (default):        https://platform.zeebroo.com/api  (the Play Store build)
/// Override either with:           `--dart-define=BASE_URL=https://...`
///
/// - Android emulator reaching the host machine's server: use `http://10.0.2.2:8000/api`.
/// - iOS simulator / physical device on the same LAN: use the machine's LAN IP.
class ApiEndpoints {
  ApiEndpoints._();

  static const String baseUrl = String.fromEnvironment(
    'BASE_URL',
    defaultValue: kReleaseMode ? 'https://platform.zeebroo.com/api' : 'http://localhost:8000/api',
  );

  // Auth (public)
  static const String login = '/v1/pos/auth/token';
  static const String register = '/v1/pos/auth/register';
  static const String businessCategories = '/v1/pos/auth/business-categories';
  static const String packages = '/v1/pos/auth/packages';

  // Auth (protected)
  static const String me = '/v1/pos/auth/me';
  static const String profile = '/v1/pos/auth/profile';
  static const String password = '/v1/pos/auth/password';
  static const String revoke = '/v1/pos/auth/revoke';
  // Plan & free trial (send platform=mobile)
  static const String plan = '/v1/pos/auth/plan';
  static const String planTrial = '/v1/pos/auth/plan/trial';
  static String planPreview(int id) => '/v1/pos/auth/plan/$id/preview';
  static String planChange(int id) => '/v1/pos/auth/plan/$id';
  static const String accountDeletion = '/v1/pos/auth/account/deletion';

  // Billing & Payments (same endpoints as the desktop app's billing modal)
  static const String paymentHistory = '/v1/pos/auth/payment/history';
  static const String paymentCheckout = '/v1/pos/auth/payment/checkout-session';
  static const String subscriptionCancel = '/v1/pos/auth/payment/subscription/cancel';
  static const String subscriptionResume = '/v1/pos/auth/payment/subscription/resume';
  static String payment(int id) => '/v1/pos/auth/payment/$id';
  static String paymentStatus(int id) => '/v1/pos/auth/payment/$id/status';
  static String paymentReceipt(int id) => '/v1/pos/auth/payment/$id/receipt';

  // Dashboard
  static const String todaySummary = '/v1/pos/today-summary';
  static const String expensesOverview = '/v1/pos/expenses/overview';
  static const String expensesBreakdown = '/v1/pos/expenses/breakdown';
  static const String profitReport = '/v1/pos/profit-report';

  // Accounts (bank accounts / balances — home "Account overview" tab)
  static const String accounts = '/v1/pos/accounts';
  static const String bankTypes = '/v1/pos/bank-types';
  static const String banks = '/v1/pos/banks';

  // Business/branch switcher — shared with the desktop app's "Switch
  // Business"/"Switch Branch" menus (same account, same data either way).
  static const String businesses = '/v1/pos/businesses';
  static const String branches = '/v1/pos/online/branches';

  // Business features (package/plan driven — powers the bottom bar & side menu)
  static const String features = '/v1/pos/online/features';

  // Business settings (name, currency, timezone, logo, ...)
  static const String businessSettings = '/v1/pos/online/settings';
  static const String businessSettingsLogo = '/v1/pos/online/settings/logo';

  // Catalog — product list + full CRUD (Inventory > Products tab)
  static const String products = '/v1/pos/online/products';
  // "Offline products" on-device cache sync (mobile-only endpoints)
  static const String productsSyncIndex = '/v1/pos/online/products/sync-index';
  static const String productsByIds = '/v1/pos/online/products/by-ids';
  // Upload a sale recorded offline (idempotent via client_uuid)
  static const String offlineSales = '/v1/pos/sales/offline';
  static const String offlineCustomers = '/v1/pos/customers/offline';
  static const String offlineExpenses = '/v1/pos/expenses/offline';
  static String product(int id) => '/v1/pos/online/products/$id';
  static String productBySku(String sku) =>
      '/v1/pos/online/products/sku/${Uri.encodeComponent(sku)}';
  static String productStockLayerBarcode(int productId, int layerId) =>
      '/v1/pos/online/products/$productId/stock-layers/$layerId/barcode';

  // Units — dropdown source for the product form
  static const String units = '/v1/pos/units';
  static String unit(int id) => '/v1/pos/units/$id';

  // Categories (Inventory > Categories tab)
  static const String categories = '/v1/pos/categories';
  static const String categoryParentOptions =
      '/v1/pos/categories/parent-options';
  static String category(int id) => '/v1/pos/categories/$id';

  // Brands (Inventory > Brands tab)
  static const String brands = '/v1/pos/brands';
  static String brand(int id) => '/v1/pos/brands/$id';

  // Discounts (Inventory > Discounts tab)
  static const String discounts = '/v1/pos/discounts';
  static const String discountProductOptions =
      '/v1/pos/discounts/product-options';
  static String discount(int id) => '/v1/pos/discounts/$id';

  // Suppliers — dropdown source for Purchase Orders / Goods Receive
  static const String suppliers = '/v1/pos/suppliers';
  static String supplier(int id) => '/v1/pos/suppliers/$id';
  static const String supplierCategories = '/v1/pos/supplier-categories';

  // Purchase Orders (Inventory > Purchase Orders tab)
  static const String purchaseOrders = '/v1/pos/purchase-orders';
  static String purchaseOrder(int id) => '/v1/pos/purchase-orders/$id';
  static String purchaseOrderPlace(int id) =>
      '/v1/pos/purchase-orders/$id/place';
  static String purchaseOrderReceive(int id) =>
      '/v1/pos/purchase-orders/$id/receive';
  static String purchaseOrderCancel(int id) =>
      '/v1/pos/purchase-orders/$id/cancel';
  static String purchaseOrderGrnForm(int id) =>
      '/v1/pos/purchase-orders/$id/grn-form';
  static String purchaseOrderGrns(int id) => '/v1/pos/purchase-orders/$id/grns';

  // Goods Receive Notes (Inventory > Goods Receive tab)
  static const String grns = '/v1/pos/grns';
  static String grn(int id) => '/v1/pos/grns/$id';
  static String grnPay(int id) => '/v1/pos/grns/$id/pay';
  static String grnApprove(int id) => '/v1/pos/grns/$id/approve';
  static String grnReject(int id) => '/v1/pos/grns/$id/reject';

  // Cheques (Inventory > Cheques tab)
  static const String cheques = '/v1/pos/cheques';
  static String chequeClear(int id) => '/v1/pos/cheques/$id/clear';

  // Stock Audits (Inventory > Stock Audit tab)
  static const String stockAudits = '/v1/pos/stock-audits';
  static String stockAudit(int id) => '/v1/pos/stock-audits/$id';
  static String stockAuditLines(int id) => '/v1/pos/stock-audits/$id/lines';
  static String stockAuditFinalize(int id) =>
      '/v1/pos/stock-audits/$id/finalize';

  // Stock Transfers (Inventory > Stock Transfer tab)
  static const String stockTransfers = '/v1/pos/stock-transfers';
  static String stockTransfer(int id) => '/v1/pos/stock-transfers/$id';
  static String stockTransferReceive(int id) =>
      '/v1/pos/stock-transfers/$id/receive';
  static String stockTransferCancel(int id) =>
      '/v1/pos/stock-transfers/$id/cancel';

  // Bills (Financial > Bills tab)
  static const String financeBills = '/v1/pos/expenses/bills';
  static const String financeBillScan = '/v1/pos/expenses/bills/scan';
  static String financeBill(int id) => '/v1/pos/expenses/bills/$id';
  static String financeBillPay(int id) => '/v1/pos/expenses/bills/$id/pay';
  static const String financeBillAssignmentTargets =
      '/v1/pos/expenses/bill-assignment-targets';

  // Loans (Financial > Loans tab)
  static const String financeLoans = '/v1/pos/loans';
  static String financeLoan(int id) => '/v1/pos/loans/$id';
  static String financeLoanPay(int id) => '/v1/pos/loans/$id/pay';

  // Rentals (Financial > Rentals tab)
  static const String financeRentals = '/v1/pos/rentals';
  static String financeRental(int id) => '/v1/pos/rentals/$id';
  static String financeRentalPay(int id) => '/v1/pos/rentals/$id/pay';

  // Properties (Financial > Properties tab)
  static const String financeProperties = '/v1/pos/properties';
  static String financeProperty(int id) => '/v1/pos/properties/$id';

  // Modifications (Financial > Modifications tab)
  static const String financeModifications = '/v1/pos/expenses/modifications';
  static String financeModification(int id) =>
      '/v1/pos/expenses/modifications/$id';

  // Notifications
  static const String notifications = '/v1/pos/notifications';
  static const String notificationsReadAll = '/v1/pos/notifications/read-all';
  static const String notificationsClearAll = '/v1/pos/notifications/clear-all';
  static String notificationRead(int id) => '/v1/pos/notifications/$id/read';
  static String notificationDelete(int id) => '/v1/pos/notifications/$id';

  // POS — point of sale
  static const String customers = '/v1/pos/customers';
  static String customer(int id) => '/v1/pos/customers/$id';
  static const String customerCategories = '/v1/pos/customer-categories';
  static const String couponLookup = '/v1/pos/coupons/lookup';
  static const String coupons = '/v1/pos/coupons';
  static const String couponGenerateCode = '/v1/pos/coupons/generate-code';
  static String coupon(int id) => '/v1/pos/coupons/$id';
  static const String giftCardLookup = '/v1/pos/gift-cards/lookup';
  static const String giftCards = '/v1/pos/gift-cards';
  static const String giftCardGenerateCode = '/v1/pos/gift-cards/generate-code';
  static const String giftCardGroups = '/v1/pos/gift-card-groups';
  static String giftCard(int id) => '/v1/pos/gift-cards/$id';
  static String giftCardGroup(int id) => '/v1/pos/gift-card-groups/$id';
  static String giftCardGroupCards(int id) =>
      '/v1/pos/gift-card-groups/$id/cards';
  static const String sales = '/v1/pos/sales';
  static String sale(int id) => '/v1/pos/sales/$id';
  static String saleReceipt(int id) => '/v1/pos/sales/$id/receipt';
}
