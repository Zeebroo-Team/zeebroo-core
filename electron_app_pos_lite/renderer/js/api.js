'use strict';

// Thin wrapper around the api-request IPC bridge (see preload.js / main.js).
// Talks to the same Laravel POS API the full desktop app uses:
// Modules/Pos/routes/api.php, prefix /api/v1/pos.
const API = (() => {
  // A 402 from EnsureSubscriptionSettled (Modules/Pos) means the business is
  // locked out — navbar.js listens for these events and shows the lock screen.
  async function request(method, path, body = null) {
    const res = await window.electronAPI.apiRequest(method, path, body);
    if (res?.status === 402 && res.body?.code === 'subscription_payment_overdue') {
      window.dispatchEvent(new CustomEvent('api-payment-overdue', { detail: res.body }));
    }
    if (res?.status === 402 && res.body?.code === 'subscription_ended') {
      window.dispatchEvent(new CustomEvent('api-subscription-ended'));
    }
    // Offline mode (offline.js) kept a change on this PC - js/offline-sync.js
    // says so (checkout and sign-in show their own messages)
    if (res?.offline && method !== 'GET' && res.status >= 200 && res.status < 300 && path !== '/online/checkout' && !path.startsWith('/auth/') && path !== '/cashier/login') {
      window.dispatchEvent(new CustomEvent('api-saved-offline', { detail: res.body?.message }));
    }
    return res;
  }

  return {
    // Auth
    login: (email, password) =>
      request('POST', '/auth/token', { email, password, device_name: 'pos-lite' }),
    // Cashier account (Modules/Pos PosCashierApiController@login) — POS-only session
    cashierLogin: (slug, username, password) =>
      request('POST', '/cashier/login', { slug, username, password }),
    // Forgot password (PosAuthApiController forgotPassword / resetPassword)
    forgotPassword: (email) => request('POST', '/auth/password/forgot', { email }),
    resetPassword: (email, otp, password) =>
      request('POST', '/auth/password/reset', { email, otp, password, password_confirmation: password }),
    // Sign-up email verification — "Verify your email" bar in navbar.js (PosAuthApiController verifyEmail / resendEmailVerification)
    verifyEmail: (otp) => request('POST', '/auth/email/verify', { otp }),
    resendEmailVerification: () => request('POST', '/auth/email/resend'),
    register: (payload) =>
      request('POST', '/auth/register', { ...payload, platform: 'pos_lite', password_confirmation: payload.password, device_name: 'pos-lite' }),
    businessCategories: () => request('GET', '/auth/business-categories'),
    businesses: () => request('GET', '/businesses'),
    // Google sign-in: swap the one-time code from zeebroopos://oauth for a token
    // (PosAuthApiController googleExchange). Response also has is_new_user.
    googleExchange: (code, state) =>
      request('POST', '/auth/google/exchange', { code, state, device_name: 'pos-lite' }),
    // Business for a signed-in account that has none yet (Google sign-up), with
    // the same `payment` block as /auth/register (PosBusinessesApiController store).
    createBusiness: (payload) => request('POST', '/businesses', { ...payload, platform: 'pos_lite' }),
    revokeToken: () => request('POST', '/auth/revoke'),

    // Onboarding: the single "Support POS Lite" package, and its Stripe checkout
    packages: () => request('GET', '/auth/packages?platform=pos_lite'),
    startPaymentCheckout: (paymentId) => request('POST', '/auth/payment/checkout-session', { payment_id: paymentId }),
    paymentStatus: (paymentId) => request('GET', `/auth/payment/${paymentId}/status`),

    // My Profile modal (PosAuthApiController me / updateProfile / updatePassword)
    me: () => request('GET', '/auth/me'),
    updateProfile: (payload) => request('PUT', '/auth/profile', payload),
    updatePassword: (payload) => request('PUT', '/auth/password', payload),

    // Billing & Payments modal (subscription status + invoice history)
    paymentHistory: () => request('GET', '/auth/payment/history'),
    paymentDetail: (paymentId) => request('GET', `/auth/payment/${paymentId}`),
    cancelBillingSubscription: () => request('POST', '/auth/payment/subscription/cancel'),
    resumeBillingSubscription: () => request('POST', '/auth/payment/subscription/resume'),

    // Notification bell (js/notifications.js -> PosNotificationApiController).
    // `types` limits to the alerts Lite has screens for, so the list, unread count,
    // mark-all-read and clear-all leave the full app's CRM / Finance alerts alone.
    notifications: ({ status, limit, types } = {}) => {
      const qs = new URLSearchParams();
      if (status) qs.set('status', status);
      if (limit) qs.set('limit', String(limit));
      if (types && types.length) qs.set('types', types.join(','));
      return request('GET', `/notifications?${qs.toString()}`);
    },
    notificationMarkRead: (id) => request('POST', `/notifications/${id}/read`, {}),
    notificationMarkUnread: (id) => request('POST', `/notifications/${id}/unread`, {}),
    notificationsMarkAllRead: (types) => request('POST', `/notifications/read-all${types?.length ? `?types=${types.join(',')}` : ''}`, {}),
    notificationDelete: (id) => request('DELETE', `/notifications/${id}`),
    notificationsClearAll: (types) => request('DELETE', `/notifications/clear-all${types?.length ? `?types=${types.join(',')}` : ''}`),
    notificationSettings: () => request('GET', '/notifications/settings'),
    notificationSettingsUpdate: (data) => request('PUT', '/notifications/settings', data),

    // Catalog / sales
    products: (q, opts = {}) => {
      const qs = new URLSearchParams();
      if (q) qs.set('q', q);
      if (opts.filter) qs.set('filter', opts.filter); // 'rental' | 'dynamic' — POS mode tabs
      if (opts.categoryId) qs.set('category', opts.categoryId);
      // grouped: main products only, variants picked in a popup (POS grid, js/variants.js).
      // Pickers (quotations, purchase orders ...) keep the default flat list.
      if (opts.grouped) qs.set('variants', 'group');
      const suffix = qs.toString();
      return request('GET', '/online/products' + (suffix ? `?${suffix}` : ''));
    },
    // Barcode Generator picker — every sellable product (name, SKU, stock, label price), unpaginated
    barcodeProducts: () => request('GET', '/online/barcodes/products'),
    // Give products without a barcode a generated SKU (saved on the product); max 500 ids per call
    barcodeGenerateSkus: (ids) => request('POST', '/online/barcodes/generate-skus', { product_ids: ids }),
    // Exact product SKU or batch SKU (barcode scan)
    productBySku: (sku) => request('GET', `/online/products/sku/${encodeURIComponent(sku)}`),
    posCategories: () => request('GET', '/online/categories'),
    checkout: (payload) => request('POST', '/online/checkout', payload),

    // Products & Categories management
    productList: (params = {}) => {
      const qs = new URLSearchParams();
      if (params.q) qs.set('q', params.q);
      if (params.categoryId) qs.set('category', params.categoryId);
      qs.set('per_page', params.perPage || 20);
      qs.set('page', params.page || 1);
      if (params.grouped) qs.set('variants', 'group'); // main products with a variant count (Products page)
      return request('GET', '/online/products?' + qs.toString());
    },

    // Product variants (js/variants.js) — PosProductVariantApiController / PosProductAttributeApiController.
    // Every variant is a normal product on the server, so cart, checkout and stock code are unchanged.
    productVariantCards: (parentId) => request('GET', `/online/products?parent=${parentId}&per_page=100`),
    productVariants: (id) => request('GET', `/online/products/${id}/variants`),
    saveProductVariants: (id, payload) => request('PUT', `/online/products/${id}/variants`, payload),
    productAttributes: () => request('GET', '/product-attributes'),
    createProductAttribute: (payload) => request('POST', '/product-attributes', payload),
    updateProductAttribute: (id, payload) => request('PATCH', `/product-attributes/${id}`, payload),
    deleteProductAttribute: (id) => request('DELETE', `/product-attributes/${id}`),

    // Serial number tracking (js/serials.js) — PosProductSerialApiController.
    productSerials: (id, { status = '', q = '', limit = 500, branch_id } = {}) => {
      const qs = new URLSearchParams({ status, q, limit: String(limit) });
      if (branch_id) qs.set('branch_id', String(branch_id));
      return request('GET', `/online/products/${id}/serials?${qs.toString()}`);
    },
    addProductSerials: (id, serials, layerId = null) => request('POST', `/online/products/${id}/serials`, { serial_numbers: serials, ...(layerId ? { product_stock_layer_id: layerId } : {}) }),
    deleteProductSerial: (id, serialId) => request('DELETE', `/online/products/${id}/serials/${serialId}`),
    serialLookup: (q) => request('GET', `/online/serials/lookup?q=${encodeURIComponent(q || '')}`),
    product: (id) => request('GET', `/online/products/${id}`),
    createProduct: (payload) => request('POST', '/online/products', payload),
    importProducts: (rows) => request('POST', '/online/products/import', { rows }),
    importCheckSkus: (skus) => request('POST', '/online/products/import/check-skus', { skus }),
    updateProduct: (id, payload) => request('PATCH', `/online/products/${id}`, payload),
    quickSetupProduct: (id, payload) => request('POST', `/online/products/${id}/quick-setup`, payload),
    deleteProduct: (id) => request('DELETE', `/online/products/${id}`),
    productSearch: (q, perPage) => request('GET', `/online/products?q=${encodeURIComponent(q || '')}&per_page=${perPage || 20}`),
    productStockHistory: (id) => request('GET', `/online/products/${id}/stock-history`),
    updateLayerSellingPrice: (productId, layerId, price) =>
      request('PATCH', `/online/products/${productId}/stock-layers/${layerId}/selling-price`, { selling_unit_price: price }),
    updateLayerWholesalePrice: (productId, layerId, price) =>
      request('PATCH', `/online/products/${productId}/stock-layers/${layerId}/wholesale-price`, { wholesale_unit_price: price }),
    updateLayerCostPrice: (productId, layerId, cost) =>
      request('PATCH', `/online/products/${productId}/stock-layers/${layerId}/cost-price`, { unit_cost: cost }),
    updateLayerBarcode: (productId, layerId, barcode) =>
      request('PATCH', `/online/products/${productId}/stock-layers/${layerId}/barcode`, { batch_sku: barcode }),
    productSalesChart: (id, period) => request('GET', `/online/products/${id}/sales-chart?period=${period || 'weekly'}`),

    productCategories: (q, page, perPage) => {
      const qs = new URLSearchParams();
      if (q) qs.set('q', q);
      if (page) qs.set('page', page);
      if (perPage) qs.set('per_page', perPage);
      const suffix = qs.toString();
      return request('GET', '/categories' + (suffix ? `?${suffix}` : ''));
    },
    createProductCategory: (payload) => request('POST', '/categories', payload),
    deleteProductCategory: (id) => request('DELETE', `/categories/${id}`),
    categoryParentOpts: (excludeId) => request('GET', `/categories/parent-options${excludeId ? '?exclude=' + excludeId : ''}`),

    // `page`/`perPage` are opt-in: omit them to get the full unfiltered list (used by pickers).
    productBrands: (q, status, page, perPage) => {
      const qs = new URLSearchParams();
      qs.set('q', q || '');
      qs.set('status', status || '');
      if (page) qs.set('page', page);
      if (perPage) qs.set('per_page', perPage);
      return request('GET', `/brands?${qs.toString()}`);
    },
    createProductBrand: (payload) => request('POST', '/brands', payload),
    deleteProductBrand: (id) => request('DELETE', `/brands/${id}`),

    productUnits: (q) => request('GET', '/units' + (q ? `?q=${encodeURIComponent(q)}` : '')),
    createProductUnit: (payload) => request('POST', '/units', payload),
    deleteProductUnit: (id) => request('DELETE', `/units/${id}`),

    // Business settings (delivery partners etc.) + file manager (product images)
    settingsGet: () => request('GET', '/online/settings'),
    settingsUpdate: (payload) => request('PATCH', '/online/settings', payload),
    fileManagerBrowse: (folderId, imagesOnly) => request('GET', `/online/file-manager?folder=${folderId || ''}&images_only=${imagesOnly ? 1 : 0}`),

    // Invoice Setup (template, paper, margins, arrangement — no letterhead)
    invoiceSetupGet: () => request('GET', '/online/invoice-setup'),
    invoiceSetupUpdate: (payload) => request('PATCH', '/online/invoice-setup', payload),
    // Quotation Setup - its own template/colour/paper/margins, kept on the server
    // (PosQuotationSetupApiController) so quotation PDFs use the same look
    quotationSetupGet: () => request('GET', '/quotation-setup'),
    quotationSetupUpdate: (payload) => request('PUT', '/quotation-setup', payload),

    // Custom forms - js/custom-forms.js (account menu) and installment products (PosCustomFormApiController)
    customForms: () => request('GET', '/custom-forms'),
    customForm: (id) => request('GET', `/custom-forms/${id}`),
    customFormCreate: (body) => request('POST', '/custom-forms', body),
    customFormUpdate: (id, body) => request('PUT', `/custom-forms/${id}`, body),
    customFormDuplicate: (id) => request('POST', `/custom-forms/${id}/duplicate`),
    customFormDelete: (id) => request('DELETE', `/custom-forms/${id}`),

    // Installment sales - js/installments.js, installment-sale.js, installment-collect.js (PosInstallmentApiController)
    installmentPlans: (params = {}) => request('GET', `/installments?${new URLSearchParams(Object.entries(params).filter(([, v]) => v !== '' && v != null)).toString()}`),
    installmentPlan: (id) => request('GET', `/installments/${id}`),
    installmentSell: (body) => request('POST', '/installments', body),
    installmentPay: (id, body) => request('POST', `/installments/${id}/payments`, body),

    // Customers
    customers: (params = {}) => {
      const qs = new URLSearchParams();
      if (params.q) qs.set('q', params.q);
      if (params.categoryId) qs.set('category_id', params.categoryId);
      const suffix = qs.toString();
      return request('GET', '/customers' + (suffix ? `?${suffix}` : ''));
    },
    customer: (id) => request('GET', `/customers/${id}`),
    createCustomer: (payload) => request('POST', '/customers', payload),
    updateCustomer: (id, payload) => request('PATCH', `/customers/${id}`, payload),
    deleteCustomer: (id) => request('DELETE', `/customers/${id}`),
    customerCategories: () => request('GET', '/customer-categories'),
    createCustomerCategory: (payload) => request('POST', '/customer-categories', payload),
    importCustomers: (rows) => request('POST', '/customers/import', { rows }),
    // Customer detail tabs (same endpoints the main app's customer modal uses)
    customerSubscriptions: (id) => request('GET', `/customers/${id}/subscriptions`),
    customerWarranties: (id) => request('GET', `/customers/${id}/warranties`),
    customerCreditSales: (id) => request('GET', `/customers/${id}/credit-sales`),
    customerCreditPayment: (id, payload) => request('POST', `/customers/${id}/credit-payments`, payload),
    customerRentals: (id) => request('GET', `/product-rentals?customer_id=${encodeURIComponent(id)}&status=all&per_page=100`),

    // Suppliers — full CRUD (Contacts hub). `API.suppliers()` further below stays
    // as the lightweight active-only picker used by Stock forms.
    supplierList: (params = {}) => {
      const qs = new URLSearchParams();
      if (params.q) qs.set('q', params.q);
      if (params.categoryId) qs.set('category_id', params.categoryId);
      if (params.active !== undefined && params.active !== '') qs.set('active', params.active);
      const suffix = qs.toString();
      return request('GET', '/suppliers' + (suffix ? `?${suffix}` : ''));
    },
    supplier: (id) => request('GET', `/suppliers/${id}`),
    createSupplier: (payload) => request('POST', '/suppliers', payload),
    updateSupplier: (id, payload) => request('PATCH', `/suppliers/${id}`, payload),
    deactivateSupplier: (id) => request('DELETE', `/suppliers/${id}`),
    supplierCategories: () => request('GET', '/supplier-categories'),
    createSupplierCategory: (payload) => request('POST', '/supplier-categories', payload),
    importSuppliers: (rows) => request('POST', '/suppliers/import', { rows }),

    // Cashiers
    cashiers: () => request('GET', '/cashiers'),
    createCashier: (payload) => request('POST', '/cashiers', payload),
    updateCashier: (id, payload) => request('PATCH', `/cashiers/${id}`, payload),
    deleteCashier: (id) => request('DELETE', `/cashiers/${id}`),

    // Sales Management — Transactions
    sales: (params = {}) => {
      const qs = new URLSearchParams();
      if (params.q) qs.set('q', params.q);
      if (params.channel) qs.set('channel', params.channel);
      if (params.limit) qs.set('limit', params.limit);
      const suffix = qs.toString();
      return request('GET', '/sales' + (suffix ? `?${suffix}` : ''));
    },
    sale: (id) => request('GET', `/sales/${id}`),
    // Sales Management — Pending Credits (unpaid credit sales grouped by customer)
    pendingCredits: () => request('GET', '/sales/pending-credits'),
    voidSale: (id) => request('POST', `/sales/${id}/void`),
    processReturn: (id, payload) => request('POST', `/sales/${id}/return`, payload),
    returnReasons: () => request('GET', '/online/return-reasons'),

    // Sales Management — Returns (read-only list of processed sale returns)
    saleReturns: (params = {}) => {
      const qs = new URLSearchParams();
      if (params.q) qs.set('q', params.q);
      if (params.page) qs.set('page', params.page);
      const suffix = qs.toString();
      return request('GET', '/sale-returns' + (suffix ? `?${suffix}` : ''));
    },
    saleReturn: (id) => request('GET', `/sale-returns/${id}`),

    // Sales Management — Reverted Bills (bills undone because they were entered by mistake)
    revertSale: (id, payload) => request('POST', `/sales/${id}/revert`, payload),
    saleRevertReasons: () => request('GET', '/sale-reverts/reasons'),
    saleReverts: (params = {}) => {
      const qs = new URLSearchParams();
      if (params.q) qs.set('q', params.q);
      if (params.reason && params.reason !== 'all') qs.set('reason', params.reason);
      if (params.dateFrom) qs.set('date_from', params.dateFrom);
      if (params.dateTo) qs.set('date_to', params.dateTo);
      qs.set('page', params.page || 1);
      return request('GET', '/sale-reverts?' + qs.toString());
    },
    saleRevert: (id) => request('GET', `/sale-reverts/${id}`),

    // Sales Management — Cheques (customer cheques taken at checkout; claim = deposit the money)
    saleCheques: (params = {}) => {
      const qs = new URLSearchParams();
      if (params.q) qs.set('q', params.q);
      if (params.status && params.status !== 'all') qs.set('status', params.status);
      if (params.customerId) qs.set('customer_id', params.customerId);
      if (params.dateFrom) qs.set('date_from', params.dateFrom);
      if (params.dateTo) qs.set('date_to', params.dateTo);
      if (params.perPage) qs.set('per_page', params.perPage);
      qs.set('page', params.page || 1);
      return request('GET', '/sale-cheques?' + qs.toString());
    },
    saleCheque: (id) => request('GET', `/sale-cheques/${id}`),
    // payload: { deposit_account_id?, notes? } — falls back to the POS default deposit account
    claimSaleCheque: (id, payload) => request('POST', `/sale-cheques/${id}/claim`, payload || {}),
    bounceSaleCheque: (id, payload) => request('POST', `/sale-cheques/${id}/bounce`, payload),

    // Sales Management — History (paginated, with summary + filters)
    salesHistory: (params = {}) => {
      const qs = new URLSearchParams();
      if (params.q) qs.set('q', params.q);
      if (params.status) qs.set('status', params.status);
      if (params.channel) qs.set('channel', params.channel);
      if (params.dateFrom) qs.set('date_from', params.dateFrom);
      if (params.dateTo) qs.set('date_to', params.dateTo);
      qs.set('page', params.page || 1);
      return request('GET', '/sales/history?' + qs.toString());
    },

    // Sales Management — Quotations
    quotations: (params = {}) => {
      const qs = new URLSearchParams();
      if (params.q) qs.set('q', params.q);
      qs.set('status', params.status || 'all');
      return request('GET', '/quotations?' + qs.toString());
    },
    quotation: (id) => request('GET', `/quotations/${id}`),
    createQuotation: (payload) => request('POST', '/quotations', payload),
    markQuotationSent: (id) => request('POST', `/quotations/${id}/mark-sent`),
    markQuotationAccepted: (id) => request('POST', `/quotations/${id}/accept`),
    markQuotationRejected: (id) => request('POST', `/quotations/${id}/reject`),

    // Sales orders - js/sales.js (PosSalesOrderApiController). Confirm turns the order into an invoice.
    salesOrders: (q, status) => request('GET', `/sales-orders?q=${encodeURIComponent(q || '')}&status=${encodeURIComponent(status || 'all')}`),
    salesOrder: (id) => request('GET', `/sales-orders/${id}`),
    createSalesOrder: (body) => request('POST', '/sales-orders', body),
    updateSalesOrder: (id, body) => request('PATCH', `/sales-orders/${id}`, body),
    confirmSalesOrder: (id) => request('POST', `/sales-orders/${id}/confirm`),
    processSalesOrder: (id) => request('POST', `/sales-orders/${id}/process`),
    completeSalesOrder: (id) => request('POST', `/sales-orders/${id}/complete`),
    cancelSalesOrder: (id) => request('POST', `/sales-orders/${id}/cancel`),
    deleteSalesOrder: (id) => request('DELETE', `/sales-orders/${id}`),

    // Sales invoices - js/sales.js (PosInvoiceApiController)
    invoices: (q, status) => request('GET', `/invoices?q=${encodeURIComponent(q || '')}&status=${encodeURIComponent(status || 'all')}`),
    invoice: (id) => request('GET', `/invoices/${id}`),
    createInvoice: (body) => request('POST', '/invoices', body),
    updateInvoice: (id, body) => request('PATCH', `/invoices/${id}`, body),
    invoiceSent: (id) => request('POST', `/invoices/${id}/mark-sent`),
    // Public link anyone can open without signing in (js/share.js) - returns { share_token, share_url }
    invoiceEnableShare: (id) => request('POST', `/invoices/${id}/enable-share`),
    invoicePaid: (id) => request('POST', `/invoices/${id}/mark-paid`),
    invoiceOverdue: (id) => request('POST', `/invoices/${id}/mark-overdue`),
    invoiceCancel: (id) => request('POST', `/invoices/${id}/cancel`),
    deleteInvoice: (id) => request('DELETE', `/invoices/${id}`),

    // Sales Management — Recurring Sales (customer subscriptions)
    subscriptions: (params = {}) => {
      const qs = new URLSearchParams();
      if (params.q) qs.set('q', params.q);
      qs.set('status', params.status || 'all');
      qs.set('page', params.page || 1);
      return request('GET', '/subscriptions?' + qs.toString());
    },
    subscription: (id) => request('GET', `/subscriptions/${id}`),
    cancelSubscription: (id) => request('POST', `/subscriptions/${id}/cancel`),
    pauseSubscription: (id) => request('POST', `/subscriptions/${id}/pause`),
    resumeSubscription: (id) => request('POST', `/subscriptions/${id}/resume`),
    renewSubscription: (id) => request('POST', `/subscriptions/${id}/renew`),

    // Sales Management — Rentals (product rentals)
    productRentals: (params = {}) => {
      const qs = new URLSearchParams();
      if (params.q) qs.set('q', params.q);
      qs.set('status', params.status || 'all');
      qs.set('page', params.page || 1);
      return request('GET', '/product-rentals?' + qs.toString());
    },
    productRental: (id) => request('GET', `/product-rentals/${id}`),
    returnProductRental: (id) => request('POST', `/product-rentals/${id}/return`),

    // Stock — Purchase Orders
    purchaseOrders: (params = {}) => {
      const qs = new URLSearchParams();
      if (params.q) qs.set('q', params.q);
      if (params.status) qs.set('status', params.status);
      const suffix = qs.toString();
      return request('GET', '/purchase-orders' + (suffix ? `?${suffix}` : ''));
    },
    purchaseOrder: (id) => request('GET', `/purchase-orders/${id}`),
    createPurchaseOrder: (payload) => request('POST', '/purchase-orders', payload),
    placePurchaseOrder: (id) => request('POST', `/purchase-orders/${id}/place`),
    cancelPurchaseOrder: (id) => request('POST', `/purchase-orders/${id}/cancel`),

    // Stock — Goods Receive (GRNs)
    grns: (params = {}) => {
      const qs = new URLSearchParams();
      if (params.q) qs.set('q', params.q);
      if (params.payment) qs.set('payment', params.payment);
      const suffix = qs.toString();
      return request('GET', '/grns' + (suffix ? `?${suffix}` : ''));
    },
    grn: (id) => request('GET', `/grns/${id}`),
    grnFormForPurchase: (purchaseId) => request('GET', `/purchase-orders/${purchaseId}/grn-form`),
    createGrnForPurchase: (purchaseId, payload) => request('POST', `/purchase-orders/${purchaseId}/grns`, payload),
    createGrnDirect: (payload) => request('POST', '/grns', payload),
    payGrn: (id, payload) => request('POST', `/grns/${id}/pay`, payload),
    approveGrn: (id) => request('POST', `/grns/${id}/approve`),
    rejectGrn: (id) => request('POST', `/grns/${id}/reject`),

    // Stock — Cheques
    cheques: (filter) => request('GET', '/cheques' + (filter && filter !== 'all' ? `?filter=${filter}` : '')),
    clearCheque: (id, payload = {}) => request('POST', `/cheques/${id}/clear`, payload),

    // Stock — Stock Transfers
    stockTransfers: (params = {}) => {
      const qs = new URLSearchParams();
      if (params.q) qs.set('q', params.q);
      qs.set('page', params.page || 1);
      return request('GET', '/stock-transfers?' + qs.toString());
    },
    stockTransfer: (id) => request('GET', `/stock-transfers/${id}`),
    createStockTransfer: (payload) => request('POST', '/stock-transfers', payload),
    receiveStockTransfer: (id) => request('POST', `/stock-transfers/${id}/receive`),
    cancelStockTransfer: (id) => request('POST', `/stock-transfers/${id}/cancel`),

    // Gift Cards — a group ("Birthday Gift Card") holds many cards, each with its own code
    giftCardGroups: (q, status) => request('GET', `/gift-card-groups?q=${encodeURIComponent(q || '')}&status=${status || ''}`),
    giftCardGroup: (id) => request('GET', `/gift-card-groups/${id}`),
    updateGiftCardGroup: (id, payload) => request('PATCH', `/gift-card-groups/${id}`, payload),
    deleteGiftCardGroup: (id) => request('DELETE', `/gift-card-groups/${id}`),
    addGiftCardsToGroup: (id, quantity) => request('POST', `/gift-card-groups/${id}/cards`, { quantity }),
    createGiftCards: (payload) => request('POST', '/gift-cards', payload), // payload.quantity = how many cards
    giftCard: (id) => request('GET', `/gift-cards/${id}`),
    updateGiftCard: (id, payload) => request('PATCH', `/gift-cards/${id}`, payload),
    deleteGiftCard: (id) => request('DELETE', `/gift-cards/${id}`),
    giftCardLookup: (code) => request('GET', `/gift-cards/lookup?code=${encodeURIComponent(code || '')}`),
    giftCardGenerateCode: () => request('GET', '/gift-cards/generate-code'),

    // Coupons — one shared code per coupon, usable `quantity` times
    coupons: (q, status) => request('GET', `/coupons?q=${encodeURIComponent(q || '')}&status=${status || ''}`),
    coupon: (id) => request('GET', `/coupons/${id}`),
    createCoupon: (payload) => request('POST', '/coupons', payload),
    updateCoupon: (id, payload) => request('PATCH', `/coupons/${id}`, payload),
    deleteCoupon: (id) => request('DELETE', `/coupons/${id}`),
    couponLookup: (code) => request('GET', `/coupons/lookup?code=${encodeURIComponent(code || '')}`),
    couponGenerateCode: () => request('GET', '/coupons/generate-code'),

    // Product discounts - a % or flat price cut on one product / selling unit
    discounts: (q, status) => request('GET', `/discounts?q=${encodeURIComponent(q || '')}&status=${status || ''}`),
    // includeMain: also list main products ("Polo (all variants)") for the discount / campaign pickers
    discountProductOpts: (q, includeMain = false) => request('GET', `/discounts/product-options?q=${encodeURIComponent(q || '')}${includeMain ? '&include_main=1' : ''}`),
    createDiscount: (payload) => request('POST', '/discounts', payload),
    updateDiscount: (id, payload) => request('PATCH', `/discounts/${id}`, payload),
    deleteDiscount: (id) => request('DELETE', `/discounts/${id}`),

    // Sale campaigns - storewide or per-product discounts between two dates
    saleCampaigns: (q, status) => request('GET', `/sale-campaigns?q=${encodeURIComponent(q || '')}&status=${status || ''}`),
    saleCampaign: (id) => request('GET', `/sale-campaigns/${id}`),
    createSaleCampaign: (payload) => request('POST', '/sale-campaigns', payload),
    updateSaleCampaign: (id, payload) => request('PATCH', `/sale-campaigns/${id}`, payload),
    deleteSaleCampaign: (id) => request('DELETE', `/sale-campaigns/${id}`),

    // Reports & Summaries
    todaySummary: () => request('GET', '/today-summary'),
    profitReport: (period) => request('GET', `/profit-report?period=${period || 30}`),

    // Cash Drawer — Open Shift (opening float) & End of Day (withdrawals)
    cashDrawer: () => request('GET', '/cash-drawer'),
    cashDrawerOpen: (openingFloat) => request('POST', '/cash-drawer/open', { opening_float: openingFloat }),
    cashDrawerWithdraw: (amount, note) => request('POST', '/cash-drawer/withdraw', { amount, note }),
    verifyPassword: (password) => request('POST', '/verify-password', { password }),

    // Stock — shared lookups (suppliers, finance accounts, branches)
    suppliers: (params = {}) => {
      const qs = new URLSearchParams();
      if (params.q) qs.set('q', params.q);
      qs.set('active', '1');
      return request('GET', '/suppliers?' + qs.toString());
    },
    accounts: () => request('GET', '/accounts'),
    branches: () => request('GET', '/branches'),
    branchAdd: (payload) => request('POST', '/branches', payload),
    branchUpdate: (id, payload) => request('PUT', `/branches/${id}`, payload),
    branchRemove: (id) => request('DELETE', `/branches/${id}`),
    branchesOnline: () => request('GET', '/online/branches'),

    // Stock Audit (js/stock.js) — PosStockAuditApiController. Creating an audit
    // snapshots every active product's stock; lines are saved as { [lineId]: { counted_qty, notes } }
    // and finalizing writes the counted figures back to stock.
    stockAudits: (page) => request('GET', `/stock-audits?page=${page || 1}`),
    stockAudit: (id) => request('GET', `/stock-audits/${id}`),
    createStockAudit: (payload) => request('POST', '/stock-audits', payload),
    saveStockAuditLines: (id, lines) => request('PUT', `/stock-audits/${id}/lines`, { lines }),
    finalizeStockAudit: (id) => request('POST', `/stock-audits/${id}/finalize`),
    deleteStockAudit: (id) => request('DELETE', `/stock-audits/${id}`),
  };
})();
