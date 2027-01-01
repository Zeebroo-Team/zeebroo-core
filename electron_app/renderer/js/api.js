'use strict';

const API = (() => {
  // Hotel actions run once, even when the same one is sent twice (Modules\Pos\Http\Middleware\PosIdempotency).
  // A double click shares one key. When the answer got lost, the key is kept, so trying again gets
  // the first answer back instead of a second payment.
  const HOTEL_RETRY_MS = 5 * 60 * 1000;
  const HOTEL_READS = /^\/hotel\/booking-import\/(read|check)$/; // a POST because of the file, but nothing is saved
  const hotelKeys = new Map(); // action => { key, at }
  function newKey() {
    if (window.crypto?.randomUUID) return window.crypto.randomUUID();
    const b = window.crypto.getRandomValues(new Uint8Array(16)); // a browser without https has no randomUUID
    return Array.from(b, x => x.toString(16).padStart(2, '0')).join('');
  }
  // The hotel's own actions, the two the restaurant till does for a hotel guest, and paying a part
  // of a split bill (it needs internet, so it is never queued). Other writes
  // of the till get their key in electron_app/offline.js.
  const isHotelWrite = (method, path, body) => method !== 'GET' && !HOTEL_READS.test(path) && (path.startsWith('/hotel/')
    || path === '/restaurant/orders/charge-to-room'
    || path === '/restaurant/orders/pay-part'
    || (path === '/restaurant/orders' && body?.order_type === 'room_service'));
  async function sendHotelWrite(method, path, body) {
    const action = `${method} ${path} ${JSON.stringify(body)}`;
    const known = hotelKeys.get(action);
    const entry = known && Date.now() - known.at < HOTEL_RETRY_MS ? known : { key: newKey(), at: Date.now() };
    hotelKeys.set(action, entry);
    const lost = () => hotelKeys.set(action, { key: entry.key, at: Date.now() });
    let res;
    try {
      res = await window.electronAPI.apiRequest(method, path, body, { idempotencyKey: entry.key });
    } catch (err) {
      lost();
      throw err;
    }
    if (!res.status || res.status >= 500) lost();
    // Something was saved, so the same action after it is a new one (start, undo, start again)
    else if (res.status < 300) hotelKeys.clear();
    else if (hotelKeys.get(action)?.key === entry.key) hotelKeys.delete(action);
    return res;
  }

  async function request(method, path, body = null) {
    const sent = isHotelWrite(method, path, body) ? sendHotelWrite(method, path, body) : window.electronAPI.apiRequest(method, path, body);
    if (method === 'GET') window.RefreshSpin?.track(sent); // spins the clicked Refresh button
    const res = await sent;
    if (res.status === 401) {
      window.dispatchEvent(new CustomEvent('api-unauthorized'));
    }
    if (res.status === 402 && res.body?.code === 'subscription_payment_overdue') {
      window.dispatchEvent(new CustomEvent('api-payment-overdue', { detail: res.body }));
    }
    if (res.status === 402 && res.body?.code === 'subscription_ended') {
      window.dispatchEvent(new CustomEvent('api-subscription-ended'));
    }
    if (res.status === 402 && res.body?.code === 'trial_expired') {
      window.dispatchEvent(new CustomEvent('api-trial-expired', { detail: res.body }));
    }
    if (res.status === 402 && res.body?.code === 'package_required') {
      window.dispatchEvent(new CustomEvent('api-package-required', { detail: res.body }));
    }
    if (res.status === 403 && res.body?.code === 'feature_not_in_plan') {
      console.warn(`[plan] ${method} ${path} blocked: "${res.body.feature}" is not in this business's plan`);
      window.dispatchEvent(new CustomEvent('api-feature-not-in-plan', { detail: { ...res.body, method, path } }));
    }
    // Offline mode kept a change on this PC (checkout shows its own message)
    if (res.offline && method !== 'GET' && res.status >= 200 && res.status < 300 && path !== '/online/checkout') {
      window.dispatchEvent(new CustomEvent('api-saved-offline', { detail: res.body?.message }));
    }
    // Offline the hotel shows the copy on this PC: js/hotel-tab.js says how old it is
    if (method === 'GET' && path.startsWith('/hotel/') && !path.startsWith('/hotel/alerts') && res.status === 200) {
      window.dispatchEvent(new CustomEvent('api-hotel-read', { detail: { offline: !!res.offline, at: res.cachedAt || null } }));
    }
    // A hotel booking, room or cleaning changed: the red numbers on the hotel tabs may be different
    if (method !== 'GET' && path.startsWith('/hotel/') && !HOTEL_READS.test(path) && !path.endsWith('/notice') && res.status >= 200 && res.status < 300) {
      window.dispatchEvent(new CustomEvent('api-hotel-changed'));
    }
    return res;
  }

  // Public request — does NOT fire api-unauthorized on 401 (used for login endpoints)
  async function publicRequest(method, path, body = null) {
    return window.electronAPI.apiRequest(method, path, body);
  }

  // Extra query params as "&k=v&…", skipping empty values (list filters)
  function _qsExtra(extra) {
    if (!extra) return '';
    return Object.entries(extra)
      .filter(([, v]) => v !== undefined && v !== null && v !== '')
      .map(([k, v]) => `&${encodeURIComponent(k)}=${encodeURIComponent(v)}`)
      .join('');
  }

  return {
    // Auth
    login:        (email, password, deviceName) =>
      publicRequest('POST', '/auth/token', { email, password, device_name: deviceName }),
    // Google sign-in: swap the one-time code from socibiz://oauth for a token
    googleExchange: (code, state, deviceName) =>
      publicRequest('POST', '/auth/google/exchange', { code, state, device_name: deviceName }),
    revokeToken:  () => publicRequest('POST', '/auth/revoke'),
    cashierLogin: (slug, username, password) =>
      publicRequest('POST', '/cashier/login', { slug, username, password }),
    // Forgot password: emails a 6-digit code, then the code + new password resets it
    forgotPassword: (email) =>
      publicRequest('POST', '/auth/password/forgot', { email }),
    resetPassword:  (email, otp, password) =>
      publicRequest('POST', '/auth/password/reset', { email, otp, password, password_confirmation: password }),
    // location = { multi_warehouse_branch, branch_name, branch_address, branch_phone, branch_email }
    register:          (name, businessName, businessCategory, features, email, password, deviceName, packageId, location = {}) =>
      publicRequest('POST', '/auth/register', { name, business_name: businessName, business_category: businessCategory, features, package_id: packageId, email, password, password_confirmation: password, device_name: deviceName, ...location }),
    // Sign-up step 1: is this email still free? → { available, message }
    checkEmail:        (email) => publicRequest('POST', '/auth/check-email', { email }),
    businessCategories: () => publicRequest('GET', '/auth/business-categories'),
    packages:           () => publicRequest('GET', '/auth/packages'),
    me:                 () => request('GET', '/auth/me'),
    // Sign-up email verification — "Verify your email" banner (PosAuthApiController verifyEmail / resendEmailVerification)
    verifyEmail:        (otp) => request('POST', '/auth/email/verify', { otp }),
    resendEmailVerification: () => request('POST', '/auth/email/resend'),
    startPaymentCheckout: (paymentId) => request('POST', '/auth/payment/checkout-session', { payment_id: paymentId }),
    paymentStatus:        (paymentId) => request('GET', `/auth/payment/${paymentId}/status`),
    paymentHistory:       () => request('GET', '/auth/payment/history'),
    cancelBillingSubscription: () => request('POST', '/auth/payment/subscription/cancel'),
    resumeBillingSubscription: () => request('POST', '/auth/payment/subscription/resume'),
    paymentDetail:        (paymentId) => request('GET', `/auth/payment/${paymentId}`),
    // Free trial → real plan (PosPlanApiController)
    planInfo:     ()          => request('GET', '/auth/plan'),
    planPreview:  (packageId) => request('GET', `/auth/plan/${packageId}/preview`),
    planTrial:    ()          => request('POST', '/auth/plan/trial', { platform: 'desktop' }),
    planChange:   (packageId, body) => request('POST', `/auth/plan/${packageId}`, body),
    updateProfile:      (body) => request('PUT', '/auth/profile', body),
    updatePassword:     (body) => request('PUT', '/auth/password', body),
    // Profile photo — upload goes through electronAPI.apiUpload (multipart "files[]").
    profileAvatarUploadPath: '/auth/profile/avatar',
    deleteProfileAvatar: () => request('DELETE', '/auth/profile/avatar'),

    // Business selection
    businesses:      ()     => request('GET',  '/businesses'),
    createBusiness:  (body) => request('POST', '/businesses', body),
    branches:        ()     => request('GET',  '/online/branches'),

    // POS catalog
    bootstrap:    (search, catId, pg, filters) => {
      const p = new URLSearchParams({ q: search, category: catId || '', page: pg });
      if (filters?.stockStatus)  p.set('stock_status',  filters.stockStatus);
      if (filters?.brandId)      p.set('brand_id',      filters.brandId);
      if (filters?.recentSales)  p.set('recent_sales',  '1');
      if (filters?.discountOnly) p.set('discount_only', '1');
      if (filters?.rentalOnly)   p.set('rental_only',   '1');
      if (filters?.dynamicOnly)  p.set('dynamic_only',  '1');
      if (filters?.perPage)      p.set('per_page',      filters.perPage);
      if (filters?.sort && filters.sort !== 'name_asc') p.set('sort', filters.sort);
      // 'group': main products only, variants picked in a popup (POS grid, Inventory list)
      if (filters?.variants)     p.set('variants',      filters.variants);
      return request('GET', `/online/bootstrap?${p.toString()}`);
    },
    // Product variants
    productVariantCards:   (parentId)       => request('GET',    `/online/products?parent=${parentId}&per_page=100`),
    productVariants:       (id)             => request('GET',    `/online/products/${id}/variants`),
    saveProductVariants:   (id, body)       => request('PUT',    `/online/products/${id}/variants`, body),
    deleteProductVariant:  (id, variantId)  => request('DELETE', `/online/products/${id}/variants/${variantId}`),
    productAttributes:     ()               => request('GET',    '/product-attributes'),
    productAttributeProducts:(id)           => request('GET',    `/product-attributes/${id}/products`),
    createProductAttribute:(body)           => request('POST',   '/product-attributes', body),
    updateProductAttribute:(id, body)       => request('PATCH',  `/product-attributes/${id}`, body),
    deleteProductAttribute:(id)             => request('DELETE', `/product-attributes/${id}`),
    campaignProducts: () => request('GET', '/online/sale-campaigns/products'),
    productSearch:(q, perPage)    => request('GET', `/online/products?q=${encodeURIComponent(q || '')}&per_page=${perPage || 20}`),
    barcodeProducts:(q)           => request('GET', `/online/barcodes/products${q ? `?q=${encodeURIComponent(q)}` : ''}`),
    barcodeGenerateSkus:(ids)     => request('POST', '/online/barcodes/generate-skus', { product_ids: ids }),
    productsByIds:    (ids)        => request('GET', `/online/products/by-ids?ids=${ids.join(',')}`), // max 100
    product:          (id)         => request('GET', `/online/products/${id}`),
    productSalesChart:  (id, period) => request('GET', `/online/products/${id}/sales-chart?period=${period || 'weekly'}`),
    productStockHistory:(id)        => request('GET', `/online/products/${id}/stock-history`),
    updateLayerSellingPrice: (productId, layerId, price) =>
      request('PATCH', `/online/products/${productId}/stock-layers/${layerId}/selling-price`, { selling_unit_price: price }),
    updateLayerWholesalePrice: (productId, layerId, price) =>
      request('PATCH', `/online/products/${productId}/stock-layers/${layerId}/wholesale-price`, { wholesale_unit_price: price }),
    updateLayerCostPrice: (productId, layerId, cost) =>
      request('PATCH', `/online/products/${productId}/stock-layers/${layerId}/cost-price`, { unit_cost: cost }),
    updateLayerBarcode: (productId, layerId, barcode) =>
      request('PATCH', `/online/products/${productId}/stock-layers/${layerId}/barcode`, { batch_sku: barcode }),
    productBySku: (sku)               => request('GET',  `/online/products/sku/${encodeURIComponent(sku)}`),
    // Serial number tracking (js/serials.js)
    productSerials: (id, { status = '', q = '', limit = 500, branch_id } = {}) =>
      request('GET', `/online/products/${id}/serials?status=${encodeURIComponent(status)}&q=${encodeURIComponent(q)}&limit=${limit}${branch_id ? `&branch_id=${encodeURIComponent(branch_id)}` : ''}`),
    addProductSerials:    (id, serials, layerId = null) => request('POST', `/online/products/${id}/serials`, { serial_numbers: serials, ...(layerId ? { product_stock_layer_id: layerId } : {}) }),
    deleteProductSerial:  (id, serialId) => request('DELETE', `/online/products/${id}/serials/${serialId}`),
    serialLookup:         (q)  => request('GET',  `/online/serials/lookup?q=${encodeURIComponent(q || '')}`),
    serialConflicts:      ()   => request('GET',  '/online/serials/conflicts'),
    resolveSerialConflict:(saleItemId, serial) => request('POST', `/online/serials/conflicts/${saleItemId}`, { serial_number: serial || null }),
    backfillBatchSkus: (productId)    => request('POST', `/online/products/${productId}/backfill-batch-skus`),
    checkout:     (body)              => request('POST', '/online/checkout', body),
    createProduct: (body)              => request('POST',   '/online/products', body),
    importProducts:(rows, branchIds = []) => request('POST', '/online/products/import', { rows, branch_ids: branchIds }),
    importCheckSkus:(skus) => request('POST', '/online/products/import/check-skus', { skus }),
    exportProducts:(filters = {}, page = 1, perPage = 1000, ids = []) => {
      const p = new URLSearchParams({ page, per_page: perPage });
      if (filters.q)           p.set('q',            filters.q);
      if (filters.catId)       p.set('category',     filters.catId);
      if (filters.brandId)     p.set('brand_id',     filters.brandId);
      if (filters.stockStatus) p.set('stock_status', filters.stockStatus);
      if (filters.sort)        p.set('sort',         filters.sort);
      ids.forEach(id => p.append('ids[]', id));
      return request('GET', `/online/products/export?${p.toString()}`);
    },
    updateProduct: (id, body)          => request('PATCH',  `/online/products/${id}`, body),
    quickSetupProduct: (id, body)      => request('POST',   `/online/products/${id}/quick-setup`, body),
    deleteProduct: (id)                => request('DELETE', `/online/products/${id}`),

    // Invoices
    // extra: { date_from, date_to, date_field: 'issue'|'due', payment_method } - empty values are left out
    invoices:       (q, status, extra) => request('GET', `/invoices?q=${encodeURIComponent(q||'')}&status=${status||'all'}${_qsExtra(extra)}`),
    invoice:        (id)        => request('GET',    `/invoices/${id}`),
    createInvoice:  (body)      => request('POST',   '/invoices', body),
    updateInvoice:  (id, body)  => request('PATCH',  `/invoices/${id}`, body),
    invoiceEnableShare: (id)    => request('POST',   `/invoices/${id}/enable-share`),
    invoiceSent:    (id)        => request('POST',   `/invoices/${id}/mark-sent`),
    invoicePaid:    (id)        => request('POST',   `/invoices/${id}/mark-paid`),
    invoiceOverdue: (id)        => request('POST',   `/invoices/${id}/mark-overdue`),
    invoiceCancel:  (id)        => request('POST',   `/invoices/${id}/cancel`),
    deleteInvoice:  (id)        => request('DELETE', `/invoices/${id}`),

    // Quotations
    // extra: { date_from, date_to, validity: 'valid'|'expired' } - empty values are left out
    quotations:      (q, status, extra) => request('GET', `/quotations?q=${encodeURIComponent(q||'')}&status=${status||'all'}${_qsExtra(extra)}`),
    quotation:       (id)        => request('GET',    `/quotations/${id}`),
    createQuotation: (body)      => request('POST',   '/quotations', body),
    updateQuotation: (id, body)  => request('PATCH',  `/quotations/${id}`, body),
    quotationSent:   (id)        => request('POST',   `/quotations/${id}/mark-sent`),
    quotationAccept: (id)        => request('POST',   `/quotations/${id}/accept`),
    quotationReject: (id)        => request('POST',   `/quotations/${id}/reject`),
    deleteQuotation: (id)        => request('DELETE', `/quotations/${id}`),
    // Quotation Setup — server copy used for CRM / emailed quotation PDFs
    quotationSetup:     ()       => request('GET',    '/quotation-setup'),
    saveQuotationSetup: (body)   => request('PUT',    '/quotation-setup', body),
    // Inventory > Print Setup - how purchase orders and GRNs print: { po, grn }
    purchasePrintSetup:     ()     => request('GET',  '/purchase-print-setup'),
    savePurchasePrintSetup: (body) => request('PUT',  '/purchase-print-setup', body),

    // Sales Orders
    salesOrders:          (q, status, extra) => request('GET', `/sales-orders?q=${encodeURIComponent(q||'')}&status=${status||'all'}${_qsExtra(extra)}`),
    salesOrder:           (id)        => request('GET',    `/sales-orders/${id}`),
    createSalesOrder:     (body)      => request('POST',   '/sales-orders', body),
    updateSalesOrder:     (id, body)  => request('PATCH',  `/sales-orders/${id}`, body),
    confirmSalesOrder:    (id)        => request('POST',   `/sales-orders/${id}/confirm`),
    processSalesOrder:    (id)        => request('POST',   `/sales-orders/${id}/process`),
    completeSalesOrder:   (id)        => request('POST',   `/sales-orders/${id}/complete`),
    cancelSalesOrder:     (id)        => request('POST',   `/sales-orders/${id}/cancel`),
    deleteSalesOrder:     (id)        => request('DELETE', `/sales-orders/${id}`),

    // Customer Subscriptions
    subscriptions:        (q, status, extra) => request('GET', `/subscriptions?q=${encodeURIComponent(q||'')}&status=${status||'all'}${_qsExtra(extra)}`),
    subscription:         (id)        => request('GET',    `/subscriptions/${id}`),
    customerSubscriptions:(customerId)=> request('GET',    `/customers/${customerId}/subscriptions`),
    customerWarranties:   (customerId)=> request('GET',    `/customers/${customerId}/warranties`),
    customerCreditSales:  (customerId)=> request('GET',    `/customers/${customerId}/credit-sales`),
    customerCreditPayment:(customerId, body) => request('POST', `/customers/${customerId}/credit-payments`, body),
    customerRentals:      (customerId)=> request('GET',    `/product-rentals?customer_id=${encodeURIComponent(customerId)}&status=all&per_page=100`),
    cancelSubscription:   (id)        => request('POST',   `/subscriptions/${id}/cancel`),
    pauseSubscription:    (id)        => request('POST',   `/subscriptions/${id}/pause`),
    resumeSubscription:   (id)        => request('POST',   `/subscriptions/${id}/resume`),
    renewSubscription:    (id)        => request('POST',   `/subscriptions/${id}/renew`),
    notifySubscription:   (id)        => request('POST',   `/subscriptions/${id}/notify`),

    // Product Rentals
    productRentals:       (q, status, extra) => request('GET', `/product-rentals?q=${encodeURIComponent(q||'')}&status=${status||'all'}${_qsExtra(extra)}`),
    // Sales → Report window: one report per Sales tab (sales/reports/{report}); format: pdf | csv
    salesTabReport:        (report, params = {})         => request('GET', `/sales/reports/${report}?${new URLSearchParams(Object.entries(params).filter(([, v]) => v !== '' && v != null)).toString()}`),
    // One report row in full (items, payments, schedule...); History's id is the Y-m-d day
    salesTabReportRecord:  (report, id, params = {})     => request('GET', `/sales/reports/${report}/record/${encodeURIComponent(id)}?${new URLSearchParams(Object.entries(params).filter(([, v]) => v !== '' && v != null)).toString()}`),
    salesTabReportExportPath: (report, format, params = {}) => `/sales/reports/${report}/${format}?${new URLSearchParams(Object.entries(params).filter(([, v]) => v !== '' && v != null)).toString()}`,
    productRental:        (id)        => request('GET',    `/product-rentals/${id}`),
    returnProductRental:  (id)        => request('POST',   `/product-rentals/${id}/return`),

    // End of Day
    eodStatus:  () => request('GET',  '/eod'),
    eodSettle:  () => request('POST', '/eod/settle'),

    // Today Summary
    todaySummary: () => request('GET', '/today-summary'),

    // Sales
    sales:          (q, limit)        => request('GET',  `/sales?q=${encodeURIComponent(q)}${limit ? '&limit='+limit : ''}`),
    sale:           (id)              => request('GET',  `/sales/${id}`),
    pendingCredits: ()                => request('GET',  '/sales/pending-credits'),
    voidSale:     (id)                => request('POST', `/sales/${id}/void`),
    salesHistory: (params)            => {
      const p = new URLSearchParams();
      if (params?.q)         p.set('q',         params.q);
      if (params?.status)    p.set('status',     params.status);
      if (params?.channel)   p.set('channel',    params.channel);
      if (params?.date_from) p.set('date_from',  params.date_from);
      if (params?.date_to)   p.set('date_to',    params.date_to);
      if (params?.payment_method) p.set('payment_method', params.payment_method);
      if (params?.page)      p.set('page',       String(params.page));
      return request('GET', `/sales/history?${p.toString()}`);
    },
    processReturn:(id, body)          => request('POST', `/sales/${id}/return`, body),
    // Revert a bill entered by mistake — body: { reason, notes }
    revertSale:         (id, body)    => request('POST', `/sales/${id}/revert`, body),
    saleRevertReasons:  ()            => request('GET',  '/sale-reverts/reasons'),
    saleRevert:         (id)          => request('GET',  `/sale-reverts/${id}`),
    saleReverts:        (params)      => {
      const p = new URLSearchParams();
      Object.entries(params || {}).forEach(([k, v]) => { if (v !== undefined && v !== null && v !== '') p.set(k, String(v)); });
      return request('GET', `/sale-reverts?${p.toString()}`);
    },
    // Customer cheques taken at checkout (Sales → Cheques, Customers → Cheques)
    saleCheques:        (params)      => {
      const p = new URLSearchParams();
      Object.entries(params || {}).forEach(([k, v]) => { if (v !== undefined && v !== null && v !== '') p.set(k, String(v)); });
      return request('GET', `/sale-cheques?${p.toString()}`);
    },
    saleCheque:         (id)          => request('GET',  `/sale-cheques/${id}`),
    // body: { deposit_account_id?, notes? } — falls back to the POS default deposit account
    claimSaleCheque:    (id, body)    => request('POST', `/sale-cheques/${id}/claim`, body || {}),
    bounceSaleCheque:   (id, body)    => request('POST', `/sale-cheques/${id}/bounce`, body),
    returnReasons:()                  => request('GET',  '/online/return-reasons'),

    // Finance — expenses / bills / profit
    expensesOverview: ()              => request('GET',    '/expenses/overview'),
    profitReport:     (period)        => request('GET',    `/profit-report?period=${period}`),
    // Finance → Sales Reports: { date_from, date_to, branch_id ('' | id | 'none'), counter_id, group_by,
    //   source, status, q, page, per_page, export }
    // `kind`: '' = summary, 'products' (today back 30 days only, + source), 'customers'
    salesReport:      (params, kind = '') => {
      const p = new URLSearchParams();
      Object.entries(params || {}).forEach(([k, v]) => { if (v !== undefined && v !== null && v !== '') p.set(k, String(v)); });
      return request('GET', `/reports/sales${kind ? `/${kind}` : ''}?${p.toString()}`);
    },
    payrollOverview:  ()              => request('GET',    '/payroll-overview'),
    businessFlowSummary: ()           => request('GET',    '/business-flow/summary'),
    createBill:   (body)              => request('POST',   '/expenses/bills', body),
    bills:        ()                  => request('GET',    '/expenses/bills'),
    bill:         (id)                => request('GET',    `/expenses/bills/${id}`),
    payBill:      (id, body)          => request('POST',   `/expenses/bills/${id}/pay`, body),
    deleteBill:   (id)                => request('DELETE', `/expenses/bills/${id}`),

    // Finance — loans
    loans:        ()                  => request('GET',    '/loans'),
    loan:         (id)                => request('GET',    `/loans/${id}`),
    createLoan:   (body)              => request('POST',   '/loans', body),
    payLoan:      (id, body)          => request('POST',   `/loans/${id}/pay`, body),
    deleteLoan:   (id)                => request('DELETE', `/loans/${id}`),
    banks:         ()       => request('GET',  '/banks'),
    bankTypes:     ()       => request('GET',  '/bank-types'),
    accounts:      ()       => request('GET',  '/accounts'),
    createAccount: (body)   => request('POST', '/accounts', body),
    settingsGet:    ()     => request('GET',   '/online/settings'),
    settingsUpdate: (data) => request('PATCH', '/online/settings', data),
    features:       ()     => request('GET',   '/online/features'),
    updateFeatures: (data) => request('PUT',   '/online/features', data),
    featureReviews:        (key)       => request('GET',  `/features/${encodeURIComponent(key)}/reviews`),
    submitFeatureReview:   (key, data) => request('POST', `/features/${encodeURIComponent(key)}/reviews`, data),
    featureReviewsSummary: ()          => request('GET',  '/features/reviews/summary'),
    syncStatus:     ()     => request('GET',   '/online/sync-status'),
    billTargets:  ()                  => request('GET',  '/expenses/bill-assignment-targets'),
    // Finance — flow overview
    financeFlow:    ()         => request('GET', '/finance/flow'),
    financeOverview: ()        => request('GET', '/finance/overview'),

    // Notifications
    notifications: (params) => {
      const p = new URLSearchParams();
      if (params?.status) p.set('status', params.status);
      if (params?.limit)  p.set('limit',  String(params.limit));
      if (params?.types)  p.set('types',  params.types.join(','));
      p.set('tz', Intl.DateTimeFormat().resolvedOptions().timeZone || ''); // hotel alerts come at an hour of the day
      return request('GET', `/notifications?${p.toString()}`);
    },
    notificationMarkRead:      (id)   => request('POST', `/notifications/${id}/read`, {}),
    notificationMarkUnread:    (id)   => request('POST', `/notifications/${id}/unread`, {}),
    notificationsMarkAllRead:  ()     => request('POST', '/notifications/read-all', {}),
    notificationDelete:        (id)   => request('DELETE', `/notifications/${id}`),
    notificationsClearAll:     ()     => request('DELETE', '/notifications/clear-all'),
    notificationSettings:      ()     => request('GET', '/notifications/settings'),
    notificationSettingsUpdate:(data) => request('PUT', '/notifications/settings', data),

    // Finance — properties
    propertyList:   ()         => request('GET',    '/properties'),
    createProperty: (body)     => request('POST',   '/properties', body),
    deleteProperty: (id)       => request('DELETE', `/properties/${id}`),

    // Finance — rentals
    rentalList:   ()                  => request('GET',    '/rentals'),
    createRental: (body)              => request('POST',   '/rentals', body),
    rental:       (id)                => request('GET',  `/rentals/${id}`),
    payRental:    (id, body)          => request('POST', `/rentals/${id}/pay`, body),
    deleteRental: (id)                => request('DELETE', `/rentals/${id}`),
    rentals:      ()                  => request('GET',  '/expenses/rentals'),
    modifications:      ()             => request('GET',    '/expenses/modifications'),
    modification:       (id)           => request('GET',    `/expenses/modifications/${id}`),
    createModification: (body)         => request('POST',   '/expenses/modifications', body),
    deleteModification: (id)           => request('DELETE', `/expenses/modifications/${id}`),
    investments:        ()             => request('GET',    '/expenses/investments'),
    investment:         (id)           => request('GET',    `/expenses/investments/${id}`),
    createInvestment:   (body)         => request('POST',   '/expenses/investments', body),
    contributeInvestment: (id, body)   => request('POST',   `/expenses/investments/${id}/contribute`, body),
    deleteInvestment:   (id)           => request('DELETE', `/expenses/investments/${id}`),

    budgets:              ()           => request('GET',    '/budgets'),
    budget:                (id)        => request('GET',    `/budgets/${id}`),
    createBudget:           (body)     => request('POST',   '/budgets', body),
    updateBudget:           (id, body) => request('PUT',     `/budgets/${id}`, body),
    updateBudgetItems:      (id, body) => request('PUT',     `/budgets/${id}/items`, body),
    updateBudgetViewPeriod: (id, body) => request('PATCH',   `/budgets/${id}/view-period`, body),
    activateBudget:         (id)       => request('POST',   `/budgets/${id}/activate`),
    deactivateBudget:       (id)       => request('POST',   `/budgets/${id}/deactivate`),
    deleteBudget:           (id)       => request('DELETE', `/budgets/${id}`),
    budgetSpending:         (id)       => request('GET',    `/budgets/${id}/spending`),
    budgetActuals:          (id)       => request('GET',    `/budgets/${id}/actuals`),
    createBudgetActual:     (id, body) => request('POST',   `/budgets/${id}/actuals`, body),
    deleteBudgetActual:     (id, actualId) => request('DELETE', `/budgets/${id}/actuals/${actualId}`),

    // HR
    employees:      ()     => request('GET',  '/hr/employees'),
    employee:       (id)   => request('GET',  `/hr/employees/${id}`),
    employeeLeave:  (id, year) => request('GET', `/hr/employees/${id}/leave${year ? '?year=' + year : ''}`),
    employeeBills:  (id)   => request('GET',  `/hr/employees/${id}/bills`),
    createEmployee: (body) => request('POST', '/hr/employees', body),
    updateEmployeeField: (id, body) => request('PATCH', `/hr/employees/${id}`, body),
    // HR — employee system access (team invitation to sign in to this business)
    employeeAccess:       (id)       => request('GET',    `/hr/employees/${id}/access`),
    grantEmployeeAccess:  (id, role) => request('POST',   `/hr/employees/${id}/access`, { role }),
    resendEmployeeAccess: (id)       => request('POST',   `/hr/employees/${id}/access/resend`),
    revokeEmployeeAccess: (id)       => request('DELETE', `/hr/employees/${id}/access`),
    departments:      ()     => request('GET',    '/hr/departments'),
    createDepartment: (body) => request('POST',   '/hr/departments', body),
    deleteDepartment: (id)   => request('DELETE', `/hr/departments/${id}`),
    department:       (id)   => request('GET',    `/hr/departments/${id}`),
    departmentBills:  (id)   => request('GET',    `/hr/departments/${id}/bills`),
    updateDepartmentSalaryRange: (id, body) => request('PATCH', `/hr/departments/${id}/salary-range`, body),
    updateDepartmentLeadership:  (id, body) => request('PATCH', `/hr/departments/${id}/leadership`, body),
    jobTitles:      ()     => request('GET',  '/hr/job-titles'),

    // HR — Positions (job titles)
    positions:      ()     => request('GET',    '/hr/job-titles'),
    createPosition: (body) => request('POST',   '/hr/job-titles', body),
    updatePosition: (id, body) => request('PUT', `/hr/job-titles/${id}`, body),
    deletePosition: (id)   => request('DELETE', `/hr/job-titles/${id}`),

    // HR — Leave requests (give leave, approve / reject)
    leaveRequests:  (params = {}) => request('GET', '/hr/leave-requests' + (Object.keys(params).length ? '?' + new URLSearchParams(params) : '')),
    previewLeave:   (body)        => request('POST',   '/hr/leave-requests/preview', body),
    createLeave:    (body)        => request('POST',   '/hr/leave-requests', body),
    decideLeave:    (id, status)  => request('PATCH',  `/hr/leave-requests/${id}/status`, { status }),
    deleteLeave:    (id)          => request('DELETE', `/hr/leave-requests/${id}`),

    // HR — Leave rules (annual / casual / sick / short leave entitlements)
    leavePolicies:      ()         => request('GET',    '/hr/leave-policies'),
    createLeavePolicy:  (body)     => request('POST',   '/hr/leave-policies', body),
    updateLeavePolicy:  (id, body) => request('PUT',    `/hr/leave-policies/${id}`, body),
    deleteLeavePolicy:  (id)       => request('DELETE', `/hr/leave-policies/${id}`),

    // HR — Settings (working schedule + custom fields)
    hrSettings:       ()      => request('GET',  '/hr/settings'),
    hrSettingsUpdate: (body)  => request('PUT',  '/hr/settings', body),

    // HR — Attendance
    attendance:      (params = {}) => request('GET', '/hr/attendance' + (Object.keys(params).length ? '?' + new URLSearchParams(params) : '')),
    importAttendance: (rows)  => request('POST', '/hr/attendance/import', { rows }),
    attendanceGaps:   (params) => request('GET',  '/hr/attendance/gaps?' + new URLSearchParams(params)),
    resolveAttendanceGaps: (items, allowOverride) => request('POST', '/hr/attendance/gaps/resolve', { items, allow_override: !!allowOverride }),

    // HR — Allowance types
    allowanceTypes:      ()     => request('GET',    '/hr/allowance-types'),
    createAllowanceType: (body) => request('POST',   '/hr/allowance-types', body),
    deleteAllowanceType: (id)   => request('DELETE', `/hr/allowance-types/${id}`),

    // HR — Payroll rule sets
    payrollRuleSets:        ()            => request('GET',    '/hr/payroll/rule-sets'),
    createPayrollRuleSet:   (body)        => request('POST',   '/hr/payroll/rule-sets', body),
    payrollRuleSet:         (id)          => request('GET',    `/hr/payroll/rule-sets/${id}`),
    updatePayrollRuleSet:   (id, body)    => request('PATCH',  `/hr/payroll/rule-sets/${id}`, body),
    deletePayrollRuleSet:   (id)          => request('DELETE', `/hr/payroll/rule-sets/${id}`),
    createPayrollRule:      (rsId, body)  => request('POST',   `/hr/payroll/rule-sets/${rsId}/rules`, body),
    updatePayrollRule:      (rsId, rId, body) => request('PATCH', `/hr/payroll/rule-sets/${rsId}/rules/${rId}`, body),
    deletePayrollRule:      (rsId, rId)   => request('DELETE', `/hr/payroll/rule-sets/${rsId}/rules/${rId}`),
    payrollTemplates:       ()            => request('GET',    '/hr/payroll/templates'),
    installPayrollTemplate: (key)         => request('POST',   `/hr/payroll/templates/${encodeURIComponent(key)}/install`),

    // HR — Payroll cycles
    payrollCycles:        ()              => request('GET',    '/hr/payroll/cycles'),
    createPayrollCycle:   (body)          => request('POST',   '/hr/payroll/cycles', body),
    payrollCycle:         (id)            => request('GET',    `/hr/payroll/cycles/${id}`),
    deletePayrollCycle:   (id)            => request('DELETE', `/hr/payroll/cycles/${id}`),
    computePayrollCycle:  (id, body)      => request('POST',   `/hr/payroll/cycles/${id}/compute`, body),
    finalizePayrollCycle: (id)            => request('POST',   `/hr/payroll/cycles/${id}/finalize`),
    payrollPayment:       (id, body)      => request('POST',   `/hr/payroll/cycles/${id}/payment`, body),
    payrollSalarySheet:   (id)            => request('GET',    `/hr/payroll/cycles/${id}/salary-sheet`),
    recomputePayrollItem: (cId, iId, body) => request('POST',  `/hr/payroll/cycles/${cId}/items/${iId}/recompute`, body),

    // Design Studio
    designs:        (type)        => request('GET',    `/design-studio/designs${type ? '?type='+encodeURIComponent(type) : ''}`),
    createDesign:   (body)        => request('POST',   '/design-studio/designs', body),
    design:         (id)          => request('GET',    `/design-studio/designs/${id}`),
    updateDesign:   (id, body)    => request('PATCH',  `/design-studio/designs/${id}`, body),
    deleteDesign:   (id)          => request('DELETE', `/design-studio/designs/${id}`),
    designAiChat:   (message)     => request('POST',   '/design-studio/ai-chat', { message }),
    proposals:      ()            => request('GET',    '/design-studio/proposals'),
    proposalPages:  (group)       => request('GET',    `/design-studio/proposals/${encodeURIComponent(group)}/pages`),
    createProposal:     (body)    => request('POST',   '/design-studio/proposals', body),
    aiProposalContent:  (body)    => request('POST',   '/design-studio/proposals/ai-content', body),
    aiProposalFill:     (group, body) => request('POST', `/design-studio/proposals/${encodeURIComponent(group)}/ai-fill`, body),
    addProposalPage:    (group, body) => request('POST', `/design-studio/proposals/${encodeURIComponent(group)}/pages`, body),
    deleteProposal:     (group)   => request('DELETE', `/design-studio/proposals/${encodeURIComponent(group)}`),
    linkProposalToInvoice: (group, invoiceId) => request('POST', `/design-studio/proposals/${encodeURIComponent(group)}/link-invoice`, { invoice_id: invoiceId }),

    // Customers
    customers:      (q, page, categoryId) => request('GET',  `/customers?q=${encodeURIComponent(q || '')}&page=${page || 1}${categoryId ? `&category_id=${encodeURIComponent(categoryId)}` : ''}`),
    customer:       (id)   => request('GET',  `/customers/${id}`),
    createCustomer: (body) => request('POST', '/customers', body),
    customerIndustries: () => request('GET', '/customers/industries'),
    // opts: { duplicates: 'skip'|'update' } — duplicates of existing customers are skipped by default
    importCustomers:(rows, opts = {}) => request('POST', '/customers/import', { rows, ...opts }),
    previewCustomerImport: (rows, opts = {}) => request('POST', '/customers/import/preview', { rows, ...opts }),
    customerDuplicates: (phone, email, ignoreId) => request('GET', `/customers/duplicates?phone=${encodeURIComponent(phone || '')}&email=${encodeURIComponent(email || '')}${ignoreId ? `&ignore_id=${ignoreId}` : ''}`),
    updateCustomer: (id, body) => request('PATCH',  `/customers/${id}`, body),
    deleteCustomer: (id)   => request('DELETE', `/customers/${id}`),

    // Customer Categories
    customerCategories:      () => request('GET',    '/customer-categories'),
    createCustomerCategory:  (body) => request('POST',   '/customer-categories', body),
    updateCustomerCategory:  (id, body) => request('PATCH',  `/customer-categories/${id}`, body),
    deleteCustomerCategory:  (id)   => request('DELETE', `/customer-categories/${id}`),

    // Suppliers
    suppliers:      (q, page, categoryId) => request('GET', `/suppliers?q=${encodeURIComponent(q || '')}&page=${page || 1}${categoryId ? `&category_id=${encodeURIComponent(categoryId)}` : ''}`),
    supplier:       (id)       => request('GET',    `/suppliers/${id}`),
    supplierGoodsReceive: (id) => request('GET',    `/suppliers/${id}/goods-receive`),
    supplierCheques:      (id) => request('GET',    `/suppliers/${id}/cheques`),
    createSupplier: (body)     => request('POST',   '/suppliers', body),
    importSuppliers:(rows)     => request('POST',   '/suppliers/import', { rows }),
    updateSupplier: (id, body) => request('PATCH',  `/suppliers/${id}`, body),
    deleteSupplier: (id)       => request('DELETE', `/suppliers/${id}`),

    // Supplier Categories
    supplierCategories:      () => request('GET',    '/supplier-categories'),
    createSupplierCategory:  (body) => request('POST',   '/supplier-categories', body),
    updateSupplierCategory:  (id, body) => request('PATCH',  `/supplier-categories/${id}`, body),
    deleteSupplierCategory:  (id)   => request('DELETE', `/supplier-categories/${id}`),
    // Product Units
    units:          ()              => request('GET',    '/units'),
    createUnit:     (body)          => request('POST',   '/units', body),
    updateUnit:     (id, body)      => request('PATCH',  `/units/${id}`, body),
    deleteUnit:     (id)            => request('DELETE', `/units/${id}`),

    // File Manager
    fileManagerBrowse: (folderId, imagesOnly) => request('GET', `/online/file-manager?folder=${folderId||''}&images_only=${imagesOnly?1:0}`),
    // Uploads go through electronAPI.apiUpload (multipart "files[]"), one file per call
    fileManagerUploadPath:   (folderId)       => `/online/file-manager/upload${folderId ? `?folder_id=${folderId}` : ''}`,
    fileManagerDelete:       (id)             => request('DELETE', `/online/file-manager/${id}`),
    fileManagerCreateFolder: (name, parentId) => request('POST',   '/online/file-manager/folders', { name, parent_id: parentId || null }),
    fileManagerDeleteFolder: (id)             => request('DELETE', `/online/file-manager/folders/${id}`),

    // Product Brands
    productBrands:       (q, status)  => request('GET',    `/brands?q=${encodeURIComponent(q||'')}&status=${status||''}`),
    productBrandCreate:  (body)       => request('POST',   '/brands', body),
    productBrandUpdate:  (id, body)   => request('PATCH',  `/brands/${id}`, body),
    productBrandDelete:  (id)         => request('DELETE', `/brands/${id}`),

    // Product Countries (Country of Origin / Country of Manufacture)
    productCountries:      (q, status) => request('GET',    `/product-countries?q=${encodeURIComponent(q||'')}&status=${status||''}`),
    productCountryCreate:  (body)      => request('POST',   '/product-countries', body),
    productCountryUpdate:  (id, body)  => request('PATCH',  `/product-countries/${id}`, body),
    productCountryDelete:  (id)        => request('DELETE', `/product-countries/${id}`),

    // Product Discounts
    discounts:             (q, status)     => request('GET',    `/discounts?q=${encodeURIComponent(q||'')}&status=${status||''}`),
    // includeMain: also list main products ("Polo (all variants)") - discount and
    // campaign pickers only; the stock transfer picker leaves it off.
    discountProductOpts:   (q, includeMain = false) => request('GET', `/discounts/product-options?q=${encodeURIComponent(q||'')}${includeMain ? '&include_main=1' : ''}`),
    createDiscount:        (body)          => request('POST',   '/discounts', body),
    updateDiscount:        (id, body)      => request('PATCH',  `/discounts/${id}`, body),
    deleteDiscount:        (id)            => request('DELETE', `/discounts/${id}`),

    // Sale Campaigns
    saleCampaigns:       (q, status) => request('GET',    `/sale-campaigns?q=${encodeURIComponent(q||'')}&status=${status||''}`),
    saleCampaign:        (id)        => request('GET',    `/sale-campaigns/${id}`),
    createSaleCampaign:  (body)      => request('POST',   '/sale-campaigns', body),
    updateSaleCampaign:  (id, body)  => request('PATCH',  `/sale-campaigns/${id}`, body),
    deleteSaleCampaign:  (id)        => request('DELETE', `/sale-campaigns/${id}`),

    // Gift Cards
    giftCards:            (q, status) => request('GET',    `/gift-cards?q=${encodeURIComponent(q||'')}&status=${status||''}`),
    giftCard:             (id)        => request('GET',    `/gift-cards/${id}`),
    giftCardLookup:       (code)      => request('GET',    `/gift-cards/lookup?code=${encodeURIComponent(code||'')}`),
    giftCardGenerateCode: ()          => request('GET',    '/gift-cards/generate-code'),
    createGiftCard:       (body)      => request('POST',   '/gift-cards', body),
    updateGiftCard:       (id, body)  => request('PATCH',  `/gift-cards/${id}`, body),
    deleteGiftCard:       (id)        => request('DELETE', `/gift-cards/${id}`),
    giftCardGroups:       (q, status) => request('GET',    `/gift-card-groups?q=${encodeURIComponent(q||'')}&status=${status||''}`),
    giftCardGroup:        (id)        => request('GET',    `/gift-card-groups/${id}`),
    updateGiftCardGroup:  (id, body)  => request('PATCH',  `/gift-card-groups/${id}`, body),
    deleteGiftCardGroup:  (id)        => request('DELETE', `/gift-card-groups/${id}`),
    addGiftCardsToGroup:  (id, qty)   => request('POST',   `/gift-card-groups/${id}/cards`, { quantity: qty }),

    // Coupons — one shared code per coupon, usable `quantity` times
    coupons:              (q, status) => request('GET',    `/coupons?q=${encodeURIComponent(q||'')}&status=${status||''}`),
    coupon:               (id)        => request('GET',    `/coupons/${id}`),
    couponLookup:         (code)      => request('GET',    `/coupons/lookup?code=${encodeURIComponent(code||'')}`),
    couponGenerateCode:   ()          => request('GET',    '/coupons/generate-code'),
    createCoupon:         (body)      => request('POST',   '/coupons', body),
    updateCoupon:         (id, body)  => request('PATCH',  `/coupons/${id}`, body),
    deleteCoupon:         (id)        => request('DELETE', `/coupons/${id}`),

    // Product Categories
    categories:             (q, status, page) => request('GET',    `/categories?q=${encodeURIComponent(q||'')}&status=${status||''}&page=${page||1}`),
    categoryParentOpts:     (excludeId)       => request('GET',    `/categories/parent-options${excludeId ? '?exclude='+excludeId : ''}`),
    generateAiCategories:   (description)     => request('POST',   '/categories/generate-ai', { description }),
    createCategory:         (body)            => request('POST',   '/categories', body),
    updateCategory:         (id, body)        => request('PATCH',  `/categories/${id}`, body),
    deleteCategory:         (id)              => request('DELETE', `/categories/${id}`),

    // Stock Audits
    stockAudits:      (page)          => request('GET',    `/stock-audits?page=${page||1}`),
    stockAudit:       (id)            => request('GET',    `/stock-audits/${id}`),
    createStockAudit: (body)          => request('POST',   '/stock-audits', body),
    saveAuditLines:   (id, body)      => request('PUT',    `/stock-audits/${id}/lines`, body),
    finalizeAudit:    (id)            => request('POST',   `/stock-audits/${id}/finalize`),
    deleteAudit:      (id)            => request('DELETE', `/stock-audits/${id}`),

    // Stock Transfers
    stockTransfers:       (page, q) => request('GET', `/stock-transfers?page=${page||1}&q=${encodeURIComponent(q||'')}`),
    stockTransfer:        (id)   => request('GET',  `/stock-transfers/${id}`),
    createStockTransfer:  (body) => request('POST', '/stock-transfers', body),
    receiveStockTransfer: (id)   => request('POST', `/stock-transfers/${id}/receive`, {}),
    cancelStockTransfer:  (id)   => request('POST', `/stock-transfers/${id}/cancel`, {}),

    // Cheques
    cheques:       (filter)           => request('GET',  `/cheques?filter=${filter||'all'}`),
    clearCheque:   (id, body)         => request('POST', `/cheques/${id}/clear`, body || {}),

    // Goods Receive Notes
    grns:              (q, payment, kind) => request('GET',  `/grns?q=${encodeURIComponent(q||'')}&payment=${payment||'all'}${kind ? `&kind=${kind}` : ''}`),
    grn:               (id)               => request('GET',  `/grns/${id}`),
    payGrn:            (id, body)         => request('POST', `/grns/${id}/pay`, body),
    approveGrn:        (id)               => request('POST', `/grns/${id}/approve`, {}),
    rejectGrn:         (id)               => request('POST', `/grns/${id}/reject`,  {}),
    grnForm:           (purchaseId)       => request('GET',  `/purchase-orders/${purchaseId}/grn-form`),
    createGrn:         (purchaseId, body) => request('POST', `/purchase-orders/${purchaseId}/grns`, body),
    createDirectGrn:   (body)             => request('POST', `/grns`, body),
    grnPermissions:    ()                 => request('GET',  `/grn-permissions`),
    saveGrnPermissions:(body)             => request('PUT',  `/grn-permissions`, body),

    purchaseOrders:(q, status)        => request('GET',  `/purchase-orders?q=${encodeURIComponent(q||'')}&status=${status||''}`),
    purchaseOrder: (id)               => request('GET',  `/purchase-orders/${id}`),
    createPO:     (body)              => request('POST', '/purchase-orders', body),
    placePO:      (id)                => request('POST', `/purchase-orders/${id}/place`),
    receivePO:    (id)                => request('POST', `/purchase-orders/${id}/receive`),
    cancelPO:     (id)                => request('POST', `/purchase-orders/${id}/cancel`),

    // Restaurant Orders
    rstBootstrap:      ()                 => request('GET',   '/restaurant/orders/bootstrap'),
    rstItemStatuses:   (qs)              => request('GET',   `/restaurant/orders/item-statuses?${qs}`),
    rstOrders:         (q, status, page, type, per) => request('GET', `/restaurant/orders?q=${encodeURIComponent(q||'')}&status=${status||'all'}&page=${page||1}&type=${type||'all'}${_qsExtra({ per_page: per })}`),
    rstUpdateDelivery: (id, body)         => request('PATCH', `/restaurant/orders/${id}/delivery`, body),
    rstBillDiscount:   (orderIds, body)   => request('POST',  '/restaurant/orders/discount', { order_ids: orderIds, ...body }),
    rstOrderCharges:   (id, waived)       => request('PATCH', `/restaurant/orders/${id}/charges`, { service_charge_waived: !!waived }),
    rstSettings:       ()                 => request('GET',   '/restaurant/settings'),
    rstSaveSettings:   (body)             => request('PUT',   '/restaurant/settings', body),
    // Delivery services (js/restaurant-delivery-services.js). body: { services: [...], default_id }
    rstDeliveryServices:     ()           => request('GET',   '/restaurant/delivery-services'),
    rstSaveDeliveryServices: (body)       => request('PUT',   '/restaurant/delivery-services', body),
    // Outsourced items (js/restaurant-outsource.js): their stock, GRNs, returns and waste
    rstOutsourceItems:      ()          => request('GET',   '/restaurant/outsource/items'),
    rstOutsourceGrns:       (f = {})    => request('GET',   `/restaurant/outsource/grns?page=${f.page || 1}${_qsExtra({ q: f.q, payment: f.payment, supplier_id: f.supplier_id, from: f.from, to: f.to, per_page: f.per_page })}`),
    rstOutsourceGrn:        (body)      => request('POST',  '/restaurant/outsource/grns', body),
    rstOutsourceReturnable: (grnId)     => request('GET',   `/restaurant/outsource/grns/${grnId}/returnable`),
    rstOutsourceReturn:     (grnId, body) => request('POST', `/restaurant/outsource/grns/${grnId}/return`, body),
    rstOutsourceWaste:      (id, body)  => request('POST',  `/restaurant/outsource/items/${id}/waste`, body),
    // Kitchen Display settings (js/kitchen-display-manager.js)
    rstKitchenDisplay:       ()           => request('GET',   '/restaurant/kitchen-display'),
    rstKitchenDisplayUpdate: (body)       => request('PUT',   '/restaurant/kitchen-display', body),
    rstOrder:          (id)               => request('GET',   `/restaurant/orders/${id}`),
    rstTableOrders:    (tableId)          => request('GET',   `/restaurant/orders?table_id=${tableId}&status=unpaid`),
    // Every unpaid takeaway, delivery and room service order, and the orders of one of those bills
    rstOpenOrders:     (page)             => request('GET',   `/restaurant/orders?status=unpaid&type=takeaway,delivery,room_service&per_page=100&page=${page||1}`),
    rstBillOrders:     (billId)           => request('GET',   `/restaurant/orders?bill=${billId}&status=unpaid&per_page=100`),
    rstCreateOrder:    (body)             => request('POST',  '/restaurant/orders', body),
    rstOrderStatus:    (id, status, extra) => request('PATCH', `/restaurant/orders/${id}/status`, { status, ...extra }),
    rstKdsOrders:      ()                 => request('GET',   '/restaurant/orders?status=open&per_page=100&stations=1'),
    rstAddItems:       (orderId, items)   => request('POST',  `/restaurant/orders/${orderId}/items`, { items }),
    rstUpdateItemStatus:(orderId, itemId, status) => request('PATCH', `/restaurant/orders/${orderId}/items/${itemId}/status`, { status }),
    // body: { quantity, reason, food_made }; the last two once the kitchen has started
    rstRemoveItem:     (orderId, itemId, body) => request('POST', `/restaurant/orders/${orderId}/items/${itemId}/remove`, body),
    rstCompleteOrder:  (orderId, paymentMethod, amountTendered) =>
      request('POST', `/restaurant/orders/${orderId}/complete`, { payment_method: paymentMethod, amount_tendered: amountTendered }),
    rstClearOrder:     (orderId)          => request('DELETE', `/restaurant/orders/${orderId}`),
    // Split bill: pay one part (mode 'amount' with amount, or 'items' with [{order_item_id, quantity}])
    rstPayPart:        (body)             => request('POST',   '/restaurant/orders/pay-part', body),

    // Charge a whole bill to a hotel room. body: { order_ids, stay_id, total, today }
    rstRooms:          ()                 => request('GET',    '/restaurant/rooms'),
    rstChargeToRoom:   (body)             => request('POST',   '/restaurant/orders/charge-to-room', body),

    // Restaurant Menu Items
    rstMenuItems:       (q, status, catId, page, per) => {
      const p = new URLSearchParams({ q: q||'', status: status||'all', page: page||1 });
      if (catId) p.set('category', catId);
      if (per) p.set('per_page', per);
      return request('GET', `/restaurant/menu-items?${p}`);
    },
    rstCreateMenuItem:  (body)      => request('POST',   '/restaurant/menu-items', body),
    rstMenuItem:        (id)        => request('GET',    `/restaurant/menu-items/${id}`),
    rstUpdateMenuItem:  (id, body)  => request('PUT',    `/restaurant/menu-items/${id}`, body),
    rstDeleteMenuItem:  (id)        => request('DELETE', `/restaurant/menu-items/${id}`),
    rstToggleMenuItem:          (id)        => request('PATCH', `/restaurant/menu-items/${id}/toggle`, {}),
    rstMenuItemIngredients:     (id)        => request('GET',   `/restaurant/menu-items/${id}/ingredients`),
    rstSyncMenuItemIngredients: (id, body)  => request('PUT',   `/restaurant/menu-items/${id}/ingredients`, body),
    rstMenuItemOptions:         (id)        => request('GET',   `/restaurant/menu-items/${id}/options`),
    rstSaveMenuItemOptions:     (id, groups) => request('PUT',  `/restaurant/menu-items/${id}/options`, { option_groups: groups }),
    // Combos / set meals (js/restaurant-combo.js)
    rstComboDishes:             ()          => request('GET',   '/restaurant/menu-items/combo-dishes'),
    rstSaveMenuItemCombo:       (id, groups) => request('PUT',  `/restaurant/menu-items/${id}/combo`, { combo_groups: groups }),

    // Restaurant Menus: Breakfast, Lunch, Delivery (js/restaurant-menus.js)
    rstMenus:         ()           => request('GET',    '/restaurant/menus'),
    rstMenuChoices:   ()           => request('GET',    '/restaurant/menus/choices'),
    rstCreateMenu:    (body)       => request('POST',   '/restaurant/menus', body),
    rstUpdateMenu:    (id, body)   => request('PUT',    `/restaurant/menus/${id}`, body),
    rstMenuActive:    (id, active) => request('PATCH',  `/restaurant/menus/${id}/active`, { is_active: !!active }),
    rstDuplicateMenu: (id)         => request('POST',   `/restaurant/menus/${id}/duplicate`, {}),
    rstReorderMenus:  (ids)        => request('POST',   '/restaurant/menus/reorder', { ids }),
    rstDeleteMenu:    (id)         => request('DELETE', `/restaurant/menus/${id}`),

    // Restaurant Menu Designer: public menu pages, QR code, printed menu (js/menu-designer.js)
    rstMenuDesigner:        ()     => request('GET',  '/restaurant/menu-designer'),
    rstMenuDesignerSave:    (body) => request('PUT',  '/restaurant/menu-designer', body),
    rstMenuDesignerPreview: (body) => request('POST', '/restaurant/menu-designer/preview', body),

    // Restaurant Menu Categories
    rstMenuCats:          (q)         => request('GET',    `/restaurant/menu-categories?q=${encodeURIComponent(q||'')}`),
    rstCreateMenuCat:     (body)      => request('POST',   '/restaurant/menu-categories', body),
    rstUpdateMenuCat:     (id, body)  => request('PUT',    `/restaurant/menu-categories/${id}`, body),
    rstDeleteMenuCat:     (id)        => request('DELETE', `/restaurant/menu-categories/${id}`),
    rstReorderMenuCats:   (ids)       => request('POST',   '/restaurant/menu-categories/reorder', { ids }),

    // Restaurant Ingredients
    rstIngredients:             (q)         => request('GET',    `/restaurant/ingredients?q=${encodeURIComponent(q||'')}`),
    rstCreateIngredient:        (body)      => request('POST',   '/restaurant/ingredients', body),
    rstUpdateIngredient:        (id, body)  => request('PUT',    `/restaurant/ingredients/${id}`, body),
    rstDeleteIngredient:        (id)        => request('DELETE', `/restaurant/ingredients/${id}`),
    rstStockIn:                 (id, body)  => request('POST',   `/restaurant/ingredients/${id}/stock-in`, body),
    rstWaste:                   (id, body)  => request('POST',   `/restaurant/ingredients/${id}/waste`, body),
    rstSaveStockCount:          (body)      => request('POST',   '/restaurant/stock-counts', body),
    rstIngredientExpiry:        (id, body)  => request('PUT',    `/restaurant/ingredients/${id}/expiry`, body),
    rstIngredientExpiryWaste:   (id, batch) => request('POST',   `/restaurant/ingredients/${id}/expiry/${batch}/waste`, {}),
    rstIngredientTransactions:  (id, page, per) => request('GET', `/restaurant/ingredients/${id}/transactions?page=${page||1}${_qsExtra({ per_page: per })}`),
    rstWasteList:               (f = {})    => request('GET',    `/restaurant/waste?from=${f.from}&to=${f.to}${_qsExtra({ tz: f.tz, source: f.source, reason: f.reason, q: f.q, page: f.page, per_page: f.per_page })}`),
    rstWasteEntry:              (id, tz)    => request('GET',    `/restaurant/waste/${id}${tz ? `?tz=${encodeURIComponent(tz)}` : ''}`),

    // Ingredient Purchase Orders
    rstPoList:       (status, page, q, per) => request('GET', `/restaurant/purchase-orders?status=${status||'all'}&page=${page||1}&q=${encodeURIComponent(q||'')}${_qsExtra({ per_page: per })}`),
    rstPoShow:       (id)           => request('GET',    `/restaurant/purchase-orders/${id}`),
    rstPoCreate:     (body)         => request('POST',   '/restaurant/purchase-orders', body),
    rstPoUpdate:     (id, body)     => request('PUT',    `/restaurant/purchase-orders/${id}`, body),
    rstPoPlace:      (id)           => request('POST',   `/restaurant/purchase-orders/${id}/place-order`, {}),
    rstPoCancel:     (id)           => request('POST',   `/restaurant/purchase-orders/${id}/cancel`, {}),
    rstPoDelete:     (id)           => request('DELETE', `/restaurant/purchase-orders/${id}`),
    rstPoCreateGrn:  (id, body)     => request('POST',   `/restaurant/purchase-orders/${id}/grn`, body),

    // Restaurant Tables
    rstTables:              ()          => request('GET',    '/restaurant/tables'),
    rstCreateTable:         (body)      => request('POST',   '/restaurant/tables', body),
    rstUpdateTable:         (id, body)  => request('PUT',    `/restaurant/tables/${id}`, body),
    rstDeleteTable:         (id)        => request('DELETE', `/restaurant/tables/${id}`),
    rstMoveTable:           (id, to, merge) => request('POST', `/restaurant/tables/${id}/move`, { to_table_id: to, merge }),
    rstDineInBills:         ()          => request('GET',    '/restaurant/orders?status=unpaid&type=dine_in&per_page=100'),
    rstSaveTablePositions:  (positions) => request('POST',   '/restaurant/tables/positions', { positions }),

    // Restaurant Reports (js/restaurant-reports.js)
    rstReport:              (report, f = {}) => request('GET', `/restaurant/reports/${report}?from=${f.from}&to=${f.to}${_qsExtra({ type: f.type, view: f.view, tz: f.tz })}`),
    rstReportExportPath:    (report, format, f = {}) => `/restaurant/reports/${report}/${format}?from=${f.from}&to=${f.to}${_qsExtra({ type: f.type, view: f.view, tz: f.tz })}`,
    rstReportTarget:        (target)    => request('PUT',    '/restaurant/reports/food-cost-target', { target }),

    // Restaurant Reservations (js/restaurant-reservations.js)
    rstReservations:        (f = {})    => request('GET',    `/restaurant/reservations?page=${f.page || 1}${_qsExtra({ q: f.q, status: f.status, range: f.range, today: f.today, per_page: f.per_page })}`),
    rstCreateReservation:   (body)      => request('POST',   '/restaurant/reservations', body),
    rstUpdateReservation:   (id, body)  => request('PUT',    `/restaurant/reservations/${id}`, body),
    rstTableBoard:          (today)     => request('GET',    `/restaurant/reservations/board?today=${today}`),
    rstReservationStatus:   (id, status, opts = {}) => request('PATCH', `/restaurant/reservations/${id}/status`, { status, ...opts }),
    rstDeleteReservation:   (id)        => request('DELETE', `/restaurant/reservations/${id}`),

    hotelAlerts:     (today)    => request('GET',    `/hotel/alerts?today=${today}`), // red numbers on the tabs (js/hotel-tab.js)
    // The guest page behind the QR code in a room (js/hotel-guest-page.js)
    hotelGuestNews:      ()     => request('GET',  '/hotel/alerts/guest'), // what guests just sent
    hotelGuestPage:      ()     => request('GET',  '/hotel/guest-page'),
    hotelSaveGuestPage:  (body) => request('PUT',  '/hotel/guest-page', body),
    hotelGuestPagePreview: (body) => request('POST', '/hotel/guest-page/preview', body), // unsaved changes as HTML
    hotelRoomCodes:      (rooms) => request('POST', '/hotel/guest-page/codes', { rooms }), // the address behind each QR code
    hotelNewRoomCode:    (roomId) => request('POST', `/hotel/guest-page/rooms/${roomId}/new-qr`, {}),
    hotelNewGuestCode:   (stayId) => request('POST', `/hotel/stays/${stayId}/guest-code`, {}),
    // Hotel rooms (js/hotel-rooms.js)
    hotelRooms:      ()         => request('GET',    '/hotel/rooms'),
    hotelCreateRoom: (body)     => request('POST',   '/hotel/rooms', body),
    hotelUpdateRoom: (id, body) => request('PUT',    `/hotel/rooms/${id}`, body),
    hotelDeleteRoom: (id)       => request('DELETE', `/hotel/rooms/${id}`),
    hotelRoomStatus: (id, body) => request('PATCH',  `/hotel/rooms/${id}/status`, body),
    hotelRates:      (today)    => request('GET',    `/hotel/rates?today=${today}`),
    hotelCreateRoomType: (body)     => request('POST',   '/hotel/room-types', body),
    hotelUpdateRoomType: (id, body) => request('PUT',    `/hotel/room-types/${id}`, body),
    hotelDeleteRoomType: (id)       => request('DELETE', `/hotel/room-types/${id}`),
    hotelCreateSeason:   (body)     => request('POST',   '/hotel/seasons', body),
    hotelUpdateSeason:   (id, body) => request('PUT',    `/hotel/seasons/${id}`, body),
    hotelDeleteSeason:   (id)       => request('DELETE', `/hotel/seasons/${id}`),
    hotelCreatePackage:  (body)     => request('POST',   '/hotel/packages', body),
    hotelUpdatePackage:  (id, body) => request('PUT',    `/hotel/packages/${id}`, body),
    hotelDeletePackage:  (id)       => request('DELETE', `/hotel/packages/${id}`),
    hotelCreateExtra:    (body)     => request('POST',   '/hotel/charge-items', body),
    hotelUpdateExtra:    (id, body) => request('PUT',    `/hotel/charge-items/${id}`, body),
    hotelDeleteExtra:    (id)       => request('DELETE', `/hotel/charge-items/${id}`),
    // Stock of one item (js/hotel-stock.js)
    hotelStock:          (id, params) => request('GET',  `/hotel/charge-items/${id}/stock?${new URLSearchParams(params)}`),
    hotelStockChange:    (id, body) => request('POST',   `/hotel/charge-items/${id}/stock`, body), // { type: add | remove | count, quantity, reason }
    hotelPurchaseItems:      ()          => request('GET',  '/hotel/purchases/items'),
    hotelPurchases:          (f = {})    => request('GET',  `/hotel/purchases?page=${f.page || 1}${_qsExtra({ q: f.q, payment: f.payment, supplier_id: f.supplier_id, from: f.from, to: f.to, per_page: f.per_page })}`),
    hotelPurchase:           (body)      => request('POST', '/hotel/purchases', body),
    hotelPurchaseReturnable: (grnId)     => request('GET',  `/hotel/purchases/${grnId}/returnable`),
    hotelPurchaseReturn:     (grnId, body) => request('POST', `/hotel/purchases/${grnId}/return`, body),
    // Tour and taxi desk (js/hotel-tours.js)
    hotelTours:              (params)   => request('GET',    `/hotel/tours?${new URLSearchParams(params)}`),
    hotelTourGuests:         (q)        => request('GET',    `/hotel/tours/guests?q=${encodeURIComponent(q)}`),
    hotelToursOf:            (bookingId) => request('GET',   `/hotel/tours/booking/${bookingId}`), // booked and done, of one guest
    hotelTourCreate:         (body)     => request('POST',   '/hotel/tours', body),
    hotelTourUpdate:         (id, body) => request('PUT',    `/hotel/tours/${id}`, body),
    hotelTourStatus:         (id, body) => request('POST',   `/hotel/tours/${id}/status`, body),
    hotelTourServices:       ()         => request('GET',    '/hotel/tours/services'),
    hotelTourServiceCreate:  (body)     => request('POST',   '/hotel/tours/services', body),
    hotelTourServiceUpdate:  (id, body) => request('PUT',    `/hotel/tours/services/${id}`, body),
    hotelTourServiceDelete:  (id)       => request('DELETE', `/hotel/tours/services/${id}`),
    hotelTourCompanies:      ()         => request('GET',    '/hotel/tours/companies'),
    hotelTourCompany:        (id)       => request('GET',    `/hotel/tours/companies/${id}`),
    hotelTourCompanyCreate:  (body)     => request('POST',   '/hotel/tours/companies', body),
    hotelTourCompanyUpdate:  (id, body) => request('PUT',    `/hotel/tours/companies/${id}`, body),
    hotelTourCompanyDelete:  (id)       => request('DELETE', `/hotel/tours/companies/${id}`),
    hotelTourPayments:       (id, params) => request('GET',  `/hotel/tours/companies/${id}/payments?${new URLSearchParams(params)}`),
    hotelTourPay:            (id, body) => request('POST',   `/hotel/tours/companies/${id}/payments`, body),
    // Travel agents and companies (js/hotel-companies.js)
    hotelCompanies:          ()         => request('GET',    '/hotel/companies'),
    hotelCreateCompany:      (body)     => request('POST',   '/hotel/companies', body),
    hotelUpdateCompany:      (id, body) => request('PUT',    `/hotel/companies/${id}`, body),
    hotelDeleteCompany:      (id)       => request('DELETE', `/hotel/companies/${id}`),
    // Their monthly invoices (js/hotel-invoices.js)
    hotelInvoices:           (params)    => request('GET',  `/hotel/invoices?${new URLSearchParams(params)}`),
    hotelInvoice:            (id, today) => request('GET',  `/hotel/invoices/${id}?today=${today}`),
    hotelMakeInvoice:        (body)      => request('POST', '/hotel/invoices', body),
    hotelInvoiceDo:          (id, what, body) => request('POST', `/hotel/invoices/${id}/${what}`, body), // payments | email | cancel
    // Money from booking websites (js/hotel-websites.js)
    hotelWebsites:           (params)   => request('GET',  `/hotel/websites?${new URLSearchParams(params)}`),
    hotelWebsitePayout:      (body)     => request('POST', '/hotel/websites/payouts', body),
    hotelWebsitePayoutShow:  (id)       => request('GET',  `/hotel/websites/payouts/${id}`),
    hotelUndoWebsitePayout:  (id, body) => request('POST', `/hotel/websites/payouts/${id}/undo`, body),
    // Empty nights (js/hotel-empty-nights.js). body: { room_type_id, from, to, days, today, price }
    hotelEmptyNights:        (days, today) => request('GET',  `/hotel/empty-nights?days=${days}&today=${today}`),
    hotelSetSpecialPrice:    (body) => request('POST', '/hotel/empty-nights', body),
    hotelRemoveSpecialPrice: (body) => request('POST', '/hotel/empty-nights/remove', body),
    hotelSaveEmptyNightSettings: (body) => request('PUT', '/hotel/empty-nights/settings', body),
    hotelSaveBilling:    (body)     => request('PUT',    '/hotel/billing', body),
    hotelSaveCurrencies: (body)     => request('PUT',    '/hotel/currencies', body),
    hotelBookings:       (params)   => request('GET',    `/hotel/bookings?${new URLSearchParams(params)}`),
    hotelCreateBooking:  (body)     => request('POST',   '/hotel/bookings', body),
    // Bookings from a file (js/hotel-import.js)
    hotelImportRead:     (body)     => request('POST',   '/hotel/booking-import/read', body), // { name, content: base64 }
    hotelImportCheck:    (body)     => request('POST',   '/hotel/booking-import/check', body), // { rows, rooms, date_order, today }
    hotelImportSave:     (body)     => request('POST',   '/hotel/booking-import', body), // the same, 25 rows at most
    hotelBooking:        (id, today) => request('GET',   `/hotel/bookings/${id}?today=${today}`),
    hotelUpdateBooking:  (id, body) => request('PUT',    `/hotel/bookings/${id}`, body),
    hotelUpdateGuest:    (id, body) => request('PUT',    `/hotel/bookings/${id}/guest`, body),
    hotelBookingStatus:  (id, body) => request('PATCH',  `/hotel/bookings/${id}/status`, body),
    hotelAvailability:   (params)   => request('GET',    `/hotel/availability?${new URLSearchParams(params)}`),
    hotelPriceItems:     ()         => request('GET',    '/hotel/price-items'), // services in the Price Check window (js/hotel-price-check.js)
    hotelCalendar: (from, days, today) => request('GET', `/hotel/calendar?from=${from}&days=${days}&today=${today}`),
    hotelOverview:       (today)    => request('GET',    `/hotel/overview?today=${today}`),
    hotelFrontDesk:      (today)    => request('GET',    `/hotel/front-desk?today=${today}`),
    hotelDeskRooms:      (today)    => request('GET',    `/hotel/front-desk/rooms?today=${today}`),
    hotelCheckIn:        (id, body) => request('POST',   `/hotel/bookings/${id}/check-in`, body),
    hotelUndoCheckIn:    (id, body) => request('POST',   `/hotel/bookings/${id}/undo-check-in`, body),
    hotelCheckOut:       (id, body) => request('POST',   `/hotel/bookings/${id}/check-out`, body),
    hotelQuoteDeparture: (id, date, today) => request('GET', `/hotel/bookings/${id}/departure?check_out=${date}&today=${today}`),
    hotelChangeDeparture: (id, body) => request('PUT',   `/hotel/bookings/${id}/departure`, body),
    hotelQuoteGuests:    (id, guests, charge, today) => request('GET', `/hotel/bookings/${id}/guest-count?${new URLSearchParams([...Object.entries(guests).map(([line, n]) => [`guests[${line}]`, n]), ['charge', charge ? 1 : 0], ['today', today]])}`), // guests: { booking line id: number }
    hotelChangeGuests:   (id, body) => request('PUT',    `/hotel/bookings/${id}/guest-count`, body),
    hotelQuoteRoom:      (id, params) => request('GET',  `/hotel/bookings/${id}/rooms?${new URLSearchParams(params)}`), // one more room during the stay
    hotelAddRoom:        (id, body) => request('POST',   `/hotel/bookings/${id}/rooms`, body),
    hotelQuoteMove:      (stayId, room, today) => request('GET', `/hotel/stays/${stayId}/move?room_id=${room}&today=${today}`),
    hotelMoveStay:       (stayId, body) => request('POST', `/hotel/stays/${stayId}/move`, body),
    hotelBill:           (id, today) => request('GET',   `/hotel/bookings/${id}/bill?today=${today}`),
    hotelAddCharge:      (id, body) => request('POST',   `/hotel/bookings/${id}/charges`, body),
    hotelRemoveCharge:   (id, chargeId, body) => request('POST', `/hotel/bookings/${id}/charges/${chargeId}/remove`, body),
    hotelRemoveMeal:     (id, billId, body) => request('POST', `/hotel/bookings/${id}/restaurant-bills/${billId}/remove`, body),
    hotelSetDiscount:    (id, body) => request('PUT',    `/hotel/bookings/${id}/discount`, body),
    hotelBillTo:         (id, body) => request('PUT',    `/hotel/bookings/${id}/bill-to`, body), // { bill_to: guest | stay | all }
    hotelBillDo:         (id, what, body) => request('POST', `/hotel/bookings/${id}/bill/${what}`, body), // payments | give-back | reopen | close
    hotelSetSource:      (id, body) => request('PUT',    `/hotel/bookings/${id}/source`, body),
    hotelRemoveDiscount: (id, today) => request('DELETE', `/hotel/bookings/${id}/discount?today=${today}`),
    hotelReport: (report, params) => request('GET', `/hotel/reports/${report}?${new URLSearchParams(params)}`),
    hotelReportFilePath: (report, format, params) => `/hotel/reports/${report}/${format}?${new URLSearchParams(params)}`,
    hotelHousekeeping:         (today) => request('GET',  `/hotel/housekeeping?today=${today}`),
    hotelHousekeepingAssign:   (body)  => request('POST', '/hotel/housekeeping/assign', body),
    hotelHousekeepingSettings: (body)  => request('PUT',  '/hotel/housekeeping/settings', body),
    hotelHousekeepingDo: (roomId, what, body) => request('POST', `/hotel/housekeeping/${roomId}/${what}`, body), // start | finish | undo
    // Guest requests (js/hotel-requests.js)
    hotelRequests:        (params) => request('GET', `/hotel/requests?${new URLSearchParams(params)}`), // page, per_page and q are for the finished ones
    hotelRequestAdd:      (body) => request('POST', '/hotel/requests', body), // { stay_id, items: [{ item_id, quantity }], note }
    hotelFoodOrders:      () => request('GET', '/hotel/food-orders'), // food from the guest page that waits for an answer
    hotelFoodOrderDo:     (id, what) => request('POST', `/hotel/food-orders/${id}/${what}`, {}), // accept | decline
    hotelTourRequests:    () => request('GET', '/hotel/tour-requests'), // tours and taxis from the guest page that wait for an answer
    hotelTourRequestDo:   (id, what, body) => request('POST', `/hotel/tour-requests/${id}/${what}`, body), // accept | decline
    hotelRequestDo: (id, what, body) => request('POST', `/hotel/requests/${id}/${what}`, body), // accept | give | finish | lost | cancel
    hotelMessages:       (bookingId)       => request('GET',  `/hotel/bookings/${bookingId}/messages`),
    hotelSendMessage:    (bookingId, body) => request('POST', `/hotel/bookings/${bookingId}/messages`, body),
    hotelNotice:         (bookingId, body) => request('POST', `/hotel/bookings/${bookingId}/notice`, body), // { to, subject, text }, js/hotel-guest-mail.js
    hotelMessageSettings:     ()           => request('GET',  '/hotel/message-settings'),
    hotelSaveMessageSettings: (body)       => request('PUT',  '/hotel/message-settings', body),
    hotelProblems:        (params) => request('GET', `/hotel/housekeeping/problems?${new URLSearchParams(params)}`),
    hotelProblemReport:   (body) => request('POST', '/hotel/housekeeping/problems', body),
    hotelProblemDo: (id, what, body) => request('POST', `/hotel/housekeeping/problems/${id}/${what}`, body), // fix | reopen
    hotelCleaningHistory: (params) => request('GET', `/hotel/housekeeping/history?${new URLSearchParams(params)}`),
    hotelGuests:         (q)        => request('GET',    `/hotel/guests?q=${encodeURIComponent(q)}`),

    // User Management
    memberMe:    ()                  => request('GET',    '/me'),
    usersList:   ()                  => request('GET',    '/users'),
    usersAdd:    (body)              => request('POST',   '/users', body),
    // Package user limit — seat usage + extra-user pricing, and Stripe Checkout for N extra users
    usersSeats:         ()           => request('GET',    '/users/seats'),
    usersSeatsCheckout: (quantity)   => request('POST',   '/users/seats/checkout', { quantity }),
    usersUpdate: (memberId, body)    => request('PUT',    `/users/${memberId}`, body),
    usersRemove: (memberId)          => request('DELETE', `/users/${memberId}`),
    usersInviteResend: (inviteId)    => request('POST',   `/users/invitations/${inviteId}/resend`),
    usersInviteCancel: (inviteId)    => request('DELETE', `/users/invitations/${inviteId}`),

    // Role Management
    rolesList:   ()               => request('GET',    '/roles'),
    rolesCreate: (body)           => request('POST',   '/roles', body),
    rolesUpdate: (id, body)       => request('PUT',    `/roles/${id}`, body),
    rolesDelete: (id)             => request('DELETE', `/roles/${id}`),

    // Branch Management
    branchesList: ()         => request('GET',    '/branches'),
    branchAdd:    (body)     => request('POST',   '/branches', body),
    branchUpdate: (id, body) => request('PUT',    `/branches/${id}`, body),
    branchRemove: (id)       => request('DELETE', `/branches/${id}`),

    // Service POS
    servicePosCatalog:  (q, catId, page = 1, perPage = 21) => request('GET',  `/service/pos/catalog?q=${encodeURIComponent(q || '')}&category=${catId || ''}&page=${page}&per_page=${perPage}`),
    servicePosCheckout: (body)     => request('POST', '/service/pos/checkout', body),

    // Service management (Services tab)
    serviceRequests:           (q, status) => request('GET',   `/service/requests?q=${encodeURIComponent(q || '')}&status=${encodeURIComponent(status || '')}`),
    createServiceRequest:      (body)      => request('POST',  '/service/requests', body),
    updateServiceRequestStatus:(id, status, projectId, createTask) => request('PATCH', `/service/requests/${id}/status`, { status, ...(projectId != null ? { project_id: projectId } : {}), ...(createTask === false ? { create_task: false } : {}) }),
    serviceMgmtCatalog:        (q)         => request('GET',   `/service/catalog?q=${encodeURIComponent(q || '')}`),
    createServiceItem:         (body)      => request('POST',  '/service/catalog', body),
    serviceItemDetail:         (id)        => request('GET',   `/service/catalog/${id}`),
    updateServiceItem:         (id, body)  => request('PATCH',  `/service/catalog/${id}`, body),
    deleteServiceItem:         (id)        => request('DELETE', `/service/catalog/${id}`),
    syncServiceEmployees:      (id, body)  => request('PUT',    `/service/catalog/${id}/employees`, body),
    syncServiceProducts:       (id, body)  => request('PUT',    `/service/catalog/${id}/products`,  body),
    deleteServiceCategory:     (id)        => request('DELETE', `/service/categories/${id}`),
    serviceMgmtCategories:     ()          => request('GET',   '/service/categories'),
    createServiceCategory:     (body)      => request('POST',  '/service/categories', body),
    updateServiceCategory:     (id, body)  => request('PUT',   `/service/categories/${id}`, body),

    // Repair / job orders (Services → Jobs, POS → Jobs). Paths must match offline.js warm paths.
    jobStatuses:         ()          => request('GET',    '/jobs/statuses'),
    createJobStatus:     (body)      => request('POST',   '/jobs/statuses', body),
    updateJobStatus:     (id, body)  => request('PUT',    `/jobs/statuses/${id}`, body),
    deleteJobStatus:     (id)        => request('DELETE', `/jobs/statuses/${id}`),
    reorderJobStatuses:  (ids)       => request('POST',   '/jobs/statuses/reorder', { ids }),
    jobTemplates:        ()          => request('GET',    '/jobs/templates'),
    createJobTemplate:   (body)      => request('POST',   '/jobs/templates', body),
    updateJobTemplate:   (id, body)  => request('PUT',    `/jobs/templates/${id}`, body),
    deleteJobTemplate:   (id)        => request('DELETE', `/jobs/templates/${id}`),
    jobOrders:           (q, status, page, perPage) => request('GET', `/jobs/orders?q=${encodeURIComponent(q || '')}&status=${encodeURIComponent(status || '')}&page=${page || 1}${perPage ? `&per_page=${perPage}` : ''}`),
    jobOrder:            (id)        => request('GET',    `/jobs/orders/${id}`),
    createJobOrder:      (body)      => request('POST',   '/jobs/orders', body),
    updateJobOrder:      (id, body)  => request('PUT',    `/jobs/orders/${id}`, body),
    changeJobOrderStatus:(id, body)  => request('POST',   `/jobs/orders/${id}/status`, body),
    addJobOrderPayment:  (id, body)  => request('POST',   `/jobs/orders/${id}/payments`, body),

    guideChat:  (message, conversationId)          => request('POST', '/guide/chat',  { message, conversation_id: conversationId || null }),
    guideVoice: (audio, mime_type, conversationId) => request('POST', '/guide/voice', { audio, mime_type, conversation_id: conversationId || null }),
    guideConversations:    ()   => request('GET', '/guide/conversations'),
    guideConversationShow: (id) => request('GET', `/guide/conversations/${id}`),
    guideConversationDelete: (id) => request('DELETE', `/guide/conversations/${id}`),

    // CRM permissions
    crmPermissions:          ()                => request('GET',    '/crm/permissions'),
    crmMyPermissions:        ()                => request('GET',    '/crm/permissions/me'),
    crmSaveUserPermissions:  (userId, body)    => request('PUT',    `/crm/permissions/users/${userId}`, body),
    crmResetUserPermissions: (userId)          => request('DELETE', `/crm/permissions/users/${userId}`),
    crmSaveRolePermissions:  (roleId, body)    => request('PUT',    `/crm/permissions/roles/${roleId}`, body),
    crmResetRolePermissions: (roleId)          => request('DELETE', `/crm/permissions/roles/${roleId}`),
    // CRM org structure (admin only)
    crmOrg:                      ()                    => request('GET',    '/crm/org'),
    crmAddDepartmentMember:      (departmentId, body)  => request('POST',   `/crm/org/departments/${departmentId}/members`, body),
    crmUpdateDepartmentMember:   (memberId, body)      => request('PUT',    `/crm/org/members/${memberId}`, body),
    crmRemoveDepartmentMember:   (memberId)            => request('DELETE', `/crm/org/members/${memberId}`),
    crmCreateDivision:           (departmentId, body)  => request('POST',   `/crm/org/departments/${departmentId}/divisions`, body),
    crmUpdateDivision:           (divisionId, body)    => request('PUT',    `/crm/org/divisions/${divisionId}`, body),
    crmDeleteDivision:           (divisionId)          => request('DELETE', `/crm/org/divisions/${divisionId}`),
    crmSaveDepartmentSettings:   (departmentId, body)  => request('PUT',    `/crm/org/departments/${departmentId}/settings`, body),
    crmLinkDepartmentPipeline:   (departmentId, projectId) => request('POST', `/crm/org/departments/${departmentId}/pipeline`, { project_id: projectId || null }),
    crmUnlinkDepartmentPipeline: (departmentId, projectId) => request('DELETE', `/crm/org/departments/${departmentId}/pipelines/${projectId}`),
    crmSettings:                 ()                    => request('GET',    '/crm/settings'),
    crmSaveSettings:             (body)                => request('PUT',    '/crm/settings', body),
    // Marketing inbox
    crmBadgeCounts:       ()                   => request('GET',    '/crm/badge-counts'),
    crmInbox:             (filter, q)          => request('GET',    `/crm/inbox?filter=${encodeURIComponent(filter||'all')}&q=${encodeURIComponent(q||'')}`),
    crmInboxLead:         (leadId)             => request('GET',    `/crm/inbox/leads/${leadId}`),
    crmInboxUpdateLead:   (leadId, body)       => request('PUT',    `/crm/inbox/leads/${leadId}`, body),
    crmInboxVerify:       (leadId)             => request('POST',   `/crm/inbox/leads/${leadId}/verify`),
    crmInboxClearReview:  (leadId)             => request('POST',   `/crm/inbox/leads/${leadId}/review`),
    crmInboxForward:      (leadId, body)       => request('POST',   `/crm/inbox/leads/${leadId}/forward`, body),
    crmInboxMerge:        (leadId, targetId)   => request('POST',   `/crm/inbox/leads/${leadId}/merge`, { target_lead_id: targetId }),
    // Lead bulk upload — the file goes through electronAPI.apiUpload (multipart "files[]"),
    // the template / error rows through electronAPI.downloadFile.
    crmLeadImports:          ()               => request('GET',    '/crm/lead-imports'),
    crmLeadImport:           (id)             => request('GET',    `/crm/lead-imports/${id}`),
    crmLeadImportDepartments:(id, mapping)    => request('POST',   `/crm/lead-imports/${id}/departments`, { mapping }),
    crmLeadImportPreview:    (id, body)       => request('POST',   `/crm/lead-imports/${id}/preview`, body),
    crmLeadImportRun:        (id)             => request('POST',   `/crm/lead-imports/${id}/run`),
    crmLeadImportDiscard:    (id)             => request('DELETE', `/crm/lead-imports/${id}`),
    crmLeadImportUploadPath:   '/crm/lead-imports',
    crmLeadImportTemplatePath: '/crm/lead-imports/template',
    crmLeadImportErrorsPath: (id)             => `/crm/lead-imports/${id}/errors`,
    // CRM
    crmProjects:     ()                   => request('GET',    '/crm/projects'),
    crmCreateProject:(body)               => request('POST',   '/crm/projects', body),
    crmDeleteProject:(projectId)          => request('DELETE', `/crm/projects/${projectId}`),
    crmForceDeleteProject:(projectId, confirmName) => request('POST', `/crm/projects/${projectId}/force-delete`, { confirm_name: confirmName }),
    crmPipeline:     (projectId)          => request('GET',    `/crm/projects/${projectId}/pipeline`),
    crmCustomDataLeads: (projectId)       => request('GET',    `/crm/projects/${projectId}/custom-data-leads`),
    crmProjectContacts: (projectId, q, stageId, source) => request('GET', `/crm/projects/${projectId}/contacts?q=${encodeURIComponent(q||'')}&stage_id=${encodeURIComponent(stageId||'')}&source=${encodeURIComponent(source||'')}`),
    crmStages:       (projectId)          => request('GET',    `/crm/projects/${projectId}/stages`),
    crmCreateStage:  (projectId, body)    => request('POST',   `/crm/projects/${projectId}/stages`, body),
    crmUpdateStage:  (projectId, stageId, body) => request('PUT', `/crm/projects/${projectId}/stages/${stageId}`, body),
    crmDeleteStage:  (projectId, stageId) => request('DELETE', `/crm/projects/${projectId}/stages/${stageId}`),
    crmUpdateStageBehaviours: (projectId, stageId, body) => request('PUT', `/crm/projects/${projectId}/stages/${stageId}/behaviours`, body),
    crmBulkDeleteStages: (projectId, ids) => request('POST', `/crm/projects/${projectId}/stages/bulk-delete`, { ids }),
    crmSetChecklistItem:    (leadId, item, done)      => request('POST', `/crm/leads/${leadId}/checklist`, { item, done }),
    crmApproveStageMove:   (leadId, requestId)       => request('POST', `/crm/leads/${leadId}/stage-requests/${requestId}/approve`),
    crmRejectStageMove:     (leadId, requestId, note) => request('POST', `/crm/leads/${leadId}/stage-requests/${requestId}/reject`, { note }),
    crmCustomStatuses:     ()           => request('GET',    '/crm/custom-statuses'),
    crmCreateCustomStatus:  (body)       => request('POST',   '/crm/custom-statuses', body),
    crmUpdateCustomStatus:  (id, body)   => request('PUT',    `/crm/custom-statuses/${id}`, body),
    crmDeleteCustomStatus:  (id)         => request('DELETE', `/crm/custom-statuses/${id}`),
    crmRestoreStandardStages:(projectId) => request('POST', `/crm/projects/${projectId}/stages/restore-standard`),
    crmReorderStages:    (projectId, ids)              => request('POST',   `/crm/projects/${projectId}/stages/reorder`, { ids }),
    crmStageMailTemplate:       (projectId, stageId)       => request('GET',    `/crm/projects/${projectId}/stages/${stageId}/mail-template`),
    crmSaveStageMailTemplate:   (projectId, stageId, body) => request('PUT',    `/crm/projects/${projectId}/stages/${stageId}/mail-template`, body),
    crmDeleteStageMailTemplate: (projectId, stageId)       => request('DELETE', `/crm/projects/${projectId}/stages/${stageId}/mail-template`),
    crmSendStageMail:           (projectId, stageId)       => request('POST',   `/crm/projects/${projectId}/stages/${stageId}/mail-template/send`),
    crmCreateLead:   (projectId, body)    => request('POST',   `/crm/projects/${projectId}/leads`, body),
    crmUpdateLead:   (leadId, body)       => request('PUT',    `/crm/leads/${leadId}`, body),
    // extra: { lost_reason_id, lost_reason } for a lost stage, { reason } for a stage that asks for one
    crmMoveLead:     (leadId, stageId, extra = {}) => request('POST', `/crm/leads/${leadId}/move-stage`, { stage_id: stageId, ...extra }),
    crmHoldLead:     (leadId, reason)     => request('POST',   `/crm/leads/${leadId}/hold`, { reason: reason || null }),
    crmResumeLead:   (leadId)             => request('POST',   `/crm/leads/${leadId}/resume`),
    crmConvertLead:  (leadId)             => request('POST',   `/crm/leads/${leadId}/convert`),
    crmStatuses:     ()                   => request('GET',    '/crm/statuses'),
    crmLostReasons:  ()                   => request('GET',    '/crm/lost-reasons'),
    crmLeadSources:  ()                   => request('GET',    '/crm/lead-sources'),
    crmDeleteLead:   (leadId)             => request('DELETE', `/crm/leads/${leadId}`),
    crmLeadHistory:  (leadId)             => request('GET',    `/crm/leads/${leadId}/history`),
    // Lead workspace: assignees (+ history), unified timeline, internal messages, files, tasks.
    // Files upload through electronAPI.apiUpload (multipart "files[]"); downloads through
    // electronAPI.downloadFile and image previews through electronAPI.fetchDataUrl.
    crmLeadWorkspace:         (leadId)                 => request('GET',    `/crm/leads/${leadId}/workspace`),
    crmLeadAssignees:         (leadId)                 => request('GET',    `/crm/leads/${leadId}/assignees`),
    crmLeadSummary:           (leadId)                 => request('GET',    `/crm/leads/${leadId}/summary`),
    crmLeadNotificationsRead: (leadId, types = null)   => request('POST',   `/crm/leads/${leadId}/notifications/read`, { types }),
    crmSyncLeadAssignees:     (leadId, body)           => request('PUT',    `/crm/leads/${leadId}/assignees`, body),
    crmAddLeadAssignees:      (leadId, body)           => request('POST',   `/crm/leads/${leadId}/assignees`, body),
    crmRemoveLeadAssignee:    (leadId, userId)         => request('DELETE', `/crm/leads/${leadId}/assignees/${userId}`),
    crmPrimaryLeadAssignee:   (leadId, userId)         => request('POST',   `/crm/leads/${leadId}/assignees/${userId}/primary`),
    crmLeadTimeline:          (leadId, types)          => request('GET',    `/crm/leads/${leadId}/timeline${types ? `?types=${encodeURIComponent(types)}` : ''}`),
    crmLeadMessages:          (leadId)                 => request('GET',    `/crm/leads/${leadId}/messages`),
    crmPostLeadMessage:       (leadId, body)           => request('POST',   `/crm/leads/${leadId}/messages`, body),
    crmUpdateLeadMessage:     (leadId, messageId, body) => request('PUT',   `/crm/leads/${leadId}/messages/${messageId}`, body),
    crmDeleteLeadMessage:     (leadId, messageId)      => request('DELETE', `/crm/leads/${leadId}/messages/${messageId}`),
    crmLeadAttachments:       (leadId)                 => request('GET',    `/crm/leads/${leadId}/attachments`),
    crmDeleteLeadAttachment:  (leadId, attachmentId)   => request('DELETE', `/crm/leads/${leadId}/attachments/${attachmentId}`),
    crmLeadAttachmentUploadPath:   (leadId)                       => `/crm/leads/${leadId}/attachments`,
    crmLeadAttachmentDownloadPath: (leadId, attachmentId, inline) => `/crm/leads/${leadId}/attachments/${attachmentId}/download${inline ? '?inline=1' : ''}`,
    crmLeadTasks:             (leadId)                 => request('GET',    `/crm/leads/${leadId}/tasks`),
    crmCreateLeadTask:        (leadId, body)           => request('POST',   `/crm/leads/${leadId}/tasks`, body),
    // The signed-in user's signature, printed in "Approved by" on quotations they approve — upload via electronAPI.apiUpload (multipart "files[]")
    crmProfile:                ()                      => request('GET', '/crm/profile'),
    crmUpdateProfile:          (body)                  => request('PUT', '/crm/profile', body),
    crmProfileSignatureUploadPath: '/crm/profile/signature',
    crmDeleteProfileSignature: ()                      => request('DELETE', '/crm/profile/signature'),
    // Admin only: any person's profile & signature
    crmProfiles:               ()                      => request('GET', '/crm/profiles'),
    crmUserProfile:            (userId)                => request('GET', `/crm/profiles/${userId}`),
    crmUpdateUserProfile:      (userId, body)          => request('PUT', `/crm/profiles/${userId}`, body),
    crmUserSignatureUploadPath: (userId)               => `/crm/profiles/${userId}/signature`,
    crmDeleteUserSignature:    (userId)                => request('DELETE', `/crm/profiles/${userId}/signature`),
    // Lead quotations (PosCrmLeadQuotationApiController): build from inventory → submit → head approves → PDF → send
    crmLeadQuotations:        (leadId)                 => request('GET',    `/crm/leads/${leadId}/quotations`),
    crmLeadQuotation:         (leadId, id)             => request('GET',    `/crm/leads/${leadId}/quotations/${id}`),
    crmCreateLeadQuotation:   (leadId, body)           => request('POST',   `/crm/leads/${leadId}/quotations`, body),
    crmUpdateLeadQuotation:   (leadId, id, body)       => request('PUT',    `/crm/leads/${leadId}/quotations/${id}`, body),
    crmLeadQuotationStock:    (leadId, body)           => request('POST',   `/crm/leads/${leadId}/quotations/stock-check`, body),
    crmLeadQuotationCustomers:(leadId, q)              => request('GET',    `/crm/leads/${leadId}/quotations/customers?q=${encodeURIComponent(q)}`),
    crmQuotationBrands:       (leadId)                 => request('GET',    `/crm/leads/${leadId}/quotations/catalog/brands`),
    crmQuotationModels:       (leadId, brandId)        => request('GET',    `/crm/leads/${leadId}/quotations/catalog/models?brand_id=${encodeURIComponent(brandId)}`),
    crmQuotationSearch:       (leadId, q)              => request('GET',    `/crm/leads/${leadId}/quotations/catalog/search?q=${encodeURIComponent(q)}`),
    crmQuotationProductInfo:  (leadId, productId)      => request('GET',    `/crm/leads/${leadId}/quotations/catalog/products/${productId}`),
    // Delivery terms (PosCrmDeliveryTermApiController) — the editor's Delivery dropdown; all=true includes inactive ones
    crmDeliveryTerms:         (all = false)            => request('GET',    `/crm/delivery-terms${all ? '?all=1' : ''}`),
    crmCreateDeliveryTerm:    (body)                   => request('POST',   `/crm/delivery-terms`, body),
    crmUpdateDeliveryTerm:    (id, body)               => request('PUT',    `/crm/delivery-terms/${id}`, body),
    crmDeleteDeliveryTerm:    (id)                     => request('DELETE', `/crm/delivery-terms/${id}`),
    crmReorderDeliveryTerms:  (ids)                    => request('POST',   `/crm/delivery-terms/reorder`, { ids }),
    crmReviseLeadQuotation:   (leadId, id)             => request('POST',   `/crm/leads/${leadId}/quotations/${id}/revise`),
    // action: submit | approve | return | reject — body { comment }
    crmLeadQuotationAction:   (leadId, id, action, body) => request('POST', `/crm/leads/${leadId}/quotations/${id}/${action}`, body),
    crmSendLeadQuotation:     (leadId, id, body)       => request('POST',   `/crm/leads/${leadId}/quotations/${id}/send`, body),
    crmLeadQuotationPdfPath:  (leadId, id)             => `/crm/leads/${leadId}/quotations/${id}/pdf`,
    // Negotiation: body { response: accept|reject|discount_request, requested_discount?, notes?, lost_reason_id?, lost_reason? }
    crmLeadQuotationRespond:  (leadId, id, body)       => request('POST',   `/crm/leads/${leadId}/quotations/${id}/responses`, body),
    crmLeadQuotationVersions: (leadId, id)             => request('GET',    `/crm/leads/${leadId}/quotations/${id}/versions`),
    crmLeadQuotationDiff:     (leadId, id, againstId)  => request('GET',    `/crm/leads/${leadId}/quotations/${id}/diff${againstId ? `?against=${againstId}` : ''}`),
    crmCustomerQuotationVersions: (customerId, id)     => request('GET',    `/crm/customers/${customerId}/quotations/${id}/versions`),
    crmQuotationApprovals:    ()                       => request('GET',    '/crm/quotation-approvals'),
    // Revision control: an issued quotation changes only through a request the head approves
    crmRequestQuotationRevision: (leadId, id, reason)  => request('POST',   `/crm/leads/${leadId}/quotations/${id}/revision-requests`, { reason }),
    // action: approve | reject | cancel — body { comment }
    crmQuotationRevisionAction: (leadId, id, requestId, action, body) => request('POST', `/crm/leads/${leadId}/quotations/${id}/revision-requests/${requestId}/${action}`, body || {}),
    crmQuotationRevisionInbox:  ()                     => request('GET',    '/crm/quotation-revision-requests'),
    // Closing a lead: Won (+ invoice / sales order / project), Lost (lost reason), Reopen (head / admin)
    crmLeadCloseOptions:      (leadId)                 => request('GET',    `/crm/leads/${leadId}/close-options`),
    crmLeadWon:               (leadId, body)           => request('POST',   `/crm/leads/${leadId}/won`, body),
    crmLeadLost:              (leadId, body)           => request('POST',   `/crm/leads/${leadId}/lost`, body),
    crmLeadReopen:            (leadId, reason)         => request('POST',   `/crm/leads/${leadId}/reopen`, { reason }),
    // Follow-ups: my / team list (scope mine|team, status pending|overdue|today|done|all), the lead's tab, log one
    crmFollowUps:             (scope, status)          => request('GET',    `/crm/follow-ups?scope=${scope || 'mine'}&status=${status || 'pending'}`),
    crmLeadFollowUps:         (leadId)                 => request('GET',    `/crm/leads/${leadId}/follow-ups`),
    crmCreateLeadFollowUp:    (leadId, body)           => request('POST',   `/crm/leads/${leadId}/follow-ups`, body),
    crmLogFollowUp:           (id, body)               => request('POST',   `/crm/follow-ups/${id}/log`, body),
    crmCancelFollowUp:        (id)                     => request('POST',   `/crm/follow-ups/${id}/cancel`),
    crmNotificationPrefs:     ()                       => request('GET',    '/crm/notification-preferences'),
    crmSaveNotificationPrefs: (body)                   => request('PUT',    '/crm/notification-preferences', body),
    // Daily inquiry management: status pop-up, allocation record, limit exceptions, daily reports
    crmInquiryStatus:         (date)                   => request('GET',    `/crm/inquiries/status${date ? `?date=${encodeURIComponent(date)}` : ''}`),
    crmInquiryAllocations:    (params = {})            => request('GET',    `/crm/inquiries/allocations?${new URLSearchParams(Object.entries(params).filter(([, v]) => v !== '' && v != null)).toString()}`),
    crmInquiryExceptions:     (date)                   => request('GET',    `/crm/inquiries/exceptions${date ? `?date=${encodeURIComponent(date)}` : ''}`),
    crmGrantInquiryException: (body)                   => request('POST',   '/crm/inquiries/exceptions', body),
    crmRevokeInquiryException:(id)                     => request('DELETE', `/crm/inquiries/exceptions/${id}`),
    crmInquiryReports:        (params = {})            => request('GET',    `/crm/inquiries/reports?${new URLSearchParams(Object.entries(params).filter(([, v]) => v !== '' && v != null)).toString()}`),
    crmInquiryReport:         (id)                     => request('GET',    `/crm/inquiries/reports/${id}`),
    crmGenerateInquiryReports:(body)                   => request('POST',   '/crm/inquiries/reports/generate', body),
    crmReviewInquiryReport:   (id, note)               => request('POST',   `/crm/inquiries/reports/${id}/review`, { note }),
    crmSendInquiryReport:     (id, refresh = false)    => request('POST',   `/crm/inquiries/reports/${id}/send`, { refresh }),
    crmLeadInquiryCapacity:   (leadId)                 => request('GET',    `/crm/leads/${leadId}/inquiry-capacity`),
    // Management dashboard (admin, CEO, heads) — params: from, to, department_id, division_id, user_id, source
    crmDashboard:             (params = {})            => request('GET',    `/crm/reports/dashboard?${new URLSearchParams(Object.entries(params).filter(([, v]) => v !== '' && v != null)).toString()}`),
    crmDashboardExportPath:   (format, params = {})    => `/crm/reports/dashboard/${format}?${new URLSearchParams(Object.entries(params).filter(([, v]) => v !== '' && v != null)).toString()}`,
    // Sales analysis report (ribbon → Report) — dashboard params plus group_by, status, search; format: pdf | csv
    crmSalesAnalysis:         (params = {})            => request('GET',    `/crm/reports/sales-analysis?${new URLSearchParams(Object.entries(params).filter(([, v]) => v !== '' && v != null)).toString()}`),
    crmSalesAnalysisExportPath: (format, params = {})  => `/crm/reports/sales-analysis/${format}?${new URLSearchParams(Object.entries(params).filter(([, v]) => v !== '' && v != null)).toString()}`,
    crmCustomerHistory:       (params = {})            => request('GET',    `/crm/reports/customer-history?${new URLSearchParams(Object.entries(params).filter(([, v]) => v !== '' && v != null)).toString()}`),
    // Row-level CRM audit log — admins only
    crmAuditLogs:             (params = {})            => request('GET',    `/crm/audit-logs?${new URLSearchParams(Object.entries(params).filter(([, v]) => v !== '' && v != null)).toString()}`),
    crmProjectHistory: (projectId, params = {}) => request('GET', `/crm/projects/${projectId}/history?${new URLSearchParams(Object.entries(params).filter(([, v]) => v !== '' && v != null)).toString()}`),
    crmProjectHistoryFlow: (projectId, params = {}) => request('GET', `/crm/projects/${projectId}/history/flow?${new URLSearchParams(Object.entries(params).filter(([, v]) => v !== '' && v != null)).toString()}`),
    crmOverview:     ()                 => request('GET',    '/crm/overview'),
    crmContacts:     (q)                => request('GET',    `/crm/contacts?q=${encodeURIComponent(q||'')}`),
    crmCustomer:     (customerId)       => request('GET',    `/crm/customers/${customerId}`),
    crmTasks:        (filter)             => request('GET',    `/crm/tasks?filter=${filter||'open'}`),
    crmCreateTask:   (body)               => request('POST',   '/crm/tasks', body),
    crmCompleteTask: (taskId)             => request('POST',   `/crm/tasks/${taskId}/complete`),
    crmReopenTask:   (taskId)             => request('POST',   `/crm/tasks/${taskId}/reopen`),
    crmDeleteTask:   (taskId)             => request('DELETE', `/crm/tasks/${taskId}`),
    // CRM Forms
    crmForms:             (projectId)                 => request('GET',    `/crm/projects/${projectId}/forms`),
    crmCreateForm:        (projectId, body)           => request('POST',   `/crm/projects/${projectId}/forms`, body),
    crmManualEntryForm:   (projectId)                 => request('POST',   `/crm/projects/${projectId}/forms/manual-entry`),
    crmGetForm:           (projectId, formId)         => request('GET',    `/crm/projects/${projectId}/forms/${formId}`),
    crmUpdateForm:        (projectId, formId, body)   => request('PUT',    `/crm/projects/${projectId}/forms/${formId}`, body),
    crmSetDefaultForm:    (projectId, formId)         => request('POST',   `/crm/projects/${projectId}/forms/${formId}/default`),
    crmSubmitFormLead:    (projectId, formId, body)   => request('POST',   `/crm/projects/${projectId}/forms/${formId}/submit-lead`, body),
    crmPublishForm:       (projectId, formId)         => request('POST',   `/crm/projects/${projectId}/forms/${formId}/publish`),
    crmUnpublishForm:     (projectId, formId)         => request('POST',   `/crm/projects/${projectId}/forms/${formId}/unpublish`),
    crmDeleteForm:        (projectId, formId)         => request('DELETE', `/crm/projects/${projectId}/forms/${formId}`),
    crmFormTemplates:     ()                          => request('GET',    '/crm/form-templates'),
    // CRM Website & API window
    crmWebsiteApi:          ()       => request('GET',    '/crm/website-api'),
    crmWebsiteApiKeys:      ()       => request('GET',    '/crm/website-api/keys'),
    crmWebsiteApiKeyCreate: (body)   => request('POST',   '/crm/website-api/keys', body),
    crmWebsiteApiKeyToggle: (id)     => request('PATCH',  `/crm/website-api/keys/${id}/toggle`),
    crmWebsiteApiKeyDelete: (id)     => request('DELETE', `/crm/website-api/keys/${id}`),
    // CRM Custom Fields
    crmCustomFields:      (projectId)                 => request('GET',    `/crm/projects/${projectId}/custom-fields`),
    crmCreateCustomField: (projectId, body)           => request('POST',   `/crm/projects/${projectId}/custom-fields`, body),

    // Cash Drawer
    cashDrawer:         ()               => request('GET',  '/cash-drawer'),
    cashDrawerOpen:     (amount)         => request('POST', '/cash-drawer/open',     { opening_float: amount }),
    cashDrawerWithdraw: (amount, note)   => request('POST', '/cash-drawer/withdraw', { amount, note }),

    // Mail
    mailSync:           ()               => request('POST', '/mail/sync'),
    mailThreads:        (box, q, status, page = 1, perPage = 20) => request('GET', `/mail/threads?box=${box||'inbox'}&q=${encodeURIComponent(q||'')}&status=${status||''}&page=${page}&per_page=${perPage}`),
    mailThread:         (contact, box)   => request('GET', `/mail/thread?contact=${encodeURIComponent(contact)}&box=${box||'inbox'}`),
    mailMessages:       (box, q, status) => request('GET', `/mail/messages?box=${box||'inbox'}&q=${encodeURIComponent(q||'')}&status=${status||''}`),
    mailMessage:        (id)             => request('GET', `/mail/messages/${id}`),
    mailMarkRead:       (id)             => request('POST', `/mail/messages/${id}/read`),
    mailSend:           (body)           => request('POST', '/mail/send', body),
    mailPreview:        (body)           => request('POST', '/mail/preview', body),
    mailRecipients:     (type, q)      => request('GET', `/mail/recipients?type=${encodeURIComponent(type||'customers')}&q=${encodeURIComponent(q||'')}`),
    mailTemplates:      (q)              => request('GET', `/mail/templates?q=${encodeURIComponent(q||'')}`),
    mailCreateTemplate: (body)           => request('POST', '/mail/templates', body),
    mailUpdateTemplate: (id, body)       => request('PUT', `/mail/templates/${id}`, body),
    mailDeleteTemplate: (id)             => request('DELETE', `/mail/templates/${id}`),
    mailTemplatePresets:()               => request('GET', '/mail/template-presets'),
    mailScheduled:      (page = 1, perPage = 20) => request('GET', `/mail/scheduled?page=${page}&per_page=${perPage}`),
    mailCancelScheduled:(id)             => request('DELETE', `/mail/scheduled/${id}`),
    mailFilters:        ()               => request('GET', '/mail/filters'),
    mailCreateFilter:   (body)           => request('POST', '/mail/filters', body),
    mailUpdateFilter:   (id, body)       => request('PUT', `/mail/filters/${id}`, body),
    mailDeleteFilter:   (id)             => request('DELETE', `/mail/filters/${id}`),
    mailReorderFilters: (ids)            => request('POST', '/mail/filters/reorder', { ids }),
    mailSettingsGet:    ()               => request('GET', '/mail/settings'),
    mailSettingsSave:   (body)           => request('PATCH', '/mail/settings', body),
    mailTestSend:       (to)             => request('POST', '/mail/test', { to }),
    mailVerifyCreds:    ()               => request('POST', '/mail/verify-credentials'),

    // Register lock
    verifyPassword: (password) => request('POST', '/verify-password', { password }),

    // POS Counters
    counters:       (branchId)  => request('GET', `/counters${branchId ? `?branch_id=${branchId}` : ''}`),
    counterCreate:  (body)      => request('POST',   '/counters',           body),
    counterUpdate:  (id, body)  => request('PATCH',  `/counters/${id}`,     body),
    counterDelete:  (id)        => request('DELETE',  `/counters/${id}`),
    cashiers:       ()          => request('GET',    '/cashiers'),
    cashierCreate:  (body)      => request('POST',   '/cashiers',           body),
    cashierUpdate:  (id, body)  => request('PATCH',  `/cashiers/${id}`,     body),
    cashierDelete:  (id)        => request('DELETE',  `/cashiers/${id}`),

    // Automations
    automations:       ()        => request('GET',    '/automations'),
    automationGet:     (id)      => request('GET',    `/automations/${id}`),
    automationCreate:  (body)    => request('POST',   '/automations', body),
    automationUpdate:  (id,body) => request('PATCH',  `/automations/${id}`, body),
    automationDelete:  (id)      => request('DELETE', `/automations/${id}`),
    automationRuns:    (id)      => request('GET',    `/automations/${id}/runs`),
    automationTrigger: (id,body) => request('POST',   `/automations/${id}/trigger`, body || {}),
    automationNotifications: ()  => request('GET',    '/automation-notifications'),
    automationNotificationsRead: () => request('POST', '/automation-notifications/read-all', {}),

    // Project Management
    pmProjects:            (filter)    => request('GET',    `/pm/projects${filter ? `?filter=${filter}` : ''}`),
    pmProjectCreate:       (body)      => request('POST',   '/pm/projects', body),
    pmProjectUpdate:       (id, body)  => request('PATCH',  `/pm/projects/${id}`, body),
    pmProjectDelete:       (id)        => request('DELETE', `/pm/projects/${id}`),
    pmMembers:             (pid)       => request('GET',    `/pm/projects/${pid}/members`),
    pmMemberAdd:           (pid, ids)  => request('POST',   `/pm/projects/${pid}/members`, { user_ids: ids }),
    pmMemberRemove:        (pid, uid)  => request('DELETE', `/pm/projects/${pid}/members/${uid}`),
    pmTeamMemberProfile:   (uid)       => request('GET',    `/pm/team-members/${uid}`),
    pmBoard:               (id)        => request('GET',    `/pm/projects/${id}/board`),
    pmStatuses:            (pid)       => request('GET',    `/pm/projects/${pid}/statuses`),
    pmStatusCreate:        (pid, body) => request('POST',   `/pm/projects/${pid}/statuses`, body),
    pmStatusUpdate:        (id, body)  => request('PATCH',  `/pm/statuses/${id}`, body),
    pmStatusDelete:        (id)        => request('DELETE', `/pm/statuses/${id}`),
    // By status key — also works for the built-ins (todo / in_progress / review / done)
    pmStatusUpdateKey:     (pid, key, body) => request('PATCH',  `/pm/projects/${pid}/statuses/${encodeURIComponent(key)}`, body),
    pmStatusDeleteKey:     (pid, key)  => request('DELETE', `/pm/projects/${pid}/statuses/${encodeURIComponent(key)}`),
    pmTasks:               (id, qs)    => request('GET',    `/pm/projects/${id}/tasks${qs ? `?${qs}` : ''}`),
    pmTaskCreate:          (id, body)  => request('POST',   `/pm/projects/${id}/tasks`, body),
    pmTaskShow:            (id)        => request('GET',    `/pm/tasks/${id}`),
    pmTaskStatus:          (id, status)=> request('PATCH',  `/pm/tasks/${id}/status`, { status }),
    pmTaskCompletion:      (id, cs)    => request('PATCH',  `/pm/tasks/${id}/completion-status`, { completion_status: cs }),
    pmTaskComplete:        (id)        => request('POST',   `/pm/tasks/${id}/complete`, {}),
    pmTaskReopen:          (id)        => request('POST',   `/pm/tasks/${id}/reopen`, {}),
    pmTaskComment:         (id, body, parentId = null, hasFiles = false) => request('POST', `/pm/tasks/${id}/comments`, { body, parent_id: parentId, has_files: hasFiles }),
    pmCommentAttachmentUploadPath: (commentId) => `/pm/comments/${commentId}/attachments`,
    pmTaskTime:            (id, data)  => request('POST',   `/pm/tasks/${id}/time`, data),
    pmTaskDelete:          (id)        => request('DELETE', `/pm/tasks/${id}`),
    // Task attachments — uploads go through electronAPI.apiUpload (multipart "files[]"),
    // downloads through electronAPI.downloadFile (binary + save dialog).
    pmTaskAttachments:          (tid)  => request('GET',    `/pm/tasks/${tid}/attachments`),
    pmTaskAttachmentUploadPath: (tid)  => `/pm/tasks/${tid}/attachments`,
    pmTaskAttachmentDownloadPath:(id)  => `/pm/task-attachments/${id}/download`,
    pmTaskAttachmentDelete:     (id)   => request('DELETE', `/pm/task-attachments/${id}`),
    pmMyWorkAttachments:          (tid) => request('GET',    `/pm/my-work/tasks/${tid}/attachments`),
    pmMyWorkAttachmentUploadPath: (tid) => `/pm/my-work/tasks/${tid}/attachments`,
    pmMyWorkAttachmentDownloadPath:(id) => `/pm/my-work/attachments/${id}/download`,
    pmMyWorkAttachmentDelete:     (id)  => request('DELETE', `/pm/my-work/attachments/${id}`),
    pmMyTasks:             (filter)    => request('GET',    `/pm/my-tasks${filter ? `?filter=${filter}` : ''}`),
    // My Projects panel (Assigned Project Access) — only tasks assigned to the caller
    pmMyWork:              ()          => request('GET',    '/pm/my-work'),
    pmMyWorkTaskShow:      (id)        => request('GET',    `/pm/my-work/tasks/${id}`),
    pmMyWorkProjectShow:   (id)        => request('GET',    `/pm/my-work/projects/${id}`),
    pmMyWorkTaskStatus:    (id, status)=> request('PATCH',  `/pm/my-work/tasks/${id}/status`, { status }),
    pmMyWorkTaskCompletion:(id, cs)    => request('PATCH',  `/pm/my-work/tasks/${id}/completion-status`, { completion_status: cs }),
    pmMyWorkTaskComment:   (id, body, parentId = null, hasFiles = false) => request('POST', `/pm/my-work/tasks/${id}/comments`, { body, parent_id: parentId, has_files: hasFiles }),
    pmMyWorkCommentAttachmentUploadPath: (commentId) => `/pm/my-work/comments/${commentId}/attachments`,
    pmMyWorkTaskCreate:    (data)      => request('POST',   '/pm/my-work/tasks', data),
    // Task deletion: owner deletes; others send a delete request the owner approves / rejects
    pmMyWorkTaskDelete:          (id)         => request('DELETE', `/pm/my-work/tasks/${id}`),
    pmMyWorkTaskDeleteRequest:   (id, reason) => request('POST',   `/pm/my-work/tasks/${id}/delete-request`, { reason: reason || null }),
    pmMyWorkDeleteRequests:      ()           => request('GET',    '/pm/my-work/delete-requests'),
    pmMyWorkDeleteRequestShow:   (id)         => request('GET',    `/pm/my-work/delete-requests/${id}`),
    pmMyWorkDeleteRequestApprove:(id)         => request('POST',   `/pm/my-work/delete-requests/${id}/approve`),
    pmMyWorkDeleteRequestReject: (id)         => request('POST',   `/pm/my-work/delete-requests/${id}/reject`),
    // My Projects → Inbox (team messages). Attachments upload per file via electronAPI.apiUpload
    // after the message is sent; downloads go through electronAPI.downloadFile.
    pmInbox:               (params = {}) => request('GET', `/pm/inbox?${new URLSearchParams(Object.entries(params).filter(([, v]) => v !== '' && v != null)).toString()}`),
    pmInboxCounts:         ()          => request('GET',    '/pm/inbox/counts'),
    pmInboxContacts:       ()          => request('GET',    '/pm/inbox/contacts'),
    pmInboxThread:         (id)        => request('GET',    `/pm/inbox/threads/${id}`),
    pmInboxSend:           (data)      => request('POST',   '/pm/inbox/threads', data),
    pmInboxReply:          (id, body)  => request('POST',   `/pm/inbox/threads/${id}/reply`, { body }),
    pmInboxAction:         (ids, action) => request('POST', '/pm/inbox/threads/actions', { ids, action }),
    pmInboxAttachmentUploadPath:   (messageId) => `/pm/inbox/messages/${messageId}/attachments`,
    pmInboxAttachmentDownloadPath: (id)        => `/pm/inbox/attachments/${id}/download`,
    pmMilestones:          (pid)       => request('GET',    `/pm/projects/${pid}/milestones`),
    pmMilestoneCreate:     (pid, body) => request('POST',   `/pm/projects/${pid}/milestones`, body),
    pmMilestoneUpdate:     (id, body)  => request('PATCH',  `/pm/milestones/${id}`, body),
    pmMilestoneReorder:    (pid, ids)  => request('POST',   `/pm/projects/${pid}/milestones/reorder`, { ids }),
    pmMilestoneComplete:   (id)        => request('POST',   `/pm/milestones/${id}/complete`, {}),
    pmMilestoneReopen:     (id)        => request('POST',   `/pm/milestones/${id}/reopen`, {}),
    pmTaskMilestone:       (id, mid)   => request('PATCH',  `/pm/tasks/${id}/milestone`, { milestone_id: mid }),
    pmTaskAssign:          (id, ids)   => request('PATCH',  `/pm/tasks/${id}/assignees`, { assignee_ids: ids }),
    pmMilestoneDelete:     (id)        => request('DELETE', `/pm/milestones/${id}`),

    // E-Commerce (online store) — Modules/Ecommerce/routes/api.php
    ecomDashboard:         ()          => request('GET',    '/ecom/dashboard'),
    ecomStore:             ()          => request('GET',    '/ecom/store'),
    ecomStoreUpdate:       (body)      => request('PATCH',  '/ecom/store', body),
    ecomStorePreview:      (body)      => request('POST',   '/ecom/store/preview', body),
    ecomAiWrite:           (body)      => request('POST',   '/ecom/ai/write', body),
    ecomListings:          (q, state, cat) => request('GET', `/ecom/listings?q=${encodeURIComponent(q||'')}&state=${encodeURIComponent(state||'')}&category_id=${encodeURIComponent(cat||'')}`),
    ecomListingCandidates: (q, cat)    => request('GET',    `/ecom/listings/candidates?q=${encodeURIComponent(q||'')}&category_id=${encodeURIComponent(cat||'')}`),
    ecomListingCategories: ()          => request('GET',    '/ecom/listings/categories'),
    ecomListingsAdd:       (ids, variantIds) => request('POST', '/ecom/listings', { product_ids: ids, ...(variantIds && Object.keys(variantIds).length ? { variant_ids: variantIds } : {}) }),
    ecomListingUpdate:     (id, body)  => request('PATCH',  `/ecom/listings/${id}`, body),
    ecomListingDelete:     (id)        => request('DELETE', `/ecom/listings/${id}`),
    ecomListingsBulk:      (ids, action) => request('POST', '/ecom/listings/bulk', { ids, action }),
    ecomOrders:            (q, status, page) => request('GET', `/ecom/orders?q=${encodeURIComponent(q||'')}&status=${encodeURIComponent(status||'')}&page=${page||1}`),
    ecomOrder:             (id)        => request('GET',    `/ecom/orders/${id}`),
    ecomOrderUpdate:       (id, body)  => request('PATCH',  `/ecom/orders/${id}`, body),
    ecomMessages:          (q, status, page) => request('GET', `/ecom/messages?q=${encodeURIComponent(q||'')}&status=${encodeURIComponent(status||'')}&page=${page||1}`),
    ecomMessageSummary:    ()          => request('GET',    '/ecom/messages/summary'),
    ecomMessage:           (id)        => request('GET',    `/ecom/messages/${id}`),
    ecomMessageUpdate:     (id, body)  => request('PATCH',  `/ecom/messages/${id}`, body),
    ecomMessageDelete:     (id)        => request('DELETE', `/ecom/messages/${id}`),
    ecomMessagesReadAll:   ()          => request('POST',   '/ecom/messages/read-all'),
    ecomGateways:          ()          => request('GET',    '/ecom/payment-gateways'),
    ecomGatewayUpdate:     (key, body) => request('PATCH',  `/ecom/payment-gateways/${key}`, body),
    ecomTemplates:         ()          => request('GET',    '/ecom/templates'),
    // Custom template (a developer's HTML site on the public Shop API) + website export.
    // Upload through electronAPI.apiUpload (multipart "files[]"), .zip downloads through electronAPI.downloadFile.
    ecomCustomTemplate:        ()       => request('GET',    '/ecom/custom-template'),
    ecomCustomTemplateUpdate:  (body)   => request('PATCH',  '/ecom/custom-template', body),
    ecomCustomTemplateDelete:  ()       => request('DELETE', '/ecom/custom-template'),
    ecomCustomTemplateUploadPath:  '/ecom/custom-template',
    ecomCustomTemplateStarterPath: '/ecom/custom-template/starter',
    ecomCustomTemplatePackagePath: '/ecom/custom-template/package',
    ecomWebsiteExportPath:     (source) => `/ecom/website/export?source=${encodeURIComponent(source)}`,
    ecomSlides:            ()          => request('GET',    '/ecom/slides'),
    ecomSlideCreate:       (body)      => request('POST',   '/ecom/slides', body),
    ecomSlideUpdate:       (id, body)  => request('PATCH',  `/ecom/slides/${id}`, body),
    ecomSlideDelete:       (id)        => request('DELETE', `/ecom/slides/${id}`),
    ecomSlidesReorder:     (ids)       => request('POST',   '/ecom/slides/reorder', { ids }),
    // Store logo / banner / slide images upload through the existing File Manager endpoint (multipart "files[]").
    ecomImageUploadPath:   '/online/file-manager/upload',

    // Business Profile (account menu) - public single page /{slug}. Modules/Business/routes/api.php
    // Images upload through the File Manager endpoint (fileManagerUploadPath).
    // Customer display (second monitor): design + business name/logo/money format; uploads through customerDisplayMediaPath
    customerDisplay:          ()     => request('GET', '/customer-display'),
    customerDisplayUpdate:    (body) => request('PUT', '/customer-display', body),
    customerDisplayMediaPath: ()     => '/customer-display/media',
    // Custom Form Manager (account menu) - js/custom-forms.js. PosCustomFormApiController
    customForms:             ()         => request('GET',    '/custom-forms'),
    customFormCreate:        (body)     => request('POST',   '/custom-forms', body),
    customFormUpdate:        (id, body) => request('PUT',    `/custom-forms/${id}`, body),
    customFormDuplicate:     (id)       => request('POST',   `/custom-forms/${id}/duplicate`),
    customFormDelete:        (id)       => request('DELETE', `/custom-forms/${id}`),
    customForm:              (id)       => request('GET',    `/custom-forms/${id}`),
    // Installment sales - js/installment-sale.js. PosInstallmentApiController
    installmentPlans:        (params)   => request('GET',  `/installments?${new URLSearchParams(params || {}).toString()}`),
    installmentPlan:         (id)       => request('GET',  `/installments/${id}`),
    installmentSell:         (body)     => request('POST', '/installments', body),
    installmentPay:          (id, body) => request('POST', `/installments/${id}/payments`, body),
    businessProfile:         ()     => request('GET',   '/business-profile'),
    businessProfileUpdate:   (body) => request('PATCH', '/business-profile', body),
    businessProfileProducts: (q)    => request('GET',   `/business-profile/products?q=${encodeURIComponent(q || '')}`),
    businessProfileTemplatePreviews: (params) => request('GET', `/business-profile/template-previews?${new URLSearchParams(params || {}).toString()}`),
    // One page part in every variant (part = header|hero|card|footer), or part=page for the phone preview
    businessProfilePartPreviews:     (params) => request('GET', `/business-profile/part-previews?${new URLSearchParams(params || {}).toString()}`),
    // Complaints customers sent from the public page (status = new|in_progress|resolved|closed|open|all)
    businessProfileCustomers:        (q) => request('GET', `/business-profile/customers?q=${encodeURIComponent(q || '')}`),
    businessProfileComplaints:       (status) => request('GET', `/business-profile/complaints?status=${encodeURIComponent(status || 'all')}`),
    businessProfileComplaintUpdate:  (id, body) => request('PATCH', `/business-profile/complaints/${id}`, body),
    businessProfileComplaintCustomer:(id)       => request('GET', `/business-profile/complaints/${id}/customer`),
    // Conversation on one complaint: all messages, or only those after message id `after` (also marks them read)
    businessProfileComplaintMessages:(id, after) => request('GET', `/business-profile/complaints/${id}/messages?after=${encodeURIComponent(after || 0)}`),
    businessProfileComplaintSend:    (id, body)  => request('POST', `/business-profile/complaints/${id}/messages`, { body }),

    // Brand Management
    brands:       (q)          => request('GET',    `/brand-mgmt/brands?q=${encodeURIComponent(q||'')}`),
    brandCreate:  (body)       => request('POST',   '/brand-mgmt/brands', body),
    brandImport:  (body)       => request('POST',   '/brand-mgmt/brands/import', body),
    brandUpdate:  (id, body)   => request('PUT',    `/brand-mgmt/brands/${id}`, body),
    brandDelete:  (id)         => request('DELETE', `/brand-mgmt/brands/${id}`),

    // Reporters
    reporters:      (q)          => request('GET',    `/brand-mgmt/reporters?q=${encodeURIComponent(q||'')}`),
    reporterCreate: (body)       => request('POST',   '/brand-mgmt/reporters', body),
    reporterUpdate: (id, body)   => request('PUT',    `/brand-mgmt/reporters/${id}`, body),
    reporterDelete: (id)         => request('DELETE', `/brand-mgmt/reporters/${id}`),

    // Officers
    officers:      (q)          => request('GET',    `/brand-mgmt/officers?q=${encodeURIComponent(q||'')}`),
    officerCreate: (body)       => request('POST',   '/brand-mgmt/officers', body),
    officerUpdate: (id, body)   => request('PUT',    `/brand-mgmt/officers/${id}`, body),
    officerDelete: (id)         => request('DELETE', `/brand-mgmt/officers/${id}`),

    // Advertising Agencies
    agencies:       (q)        => request('GET',    `/brand-mgmt/agencies?q=${encodeURIComponent(q||'')}`),
    agencyCreate:   (body)     => request('POST',   '/brand-mgmt/agencies', body),
    agencyUpdate:   (id, body) => request('PUT',    `/brand-mgmt/agencies/${id}`, body),
    agencyDelete:   (id)       => request('DELETE', `/brand-mgmt/agencies/${id}`),

    // Salary Sheets
    salarySheetNextRef:  ()         => request('GET',    '/brand-mgmt/salary-sheets/next-ref'),
    salarySheets:        (q)        => request('GET',    `/brand-mgmt/salary-sheets?q=${encodeURIComponent(q||'')}`),
    salarySheetCreate:   (body)     => request('POST',   '/brand-mgmt/salary-sheets', body),
    salarySheetGet:      (id)       => request('GET',    `/brand-mgmt/salary-sheets/${id}`),
    salarySheetUpdate:   (id, body) => request('PUT',    `/brand-mgmt/salary-sheets/${id}`, body),
    salarySheetDelete:   (id)       => request('DELETE', `/brand-mgmt/salary-sheets/${id}`),
    salarySheetSaveRows: (id, body) => request('POST',   `/brand-mgmt/salary-sheets/${id}/save-rows`, body),

    // Coordinators
    coordinators:       (q)        => request('GET',    `/brand-mgmt/coordinators?q=${encodeURIComponent(q||'')}`),
    coordinatorCreate:  (body)     => request('POST',   '/brand-mgmt/coordinators', body),
    coordinatorUpdate:  (id, body) => request('PUT',    `/brand-mgmt/coordinators/${id}`, body),
    coordinatorDelete:  (id)       => request('DELETE', `/brand-mgmt/coordinators/${id}`),

    // Promoters
    promoters:       (q)        => request('GET',    `/brand-mgmt/promoters?q=${encodeURIComponent(q||'')}`),
    promoterCreate:  (body)     => request('POST',   '/brand-mgmt/promoters', body),
    promoterUpdate:  (id, body) => request('PUT',    `/brand-mgmt/promoters/${id}`, body),
    promoterDelete:  (id)       => request('DELETE', `/brand-mgmt/promoters/${id}`),

    // Promoter Positions
    promoterPositions:       (q)        => request('GET',    `/brand-mgmt/promoter-positions?q=${encodeURIComponent(q||'')}`),
    promoterPositionCreate:  (body)     => request('POST',   '/brand-mgmt/promoter-positions', body),
    promoterPositionUpdate:  (id, body) => request('PUT',    `/brand-mgmt/promoter-positions/${id}`, body),
    promoterPositionDelete:  (id)       => request('DELETE', `/brand-mgmt/promoter-positions/${id}`),

    // Jobs
    jobs:        (q, status)  => request('GET',    `/brand-mgmt/jobs?q=${encodeURIComponent(q||'')}&status=${status||''}`),
    jobCreate:   (body)       => request('POST',   '/brand-mgmt/jobs', body),
    jobImport:   (body)       => request('POST',   '/brand-mgmt/jobs/import', body),
    jobUpdate:   (id, body)   => request('PUT',    `/brand-mgmt/jobs/${id}`, body),
    jobDelete:   (id)         => request('DELETE', `/brand-mgmt/jobs/${id}`),

    // Raw passthrough for ad-hoc requests
    _raw: (method, path, body = null) => request(method, path, body),

    // Developers — API Keys
    devKeys:            ()       => request('GET',    '/developers/keys'),
    devKeyCreate:       (body)   => request('POST',   '/developers/keys', body),
    devKeyToggle:       (id)     => request('PATCH',  `/developers/keys/${id}/toggle`),
    devKeyDelete:       (id)     => request('DELETE', `/developers/keys/${id}`),

    // Developers — Webhooks
    devWebhooks:               ()        => request('GET',    '/developers/webhooks'),
    devWebhookCreate:          (body)    => request('POST',   '/developers/webhooks', body),
    devWebhookUpdate:          (id,body) => request('PATCH',  `/developers/webhooks/${id}`, body),
    devWebhookRegenerateSecret:(id)      => request('POST',   `/developers/webhooks/${id}/regenerate-secret`),
    devWebhookDelete:          (id)      => request('DELETE', `/developers/webhooks/${id}`),
    devWebhookTest:            (id)      => request('POST',   `/developers/webhooks/${id}/test`),
    devWebhookDeliveries:      (id, q)   => request('GET',    `/developers/webhooks/${id}/deliveries?${new URLSearchParams(q || {})}`),
    devWebhookDelivery:        (id, did) => request('GET',    `/developers/webhooks/${id}/deliveries/${did}`),
    devWebhookEventSample:     (event)   => request('GET',    `/developers/webhooks/events/${encodeURIComponent(event)}/sample`),
    devWebhookRedeliver:       (id, did) => request('POST',   `/developers/webhooks/${id}/deliveries/${did}/redeliver`),

    // Database Backup & Import (PosBackupApiController). Export/validate can run for minutes,
    // so they go through electronAPI.backupApi (long timeout); upload/download stream in main.js.
    backupSummary:      ()         => request('GET',    '/backup/summary'),
    backupExport:       (body)     => window.electronAPI.backupApi('POST', '/backup/exports', body),
    backupExportPath:   (token, filename) => `/backup/exports/${token}/download?filename=${encodeURIComponent(filename || 'zeebroo-backup.zip')}`,
    backupImportStart:  (filename, size) => request('POST', '/backup/imports', { filename, size }),
    backupImport:       (id)       => request('GET',    `/backup/imports/${id}`),
    backupImportCancel: (id)       => request('DELETE', `/backup/imports/${id}`),
    backupImportValidate:(id)      => window.electronAPI.backupApi('POST', `/backup/imports/${id}/validate`),
    backupImportRun:    (id)       => window.electronAPI.backupApi('POST', `/backup/imports/${id}/run`),
    backupSafetyPath:   (id)       => `/backup/imports/${id}/safety-download`,
  };
})();
