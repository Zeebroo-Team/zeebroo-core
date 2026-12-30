@extends('theme::layouts.app', ['title' => 'Overview', 'heading' => 'Overview'])

@section('content')
@php
    $business = \Modules\Business\Models\Business::currentForNavbar(auth()->user());
    $hasBankAccountForBusiness = $business
        ? \Modules\Account\Models\Account::query()
            ->where('user_id', auth()->id())
            ->where('business_id', $business->id)
            ->exists()
        : false;
    // Computed once here (not inside a single branch below) so the pending-payment
    // banner can render regardless of whether the business has a bank account yet —
    // a business created via the desktop app never goes through this wizard's bank
    // account step, so it would otherwise never see this warning on the web dashboard.
    $pendingPayment = $business
        ? $business->payments()
            ->where('payment_type', 'subscription')
            ->whereIn('payment_status', ['pending', 'failed', 'canceled'])
            ->latest()
            ->first()
        : null;

    // Home tab content (KPIs, Business Flow, Today, Recent Activity, Analytics,
    // Expenses, Profit, Payroll, Orders, CRM) now lives inline on this Overview
    // page rather than behind a separate /home route.
    $navBusiness = $business;
    $businessFeatures = $navBusiness
        ? (function () use ($navBusiness) {
            $saved = (array) ($navBusiness->getSetting('business.features', []) ?: []);
            $defaults = array_fill_keys(array_keys(config('features.list', [])), true);
            $merged = !empty($saved) ? array_merge($defaults, array_map('boolval', $saved)) : $defaults;
            $allowed = array_flip($navBusiness->effectiveFeatureKeys());
            foreach ($merged as $key => $on) {
                $merged[$key] = $on && isset($allowed[$key]);
            }
            return $merged;
        })()
        : [];
    $featureOn = fn (string $key) => (bool) ($businessFeatures[$key] ?? true);
    $currency = trim((string) get_settings('business.currency', '', $navBusiness));
    $homeOverview = ($business && $hasBankAccountForBusiness)
        ? app(\App\Services\HomeOverviewService::class)->forBusiness($business)
        : null;

    $wizFeatureItems = [
        ['key' => 'account_management',   'label' => 'Account Management',   'icon' => 'fa-wallet',             'image' => 'accounting.jpeg',               'desc' => 'Track bank accounts, income, expenses and ledgers',             'required' => true,
            'fullDesc'   => 'The financial backbone of your SociBiz workspace. Track all your bank and cash accounts, record income and expenses with full ledger support, monitor loan repayments, manage rental cash flows, and view detailed transaction histories across your entire business.',
            'highlights' => ['Bank and cash account tracking', 'Income and expense ledger', 'Loan and rental management', 'Full transaction history and reports'],
        ],
        ['key' => 'bill_management',      'label' => 'Bill Management',       'icon' => 'fa-file-invoice-dollar','image' => 'bill-management.png',           'desc' => 'Manage recurring utility and service bills with reminders',
            'fullDesc'   => 'Stay on top of every recurring obligation. Track utility bills, subscriptions and service contracts with automated due-date reminders. View upcoming and overdue payments at a glance to keep your cash flow healthy.',
            'highlights' => ['Recurring bill tracking', 'Due date and overdue alerts', 'Bill category organisation', 'Cash flow visibility'],
        ],
        ['key' => 'human_resources',      'label' => 'Human Resources',       'icon' => 'fa-users-gear',         'image' => 'hr-management.jpeg',            'desc' => 'Payroll, leave, attendance and employee management',
            'fullDesc'   => 'Manage your entire workforce from hire to payroll. Maintain employee records, configure job titles and departments, track attendance and leave balances, run payroll cycles, and issue payslips - all in one place.',
            'highlights' => ['Employee profiles and records', 'Attendance and leave tracking', 'Payroll processing and payslips', 'Department and role management'],
        ],
        ['key' => 'product_management',   'label' => 'Product Management',    'icon' => 'fa-boxes-stacked',      'image' => 'product-management.png',        'desc' => 'Product catalogue, pricing, variants and categories',
            'fullDesc'   => 'Build and maintain a professional product catalogue. Organise products into categories, set pricing and variants, attach images and specifications, manage bundles, and keep your listings consistent across all sales channels.',
            'highlights' => ['Product catalogue and categories', 'Pricing, variants and bundles', 'Product images and specifications', 'Multi-channel listing consistency'],
        ],
        ['key' => 'stock_management',     'label' => 'Stock Management',      'icon' => 'fa-warehouse',          'image' => 'stock-management.png',          'desc' => 'Inventory levels, stock transfers and low-stock alerts',
            'fullDesc'   => 'Keep your inventory accurate and up to date. Set reorder thresholds, record stock-in and stock-out movements, track stock across multiple warehouse branches, and get notified before items run out.',
            'highlights' => ['Real-time inventory levels', 'Stock-in and stock-out movements', 'Multi-warehouse tracking', 'Low-stock alerts and reorder points'],
        ],
        ['key' => 'point_of_sale',        'label' => 'Point of Sale',         'icon' => 'fa-cash-register',      'image' => 'pos.jpeg',                      'desc' => 'Counter sales, receipts, daily float and cashier shifts',
            'fullDesc'   => 'Run fast, reliable counter sales from any device. Process payments, print or email receipts, manage daily float, track cashier shifts, and keep a complete record of every transaction. Requires Product and Stock Management.',
            'highlights' => ['Counter sales and receipts', 'Multiple payment methods', 'Daily float and cashier shifts', 'Full sales history and void management'],
        ],
        ['key' => 'sales_management',     'label' => 'Sales Management',      'icon' => 'fa-file-invoice',       'image' => 'sales-management.png',          'desc' => 'Invoices, quotations, sales orders and returns',
            'fullDesc'   => 'Handle the full sales cycle beyond the counter. Create quotations, convert them into sales orders and invoices, track customer payments and outstanding balances, and process returns with a complete audit trail.',
            'highlights' => ['Quotations and sales orders', 'Customer invoices and payments', 'Returns and credit notes', 'Sales history and reports'],
        ],
        ['key' => 'restaurant',           'label' => 'Restaurant',            'icon' => 'fa-utensils',           'image' => 'restaurant.jpeg',               'desc' => 'Restaurant POS, table orders, menu and kitchen display',
            'fullDesc'   => 'Run your dining floor and kitchen in one place. Take table and takeaway orders, manage your menu, send tickets to the kitchen display, and settle bills quickly at the restaurant POS.',
            'highlights' => ['Table and takeaway orders', 'Menu management', 'Kitchen display tickets', 'Restaurant POS billing'],
        ],
        ['key' => 'hotel_management',     'label' => 'Hotel Management',      'icon' => 'fa-hotel',              'image' => 'Hotel Desk Management.webp',    'desc' => 'Hotel rooms, prices per night and room status',
            'fullDesc'   => 'Keep every room of your hotel in one list. Set the room type, floor, number of guests and price per night, and see which rooms are available, occupied, being cleaned or under maintenance.',
            'highlights' => ['Room list with types and floors', 'Price per night for each room', 'Available, occupied, cleaning and maintenance status', 'Works alongside POS or Restaurant'],
        ],
        ['key' => 'service_management',   'label' => 'Service Management',    'icon' => 'fa-screwdriver-wrench', 'image' => 'service.png',                   'desc' => 'Service catalog, requests and service delivery management',
            'fullDesc'   => 'Deliver and track services alongside your products. Build a service catalogue with pricing, manage customer requests from intake to completion, assign staff to jobs, and sell services directly through the POS terminal.',
            'highlights' => ['Service catalogue and pricing', 'Customer request management', 'Staff assignment and job tracking', 'Sell services via POS'],
        ],
        ['key' => 'social_media_campaign','label' => 'Social Media Campaign', 'icon' => 'fa-bullhorn',           'image' => 'graphic-design.jpeg',           'desc' => 'Design, schedule and track marketing campaigns',
            'fullDesc'   => 'Plan and execute marketing campaigns without leaving SociBiz. Design campaign briefs, set targets and budgets, schedule content across platforms, and measure performance results to keep refining your strategy.',
            'highlights' => ['Campaign planning and briefs', 'Budget and target setting', 'Content scheduling', 'Performance tracking and analytics'],
        ],
        ['key' => 'crm',                  'label' => 'CRM',                   'icon' => 'fa-handshake',          'image' => 'crm.jpeg',                      'desc' => 'Leads pipeline, contacts and follow-up tasks',
            'fullDesc'   => 'Never lose track of a deal. Capture leads, move them through custom pipeline stages, keep every contact and conversation in one place, and assign follow-up tasks so your team always knows the next step.',
            'highlights' => ['Lead pipeline with custom stages', 'Contact management', 'Follow-up tasks and reminders', 'Lead capture forms'],
        ],
        ['key' => 'mail',                 'label' => 'Mail',                  'icon' => 'fa-envelope',           'image' => 'mail.png',                      'desc' => 'Business inbox, templates and scheduled sending',
            'fullDesc'   => 'Bring your business email into your workspace. Connect mailboxes, read and reply from a shared inbox, reuse templates for common messages, and schedule emails to go out at the right time.',
            'highlights' => ['Connected business mailboxes', 'Shared inbox', 'Reusable email templates', 'Scheduled sending'],
        ],
        ['key' => 'project_management',   'label' => 'Project Management',    'icon' => 'fa-diagram-project',    'image' => 'project-management.jpeg',       'desc' => 'Projects, tasks, milestones and kanban boards',
            'fullDesc'   => 'Plan and deliver work on time. Break projects into tasks and milestones, organise them on kanban boards, assign team members, and track progress from kickoff to completion.',
            'highlights' => ['Projects and milestones', 'Kanban task boards', 'Team assignments', 'Progress tracking'],
        ],
        ['key' => 'event_management',     'label' => 'Event Management',      'icon' => 'fa-calendar-days',      'image' => 'event-management.png',          'desc' => 'Brands, jobs, reporters, officers and salary sheets',
            'fullDesc'   => 'Manage event advertising work end to end. Organise brands and jobs, assign reporters and officers, track event activity, and generate salary sheets for your field team.',
            'highlights' => ['Brand and job management', 'Reporter and officer assignment', 'Event tracking', 'Salary sheets'],
        ],
        ['key' => 'automation_editor',    'label' => 'Automation Editor',    'icon' => 'fa-robot',              'image' => 'automation-flow.png',           'desc' => 'Build trigger-based workflows and automated email sequences',
            'fullDesc'   => 'Design powerful automations without writing code. Create trigger-based workflows that fire when customers act, deals move, or schedules run. Send automated emails, update records, and chain multi-step actions to save hours of manual work every week.',
            'highlights' => ['Visual drag-and-drop workflow builder', 'Trigger on events, schedules or CRM changes', 'Automated email and notification sequences', 'Multi-step conditional action chains'],
        ],
        ['key' => 'developers',           'label' => 'Developers',           'icon' => 'fa-code',               'image' => 'developer.png',                 'desc' => 'API access, webhooks and developer tools for integrations',
            'fullDesc'   => 'Connect SociBiz to your own systems and third-party apps. Generate API keys with scoped permissions, set up webhooks that push real-time events to any endpoint, browse the interactive API reference, and manage OAuth applications for your team.',
            'highlights' => ['REST API with scoped API keys', 'Webhook delivery for real-time events', 'Interactive API reference and sandbox', 'OAuth application management'],
        ],
        ['key' => 'ecommerce',            'label' => 'E-Commerce',           'icon' => 'fa-store',              'image' => 'ecommerce.webp',                'desc' => 'Online store website, web orders and delivery tracking',
            'fullDesc'   => 'Sell online with your own store website. Publish products straight from your catalogue, set online prices and sale prices, configure shipping and payment options, and manage every web order from pending to delivered - all from the desktop E-Commerce tab.',
            'highlights' => ['Ready-made online store website', 'Publish catalogue products with web prices', 'Cash on delivery and bank transfer checkout', 'Web order and delivery tracking'],
        ],
    ];
@endphp

@if(($needsWarehouseBranchIntro ?? false) === true)
<style>
.wh-intro-overlay{position:fixed;inset:0;z-index:330;display:flex;align-items:center;justify-content:center;padding:max(12px,2vw);box-sizing:border-box;pointer-events:auto;}
.wh-intro-backdrop{position:absolute;inset:0;background:rgba(15,23,42,.5);}
:is(html[data-theme="light"],html[data-theme="light_blue"]) .wh-intro-backdrop{background:rgba(17,24,39,.35);}
.wh-intro-shell{position:relative;z-index:1;width:100%;max-width:520px;margin:0 auto;}
.wh-intro-card{
    position:relative;display:flex;flex-direction:column;justify-content:flex-start;box-sizing:border-box;
    overflow:auto;overflow-x:hidden;max-height:min(90vh,680px);
    height:fit-content;width:100%;max-width:520px;margin:0 auto;
    padding:20px 20px 16px;border-radius:12px;border:1px solid var(--border);
    background:var(--card);
    box-shadow:0 12px 32px rgba(0,0,0,.26);
}
:is(html[data-theme="light"],html[data-theme="light_blue"]) .wh-intro-card{box-shadow:0 12px 28px rgba(0,0,0,.12);}
.wh-intro-icon{
    width:40px;height:40px;display:grid;place-items:center;border-radius:8px;margin:0 auto 12px;
    border:1px solid var(--border);background:color-mix(in srgb,var(--card) 94%,var(--border));
    color:var(--muted);font-size:17px;
}
.wh-intro-title{margin:0 0 6px;text-align:center;font-size:clamp(16px,2.2vw,18px);font-weight:700;letter-spacing:-.02em;line-height:1.3;color:var(--text);}
.wh-intro-copy{margin:0 0 12px;text-align:center;font-size:13px;line-height:1.5;color:var(--muted);}
.wh-intro-step--2 .wh-intro-copy{margin-bottom:6px;}
.wh-intro-pill-strong{font-size:12px;font-weight:800;color:var(--text);letter-spacing:-.01em;transition:color .22s ease,opacity .22s ease;}
.wh-intro-muted-soft{font-size:12px;font-weight:500;color:var(--muted);opacity:.68;transition:color .22s ease,opacity .22s ease;}
.wh-intro-switch-wrap{
    display:flex;flex-direction:column;align-items:center;gap:10px;margin-bottom:10px;
}
.wh-intro-labels{display:flex;align-items:center;justify-content:center;gap:14px;width:100%;}
.wh-intro-switch{
    display:inline-flex;align-items:center;justify-content:center;
    margin:2px auto 0;padding:0;border:0;background:none;cursor:pointer;
    outline:none;-webkit-appearance:none;appearance:none;
}
.wh-intro-switch:focus-visible .wh-intro-switch-track{outline:2px solid color-mix(in srgb,var(--primary) 55%,transparent);outline-offset:2px;}
.wh-intro-switch-track{
    position:relative;width:48px;height:26px;border-radius:999px;flex-shrink:0;
    background:color-mix(in srgb,var(--muted) 40%,var(--border));
    transition:background .2s ease;
}
.wh-intro-switch[aria-checked="true"] .wh-intro-switch-track{background:#22c55e;}
.wh-intro-switch-knob{
    position:absolute;top:3px;left:3px;
    width:20px;height:20px;border-radius:50%;box-sizing:border-box;
    background:#fff;border:1px solid color-mix(in srgb,var(--border) 80%,transparent);
    transition:left .22s ease;
    box-shadow:0 1px 2px rgba(0,0,0,.2);
}
.wh-intro-switch[aria-checked="true"] .wh-intro-switch-knob{
    left:calc(100% - 3px - 20px);
}
.wh-intro-form{margin:0;padding:0;width:100%;flex:0 0 auto;box-sizing:border-box;min-height:0;}
.wh-intro-wizard-stack{display:flex;flex-direction:column;gap:6px;width:100%;align-items:stretch;flex:0 0 auto;box-sizing:border-box;min-height:0;}
.wh-intro-step{width:100%;}
/* [hidden] alone loses to #ids in the cascade—force hide when a step is not active */
#wh-step-1[hidden],
#wh-step-2[hidden]{display:none!important;}
#wh-step-1{display:flex;flex-direction:column;align-items:center;gap:8px;width:100%;box-sizing:border-box;}
#wh-step-2{display:flex;flex-direction:column;align-items:stretch;gap:6px;width:100%;box-sizing:border-box;flex:0 0 auto;min-height:0;}
#wh-intro-next{width:100%;max-width:280px;align-self:center;box-sizing:border-box;}
.wh-intro-step-h{display:flex;flex-direction:column;align-items:center;text-align:center;width:100%;}
.wh-intro-stepbadge{margin:0 0 6px;font-size:11px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:var(--muted);}
.wh-intro-step--2 .wh-intro-title{margin:0 0 4px;text-align:center;}
.wh-intro-step--2 .wh-intro-copy{text-align:center;}
.wh-intro-back{display:block;margin:0 0 4px;padding:4px 2px;font-size:12px;font-weight:600;color:var(--primary);cursor:pointer;background:none;border:0;text-decoration:none;text-align:left;}
.wh-intro-back:hover{text-decoration:underline;}
.wh-intro-fieldset{border:none;margin:0;padding:0;min-width:0;flex:0 0 auto;min-height:0;}
.wh-intro-fieldset:disabled{opacity:.55;}
.wh-intro-branch-grid{display:grid;gap:6px;width:100%;text-align:left;align-content:start;}
@media (min-width:480px){
    .wh-intro-branch-grid--2{grid-template-columns:repeat(2,minmax(0,1fr));gap:6px 10px;}
}
.wh-intro-branch-grid .branch-field label{display:block;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:var(--muted);margin-bottom:3px;}
.wh-intro-branch-grid .branch-field input,.wh-intro-branch-grid .branch-field textarea{width:100%;box-sizing:border-box;padding:7px 9px;font-size:13px;border-radius:8px;border:1px solid var(--border);background:var(--card);color:var(--text);}
.wh-intro-branch-grid .branch-field textarea{min-height:52px;line-height:1.45;resize:vertical;font-family:inherit;}
.wh-intro-branch-grid .branch-active-row{display:flex;align-items:center;justify-content:space-between;gap:10px;width:100%;padding:8px 12px;box-sizing:border-box;border-radius:10px;border:1px solid var(--border);background:color-mix(in srgb,var(--card) 94%,transparent);}
.wh-intro-branch-grid .branch-active-row__lbl{margin:0;font-size:13px;font-weight:600;color:var(--text);cursor:pointer;}
.wh-intro-branch-grid .branch-switch{position:relative;display:inline-block;width:46px;height:26px;flex-shrink:0;}
.wh-intro-branch-grid .branch-switch input{opacity:0;width:0;height:0;margin:0;position:absolute;}
.wh-intro-branch-grid .branch-switch-slider{position:absolute;inset:0;cursor:pointer;background:#475569;border-radius:999px;transition:.2s;}
.wh-intro-branch-grid .branch-switch-slider:before{content:"";position:absolute;height:20px;width:20px;left:3px;top:3px;background:#fff;border-radius:50%;transition:.2s;box-shadow:0 1px 3px rgba(0,0,0,.22);}
.wh-intro-branch-grid .branch-switch input:checked + .branch-switch-slider{background:#22c55e;}
.wh-intro-branch-grid .branch-switch input:checked + .branch-switch-slider:before{transform:translateX(20px);}
:is(html[data-theme="light"],html[data-theme="light_blue"]) .wh-intro-branch-grid .branch-switch-slider{background:color-mix(in srgb,#475569 75%,var(--border));}
.wh-intro-branch-grid .branch-switch input:focus-visible + .branch-switch-slider{box-shadow:0 0 0 3px color-mix(in srgb,var(--primary) 45%,transparent);}
.wh-intro-submit{width:100%;max-width:280px;display:inline-flex;align-items:center;justify-content:center;gap:10px;padding:11px 20px;font-size:13px;font-weight:800;border-radius:12px;box-sizing:border-box;}
#wh-intro-finish.wh-intro-submit{
    align-self:stretch;width:100%;max-width:none;margin-top:8px;margin-bottom:0;display:flex;justify-content:center;box-sizing:border-box;padding:10px 16px;
}
.wh-intro-submit:disabled{opacity:.55;cursor:wait;}
html.wh-intro-html-noscroll,html.wh-intro-html-noscroll body{overflow:hidden;height:100%;}
</style>
<div id="wh-intro-overlay" class="wh-intro-overlay" role="dialog" aria-modal="true" aria-labelledby="wh-intro-title">
    <div class="wh-intro-backdrop"></div>
    <div class="wh-intro-shell">
        <div class="wh-intro-card">
            <form class="wh-intro-form wh-intro-form--wizard" method="post" action="{{ route('business.warehouse-intro.store') }}" id="wh-intro-form" novalidate>
                <div class="wh-intro-wizard-stack">
                @csrf
                <input type="hidden" name="multi_warehouse_branch" id="wh-intro-mw-val" value="0">

                <div id="wh-step-1" class="wh-intro-step" aria-hidden="false">
                    <div class="wh-intro-step-h">
                        <div class="wh-intro-icon" aria-hidden="true"><i class="fa fa-warehouse"></i></div>
                        <p class="wh-intro-stepbadge">Step 1 of 2</p>
                        <h2 class="wh-intro-title" id="wh-intro-title">Multiple warehouses or branches?</h2>
                        <p class="wh-intro-copy">Choose how many sites you operate. Next, you’ll add your primary location - we only show this onboarding once.</p>
                        <div class="wh-intro-switch-wrap">
                            <div class="wh-intro-labels">
                                <span id="wh-intro-lbl-single" class="wh-intro-pill-strong">Single location</span>
                                <span id="wh-intro-lbl-multi" class="wh-intro-muted-soft">Multi locations</span>
                            </div>
                            <button type="button" class="wh-intro-switch" id="wh-intro-switch" role="switch" aria-checked="false" aria-labelledby="wh-intro-label-toggle">
                                <span class="sr-only wh-intro-visually-hidden" id="wh-intro-label-toggle">Enable multi warehouse and branch mode</span>
                                <span class="wh-intro-switch-track" aria-hidden="true">
                                    <span class="wh-intro-switch-knob"></span>
                                </span>
                            </button>
                        </div>
                    </div>
                    <button type="button" class="linkbtn wh-intro-submit" id="wh-intro-next">Continue</button>
                </div>

                <div id="wh-step-2" class="wh-intro-step wh-intro-step--2" hidden aria-hidden="true">
                    <button type="button" class="wh-intro-back" id="wh-intro-back">← Back</button>
                    <p class="wh-intro-stepbadge">Step 2 of 2</p>
                    <h2 class="wh-intro-title" id="wh-intro-branch-head">Your primary location</h2>
                    <p class="wh-intro-copy" id="wh-intro-branch-copy">Add the details we’ll attach to <strong>{{ $business?->name ?? 'your business' }}</strong>.</p>
                    <fieldset class="wh-intro-fieldset" id="wh-intro-branch-fieldset" disabled>
                        <div class="wh-intro-branch-grid wh-intro-branch-grid--2">
                            @include('business::branches.partials.branch-fields-body', ['fieldIdPrefix' => 'wh-intro-b', 'requireName' => false, 'defaultBranchName' => $business?->name ?? ''])
                        </div>
                    </fieldset>
                    <button type="submit" class="linkbtn wh-intro-submit" id="wh-intro-finish" disabled>Finish setup</button>
                </div>
                </div>
            </form>
        </div>
    </div>
</div>
<style>
.wh-intro-visually-hidden{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0;}
</style>
<script>
(function(){
    var overlay = document.getElementById('wh-intro-overlay');
    if (!overlay) return;
    document.documentElement.classList.add('wh-intro-html-noscroll');
    var toggle = document.getElementById('wh-intro-switch');
    var hiddenMw = document.getElementById('wh-intro-mw-val');
    var lblSingle = document.getElementById('wh-intro-lbl-single');
    var lblMulti = document.getElementById('wh-intro-lbl-multi');
    var form = document.getElementById('wh-intro-form');
    var step1 = document.getElementById('wh-step-1');
    var step2 = document.getElementById('wh-step-2');
    var nextBtn = document.getElementById('wh-intro-next');
    var backBtn = document.getElementById('wh-intro-back');
    var branchFs = document.getElementById('wh-intro-branch-fieldset');
    var finishBtn = document.getElementById('wh-intro-finish');
    var nameInput = document.getElementById('wh-intro-b-name');
    function sync(on){
        toggle.setAttribute('aria-checked', on ? 'true' : 'false');
        hiddenMw.value = on ? '1' : '0';
        lblSingle.classList.toggle('wh-intro-pill-strong', !on);
        lblSingle.classList.toggle('wh-intro-muted-soft', on);
        lblMulti.classList.toggle('wh-intro-pill-strong', on);
        lblMulti.classList.toggle('wh-intro-muted-soft', !on);
    }
    function showStep(which){
        var onTwo = which === 2;
        step1.hidden = onTwo;
        step2.hidden = !onTwo;
        step1.setAttribute('aria-hidden', onTwo ? 'true' : 'false');
        step2.setAttribute('aria-hidden', onTwo ? 'false' : 'true');
        overlay.setAttribute('aria-labelledby', onTwo ? 'wh-intro-branch-head' : 'wh-intro-title');
        if (branchFs) branchFs.disabled = !onTwo;
        if (finishBtn) finishBtn.disabled = !onTwo;
        if (nameInput) {
            nameInput.required = Boolean(onTwo);
            if (onTwo) window.requestAnimationFrame(function(){ nameInput.focus(); });
        }
        var activeCb = document.getElementById('wh-intro-b-active');
        if (activeCb) activeCb.dispatchEvent(new Event('change'));
    }
    toggle.addEventListener('click', function(){
        sync(toggle.getAttribute('aria-checked') !== 'true');
    });
    toggle.addEventListener('keydown', function(e){
        if (e.key === ' ' || e.key === 'Enter') {
            e.preventDefault();
            sync(toggle.getAttribute('aria-checked') !== 'true');
        }
    });
    toggle.removeAttribute('tabindex');
    nextBtn?.addEventListener('click', function(){ showStep(2); });
    backBtn?.addEventListener('click', function(){ showStep(1); });
    document.getElementById('wh-intro-b-active')?.addEventListener('change', function(){
        this.setAttribute('aria-checked', this.checked ? 'true' : 'false');
    });
    form.addEventListener('submit', function(){ if (finishBtn) finishBtn.disabled = true; });
    /** After validation errors, reopen step 2 with fields enabled */
    {{ ($errors->any() && ($needsWarehouseBranchIntro ?? false)) ? 'showStep(2);' : '' }}
    window.addEventListener('pageshow', function(ev){
        var needIntro = {{ ($needsWarehouseBranchIntro ?? false) === true ? 'true' : 'false' }};
        var stale = document.getElementById('wh-intro-overlay');
        if (!needIntro && stale && stale.parentNode) {
            document.documentElement.classList.remove('wh-intro-html-noscroll');
            stale.parentNode.removeChild(stale);
        }
        if (needIntro && ev.persisted) {
            location.reload();
        }
    });
})();
</script>
@endif

@if(!$business)
    @section('hide_email_verify_bar', '1')
    <script>document.documentElement.classList.add('business-wizard-active');</script>
    <style>
        html.business-wizard-active,html.business-wizard-active body{overflow:hidden;height:100%;}
        html.business-wizard-active .layout{height:100vh;max-height:100vh;overflow:hidden;}
        html.business-wizard-active .sidebar,
        html.business-wizard-active .sidebar-mobile-backdrop,
        html.business-wizard-active .navbar{display:none!important;}
        html.business-wizard-active .content{display:flex;flex-direction:column;min-height:0;height:100vh;max-height:100vh;overflow:hidden;margin-left:0!important;border-left:0!important;width:100%!important;}
        html.business-wizard-active .content-inner{flex:1;min-height:0;display:flex;flex-direction:column;padding:0!important;overflow:hidden;max-width:100%!important;}

        /* Shell & panel */
        .wiz-shell{flex:1;min-height:0;width:100%;display:flex;flex-direction:column;overflow:hidden;}
        .wiz-panel{
            position:relative;flex:1;min-height:0;width:100%;overflow:hidden;
            display:flex;flex-direction:column;align-items:center;justify-content:center;
            padding:clamp(32px,7vh,80px) 0;padding-left:240px;box-sizing:border-box;
            /* --wiz-actions-h is the live height of the fixed bottom bar (set in JS) so content never hides under it */
            padding-bottom:calc(var(--wiz-actions-h, 84px) + 20px);
            background:var(--card);
        }
        @media(max-width:760px){.wiz-panel{padding-left:0;}}

        /* Step indicator — vertical sidebar */
        .wiz-stepper{
            position:fixed;top:0;left:0;bottom:0;z-index:50;width:240px;
            display:flex;flex-direction:column;align-items:flex-start;justify-content:center;gap:0;
            padding:40px 28px;box-sizing:border-box;
            background:var(--card);
            border-right:1px solid var(--border);
        }
        @media(max-width:760px){.wiz-stepper{display:none;}}
        .wiz-step-item{display:flex;flex-direction:row;align-items:center;gap:12px;}
        .wiz-step-dot{
            width:28px;height:28px;border-radius:50%;display:grid;place-items:center;flex-shrink:0;
            font-size:12px;font-weight:800;transition:all .3s ease;
            background:var(--border);color:var(--muted);border:2px solid transparent;
        }
        .wiz-step-dot--current{background:var(--card);color:var(--primary);border-color:var(--primary);box-shadow:0 0 0 4px color-mix(in srgb,var(--primary) 15%,transparent);}
        .wiz-step-dot--done{background:var(--primary);color:var(--card);border-color:var(--primary);}
        .wiz-step-lbl{font-size:11.5px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--muted);transition:color .3s;}
        .wiz-step-lbl--active{color:var(--primary);}
        .wiz-step-connector{width:2px;height:28px;background:var(--border);margin:2px 0 2px 13px;flex-shrink:0;transition:background .3s ease;border-radius:2px;}
        .wiz-step-connector--done{background:var(--primary);}

        /* Card */
        .wiz-card{
            position:relative;z-index:1;width:100%;max-width:none;
            flex-shrink:1;min-height:0;overflow-y:auto;overflow-x:hidden;
            padding:0 clamp(20px,5vw,64px);box-sizing:border-box;
        }
        #wizardStep1{
            max-width:640px;margin:0 auto;
        }
        #wizardStep2{
            max-width:900px;margin:0 auto;
        }
        #wizardStep3,#wizardStep4,#wizardStep5,#wizardStep6,#wizardStep7{
            max-width:1160px;margin:0 auto;
        }
        .wiz-card-eyebrow{font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:var(--primary);margin:0 0 8px;text-align:center;}
        .wiz-card-title{font-size:clamp(26px,3.4vw,36px);font-weight:800;color:var(--text);margin:0 0 8px;line-height:1.2;letter-spacing:-.025em;text-align:center;}
        .wiz-card-sub{font-size:15.5px;color:var(--muted);margin:0 0 30px;line-height:1.55;text-align:center;}

        /* Fields */
        .wiz-field{margin-bottom:18px;}
        .wiz-field label{display:block;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--text);margin-bottom:7px;}
        .wiz-input,.wiz-select,.wiz-textarea{
            width:100%;padding:15px 18px;border-radius:12px;
            border:1.5px solid var(--border);background:color-mix(in srgb,var(--card) 94%,transparent);
            color:var(--text);font-size:15.5px;font-family:inherit;
            outline:none;transition:border-color .2s,box-shadow .2s,background .2s;box-sizing:border-box;
        }
        .wiz-input::placeholder,.wiz-textarea::placeholder{color:var(--muted);}
        .wiz-input:focus,.wiz-select:focus,.wiz-textarea:focus{
            border-color:var(--primary);background:var(--card);
            box-shadow:0 0 0 4px color-mix(in srgb,var(--primary) 12%,transparent);
        }
        .wiz-select{
            appearance:none;padding-right:40px;cursor:pointer;
            background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath fill='%236b7280' d='M1 1l5 5 5-5'/%3E%3C/svg%3E");
            background-repeat:no-repeat;background-position:right 16px center;background-color:color-mix(in srgb,var(--card) 94%,transparent);
        }
        .wiz-select:focus{background-color:var(--card);}
        .wiz-textarea{resize:vertical;min-height:104px;max-height:min(180px,24vh);line-height:1.55;}
        .wiz-field-error{color:#ef4444;font-size:12.5px;margin-top:6px;}

        /* Buttons */
        .wiz-btn-primary{
            display:flex;align-items:center;justify-content:center;gap:9px;
            width:100%;padding:16px 24px;border-radius:13px;border:none;
            background:var(--primary);
            color:#fff;font-size:15.5px;font-weight:700;cursor:pointer;font-family:inherit;
            transition:background .2s,transform .15s,box-shadow .2s;
            box-shadow:none;margin-top:26px;
        }
        .wiz-btn-primary:hover{background:color-mix(in srgb,var(--primary) 88%,#000);box-shadow:0 6px 16px -8px color-mix(in srgb,var(--primary) 60%,transparent);}
        .wiz-btn-primary:active{transform:translateY(0);}
        .wiz-btn-back{
            display:inline-flex;align-items:center;gap:7px;
            padding:16px 24px;border-radius:13px;
            background:transparent;border:1.5px solid var(--border);
            font-size:15.5px;font-weight:700;color:var(--muted);
            cursor:pointer;font-family:inherit;
            transition:border-color .2s,color .2s,background .2s;
        }
        .wiz-btn-back:hover{border-color:var(--primary);color:var(--text);background:color-mix(in srgb,var(--primary) 6%,transparent);}
        .wiz-actions-row{
            position:fixed;bottom:0;left:240px;right:0;z-index:50;
            display:flex;justify-content:center;
            padding:16px clamp(20px,5vw,64px);box-sizing:border-box;
            background:var(--card);
            border-top:1px solid var(--border);
        }
        @media(max-width:760px){.wiz-actions-row{left:0;}}
        .wiz-actions-row{gap:14px;align-items:center;}
        .wiz-actions-row-inner{flex:1 1 auto;min-width:0;width:100%;max-width:none;display:flex;align-items:center;justify-content:space-between;gap:14px;}
        .wiz-btn-cancel{
            flex:0 0 auto;display:inline-flex;align-items:center;gap:7px;
            padding:11px 18px;border-radius:10px;border:1.5px solid color-mix(in srgb,#ef4444 35%,var(--border));
            background:var(--card);
            font-size:13.5px;font-weight:700;color:#dc2626;cursor:pointer;font-family:inherit;
            transition:color .2s,border-color .2s,background .2s;
        }
        .wiz-btn-cancel:hover{color:#b91c1c;border-color:#ef4444;background:color-mix(in srgb,#ef4444 8%,var(--card));}
        @media(max-width:640px){.wiz-btn-cancel .wiz-btn-cancel-lbl{display:none;}}
        .wiz-actions-row-inner--end{justify-content:flex-end;}
        .wiz-actions-row-inner .wiz-btn-primary,
        .wiz-actions-row-inner .wiz-btn-back{
            width:auto;flex:0 0 auto;margin-top:0;
            padding:11px 22px;font-size:13.5px;border-radius:10px;
        }
        .wiz-pkg-summary{
            display:none;align-items:center;gap:8px;
            padding:9px 16px;border-radius:999px;
            border:1.5px solid var(--border);
            background:color-mix(in srgb,var(--primary) 6%,var(--card));
            font-size:13px;font-weight:700;color:var(--muted);
            white-space:nowrap;
            flex-wrap:wrap;justify-content:center;row-gap:4px;
            max-width:100%;min-width:0;box-sizing:border-box;
        }
        .wiz-pkg-summary i{color:var(--primary);font-size:12px;}
        .wiz-pkg-summary-name{color:var(--text);}
        .wiz-pkg-summary .wiz-pkg-price-row{display:flex;align-items:baseline;gap:5px;}
        .wiz-pkg-summary .wiz-pkg-price{font-size:14px;}
        .wiz-pkg-summary .wiz-pkg-price-suffix{font-size:10px;}
        .wiz-pkg-summary .wiz-pkg-price-strike{font-size:10px;}
        .wiz-pkg-summary-users{display:inline-flex;align-items:center;gap:5px;padding-left:9px;margin-left:2px;
            border-left:1px solid var(--border);font-size:11.5px;font-weight:600;color:var(--muted);white-space:nowrap;}
        .wiz-pkg-summary-users i{font-size:10.5px;}
        @media(max-width:640px){
            /* Mobile: package summary on top, then [logout] [Back] [Continue] on one row */
            .wiz-actions-row{align-items:flex-end;gap:10px;padding:10px 14px;}
            .wiz-actions-row-inner{flex-wrap:wrap;row-gap:10px;gap:10px;}
            .wiz-actions-row-inner .wiz-btn-back{padding:11px 16px;}
            .wiz-actions-row-inner .wiz-btn-primary{flex:1 1 auto;justify-content:center;padding:11px 16px;}
            .wiz-btn-cancel{padding:11px 14px;}
            .wiz-pkg-summary{order:-1;flex-basis:100%;justify-content:center;border-radius:14px;padding:8px 12px;}
            /* Users allowance drops to its own centred line under the price */
            .wiz-pkg-summary-users{flex-basis:100%;justify-content:center;flex-wrap:wrap;white-space:normal;text-align:center;
                border-left:0;padding-left:0;margin-left:0;padding-top:5px;border-top:1px dashed var(--border);}
        }

        /* Guide character + bubble (right side) */
        .wiz-guide{
            position:fixed;right:0;bottom:72px;z-index:60;
            display:flex;flex-direction:column;align-items:flex-end;gap:0;
            pointer-events:none;
        }
        @media(max-width:900px){.wiz-guide{display:none;}}
        /* Speech bubble */
        .wiz-guide-bubble{
            position:relative;margin-right:28px;margin-bottom:10px;
            max-width:220px;padding:13px 15px;border-radius:16px;
            background:var(--card);
            border:1.5px solid var(--border);
            box-shadow:0 8px 28px -8px rgba(0,0,0,.18);
            pointer-events:auto;
        }
        .wiz-guide-bubble::after{
            content:'';position:absolute;bottom:-9px;right:36px;
            width:16px;height:10px;
            background:var(--card);
            clip-path:polygon(0 0,100% 0,50% 100%);
            border-left:1.5px solid var(--border);
            border-right:1.5px solid var(--border);
        }
        /* small triangle border trick */
        .wiz-guide-bubble::before{
            content:'';position:absolute;bottom:-11px;right:35px;
            width:18px;height:11px;
            background:var(--border);
            clip-path:polygon(0 0,100% 0,50% 100%);
        }
        .wiz-guide-bubble-text{font-size:12.5px;line-height:1.55;color:var(--text);font-weight:500;margin:0 0 10px;}
        .wiz-guide-bubble-step{display:inline-flex;align-items:center;gap:5px;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--primary);margin-bottom:5px;}
        .wiz-guide-close{
            display:flex;align-items:center;justify-content:center;gap:5px;width:100%;
            padding:6px 10px;border-radius:8px;border:1.5px solid var(--border);
            background:transparent;color:var(--muted);font-size:11px;font-weight:700;
            font-family:inherit;cursor:pointer;transition:border-color .18s,color .18s,background .18s;
        }
        .wiz-guide-close:hover{border-color:color-mix(in srgb,#ef4444 50%,var(--border));color:#ef4444;background:color-mix(in srgb,#ef4444 6%,transparent);}
        .wiz-guide--hidden{display:none!important;}
        @keyframes wizGuideFadeOut{from{opacity:1;transform:translateY(0)}to{opacity:0;transform:translateY(18px)}}
        /* Character image */
        .wiz-guide-char{
            width:200px;height:auto;display:block;
            margin-right:0;
            filter:drop-shadow(0 12px 28px rgba(0,0,0,.22));
        }
        /* Bubble entrance animation */
        .wiz-guide-bubble{
            animation:wizBubblePop .4s cubic-bezier(.34,1.56,.64,1) both;
        }
        .wiz-guide-bubble.wiz-bubble-change{
            animation:wizBubbleChange .35s cubic-bezier(.34,1.56,.64,1) both;
        }
        @keyframes wizCharFloat{
            0%,100%{transform:translateY(0);}
            50%{transform:translateY(-8px);}
        }
        @keyframes wizBubblePop{
            from{opacity:0;transform:translateY(10px) scale(.92);}
            to{opacity:1;transform:translateY(0) scale(1);}
        }
        @keyframes wizBubbleChange{
            0%{opacity:0;transform:translateY(6px) scale(.95);}
            100%{opacity:1;transform:translateY(0) scale(1);}
        }

        /* Footer note */
        /* "Secure" badge pinned to the bottom of the step sidebar */
        .wiz-footer-note{
            position:absolute;left:28px;right:28px;bottom:28px;margin:0;
            display:flex;align-items:center;gap:8px;padding:9px 12px;border-radius:12px;
            font-size:12px;font-weight:600;line-height:1.35;color:var(--muted);
            background:color-mix(in srgb,var(--muted) 8%,transparent);
        }
        .wiz-footer-note i{color:#16a34a;font-size:12px;flex-shrink:0;}

        /* Step slide animations */
        @keyframes wizSlideIn{from{opacity:0;transform:translateX(20px);}to{opacity:1;transform:translateX(0);}}
        @keyframes wizSlideBack{from{opacity:0;transform:translateX(-20px);}to{opacity:1;transform:translateX(0);}}
        .wiz-slide{animation:wizSlideIn .28s cubic-bezier(.4,0,.2,1) forwards;}
        .wiz-slide-back{animation:wizSlideBack .28s cubic-bezier(.4,0,.2,1) forwards;}

        /* Feature selection grid (step 3) */
        /* Step 3 two-column shell */
        .wiz-feat-shell{display:flex;gap:20px;align-items:flex-start;}
        .wiz-feat-main{flex:1;min-width:0;}
        .wiz-feat-sidebar{
            width:220px;flex-shrink:0;border-radius:14px;
            border:1.5px solid var(--border);
            background:color-mix(in srgb,var(--card) 96%,transparent);
            overflow:hidden;position:sticky;top:16px;
        }
        @media(max-width:760px){.wiz-feat-shell{flex-direction:column;}.wiz-feat-sidebar{width:100%;position:static;}}
        .wiz-feat-sidebar-head{
            padding:12px 14px 10px;border-bottom:1px solid var(--border);
            display:flex;align-items:center;justify-content:space-between;gap:8px;
        }
        .wiz-feat-sidebar-title{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--text);}
        .wiz-feat-sidebar-count{
            font-size:11px;font-weight:700;padding:2px 8px;border-radius:999px;
            background:color-mix(in srgb,var(--primary) 14%,transparent);color:var(--primary);
        }
        .wiz-feat-sidebar-list{display:flex;flex-direction:column;padding:8px 0;}
        .wiz-feat-sidebar-item{
            display:flex;align-items:center;gap:10px;padding:8px 14px;
            transition:background .15s;
        }
        .wiz-feat-sidebar-item--off{opacity:.38;}
        .wiz-feat-sidebar-ico{
            width:28px;height:28px;border-radius:8px;flex-shrink:0;
            display:grid;place-items:center;font-size:12px;
            background:color-mix(in srgb,var(--primary) 12%,transparent);
            color:var(--primary);transition:background .18s,color .18s;
        }
        .wiz-feat-sidebar-item--off .wiz-feat-sidebar-ico{background:color-mix(in srgb,var(--muted) 10%,transparent);color:var(--muted);}
        .wiz-feat-sidebar-info{flex:1;min-width:0;}
        .wiz-feat-sidebar-name{display:block;font-size:12px;font-weight:700;color:var(--text);line-height:1.2;}
        .wiz-feat-sidebar-status{display:flex;align-items:center;gap:4px;margin-top:2px;font-size:10px;font-weight:600;}
        .wiz-feat-sidebar-status--on{color:var(--primary);}
        .wiz-feat-sidebar-status--off{color:var(--muted);}
        .wiz-feat-sidebar-status--req{color:#6366f1;}

        .wiz-feat-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin-bottom:8px;padding:3px;}
        @media(max-width:700px){.wiz-feat-grid{grid-template-columns:repeat(2,1fr);}}
        .wiz-feat-card{
            position:relative;border:2px solid var(--border);border-radius:12px;overflow:hidden;cursor:pointer;
            background:var(--card);transition:border-color .2s ease,box-shadow .2s ease,opacity .2s ease;user-select:none;
            display:flex;flex-direction:column;
        }
        .wiz-feat-card:hover{border-color:color-mix(in srgb,var(--primary) 60%,var(--border));box-shadow:0 4px 14px -6px color-mix(in srgb,var(--primary) 18%,transparent);}
        .wiz-feat-card--on{border-color:var(--primary);box-shadow:0 4px 14px -6px color-mix(in srgb,var(--primary) 28%,transparent);}
        .wiz-feat-card:not(.wiz-feat-card--on){opacity:.52;filter:grayscale(.55);}
        .wiz-feat-card--required{cursor:default;}
        .wiz-feat-card--required:hover{box-shadow:0 4px 14px -6px color-mix(in srgb,var(--primary) 28%,transparent);}
        /* Step 4 preview cards are locked to the selected package — not user-clickable */
        .wiz-feat-card--locked{cursor:default;}
        .wiz-feat-card--locked:hover{box-shadow:0 4px 14px -6px color-mix(in srgb,var(--primary) 28%,transparent);}
        /* Image area */
        .wiz-feat-img-wrap{position:relative;width:100%;aspect-ratio:16/10;flex-shrink:0;overflow:hidden;background:color-mix(in srgb,var(--primary) 6%,var(--bg));}
        .wiz-feat-img{width:100%;height:100%;display:block;object-fit:cover;object-position:center;transition:transform .35s ease;}
        .wiz-feat-card:hover .wiz-feat-img{transform:scale(1.04);}
        .wiz-feat-img-overlay{position:absolute;inset:0;background:linear-gradient(to bottom,transparent 40%,rgba(0,0,0,.22));}
        /* Check circle */
        .wiz-feat-check{
            position:absolute;top:6px;right:6px;width:18px;height:18px;border-radius:50%;
            border:2px solid rgba(255,255,255,.7);background:rgba(255,255,255,.2);
            display:grid;place-items:center;font-size:8px;color:transparent;
            transition:background .2s,border-color .2s,color .2s;
        }
        .wiz-feat-card--on .wiz-feat-check{background:var(--primary);border-color:var(--primary);color:#fff;}
        /* Body */
        .wiz-feat-body{padding:8px 10px 10px;display:flex;flex-direction:column;gap:3px;flex:1;}
        .wiz-feat-top{display:flex;align-items:flex-start;justify-content:space-between;gap:5px;}
        .wiz-feat-name{font-size:11.5px;font-weight:700;color:var(--text);line-height:1.3;flex:1;}
        .wiz-feat-badge{flex-shrink:0;font-size:8.5px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;padding:2px 6px;border-radius:999px;white-space:nowrap;background:color-mix(in srgb,var(--primary) 13%,transparent);color:var(--primary);}
        .wiz-feat-card--required .wiz-feat-badge{background:color-mix(in srgb,#6366f1 13%,transparent);color:#6366f1;}
        .wiz-feat-card:not(.wiz-feat-card--on) .wiz-feat-badge{background:color-mix(in srgb,var(--muted) 13%,transparent);color:var(--muted);}
        .wiz-feat-desc{font-size:10.5px;color:var(--muted);line-height:1.4;margin:0;min-height:2.8em;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;}
        .wiz-feat-detail-btn{
            display:inline-flex;align-items:center;gap:4px;margin-top:auto;padding:3px 8px;
            font-size:10px;font-weight:650;border-radius:6px;border:1px solid var(--border);
            background:color-mix(in srgb,var(--card) 90%,transparent);color:var(--muted);
            cursor:pointer;font-family:inherit;line-height:1.2;transition:.15s ease;
        }
        .wiz-feat-detail-btn:hover{color:var(--text);border-color:color-mix(in srgb,var(--primary) 45%,var(--border));background:color-mix(in srgb,var(--primary) 8%,transparent);}
        /* Feature detail modal */
        .wiz-feat-modal{position:fixed;inset:0;z-index:10000;display:none;align-items:center;justify-content:center;padding:clamp(12px,3vw,24px);box-sizing:border-box;}
        .wiz-feat-modal.is-open{display:flex;}
        .wiz-feat-modal__backdrop{position:absolute;inset:0;background:rgba(2,6,23,.62);backdrop-filter:blur(5px);cursor:pointer;}
        :is(html[data-theme="light"],html[data-theme="light_blue"]) .wiz-feat-modal__backdrop{background:rgba(17,24,39,.45);}
        .wiz-feat-modal__shell{
            position:relative;z-index:1;width:100%;max-width:560px;border-radius:20px;
            border:1px solid var(--border);background:var(--card);
            box-shadow:0 28px 64px rgba(0,0,0,.34);
            display:flex;flex-direction:column;
            max-height:min(88vh,760px);
        }
        .wiz-feat-modal__img-wrap{
            flex-shrink:0;width:100%;height:200px;overflow:hidden;border-radius:20px 20px 0 0;
            background:color-mix(in srgb,var(--primary) 6%,var(--bg));
        }
        .wiz-feat-modal__img{width:100%;height:100%;display:block;object-fit:cover;}
        .wiz-feat-modal__scroll{flex:1;min-height:0;overflow-y:auto;-webkit-overflow-scrolling:touch;}
        .wiz-feat-modal__body{padding:24px 26px 8px;}
        .wiz-feat-modal__header{display:flex;align-items:flex-start;gap:14px;margin-bottom:16px;}
        .wiz-feat-modal__icon{
            width:48px;height:48px;flex-shrink:0;border-radius:13px;display:grid;place-items:center;
            font-size:21px;color:var(--primary);
            background:color-mix(in srgb,var(--primary) 12%,transparent);
            border:1px solid color-mix(in srgb,var(--primary) 28%,var(--border));
        }
        .wiz-feat-modal__header-text{flex:1;min-width:0;}
        .wiz-feat-modal__title{margin:0 0 5px;font-size:20px;font-weight:800;letter-spacing:-.025em;line-height:1.2;color:var(--text);}
        .wiz-feat-modal__badge{display:inline-flex;align-items:center;gap:5px;padding:3px 9px;border-radius:999px;font-size:11px;font-weight:700;background:color-mix(in srgb,#6366f1 13%,transparent);color:#6366f1;}
        .wiz-feat-modal__desc{margin:0 0 22px;font-size:14px;line-height:1.7;color:var(--muted);}
        .wiz-feat-modal__hl-title{margin:0 0 10px;font-size:10.5px;font-weight:780;text-transform:uppercase;letter-spacing:.1em;color:var(--muted);}
        .wiz-feat-modal__hl-list{margin:0 0 26px;padding:0;list-style:none;display:flex;flex-direction:column;gap:9px;}
        .wiz-feat-modal__hl-item{display:flex;align-items:flex-start;gap:10px;font-size:13.5px;color:var(--text);line-height:1.45;font-weight:500;}
        .wiz-feat-modal__hl-dot{width:22px;height:22px;border-radius:7px;display:grid;place-items:center;flex-shrink:0;margin-top:1px;font-size:10px;color:var(--primary);background:color-mix(in srgb,var(--primary) 12%,transparent);}
        .wiz-feat-modal__foot{flex-shrink:0;padding:14px 26px;border-top:1px solid var(--border);display:flex;align-items:center;justify-content:flex-end;gap:10px;}
        .wiz-feat-modal__close-btn{padding:9px 20px;font-size:13px;font-weight:700;border-radius:10px;border:1px solid var(--border);background:transparent;color:var(--text);cursor:pointer;font-family:inherit;transition:.15s ease;}
        .wiz-feat-modal__close-btn:hover{border-color:color-mix(in srgb,var(--primary) 45%,var(--border));background:color-mix(in srgb,var(--primary) 6%,transparent);}

        /* Category search bar (step 2) */
        .wiz-cat-search-wrap{position:relative;display:flex;align-items:center;margin-bottom:12px;}
        .wiz-cat-search-ico{position:absolute;left:14px;font-size:13.5px;color:var(--muted);pointer-events:none;}
        .wiz-cat-search-input{
            width:100%;padding:12px 40px 12px 40px;border-radius:12px;
            border:1px solid var(--border);background:var(--card);
            color:var(--text);font-size:14px;font-family:inherit;outline:none;
            transition:border-color .2s,box-shadow .2s;box-sizing:border-box;
        }
        .wiz-cat-search-input::placeholder{color:var(--muted);}
        .wiz-cat-search-input:focus{border-color:var(--primary);box-shadow:0 0 0 3px color-mix(in srgb,var(--primary) 12%,transparent);background:var(--card);}
        .wiz-cat-search-clear{position:absolute;right:10px;top:0;bottom:0;margin:auto 0;transform:none !important;width:26px;height:26px;padding:0;border-radius:50%;border:none;background:color-mix(in srgb,var(--muted) 16%,transparent);color:var(--muted);cursor:pointer;display:flex;align-items:center;justify-content:center;font-size:12px;line-height:1;transition:background .18s,color .18s;}
        .wiz-cat-search-clear[hidden]{display:none;}
        .wiz-cat-search-clear i{line-height:1;display:block;}
        .wiz-cat-search-clear:hover{background:color-mix(in srgb,var(--primary) 14%,transparent);color:var(--primary);}
        .wiz-cat-noresults{text-align:center;color:var(--muted);font-size:13.5px;padding:24px 0;margin:0;}

        /* Business category card grid (step 2) */
        /* Same visual language as the package cards (step 3). No nested scroll: .wiz-card scrolls. */
        .wiz-cat-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(250px,1fr));gap:16px;margin-bottom:4px;padding:3px;}
        /* Minimal white & gold: white card, hairline border, gold only as accent */
        .wiz-cat-card{
            position:relative;display:flex;flex-direction:column;gap:0;text-align:left;cursor:pointer;
            border-radius:16px;border:1px solid var(--border);overflow:hidden;background:var(--card);
            transition:border-color .18s ease,box-shadow .18s ease;
        }
        .wiz-cat-card:hover{border-color:color-mix(in srgb,var(--primary) 50%,var(--border));box-shadow:0 8px 24px -16px color-mix(in srgb,var(--primary) 50%,transparent);}
        .wiz-cat-card--on{border-color:var(--primary);box-shadow:0 0 0 1px var(--primary),0 8px 24px -16px color-mix(in srgb,var(--primary) 55%,transparent);}
        .wiz-cat-head{position:relative;display:flex;align-items:center;gap:14px;padding:20px 20px 0;background:transparent;}
        /* Soft gold circle in the corner, same effect as the package card header */
        .wiz-cat-card::after{content:"";position:absolute;right:-46px;top:-56px;width:140px;height:140px;border-radius:50%;
            background:color-mix(in srgb,var(--primary) 9%,transparent);pointer-events:none;z-index:0;transition:background .2s ease,transform .25s ease;}
        .wiz-cat-card:hover::after{transform:scale(1.08);}
        .wiz-cat-card--on::after{background:color-mix(in srgb,var(--primary) 16%,transparent);}
        .wiz-cat-head,.wiz-cat-desc,.wiz-cat-actions{position:relative;z-index:1;}
        .wiz-cat-ico{width:42px;height:42px;border-radius:12px;flex-shrink:0;display:grid;place-items:center;font-size:17px;
            background:color-mix(in srgb,var(--primary) 10%,var(--card));color:var(--primary);
            border:1px solid color-mix(in srgb,var(--primary) 22%,transparent);transition:background .18s,color .18s;}
        .wiz-cat-card--on .wiz-cat-ico{background:var(--primary);color:#fff;border-color:var(--primary);}
        .wiz-cat-title-row{flex:1;min-width:0;padding-right:24px;}
        .wiz-cat-name{display:block;font-size:15.5px;font-weight:700;letter-spacing:-.01em;color:var(--text);line-height:1.3;}
        .wiz-cat-users{display:inline-flex;align-items:center;gap:5px;margin-top:4px;font-size:11.5px;font-weight:600;color:var(--muted);}
        .wiz-cat-users i{font-size:10px;color:var(--primary);}
        /* Selected check */
        .wiz-cat-check{position:absolute;top:14px;right:14px;z-index:2;width:20px;height:20px;border-radius:50%;
            background:var(--primary);color:#fff;font-size:9px;display:grid;place-items:center;
            opacity:0;transform:scale(.6);transition:opacity .15s,transform .15s;}
        .wiz-cat-card--on .wiz-cat-check{opacity:1;transform:scale(1);}
        /* Card desc */
        .wiz-cat-desc{margin:0;padding:12px 20px 0;font-size:13px;color:var(--muted);line-height:1.5;}
        /* Module chips */
        .wiz-cat-modules{display:flex;flex-wrap:wrap;gap:5px;padding:8px 12px;border-bottom:1px solid var(--border);}
        .wiz-cat-mod{font-size:10px;font-weight:700;letter-spacing:.02em;padding:3px 8px;border-radius:999px;background:color-mix(in srgb,var(--muted) 10%,transparent);color:var(--muted);transition:background .18s,color .18s;}
        .wiz-cat-mod--on{background:color-mix(in srgb,var(--primary) 13%,transparent);color:var(--primary);}
        .wiz-cat-card--on .wiz-cat-mod--on{background:color-mix(in srgb,var(--primary) 20%,transparent);}
        /* Card action buttons */
        .wiz-cat-actions{display:flex;gap:8px;padding:18px 20px 20px;margin-top:auto;}
        .wiz-cat-btn-select{
            flex:1;padding:9px 14px;border-radius:10px;border:1px solid color-mix(in srgb,var(--primary) 45%,var(--border));
            background:transparent;color:var(--text);font-size:13px;font-weight:600;font-family:inherit;cursor:pointer;
            display:flex;align-items:center;justify-content:center;gap:8px;transition:background .18s,color .18s,border-color .18s;
        }
        .wiz-cat-btn-select i{color:var(--primary);font-size:11px;}
        .wiz-cat-btn-select:hover{background:color-mix(in srgb,var(--primary) 8%,transparent);border-color:var(--primary);}
        .wiz-cat-card--on .wiz-cat-btn-select{background:var(--primary);border-color:var(--primary);color:#fff;}
        .wiz-cat-card--on .wiz-cat-btn-select i{color:#fff;}
        .wiz-cat-btn-detail{
            flex-shrink:0;padding:9px 14px;border-radius:10px;border:0;
            background:transparent;color:var(--muted);font-size:13px;font-weight:600;
            font-family:inherit;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:6px;
            transition:color .18s;
        }
        .wiz-cat-btn-detail:hover{color:var(--primary);}

        /* Package card grid (step 3) */
        /* No nested scroll here: .wiz-card already scrolls, and a second scroll box clipped the cards. */
        .wiz-pkg-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px;margin-bottom:8px;padding:3px;align-items:stretch;}
        .wiz-pkg-card{
            position:relative;display:flex;flex-direction:column;text-align:left;overflow:hidden;
            border-radius:20px;border:2px solid var(--border);background:var(--card);
            cursor:pointer;user-select:none;
            transition:border-color .18s ease,box-shadow .18s ease,transform .18s ease;
        }
        .wiz-pkg-card:hover{transform:translateY(-2px);border-color:color-mix(in srgb,var(--primary) 55%,var(--border));box-shadow:0 10px 28px -14px color-mix(in srgb,var(--primary) 45%,transparent);}
        .wiz-pkg-card--on{border-color:var(--primary);box-shadow:0 0 0 3px color-mix(in srgb,var(--primary) 22%,transparent),0 12px 30px -14px color-mix(in srgb,var(--primary) 50%,transparent);}
        /* Line the cards up: each card spans two rows of the grid (header + body) and shares them with its neighbours,
           so every coloured header in a row is the same height and the bodies start on one line. */
        @supports (grid-template-rows:subgrid){
            .wiz-pkg-card{display:grid;grid-row:span 2;grid-template-rows:subgrid;row-gap:0;}
        }
        .wiz-pkg-card:focus-visible{outline:none;box-shadow:0 0 0 3px color-mix(in srgb,var(--primary) 35%,transparent);}

        /* Coloured header: name, save badge, price */
        .wiz-pkg-head{
            position:relative;overflow:hidden;padding:20px 22px 18px;color:#fff;text-shadow:0 1px 2px rgba(0,0,0,.12);
            background:linear-gradient(160deg,color-mix(in srgb,var(--primary) 62%,#fff),var(--primary));
        }
        .wiz-pkg-head::after{content:"";position:absolute;right:-40px;bottom:-70px;width:150px;height:150px;border-radius:50%;
            background:rgba(255,255,255,.22);pointer-events:none;}
        .wiz-pkg-head-top{display:flex;align-items:flex-start;justify-content:space-between;gap:10px;}
        .wiz-pkg-name{font-size:19px;font-weight:800;letter-spacing:-.01em;line-height:1.2;color:#fff;}
        .wiz-pkg-save{flex-shrink:0;padding:3px 9px;border-radius:999px;background:#fff;color:var(--primary);
            font-size:10px;font-weight:800;letter-spacing:.06em;text-transform:uppercase;white-space:nowrap;}
        /* Shared with the step summary pill */
        .wiz-pkg-price{font-weight:800;color:var(--primary);}
        .wiz-pkg-price-suffix{font-weight:600;color:var(--muted);margin-left:2px;}
        .wiz-pkg-price-strike{color:var(--muted);text-decoration:line-through;}
        /* In-card versions */
        .wiz-pkg-head .wiz-pkg-price-row{position:relative;z-index:1;display:flex;align-items:baseline;flex-wrap:wrap;gap:4px 6px;margin-top:14px;}
        .wiz-pkg-head .wiz-pkg-price{font-size:28px;letter-spacing:-.02em;line-height:1;color:#fff;}
        .wiz-pkg-head .wiz-pkg-price-suffix{font-size:12.5px;color:rgba(255,255,255,.88);margin-left:0;}
        .wiz-pkg-head .wiz-pkg-price-strike{position:relative;z-index:1;display:block;margin-top:6px;font-size:12px;color:rgba(255,255,255,.8);}
        .wiz-pkg-users-chip{position:relative;z-index:1;display:inline-flex;align-items:center;gap:6px;margin-top:12px;padding:4px 10px;
            border-radius:999px;background:rgba(255,255,255,.22);font-size:11.5px;font-weight:700;color:#fff;}
        .wiz-pkg-users-chip i{font-size:10.5px;}
        .wiz-pkg-users-extra{font-weight:500;color:rgba(255,255,255,.8);}
        /* In the narrow cards put the extra-user price on its own line instead of squeezing it beside the limit */
        .wiz-pkg-card .wiz-pkg-users-chip{flex-wrap:wrap;row-gap:2px;}
        .wiz-pkg-card .wiz-pkg-users-extra{flex-basis:100%;padding-left:17px;}

        /* Selected check */
        .wiz-pkg-check{
            position:absolute;top:12px;right:12px;z-index:2;width:22px;height:22px;border-radius:50%;
            background:#fff;color:var(--primary);font-size:10px;display:grid;place-items:center;
            opacity:0;transform:scale(.6);transition:opacity .15s,transform .15s;
        }
        .wiz-pkg-card--on .wiz-pkg-check{opacity:1;transform:scale(1);}
        .wiz-pkg-card--on .wiz-pkg-save{visibility:hidden;}

        /* Body: module checklist + select button */
        .wiz-pkg-body{display:flex;flex-direction:column;flex:1;padding:18px 22px 20px;gap:12px;}
        .wiz-pkg-desc{font-size:12px;color:var(--muted);line-height:1.45;margin:0;}
        /* In the card keep the description short so the module list stays in view; the full text is in the Details popup. */
        .wiz-pkg-card .wiz-pkg-desc{display:-webkit-box;-webkit-line-clamp:3;line-clamp:3;-webkit-box-orient:vertical;overflow:hidden;}
        .wiz-pkg-mod-title{font-size:10.5px;font-weight:800;letter-spacing:.1em;text-transform:uppercase;color:var(--muted);}
        .wiz-pkg-mods{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:9px;}
        .wiz-pkg-mods li{display:flex;align-items:center;gap:10px;font-size:13px;color:var(--text);line-height:1.3;}
        .wiz-pkg-mods li::before{content:"\2713";flex-shrink:0;width:18px;height:18px;border-radius:50%;display:grid;place-items:center;
            background:#fff;color:var(--primary);font-size:10px;font-weight:800;
            border:1.5px solid color-mix(in srgb,var(--primary) 55%,transparent);box-sizing:border-box;}
        .wiz-pkg-more{align-self:flex-start;font-size:12px;font-weight:700;color:var(--text);padding:0 0 1px;}
        .wiz-pkg-select{margin-top:auto;display:flex;align-items:center;justify-content:center;gap:8px;padding:11px 16px;border-radius:999px;
            background:#fff;color:var(--text);border:1.5px solid color-mix(in srgb,var(--primary) 55%,var(--border));
            font-size:13px;font-weight:700;transition:background .18s ease,color .18s ease,border-color .18s ease;}
        .wiz-pkg-select i{color:var(--primary);font-size:12px;}
        .wiz-pkg-card:not(.wiz-pkg-card--on):hover .wiz-pkg-select{border-color:var(--primary);background:color-mix(in srgb,var(--primary) 8%,#fff);}
        .wiz-pkg-card.wiz-pkg-card--on:hover .wiz-pkg-select{background:color-mix(in srgb,var(--primary) 88%,#000);border-color:color-mix(in srgb,var(--primary) 88%,#000);color:#fff;}
        .wiz-pkg-select .wiz-pkg-select-on{display:none;}
        /* Keep "Choose plan ->" and "Details" on one line so the buttons don't grow into tall ovals */
        .wiz-pkg-select,.wiz-pkg-details-btn{white-space:nowrap;}
        .wiz-pkg-select .wiz-pkg-select-off{display:inline-flex;align-items:center;gap:8px;}
        .wiz-pkg-card--on .wiz-pkg-select{background:var(--primary);border-color:var(--primary);color:#fff;}
        .wiz-pkg-card--on .wiz-pkg-select i{color:#fff;}
        .wiz-pkg-card--on .wiz-pkg-select .wiz-pkg-select-off{display:none;}
        .wiz-pkg-card--on .wiz-pkg-select .wiz-pkg-select-on{display:inline-flex;align-items:center;gap:8px;}

        /* Actions row: select (whole card is clickable) + Details */
        .wiz-pkg-actions{margin-top:auto;display:flex;gap:8px;align-items:stretch;}
        .wiz-pkg-actions .wiz-pkg-select{flex:1;margin-top:0;}
        .wiz-pkg-details-btn{flex-shrink:0;padding:10px 14px;border-radius:999px;border:1.5px solid var(--border);background:var(--card);
            color:var(--text);font-size:13px;font-weight:700;cursor:pointer;font-family:inherit;transition:border-color .18s ease;}
        .wiz-pkg-details-btn:hover{border-color:var(--text);}
        .wiz-pkg-more{background:none;border:0;border-bottom:2px solid var(--primary);border-radius:0;cursor:pointer;font-family:inherit;}
        .wiz-pkg-more:hover{color:var(--primary);}

        /* Free trial: same card shape, green theme (also used by the details popup) */
        .wiz-pkg-card--trial{border-color:color-mix(in srgb,#16a34a 40%,var(--border));}
        .wiz-pkg-card--trial:hover{border-color:color-mix(in srgb,#16a34a 70%,var(--border));box-shadow:0 10px 28px -14px rgba(22,163,74,.45);}
        .wiz-pkg-card--trial.wiz-pkg-card--on{border-color:#16a34a;box-shadow:0 0 0 3px rgba(22,163,74,.22),0 12px 30px -14px rgba(22,163,74,.5);}
        .wiz-pkg-theme--trial .wiz-pkg-head{color:#fff;background:linear-gradient(160deg,#4ade80,#15803d);}
        .wiz-pkg-theme--trial .wiz-pkg-name,.wiz-pkg-theme--trial .wiz-pkg-head .wiz-pkg-price{color:#fff;}
        .wiz-pkg-theme--trial .wiz-pkg-head .wiz-pkg-price-suffix{color:rgba(255,255,255,.88);}
        .wiz-pkg-theme--trial .wiz-pkg-users-chip{background:rgba(255,255,255,.22);color:#fff;}
        .wiz-pkg-theme--trial .wiz-pkg-users-extra{color:rgba(255,255,255,.8);}
        .wiz-pkg-theme--trial .wiz-pkg-save{background:#fff;color:#15803d;}
        .wiz-pkg-theme--trial .wiz-pkg-check{background:#fff;color:#15803d;}
        .wiz-pkg-theme--trial .wiz-pkg-mods li::before{background:#16a34a;color:#fff;}
        .wiz-pkg-theme--trial .wiz-pkg-more{border-bottom-color:#16a34a;}
        .wiz-pkg-theme--trial .wiz-pkg-more:hover{color:#16a34a;}
        .wiz-pkg-theme--trial .wiz-pkg-select{border-color:color-mix(in srgb,#16a34a 55%,var(--border));}
        .wiz-pkg-theme--trial .wiz-pkg-select i{color:#16a34a;}
        .wiz-pkg-card--trial:not(.wiz-pkg-card--on):hover .wiz-pkg-select{border-color:#16a34a;background:color-mix(in srgb,#16a34a 8%,#fff);}
        .wiz-pkg-card--trial.wiz-pkg-card--on:hover .wiz-pkg-select{background:#15803d;border-color:#15803d;color:#fff;}
        .wiz-pkg-card--trial.wiz-pkg-card--on .wiz-pkg-select{background:#16a34a;border-color:#16a34a;color:#fff;}
        .wiz-pkg-card--trial.wiz-pkg-card--on .wiz-pkg-select i{color:#fff;}
        .wiz-pkg-trial-note{position:relative;z-index:1;display:block;margin-top:6px;font-size:12px;color:rgba(255,255,255,.88);}
        .wiz-pkg-foot-note{margin:10px 0 0;font-size:12px;color:var(--muted);}

        /* Package details popup */
        .wiz-pkg-modal .wiz-cat-modal__box{max-width:560px;}
        .wiz-pkg-modal .wiz-pkg-head{padding:26px 26px 22px;flex-shrink:0;}
        .wiz-pkg-modal .wiz-pkg-head-top{padding-right:40px;}
        .wiz-pkg-modal .wiz-pkg-name{font-size:22px;}
        .wiz-pkg-modal .wiz-cat-modal__close{background:rgba(255,255,255,.75);border-color:transparent;color:#141414;}
        .wiz-pkg-modal__body{overflow-y:auto;padding:20px 26px 22px;flex:1;min-height:0;display:flex;flex-direction:column;gap:14px;}
        .wiz-pkg-modal .wiz-pkg-mods{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px 18px;}
        @media(max-width:480px){.wiz-pkg-modal .wiz-pkg-mods{grid-template-columns:1fr;}}
        .wiz-pkg-modal .wiz-cat-modal__footer .wiz-btn-primary{border-radius:999px;width:auto;}
        .wiz-pkg-modal .wiz-cat-modal__footer .wiz-btn-back{border-radius:999px;flex-shrink:0;}
        /* Free-trial popup: green action button to match the green header */
        .wiz-pkg-modal .wiz-pkg-theme--trial .wiz-cat-modal__footer .wiz-btn-primary{background:#16a34a;}
        .wiz-pkg-modal .wiz-pkg-theme--trial .wiz-cat-modal__footer .wiz-btn-primary:hover{background:#15803d;box-shadow:0 6px 16px -8px rgba(22,163,74,.6);}
        .wiz-pkg-modal .wiz-pkg-theme--trial .wiz-cat-modal__footer .wiz-btn-back:hover{border-color:#16a34a;background:rgba(22,163,74,.06);}

        /* Free trial: "which package do you want to try?" picker */
        .wiz-trial-modal .wiz-cat-modal__box{max-width:1080px;}
        .wiz-trial-modal__head{flex-shrink:0;padding:24px 64px 18px 26px;color:#fff;background:linear-gradient(160deg,#4ade80,#15803d);}
        .wiz-trial-modal__kicker{display:inline-flex;align-items:center;gap:6px;padding:3px 10px;border-radius:999px;background:#fff;color:#15803d;
            font-size:11px;font-weight:800;letter-spacing:.06em;text-transform:uppercase;}
        .wiz-trial-modal__title{margin:10px 0 4px;font-size:22px;font-weight:800;letter-spacing:-.02em;color:#fff;}
        .wiz-trial-modal__sub{margin:0;font-size:13px;line-height:1.5;color:rgba(255,255,255,.9);}
        .wiz-trial-modal .wiz-cat-modal__close{background:rgba(255,255,255,.75);border-color:transparent;color:#141414;}
        .wiz-trial-modal__body{overflow-y:auto;padding:20px 26px;flex:1;min-height:0;}
        .wiz-trial-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:14px;align-items:start;}
        .wiz-trial-opt{position:relative;display:flex;flex-direction:column;gap:10px;padding:18px;border-radius:16px;border:1.5px solid var(--border);
            background:var(--card);cursor:pointer;text-align:left;font-family:inherit;color:var(--text);transition:border-color .18s,box-shadow .18s;}
        .wiz-trial-modal .wiz-trial-opt:hover,.wiz-trial-modal .wiz-trial-opt:focus{border-color:#16a34a;background:rgba(22,163,74,.06);color:var(--text);transform:none;}
        .wiz-trial-modal .wiz-trial-opt.wiz-trial-opt--on{background:rgba(22,163,74,.08);}
        .wiz-trial-opt:focus-visible{outline:none;box-shadow:0 0 0 3px rgba(22,163,74,.3);}
        .wiz-trial-opt--on{border-color:#16a34a;box-shadow:0 0 0 3px rgba(22,163,74,.22);}
        .wiz-trial-opt__radio{position:absolute;top:16px;right:16px;width:20px;height:20px;border-radius:50%;border:2px solid var(--border);
            display:grid;place-items:center;color:#fff;font-size:10px;}
        .wiz-trial-opt__radio i{opacity:0;}
        .wiz-trial-opt--on .wiz-trial-opt__radio{background:#16a34a;border-color:#16a34a;}
        .wiz-trial-opt--on .wiz-trial-opt__radio i{opacity:1;}
        .wiz-trial-opt__name{font-size:17px;font-weight:800;letter-spacing:-.01em;padding-right:28px;}
        .wiz-trial-opt__pricing{display:flex;align-items:center;flex-wrap:wrap;gap:8px 10px;}
        .wiz-trial-opt__free{display:inline-flex;align-items:center;gap:6px;padding:4px 11px;border-radius:999px;background:#16a34a;color:#fff;
            font-size:13px;font-weight:800;letter-spacing:-.01em;}
        .wiz-trial-opt__free i{font-size:11px;}
        .wiz-trial-opt__was{font-size:14px;font-weight:700;color:var(--muted);text-decoration:line-through;text-decoration-color:#dc2626;text-decoration-thickness:2px;}
        .wiz-trial-opt__price{font-size:12.5px;color:var(--muted);}
        .wiz-trial-opt__price strong{color:var(--text);font-weight:700;}
        .wiz-trial-opt__users{display:inline-flex;align-items:center;gap:6px;font-size:12px;font-weight:600;color:var(--muted);}
        .wiz-trial-opt__desc{margin:0;font-size:12.5px;line-height:1.5;color:var(--muted);}
        .wiz-trial-opt .wiz-pkg-mods{gap:7px;}
        .wiz-trial-feat-toggle{display:inline-flex;align-items:center;justify-content:space-between;gap:8px;width:100%;margin-top:4px;padding:9px 12px;
            border-radius:10px;border:1.5px solid rgba(22,163,74,.35);background:rgba(22,163,74,.06);color:#15803d;font-family:inherit;
            font-size:12.5px;font-weight:700;cursor:pointer;transition:background .18s,border-color .18s;}
        .wiz-trial-feat-toggle:hover{background:rgba(22,163,74,.12);border-color:#16a34a;}
        .wiz-trial-feat-toggle:focus-visible{outline:none;box-shadow:0 0 0 3px rgba(22,163,74,.3);}
        .wiz-trial-feat-count{margin-right:auto;font-weight:600;opacity:.8;}
        .wiz-trial-feat-toggle i{font-size:11px;transition:transform .45s cubic-bezier(.32,.72,0,1);}
        .wiz-trial-feat-toggle[aria-expanded="true"] i{transform:rotate(180deg);}
        /* macOS-style disclosure: height via grid rows, items fade/slide in with a light stagger */
        .wiz-trial-feat{display:grid;grid-template-rows:0fr;margin-top:-10px;transition:grid-template-rows .45s cubic-bezier(.32,.72,0,1),margin-top .45s cubic-bezier(.32,.72,0,1);}
        .wiz-trial-feat--open{grid-template-rows:1fr;margin-top:0;}
        .wiz-trial-feat__inner{overflow:hidden;min-height:0;}
        .wiz-trial-feat .wiz-pkg-mods li{opacity:0;transform:translateY(-6px);transition:opacity .2s ease,transform .2s ease;}
        .wiz-trial-feat--open .wiz-pkg-mods li{opacity:1;transform:none;
            transition:opacity .3s ease calc(.05s + var(--i,0) * .03s),transform .4s cubic-bezier(.32,.72,0,1) calc(.05s + var(--i,0) * .03s);}
        /* macOS-style sheet: backdrop fades, box springs up from slightly smaller */
        .wiz-trial-modal .wiz-cat-modal__backdrop{opacity:0;transition:opacity .3s ease;}
        .wiz-trial-modal .wiz-cat-modal__box{opacity:0;transform:translateY(14px) scale(.94);
            transition:opacity .22s ease,transform .32s cubic-bezier(.4,0,1,1);}
        .wiz-trial-modal:not(.wiz-trial-modal--in){pointer-events:none;}
        .wiz-trial-modal.wiz-trial-modal--in .wiz-cat-modal__backdrop{opacity:1;}
        .wiz-trial-modal.wiz-trial-modal--in .wiz-cat-modal__box{opacity:1;transform:none;
            transition:opacity .25s ease,transform .5s cubic-bezier(.32,1.25,.4,1);}
        @media (prefers-reduced-motion: reduce){
            .wiz-trial-modal .wiz-cat-modal__box,.wiz-trial-modal .wiz-cat-modal__backdrop,.wiz-trial-feat,
            .wiz-trial-feat .wiz-pkg-mods li,.wiz-trial-feat-toggle i{transition:none !important;transform:none !important;}
        }
        .wiz-trial-opt .wiz-pkg-mods li{font-size:12.5px;}
        .wiz-trial-opt .wiz-pkg-mods li::before{background:#16a34a;color:#fff;}
        .wiz-trial-modal__err{margin:0 0 12px;}
        .wiz-trial-modal .wiz-cat-modal__footer{align-items:center;}
        .wiz-trial-modal .wiz-cat-modal__footer .wiz-btn-primary{border-radius:999px;width:auto;background:#16a34a;}
        .wiz-trial-modal .wiz-cat-modal__footer .wiz-btn-primary:hover{background:#15803d;}
        .wiz-trial-modal .wiz-cat-modal__footer .wiz-btn-primary:disabled{opacity:.5;cursor:not-allowed;}
        .wiz-trial-modal .wiz-cat-modal__footer .wiz-btn-back{border-radius:999px;}
        .wiz-trial-modal__note{margin-right:auto;font-size:12px;color:var(--muted);}
        @media(max-width:600px){
            .wiz-trial-modal.wiz-cat-modal{padding:10px;}
            .wiz-trial-modal .wiz-cat-modal__box{max-height:calc(100vh - 20px);max-height:calc(100dvh - 20px);border-radius:16px;}
            .wiz-trial-modal__head{padding:16px 52px 14px 18px;}
            .wiz-trial-modal .wiz-cat-modal__close{top:12px;right:12px;}
            .wiz-trial-modal__kicker{font-size:10px;}
            .wiz-trial-modal__title{margin:8px 0 2px;font-size:17px;line-height:1.25;}
            .wiz-trial-modal__sub{font-size:12px;line-height:1.4;}
            .wiz-trial-modal__body{padding:14px;}
            .wiz-trial-grid{grid-template-columns:1fr;gap:10px;}
            .wiz-trial-opt{padding:14px;gap:8px;}
            .wiz-trial-opt__name{font-size:15.5px;}
            .wiz-trial-opt__desc{font-size:12px;}
            .wiz-trial-opt .wiz-pkg-mods{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:6px 10px;}
            .wiz-trial-opt .wiz-pkg-mods li{font-size:12px;gap:7px;}
            .wiz-trial-modal .wiz-cat-modal__footer{flex-wrap:wrap;padding:12px 14px;}
            .wiz-trial-modal__note{flex-basis:100%;margin:0 0 2px;text-align:center;font-size:11.5px;}
            .wiz-trial-modal .wiz-cat-modal__footer .wiz-btn-back{flex:0 0 auto;}
            .wiz-trial-modal .wiz-cat-modal__footer .wiz-btn-primary{flex:1 1 auto;justify-content:center;min-width:0;}
        }
        @media(max-width:360px){
            .wiz-trial-opt .wiz-pkg-mods{grid-template-columns:1fr;}
        }
        /* Trial card: which package is being tried */
        .wiz-pkg-trial-pick{display:none;align-items:center;flex-wrap:nowrap;gap:8px;padding:9px 12px;border-radius:12px;font-size:12.5px;
            line-height:1.35;background:rgba(22,163,74,.08);color:#15803d;}
        .wiz-pkg-trial-pick > i{flex-shrink:0;}
        .wiz-pkg-trial-pick > span{flex:1 1 auto;min-width:0;}
        .wiz-pkg-trial-pick strong{font-weight:800;}
        .wiz-pkg-card .wiz-pkg-trial-pick button,
        .wiz-pkg-card .wiz-pkg-trial-pick button:hover{flex-shrink:0;width:auto;margin:0;padding:3px 10px;border:1.5px solid rgba(22,163,74,.45);
            border-radius:999px;background:#fff;box-shadow:none;transform:none;font:inherit;font-size:12px;font-weight:700;color:#15803d;
            text-decoration:none;cursor:pointer;line-height:1.3;}
        .wiz-pkg-card .wiz-pkg-trial-pick button:hover{border-color:#16a34a;background:#16a34a;color:#fff;}
        .wiz-pkg-card--on .wiz-pkg-trial-pick.is-set{display:flex;}

        /* Category details modal */
        .wiz-cat-modal{position:fixed;inset:0;z-index:9999;display:flex;align-items:center;justify-content:center;padding:20px;box-sizing:border-box;}
        .wiz-cat-modal[hidden]{display:none;}
        .wiz-cat-modal__backdrop{position:absolute;inset:0;background:rgba(0,0,0,.55);backdrop-filter:blur(4px);-webkit-backdrop-filter:blur(4px);}
        .wiz-cat-modal__box{
            position:relative;z-index:1;width:100%;max-width:520px;border-radius:20px;
            background:var(--card);box-shadow:0 28px 72px -16px rgba(0,0,0,.5);
            display:flex;flex-direction:column;max-height:calc(100vh - 40px);overflow:hidden;
        }
        .wiz-cat-modal__close{
            position:absolute;top:14px;right:14px;width:30px;height:30px;border-radius:50%;
            border:1.5px solid var(--border);background:var(--card);color:var(--muted);
            cursor:pointer;display:grid;place-items:center;padding:0;line-height:1;font-size:13px;z-index:2;
            transition:border-color .18s,color .18s;
        }
        .wiz-cat-modal__close:hover{border-color:var(--primary);color:var(--text);}
        .wiz-cat-modal__body{overflow-y:auto;padding:26px 26px 0;flex:1;min-height:0;}
        .wiz-cat-modal__hero{display:flex;align-items:center;gap:14px;margin-bottom:16px;}
        .wiz-cat-modal__ico{width:52px;height:52px;flex-shrink:0;border-radius:14px;display:grid;place-items:center;font-size:22px;background:color-mix(in srgb,var(--primary) 14%,transparent);color:var(--primary);}
        .wiz-cat-modal__title{margin:0 0 4px;font-size:19px;font-weight:800;color:var(--text);letter-spacing:-.02em;}
        .wiz-cat-modal__users{margin:0;font-size:12px;color:var(--muted);display:flex;align-items:center;gap:5px;font-weight:600;}
        .wiz-cat-modal__fulldesc{font-size:13.5px;color:var(--muted);line-height:1.65;margin:0 0 18px;}
        .wiz-cat-modal__section{margin-bottom:18px;}
        .wiz-cat-modal__section-title{font-size:10.5px;font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:var(--muted);margin:0 0 9px;}
        .wiz-cat-modal__highlights{margin:0;padding:0;list-style:none;display:flex;flex-direction:column;gap:7px;}
        .wiz-cat-modal__highlights li{display:flex;align-items:flex-start;gap:9px;font-size:13px;color:var(--text);line-height:1.4;}
        .wiz-cat-modal__highlights li i{color:var(--primary);margin-top:2px;font-size:12px;flex-shrink:0;}
        .wiz-cat-modal__mods{display:flex;flex-wrap:wrap;gap:7px;}
        .wiz-cat-modal__mod{font-size:12px;font-weight:700;padding:5px 12px;border-radius:999px;display:flex;align-items:center;gap:5px;}
        .wiz-cat-modal__mod--on{background:color-mix(in srgb,var(--primary) 13%,transparent);color:var(--primary);}
        .wiz-cat-modal__mod--off{background:color-mix(in srgb,var(--muted) 10%,transparent);color:var(--muted);opacity:.6;}
        .wiz-cat-modal__footer{padding:14px 26px;border-top:1px solid var(--border);display:flex;gap:8px;flex-shrink:0;justify-content:flex-end;}
        .wiz-cat-modal__footer .wiz-btn-primary{margin-top:0;flex:0 0 auto;padding:9px 18px;font-size:13px;border-radius:9px;box-shadow:none;}
        .wiz-cat-modal__footer .wiz-btn-back{margin-top:0;padding:9px 16px;font-size:13px;border-radius:9px;}

        /* Branch / location toggle (step 4) */
        .wiz-branch-toggle-row{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:16px 18px;border-radius:12px;border:1.5px solid var(--border);background:color-mix(in srgb,var(--card) 94%,transparent);margin-bottom:10px;}
        .wiz-branch-toggle-lbl{font-size:14.5px;font-weight:700;color:var(--text);}
        .wiz-branch-toggle-sub{font-size:12px;color:var(--muted);margin-top:3px;}
        .wiz-switch{display:inline-flex;align-items:center;justify-content:center;flex-shrink:0;margin:0;padding:0;border:0;background:none;cursor:pointer;outline:none;-webkit-appearance:none;appearance:none;}
        .wiz-switch:focus-visible .wiz-switch-track{outline:2px solid color-mix(in srgb,var(--primary) 55%,transparent);outline-offset:2px;}
        .wiz-switch-track{position:relative;width:54px;height:30px;border-radius:999px;flex-shrink:0;background:color-mix(in srgb,var(--muted) 40%,var(--border));transition:background .2s ease;}
        .wiz-switch[aria-checked="true"] .wiz-switch-track{background:#22c55e;}
        .wiz-switch-knob{position:absolute;top:3px;left:3px;width:24px;height:24px;border-radius:50%;box-sizing:border-box;background:#fff;border:1px solid color-mix(in srgb,var(--border) 80%,transparent);transition:left .22s ease;box-shadow:0 1px 2px rgba(0,0,0,.2);}
        .wiz-switch[aria-checked="true"] .wiz-switch-knob{left:calc(100% - 3px - 24px);}
        /* Step 5: Data Storage Cards */
        .wiz-storage-grid{display:grid;grid-template-columns:repeat(2,1fr);gap:16px;margin-bottom:20px;}
        @media(max-width:560px){.wiz-storage-grid{grid-template-columns:1fr;}}
        .wiz-storage-card{position:relative;border:2px solid var(--border);border-radius:18px;overflow:hidden;cursor:pointer;background:var(--card);display:flex;flex-direction:row;align-items:stretch;user-select:none;transition:border-color .22s,box-shadow .22s,transform .2s;}
        .wiz-storage-card:hover{border-color:color-mix(in srgb,var(--primary) 50%,var(--border));box-shadow:0 8px 28px -6px color-mix(in srgb,var(--primary) 14%,transparent);transform:translateY(-2px);}
        .wiz-storage-card--selected{border-color:var(--primary);border-width:2.5px;box-shadow:0 10px 36px -8px color-mix(in srgb,var(--primary) 28%,transparent);transform:translateY(-2px);}
        .wiz-storage-card-body{padding:14px 14px 14px 16px;display:flex;flex-direction:column;flex:1;min-width:0;}
        .wiz-storage-card-name{font-size:14px;font-weight:800;color:var(--text);letter-spacing:-.025em;line-height:1.2;margin-bottom:2px;}
        .wiz-storage-card-sub{font-size:11px;color:var(--muted);font-weight:500;margin-bottom:9px;}
        .wiz-storage-card-feats{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:5px;}
        .wiz-storage-card-feats li{display:flex;align-items:center;gap:7px;font-size:11px;color:var(--muted);font-weight:500;line-height:1.3;}
        .wiz-storage-card-feats li .sc-dot{width:15px;height:15px;border-radius:50%;flex-shrink:0;display:grid;place-items:center;font-size:7px;background:color-mix(in srgb,var(--muted) 10%,transparent);color:var(--muted);transition:background .22s,color .22s;}
        .wiz-storage-card--selected .wiz-storage-card-feats li .sc-dot{background:color-mix(in srgb,var(--primary) 14%,transparent);color:var(--primary);}
        .wiz-storage-card--selected .wiz-storage-card-feats li{color:var(--text);}
        .wiz-storage-card-badge{display:inline-flex;align-items:center;gap:4px;padding:3px 8px;border-radius:999px;font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;background:color-mix(in srgb,#22c55e 12%,transparent);color:#16a34a;align-self:flex-start;margin-top:8px;}
        .wiz-storage-card-img{width:110px;flex-shrink:0;background:color-mix(in srgb,var(--muted) 6%,var(--card));display:flex;align-items:center;justify-content:center;border-left:1px solid var(--border);transition:background .22s,border-color .22s;}
        .wiz-storage-card-img img{width:80%;height:80%;object-fit:contain;transition:transform .32s cubic-bezier(.4,0,.2,1);}
        .wiz-storage-card:hover .wiz-storage-card-img img{transform:scale(1.08);}
        .wiz-storage-card--selected .wiz-storage-card-img{background:color-mix(in srgb,var(--primary) 8%,var(--card));border-left-color:color-mix(in srgb,var(--primary) 25%,var(--border));}
        .wiz-storage-check{position:absolute;top:9px;right:9px;z-index:2;width:20px;height:20px;border-radius:50%;border:2px solid color-mix(in srgb,var(--border) 70%,transparent);background:color-mix(in srgb,var(--card) 85%,transparent);backdrop-filter:blur(6px);display:grid;place-items:center;font-size:8px;color:transparent;transition:background .2s,border-color .2s,color .2s,box-shadow .2s;}
        .wiz-storage-card--selected .wiz-storage-check{background:var(--primary);border-color:var(--primary);color:#fff;box-shadow:0 3px 10px color-mix(in srgb,var(--primary) 40%,transparent);}
        @media(max-width:560px){.wiz-storage-grid{grid-template-columns:1fr;}.wiz-storage-card-img{width:90px;}}
        .wiz-agreement-panel{border:1.5px solid color-mix(in srgb,var(--primary) 35%,var(--border));border-radius:14px;background:color-mix(in srgb,var(--primary) 4%,var(--card));overflow:hidden;margin-top:4px;}
        .wiz-agreement-head{display:flex;align-items:center;gap:10px;padding:14px 16px;border-bottom:1px solid color-mix(in srgb,var(--primary) 20%,var(--border));}
        .wiz-agreement-head-icon{width:36px;height:36px;flex-shrink:0;border-radius:10px;display:grid;place-items:center;font-size:15px;color:var(--primary);background:color-mix(in srgb,var(--primary) 12%,transparent);}
        .wiz-agreement-head-title{font-size:14px;font-weight:800;color:var(--text);margin:0 0 2px;}
        .wiz-agreement-head-sub{font-size:11.5px;color:var(--muted);margin:0;}
        .wiz-agreement-body{max-height:160px;overflow-y:auto;padding:14px 16px;font-size:12.5px;line-height:1.65;color:var(--muted);}
        .wiz-agreement-body p{margin:0 0 10px;}
        .wiz-agreement-body p:last-child{margin:0;}
        .wiz-agreement-foot{padding:12px 16px;border-top:1px solid color-mix(in srgb,var(--primary) 15%,var(--border));}
        .wiz-agreement-check-row{display:flex;align-items:flex-start;gap:10px;cursor:pointer;}
        .wiz-agreement-check-row input[type="checkbox"]{margin-top:2px;width:16px;height:16px;flex-shrink:0;cursor:pointer;accent-color:var(--primary);}
        .wiz-agreement-check-lbl{font-size:13px;font-weight:600;color:var(--text);line-height:1.4;}
        .wiz-agreement-err{display:none;margin-top:8px;padding:8px 12px;border-radius:8px;font-size:12px;font-weight:600;color:#dc2626;background:color-mix(in srgb,#ef4444 10%,transparent);border:1px solid color-mix(in srgb,#ef4444 25%,transparent);}
        .wiz-agreement-err.is-visible{display:block;}
        .wiz-vault-panel{border:1.5px solid var(--border);border-radius:14px;overflow:hidden;margin-top:4px;}
        .wiz-vault-head{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:14px 16px;border-bottom:1px solid var(--border);}
        .wiz-vault-head-info{flex:1;min-width:0;}
        .wiz-vault-head-title{font-size:14px;font-weight:800;color:var(--text);margin:0 0 2px;}
        .wiz-vault-head-sub{font-size:11.5px;color:var(--muted);margin:0;}
        .wiz-vault-config-body{padding:14px 16px;display:flex;flex-direction:column;gap:12px;}
        .wiz-vault-field label{display:block;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--muted);margin-bottom:5px;}
        .wiz-vault-field input,.wiz-vault-field select{width:100%;padding:10px 12px;border-radius:10px;border:1.5px solid var(--border);background:var(--card);color:var(--text);font-size:13px;font-family:inherit;outline:none;transition:border-color .2s,box-shadow .2s;box-sizing:border-box;}
        .wiz-vault-field input:focus,.wiz-vault-field select:focus{border-color:var(--primary);box-shadow:0 0 0 3px color-mix(in srgb,var(--primary) 12%,transparent);}
        .wiz-vault-field-row{display:grid;grid-template-columns:1fr 1fr;gap:10px;}
        @media(max-width:540px){.wiz-vault-field-row{grid-template-columns:1fr;}}
        .wiz-vault-token-wrap{position:relative;}
        .wiz-vault-token-wrap input{padding-right:38px;}
        .wiz-vault-token-eye{position:absolute;right:10px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:var(--muted);font-size:13px;padding:4px;}
        .wiz-vault-token-eye:hover{color:var(--text);}
        /* Storage Agreement Modal */
        .wiz-storage-modal{position:fixed;inset:0;z-index:600;display:flex;align-items:center;justify-content:center;padding:max(12px,2vw);box-sizing:border-box;}
        .wiz-storage-modal[hidden]{display:none;}
        .wiz-storage-modal__backdrop{position:absolute;inset:0;background:rgba(15,23,42,.55);}
        :is(html[data-theme="light"],html[data-theme="light_blue"]) .wiz-storage-modal__backdrop{background:rgba(17,24,39,.38);}
        .wiz-storage-modal__box{position:relative;z-index:1;width:100%;max-width:520px;border-radius:16px;border:1px solid var(--border);background:var(--card);box-shadow:0 20px 60px rgba(0,0,0,.32);display:flex;flex-direction:column;max-height:min(88vh,620px);overflow:hidden;}
        :is(html[data-theme="light"],html[data-theme="light_blue"]) .wiz-storage-modal__box{box-shadow:0 12px 36px rgba(0,0,0,.14);}
        .wiz-storage-modal__head{display:flex;align-items:center;gap:12px;padding:18px 20px;border-bottom:1px solid var(--border);flex-shrink:0;}
        .wiz-storage-modal__head-ico{width:40px;height:40px;flex-shrink:0;border-radius:12px;display:grid;place-items:center;font-size:18px;color:var(--primary);background:color-mix(in srgb,var(--primary) 12%,transparent);}
        .wiz-storage-modal__title{font-size:16px;font-weight:800;color:var(--text);margin:0 0 2px;letter-spacing:-.02em;}
        .wiz-storage-modal__subtitle{font-size:12px;color:var(--muted);margin:0;}
        .wiz-storage-modal__close{width:32px;height:32px;border-radius:8px;border:1.5px solid var(--border);background:transparent;cursor:pointer;display:grid;place-items:center;padding:0;line-height:1;font-size:13px;color:var(--muted);transition:background .15s,color .15s;flex-shrink:0;}
        .wiz-storage-modal__close:hover{background:color-mix(in srgb,var(--muted) 12%,transparent);color:var(--text);}
        .wiz-storage-modal__body{flex:1;overflow-y:auto;padding:18px 20px;font-size:13px;line-height:1.7;color:var(--muted);}
        .wiz-storage-modal__body p{margin:0 0 12px;}
        .wiz-storage-modal__body p:last-child{margin:0;}
        .wiz-storage-modal__body strong{color:var(--text);}
        .wiz-storage-modal__foot{padding:14px 20px;border-top:1px solid var(--border);flex-shrink:0;}
        .wiz-storage-modal__actions{display:flex;align-items:center;justify-content:flex-end;gap:10px;padding:14px 20px;border-top:1px solid var(--border);flex-shrink:0;}
        .wiz-storage-modal__actions .wiz-btn-primary{width:auto;flex:0 0 auto;margin-top:0;padding:10px 20px;font-size:14px;border-radius:10px;box-shadow:none;}
        .wiz-storage-modal__actions .wiz-btn-back{margin-top:0;padding:10px 18px;font-size:14px;border-radius:10px;}
        .wiz-storage-modal__actions .wiz-btn-primary[disabled]{opacity:.45;cursor:not-allowed;}
        .wiz-cancel-box{position:relative;z-index:1;width:100%;max-width:360px;padding:24px;border-radius:14px;
            background:var(--card);border:1px solid var(--border);box-shadow:0 12px 32px rgba(0,0,0,.16);}
        .wiz-cancel-title{margin:0 0 6px;font-size:16px;font-weight:700;color:var(--text);letter-spacing:-.01em;}
        .wiz-cancel-text{margin:0 0 20px;font-size:13.5px;line-height:1.55;color:var(--muted);}
        .wiz-cancel-actions{display:flex;justify-content:flex-end;gap:8px;}
        .wiz-cancel-btn{padding:8px 14px;border-radius:8px;border:1px solid var(--border);background:transparent;
            font-size:13px;font-weight:600;color:var(--text);cursor:pointer;font-family:inherit;transition:background .15s,border-color .15s;}
        .wiz-cancel-btn:hover{background:color-mix(in srgb,var(--muted) 10%,transparent);}
        .wiz-cancel-btn--danger{background:#dc2626;border-color:#dc2626;color:#fff;}
        .wiz-cancel-btn--danger:hover{background:#b91c1c;border-color:#b91c1c;}
        .wiz-cancel-btn[disabled]{opacity:.6;cursor:default;}
        /* Step 7: Payment */
        .wiz-pay-summary{border:1.5px solid var(--border);border-radius:14px;padding:16px 18px;background:var(--card);margin-bottom:16px;}
        .wiz-pay-row{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:7px 0;font-size:13px;}
        .wiz-pay-row-label{color:var(--muted);}
        .wiz-pay-row-value{color:var(--text);font-weight:700;text-align:right;}
        .wiz-pay-divider{height:1px;background:var(--border);margin:6px 0;}
        .wiz-pay-row--total .wiz-pay-row-label{color:var(--text);font-weight:700;font-size:14.5px;}
        .wiz-pay-row--total .wiz-pay-row-value{font-size:20px;color:var(--primary);}
        .wiz-pay-cycle-badge{display:inline-flex;align-items:center;gap:6px;margin-top:10px;padding:6px 12px;border-radius:999px;background:color-mix(in srgb,var(--primary) 12%,transparent);color:var(--primary);font-size:11.5px;font-weight:700;}
        .wiz-pay-gateway{border:1.5px dashed var(--border);border-radius:14px;padding:14px 16px;}
        .wiz-pay-gateway-head{display:flex;align-items:center;gap:8px;font-size:13.5px;font-weight:700;color:var(--text);}
        .wiz-pay-gateway-sub{margin:6px 0 0;font-size:12px;color:var(--muted);line-height:1.6;}
    </style>

    <div class="wiz-shell">
        <div class="wiz-panel">

            {{-- Step indicator --}}
            <div class="wiz-stepper" aria-label="Setup progress">
                <div class="wiz-step-item">
                    <div class="wiz-step-dot wiz-step-dot--current" id="wizDot1">1</div>
                    <span class="wiz-step-lbl wiz-step-lbl--active" id="wizLbl1">Business</span>
                </div>
                <div class="wiz-step-connector" id="wizStepLine1"></div>
                <div class="wiz-step-item">
                    <div class="wiz-step-dot" id="wizDot2">2</div>
                    <span class="wiz-step-lbl" id="wizLbl2">Category</span>
                </div>
                <div class="wiz-step-connector" id="wizStepLine2"></div>
                <div class="wiz-step-item">
                    <div class="wiz-step-dot" id="wizDot3">3</div>
                    <span class="wiz-step-lbl" id="wizLbl3">Package</span>
                </div>
                <div class="wiz-step-connector" id="wizStepLine3"></div>
                <div class="wiz-step-item">
                    <div class="wiz-step-dot" id="wizDot4">4</div>
                    <span class="wiz-step-lbl" id="wizLbl4">Features</span>
                </div>
                <div class="wiz-step-connector" id="wizStepLine4"></div>
                <div class="wiz-step-item">
                    <div class="wiz-step-dot" id="wizDot5">5</div>
                    <span class="wiz-step-lbl" id="wizLbl5">Location</span>
                </div>
                <div class="wiz-step-connector" id="wizStepLine5"></div>
                <div class="wiz-step-item">
                    <div class="wiz-step-dot" id="wizDot6">6</div>
                    <span class="wiz-step-lbl" id="wizLbl6">Storage</span>
                </div>
                <div class="wiz-step-connector" id="wizStepLine6"></div>
                <div class="wiz-step-item">
                    <div class="wiz-step-dot" id="wizDot7">7</div>
                    <span class="wiz-step-lbl" id="wizLbl7">Payment</span>
                </div>
                <p class="wiz-footer-note"><i class="fa fa-lock" aria-hidden="true"></i> Your data is secure and private.</p>
            </div>

            {{-- Card --}}
            <div class="wiz-card">
                <form id="businessWizardForm" method="post" action="{{ route('business.onboarding.store') }}">
                    @csrf
                    @php
                        // Static, per-category recommended modules (placeholder until this is data-driven).
                        $wizCategoryFeatureMap = [
                            'education'              => ['account_management', 'bill_management', 'human_resources', 'social_media_campaign'],
                            'software_industry'      => ['account_management', 'bill_management', 'human_resources', 'social_media_campaign', 'product_management'],
                            'local_retail'            => ['account_management', 'point_of_sale', 'product_management', 'stock_management', 'bill_management', 'social_media_campaign', 'human_resources'],
                            'food_beverage'           => ['account_management', 'point_of_sale', 'product_management', 'stock_management', 'bill_management', 'social_media_campaign', 'human_resources'],
                            'healthcare'              => ['account_management', 'point_of_sale', 'bill_management', 'human_resources', 'product_management', 'service_management'],
                            'finance'                 => ['account_management', 'bill_management', 'human_resources', 'social_media_campaign'],
                            'creative_media'          => ['account_management', 'social_media_campaign', 'bill_management', 'human_resources', 'service_management'],
                            'ecommerce'               => ['account_management', 'ecommerce', 'point_of_sale', 'product_management', 'stock_management', 'social_media_campaign', 'bill_management', 'human_resources'],
                            'manufacturing'           => ['account_management', 'product_management', 'stock_management', 'bill_management', 'human_resources', 'point_of_sale'],
                            'real_estate'             => ['account_management', 'bill_management', 'human_resources', 'social_media_campaign'],
                            'nonprofit'               => ['account_management', 'bill_management', 'human_resources', 'social_media_campaign'],
                            'professional_services'   => ['account_management', 'bill_management', 'human_resources', 'social_media_campaign', 'service_management'],
                            'other'                   => ['account_management', 'bill_management', 'social_media_campaign'],
                        ];
                    @endphp

                    {{-- Step 1: Business name --}}
                    <div id="wizardStep1" class="wiz-slide">
                        <h2 class="wiz-card-title">What's your business name?</h2>
                        <p class="wiz-card-sub">Use your public brand name - you can update it any time.</p>
                        <div class="wiz-field">
                            <label for="wiz-name-input">Business name</label>
                            <input
                                id="wiz-name-input"
                                type="text"
                                name="name"
                                value="{{ old('name') }}"
                                placeholder="e.g. Zeebroo Solutions"
                                required
                                autocomplete="organization"
                                class="wiz-input"
                            >
                            @error('name')
                                <div class="wiz-field-error">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>

                    {{-- Step 2: Category --}}
                    <div id="wizardStep2" style="display:none;">
                        <h2 class="wiz-card-title">Tell us about your business</h2>
                        <p class="wiz-card-sub">Help us personalise your workspace from day one.</p>

                        {{-- hidden input holds the submitted value; data attrs used by JS --}}
                        <input type="hidden" id="wizard-company-category" name="company_category_slug"
                               value="{{ old('company_category_slug', '') }}"
                               data-wiz-feat-meta="{{ json_encode($wizFeatureItems) }}"
                               data-wiz-category-map="{{ json_encode($wizCategoryFeatureMap) }}">

                        <div class="wiz-field">
                            <label>Business category</label>
                            @php
                                $wizCatMeta = [
                                    'education'             => ['icon'=>'fa-graduation-cap',     'desc'=>'Schools, tutoring centres & online courses',       'users'=>'2.4k','fullDesc'=>'Perfect for schools, colleges, tutoring centres, online course creators and training providers. Manage student billing cycles, staff payroll and HR, fee collection tracking, and promotional campaigns - all from a single workspace.','highlights'=>['Billing cycles for tuition & fees','Staff payroll and leave management','Course & session scheduling support','Promotional campaign tracking']],
                                    'software_industry'     => ['icon'=>'fa-laptop-code',        'desc'=>'SaaS, agencies & app development studios',        'users'=>'1.8k','fullDesc'=>'Built for software companies, digital agencies, IT consultancies and app development studios. Track subscription revenue, manage developer payroll, handle vendor bills, and run targeted outreach campaigns without switching tools.','highlights'=>['Subscription & retainer billing','Developer & contractor payroll','Vendor and SaaS expense tracking','Client campaign management']],
                                    'local_retail'          => ['icon'=>'fa-store',              'desc'=>'Boutiques, supermarkets & specialty shops',        'users'=>'5.1k','fullDesc'=>'Designed for brick-and-mortar retailers of all sizes - from neighbourhood boutiques to supermarkets. Run a full point-of-sale, manage inventory levels, track supplier bills, and keep your team paid on time.','highlights'=>['Point-of-sale with receipt printing','Real-time stock & inventory tracking','Supplier bill management','Staff scheduling and payroll']],
                                    'food_beverage'         => ['icon'=>'fa-utensils',           'desc'=>'Restaurants, cafés, bakeries & catering',          'users'=>'4.3k','fullDesc'=>'Ideal for restaurants, cafés, bakeries, catering businesses and cloud kitchens. Manage table-side or counter POS, ingredient stock levels, supplier invoices, and kitchen staff payroll efficiently.','highlights'=>['Table & counter point-of-sale','Ingredient & menu stock control','Supplier invoice tracking','Kitchen staff payroll & HR']],
                                    'healthcare'            => ['icon'=>'fa-heart-pulse',        'desc'=>'Clinics, pharmacies & wellness centres',           'users'=>'3.2k','fullDesc'=>'Tailored for clinics, pharmacies, diagnostic labs and wellness centres. Handle patient billing at the counter, manage medical inventory, track utility and supplier bills, and administer medical staff HR seamlessly.','highlights'=>['Counter billing & receipt management','Medical stock & consumables tracking','Utility and supplier bill management','Doctor & staff payroll']],
                                    'finance'               => ['icon'=>'fa-landmark',           'desc'=>'Insurance brokers & financial consultants',        'users'=>'1.5k','fullDesc'=>'Suited for insurance agencies, financial advisory firms, accounting practices and investment consultants. Keep precise account ledgers, manage recurring service bills, run HR for your team, and coordinate client outreach campaigns.','highlights'=>['Multi-account ledger management','Recurring service bill tracking','Client outreach & campaign tools','Consultant payroll & HR']],
                                    'creative_media'        => ['icon'=>'fa-palette',            'desc'=>'Design studios, photography & content creators',   'users'=>'2.1k','fullDesc'=>'For creative agencies, design studios, photographers, videographers and content creators. Invoice clients, track project expenses, manage freelancer payments, and schedule social media campaigns - in one place.','highlights'=>['Client project invoicing','Freelancer & staff payment tracking','Creative project expense management','Social media campaign scheduling']],
                                    'ecommerce'             => ['icon'=>'fa-cart-shopping',      'desc'=>'Online stores, dropshipping & marketplaces',       'users'=>'3.7k','fullDesc'=>'Optimised for e-commerce businesses, online stores, dropshippers and marketplace sellers. Manage your product catalogue, track warehouse stock, process online orders at the POS, and run promotional campaigns across channels.','highlights'=>['Product catalogue management','Warehouse & fulfilment stock tracking','Online order processing at POS','Multi-channel campaign management']],
                                    'manufacturing'         => ['icon'=>'fa-industry',           'desc'=>'Factories, workshops & production lines',          'users'=>'1.2k','fullDesc'=>'Built for manufacturers, factories, workshops and assembly operations. Track raw material inventory, manage production staff HR and payroll, handle supplier bills, and monitor finished goods stock levels with ease.','highlights'=>['Raw material & finished goods stock','Production staff HR & payroll','Supplier and utility bill tracking','Output and quality record management']],
                                    'real_estate'           => ['icon'=>'fa-house-chimney',      'desc'=>'Agents, property management & rentals',            'users'=>'890', 'fullDesc'=>'Designed for real estate agencies, property management firms and rental businesses. Track rental income and expenses, manage property-related bills, handle agent and staff HR, and run lead generation campaigns effectively.','highlights'=>['Rental income & expense tracking','Property bill and maintenance costs','Agent commission and staff payroll','Lead generation campaign management']],
                                    'nonprofit'             => ['icon'=>'fa-hand-holding-heart','desc'=>'Charities, NGOs & community organisations',        'users'=>'640', 'fullDesc'=>'Purpose-built for non-profits, charities, NGOs and community organisations. Track donations and operational budgets, manage volunteer and staff HR, handle utility bills, and run awareness campaigns for maximum outreach.','highlights'=>['Donation and grant budget tracking','Volunteer and staff HR management','Operational and utility bill tracking','Awareness campaign coordination']],
                                    'professional_services' => ['icon'=>'fa-briefcase',          'desc'=>'Law firms, consultants & accounting practices',    'users'=>'2.9k','fullDesc'=>'Optimised for law firms, management consultants, accounting practices and professional service providers. Manage retainer billing and client accounts, track professional bills, handle staff payroll, and coordinate business development campaigns.','highlights'=>['Retainer & time-based billing','Client account management','Professional expense tracking','Business development campaigns']],
                                    'other'                 => ['icon'=>'fa-ellipsis',           'desc'=>'Anything that doesn\'t fit the categories above', 'users'=>'1.1k','fullDesc'=>'A flexible workspace for any business type not listed above. All core modules are available and can be customised to match your unique operational needs - from billing and HR to stock management and campaigns.','highlights'=>['Full module access with no restrictions','Customisable billing and HR setup','Flexible stock and product tracking','General-purpose campaign management']],
                                ];
                                $wizFeatShortLabels = [
                                    'account_management'    => 'Accounts',
                                    'bill_management'       => 'Bills',
                                    'human_resources'       => 'HR',
                                    'product_management'    => 'Products',
                                    'stock_management'      => 'Stock',
                                    'point_of_sale'         => 'POS',
                                    'service_management'    => 'Services',
                                    'social_media_campaign' => 'Campaigns',
                                    'ecommerce'             => 'E-Commerce',
                                    'sales_management'      => 'Sales',
                                    'restaurant'            => 'Restaurant',
                                    'hotel_management'      => 'Hotel',
                                    'crm'                   => 'CRM',
                                    'mail'                  => 'Mail',
                                    'project_management'    => 'Projects',
                                    'event_management'      => 'Events',
                                    'automation_editor'     => 'Automation',
                                    'developers'            => 'Developers',
                                ];
                            @endphp
                            <div class="wiz-cat-search-wrap">
                                <i class="fa fa-magnifying-glass wiz-cat-search-ico" aria-hidden="true"></i>
                                <input type="text" id="wizCatSearch" class="wiz-cat-search-input"
                                    placeholder="Search business type…" autocomplete="off" spellcheck="false">
                                <button type="button" id="wizCatSearchClear" class="wiz-cat-search-clear" hidden aria-label="Clear search">
                                    <i class="fa fa-xmark" aria-hidden="true"></i>
                                </button>
                            </div>
                            <p id="wizCatNoResults" class="wiz-cat-noresults" hidden>No categories match your search.</p>
                            <div class="wiz-cat-grid">
                                @foreach($businessCategoryOptions ?? [] as $categoryOption)
                                    @php
                                        $slug = $categoryOption['value'];
                                        $meta = $wizCatMeta[$slug] ?? ['icon'=>'','desc'=>'','users'=>'0','fullDesc'=>'','highlights'=>[]];
                                        // Built-in icon first, then the icon set on the category in admin, then a placeholder.
                                        $meta['icon'] = trim((string) ($meta['icon'] ?: ($categoryOption['icon'] ?? ''))) ?: 'fa-building';
                                        $mods = $wizCategoryFeatureMap[$slug] ?? ['account_management'];
                                    @endphp
                                    <div class="wiz-cat-card {{ (string) old('company_category_slug') === $slug ? 'wiz-cat-card--on' : '' }}"
                                         data-cat-slug="{{ $slug }}">
                                        <div class="wiz-cat-check" aria-hidden="true"><i class="fa fa-check"></i></div>
                                        <div class="wiz-cat-head">
                                            <span class="wiz-cat-ico"><i class="fa {{ $meta['icon'] }}" aria-hidden="true"></i></span>
                                            <span class="wiz-cat-title-row">
                                                <span class="wiz-cat-name">{{ $categoryOption['label'] }}</span>
                                                <span class="wiz-cat-users"><i class="fa fa-users" aria-hidden="true"></i> {{ $meta['users'] }} businesses</span>
                                            </span>
                                        </div>
                                        <p class="wiz-cat-desc">{{ $meta['desc'] }}</p>
                                        <div class="wiz-cat-actions">
                                            <button type="button" class="wiz-cat-btn-select" data-cat-slug="{{ $slug }}">
                                                <span>{{ (string) old('company_category_slug') === $slug ? 'Selected' : 'Select' }}</span>
                                                <i class="fa {{ (string) old('company_category_slug') === $slug ? 'fa-check' : 'fa-arrow-right' }}" aria-hidden="true"></i>
                                            </button>
                                            <button type="button" class="wiz-cat-btn-detail"
                                                data-cat-slug="{{ $slug }}"
                                                data-cat-label="{{ $categoryOption['label'] }}"
                                                data-cat-icon="{{ $meta['icon'] }}"
                                                data-cat-users="{{ $meta['users'] }}"
                                                data-cat-fulldesc="{{ $meta['fullDesc'] }}"
                                                data-cat-highlights="{{ json_encode($meta['highlights']) }}"
                                                data-cat-mods="{{ json_encode($mods) }}">
                                                Details
                                            </button>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                            @error('company_category_slug')
                                <div class="wiz-field-error">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>

                    {{-- Step 3: Package selection --}}
                    <div id="wizardStep3" style="display:none;">
                        <h2 class="wiz-card-title">Choose your package</h2>
                        <p class="wiz-card-sub">Pick the plan that fits your business - its features unlock automatically on the next step.</p>

                        <input type="hidden" name="package_id" id="wizPackageIdInput" value="{{ old('package_id') }}">
                        <input type="hidden" name="trial_package_id" id="wizTrialPackageIdInput" value="{{ old('trial_package_id') }}">
                        <div id="wizPkgNoSelErr" class="wiz-field-error" style="display:none;margin-bottom:12px;">Please select a package before continuing.</div>
                        @error('package_id')<div class="wiz-field-error" style="margin-bottom:12px;">{{ $message }}</div>@enderror
                        @error('trial_package_id')<div class="wiz-field-error" style="margin-bottom:12px;">{{ $message }}</div>@enderror

                        <div class="wiz-pkg-grid">
                            @forelse(($packages ?? []) as $pkg)
                                @php
                                    $pkgFeatures = $pkg->features ?? [];
                                    $pkgLabels   = $pkg->featureLabels();
                                    $pkgHasDiscount = $pkg->discounted_price !== null && (float) $pkg->discounted_price < (float) $pkg->price;
                                    $pkgSave = (! $pkg->is_trial && ! $pkg->is_free && $pkgHasDiscount && (float) $pkg->price > 0)
                                        ? (int) round((1 - (float) $pkg->discounted_price / (float) $pkg->price) * 100)
                                        : 0;
                                    $pkgShowMods = 6;
                                @endphp
                                <div class="wiz-pkg-card {{ $pkg->is_trial ? 'wiz-pkg-card--trial wiz-pkg-theme--trial' : '' }} {{ (string) old('package_id') === (string) $pkg->id ? 'wiz-pkg-card--on' : '' }}"
                                     data-pkg-id="{{ $pkg->id }}"
                                     data-pkg-labels="{{ json_encode(array_values($pkgLabels)) }}"
                                     data-pkg-desc="{{ $pkg->description }}"
                                     data-pkg-features="{{ json_encode($pkgFeatures) }}"
                                     data-pkg-name="{{ $pkg->name }}"
                                     data-pkg-free="{{ ($pkg->is_free || $pkg->is_trial) ? '1' : '0' }}"
                                     data-pkg-trial-days="{{ $pkg->is_trial ? $pkg->trialDays() : '' }}"
                                     data-pkg-price="{{ (float) $pkg->price }}"
                                     data-pkg-discounted="{{ $pkg->discounted_price !== null ? (float) $pkg->discounted_price : '' }}"
                                     data-pkg-currency-symbol="{{ $pkg->currencySymbol() }}"
                                     data-pkg-users-label="{{ $pkg->userLimitLabel() }}"
                                     data-pkg-extra-user-label="{{ $pkg->extraUserPriceLabel() }}"
                                     role="radio" aria-checked="{{ (string) old('package_id') === (string) $pkg->id ? 'true' : 'false' }}" tabindex="0">
                                    <div class="wiz-pkg-check" aria-hidden="true"><i class="fa fa-check"></i></div>

                                    <div class="wiz-pkg-head">
                                        <div class="wiz-pkg-head-top">
                                            <div class="wiz-pkg-name">{{ $pkg->name }}</div>
                                            @if($pkg->is_trial)
                                                <span class="wiz-pkg-save"><i class="fa fa-gift" aria-hidden="true"></i> Try free</span>
                                            @elseif($pkgSave > 0)
                                                <span class="wiz-pkg-save">Save {{ $pkgSave }}%</span>
                                            @endif
                                        </div>
                                        <div class="wiz-pkg-price-row">
                                            @if($pkg->is_trial)
                                                <span class="wiz-pkg-price">Free</span><span class="wiz-pkg-price-suffix">/{{ $pkg->trialDays() }} days</span>
                                            @elseif($pkg->is_free)
                                                <span class="wiz-pkg-price">Free</span>
                                            @elseif($pkgHasDiscount)
                                                <span class="wiz-pkg-price">{{ $pkg->currencySymbol() }}{{ number_format((float) $pkg->discounted_price, 0) }}</span><span class="wiz-pkg-price-suffix">/month</span>
                                            @else
                                                <span class="wiz-pkg-price">{{ $pkg->currencySymbol() }}{{ number_format((float) $pkg->price, 0) }}</span><span class="wiz-pkg-price-suffix">/month</span>
                                            @endif
                                        </div>
                                        @if(! $pkg->is_trial && ! $pkg->is_free && $pkgHasDiscount)
                                            <span class="wiz-pkg-price-strike">{{ $pkg->currencySymbol() }}{{ number_format((float) $pkg->price, 0) }}/month</span>
                                        @elseif($pkg->is_trial)
                                            <span class="wiz-pkg-trial-note">No card needed · Recommended</span>
                                        @endif
                                        <span class="wiz-pkg-users-chip"><i class="fa fa-users" aria-hidden="true"></i> {{ $pkg->userLimitLabel() }}@if($pkg->extraUserPriceLabel())<span class="wiz-pkg-users-extra">{{ $pkg->extraUserPriceLabel() }}</span>@endif</span>
                                    </div>

                                    <div class="wiz-pkg-body">
                                        @if($pkg->description && ! $pkg->is_trial)
                                            <p class="wiz-pkg-desc">{{ $pkg->description }}</p>
                                        @endif
                                        @if($pkg->is_trial)
                                            @php $trialChoiceNames = collect($packages ?? [])->reject(fn ($p) => $p->is_trial)->pluck('name')->all(); @endphp
                                            <div class="wiz-pkg-mod-title">Try any package free</div>
                                            <ul class="wiz-pkg-mods">
                                                @foreach($trialChoiceNames as $choiceName)
                                                    <li>{{ $choiceName }}</li>
                                                @endforeach
                                            </ul>
                                        @else
                                        <div class="wiz-pkg-mod-title">{{ count($pkgLabels) }} {{ count($pkgLabels) === 1 ? 'module' : 'modules' }} included</div>
                                        <ul class="wiz-pkg-mods">
                                            @foreach(array_slice($pkgLabels, 0, $pkgShowMods) as $label)
                                                <li>{{ $label }}</li>
                                            @endforeach
                                        </ul>
                                        @endif
                                        @if(! $pkg->is_trial && count($pkgLabels) > $pkgShowMods)
                                            <button type="button" class="wiz-pkg-more" data-pkg-details>+{{ count($pkgLabels) - $pkgShowMods }} more modules</button>
                                        @endif
                                        @if($pkg->is_trial)
                                            <div class="wiz-pkg-trial-pick" id="wizTrialPickNote">
                                                <i class="fa fa-flask" aria-hidden="true"></i>
                                                <span>Trying <strong id="wizTrialPickName"></strong> features</span>
                                                <button type="button" data-trial-change>Change</button>
                                            </div>
                                        @endif
                                        <div class="wiz-pkg-actions">
                                            <span class="wiz-pkg-select" aria-hidden="true">
                                                <span class="wiz-pkg-select-off">{{ $pkg->is_trial ? 'Start free' : 'Choose plan' }} <i class="fa fa-arrow-right"></i></span>
                                                <span class="wiz-pkg-select-on"><i class="fa fa-check"></i> Selected</span>
                                            </span>
                                            <button type="button" class="wiz-pkg-details-btn" data-pkg-details>Details</button>
                                        </div>
                                    </div>
                                </div>
                            @empty
                                <p class="wiz-cat-noresults">No packages are available right now - contact support.</p>
                            @endforelse
                        </div>
                        <p class="wiz-pkg-foot-note">Prices are per business, billed monthly. Cancel or change package any time.</p>
                    </div>

                    {{-- Step 4: Feature preview (read-only, locked to the selected package) --}}
                    <div id="wizardStep4" style="display:none;">
                        <h2 class="wiz-card-title">What do you get?</h2>
                        <p class="wiz-card-sub">These features are included in your selected package - they can't be edited here, but you can change packages any time from your account menu.</p>
                        <div class="wiz-feat-shell">
                            {{-- Left: search + grid --}}
                            <div class="wiz-feat-main">
                                <div class="wiz-cat-search-wrap" style="margin-bottom:14px;">
                                    <i class="fa fa-magnifying-glass wiz-cat-search-ico" aria-hidden="true"></i>
                                    <input type="text" id="wizFeatSearch" class="wiz-cat-search-input"
                                        placeholder="Search features…" autocomplete="off" spellcheck="false">
                                    <button type="button" id="wizFeatSearchClear" class="wiz-cat-search-clear" hidden aria-label="Clear search">
                                        <i class="fa fa-xmark" aria-hidden="true"></i>
                                    </button>
                                </div>
                                <p id="wizFeatNoResults" class="wiz-cat-noresults" hidden>No features match your search.</p>
                                <div class="wiz-feat-grid">
                                    @foreach($wizFeatureItems as $wizFeat)
                                        @php $wizFeatOn = !empty($wizFeat['required']) || (bool) old('features.'.$wizFeat['key'], false); @endphp
                                        <div class="wiz-feat-card wiz-feat-card--locked {{ !empty($wizFeat['required']) ? 'wiz-feat-card--required' : '' }} {{ $wizFeatOn ? 'wiz-feat-card--on' : '' }}"
                                             data-feature="{{ $wizFeat['key'] }}"
                                             role="checkbox" aria-checked="{{ $wizFeatOn ? 'true' : 'false' }}" aria-disabled="true">
                                            <div class="wiz-feat-img-wrap">
                                                <img src="{{ asset('features/' . $wizFeat['image']) }}"
                                                     alt="{{ $wizFeat['label'] }}"
                                                     class="wiz-feat-img"
                                                     draggable="false">
                                                <div class="wiz-feat-img-overlay" aria-hidden="true"></div>
                                                <div class="wiz-feat-check" aria-hidden="true">
                                                    <i class="fa fa-check"></i>
                                                </div>
                                            </div>
                                            <div class="wiz-feat-body">
                                                <div class="wiz-feat-top">
                                                    <span class="wiz-feat-name">{{ $wizFeat['label'] }}</span>
                                                    <span class="wiz-feat-badge">{{ !empty($wizFeat['required']) ? 'Required' : ($wizFeatOn ? 'Enabled' : 'Disabled') }}</span>
                                                </div>
                                                <p class="wiz-feat-desc">{{ $wizFeat['desc'] ?? '' }}</p>
                                                <button type="button" class="wiz-feat-detail-btn"
                                                    data-feat-label="{{ $wizFeat['label'] }}"
                                                    data-feat-icon="{{ $wizFeat['icon'] }}"
                                                    data-feat-img="{{ asset('features/' . $wizFeat['image']) }}"
                                                    data-feat-fulldesc="{{ $wizFeat['fullDesc'] ?? ($wizFeat['desc'] ?? '') }}"
                                                    data-feat-highlights="{{ json_encode($wizFeat['highlights'] ?? []) }}"
                                                    data-feat-required="{{ !empty($wizFeat['required']) ? '1' : '0' }}"
                                                    aria-label="View details for {{ $wizFeat['label'] }}">
                                                    <i class="fa fa-circle-info" aria-hidden="true"></i> Details
                                                </button>
                                            </div>
                                            @if(empty($wizFeat['required']))
                                                <input type="checkbox" name="features[{{ $wizFeat['key'] }}]" value="1" @checked($wizFeatOn) style="position:absolute;opacity:0;pointer-events:none;width:0;height:0;">
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                            {{-- Right: enabled features panel --}}
                            <div class="wiz-feat-sidebar">
                                <div class="wiz-feat-sidebar-head">
                                    <span class="wiz-feat-sidebar-title">Your setup</span>
                                    <span class="wiz-feat-sidebar-count" id="wizFeatEnabledCount">0</span>
                                </div>
                                <div class="wiz-feat-sidebar-item" id="wizSidebarUsers" style="display:none;border-bottom:1px solid var(--border);">
                                    <span class="wiz-feat-sidebar-ico"><i class="fa fa-users" aria-hidden="true"></i></span>
                                    <span class="wiz-feat-sidebar-info">
                                        <span class="wiz-feat-sidebar-name" id="wizSidebarUsersLabel"></span>
                                        <span class="wiz-feat-sidebar-status wiz-feat-sidebar-status--on" id="wizSidebarUsersExtra"></span>
                                    </span>
                                </div>
                                <div class="wiz-feat-sidebar-list" id="wizFeatSidebarList">
                                    @foreach($wizFeatureItems as $wizFeat)
                                        @php $wizFeatOn = !empty($wizFeat['required']) || (bool) old('features.'.$wizFeat['key'], false); @endphp
                                        <div class="wiz-feat-sidebar-item {{ $wizFeatOn ? '' : 'wiz-feat-sidebar-item--off' }}"
                                             id="wizSidebarItem_{{ $wizFeat['key'] }}">
                                            <span class="wiz-feat-sidebar-ico">
                                                <i class="fa {{ $wizFeat['icon'] }}" aria-hidden="true"></i>
                                            </span>
                                            <span class="wiz-feat-sidebar-info">
                                                <span class="wiz-feat-sidebar-name">{{ $wizFeat['label'] }}</span>
                                                <span class="wiz-feat-sidebar-status {{ !empty($wizFeat['required']) ? 'wiz-feat-sidebar-status--req' : ($wizFeatOn ? 'wiz-feat-sidebar-status--on' : 'wiz-feat-sidebar-status--off') }}"
                                                      id="wizSidebarStatus_{{ $wizFeat['key'] }}">
                                                    @if(!empty($wizFeat['required']))
                                                        <i class="fa fa-lock" aria-hidden="true"></i> Required
                                                    @elseif($wizFeatOn)
                                                        <i class="fa fa-circle-check" aria-hidden="true"></i> Enabled
                                                    @else
                                                        <i class="fa fa-circle-xmark" aria-hidden="true"></i> Disabled
                                                    @endif
                                                </span>
                                            </span>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Step 5: Locations --}}
                    <div id="wizardStep5" style="display:none;">
                        <h2 class="wiz-card-title">Set up your first location</h2>
                        <p class="wiz-card-sub">Tell us if you run multiple branches, then add your primary location.</p>

                        <div class="wiz-field">
                            <div class="wiz-branch-toggle-row">
                                <div>
                                    <div class="wiz-branch-toggle-lbl" id="wizMwLblOff">Single location</div>
                                    <div class="wiz-branch-toggle-sub">Switch on if you operate multiple warehouses or branches</div>
                                </div>
                                <input type="hidden" name="multi_warehouse_branch" id="wiz-mw-val" value="0">
                                <button type="button" class="wiz-switch" id="wiz-mw-switch" role="switch" aria-checked="false">
                                    <span class="wiz-switch-track" aria-hidden="true"><span class="wiz-switch-knob"></span></span>
                                </button>
                            </div>
                        </div>

                        <div class="wiz-field">
                            <label for="wiz-branch-name">Location name</label>
                            <input id="wiz-branch-name" type="text" name="branch_name" value="{{ old('branch_name', old('name')) }}" maxlength="255" placeholder="e.g. Colombo HQ" required class="wiz-input">
                            @error('branch_name')<div class="wiz-field-error">{{ $message }}</div>@enderror
                        </div>
                        <div class="wiz-field">
                            <label for="wiz-branch-address">Address <span style="font-weight:500;text-transform:none;letter-spacing:0;color:var(--muted);">(optional)</span></label>
                            <textarea id="wiz-branch-address" name="branch_address" maxlength="2000" placeholder="Street, city, postal code" class="wiz-textarea" style="min-height:64px;">{{ old('branch_address') }}</textarea>
                        </div>
                        <div style="display:flex;gap:10px;">
                            <div class="wiz-field" style="flex:1;">
                                <label for="wiz-branch-phone">Phone</label>
                                <input id="wiz-branch-phone" type="text" name="branch_phone" value="{{ old('branch_phone') }}" maxlength="40" inputmode="tel" placeholder="+94 …" required class="wiz-input">
                                <div class="wiz-field-error" id="wizBranchPhoneErr" style="{{ $errors->has('branch_phone') ? '' : 'display:none;' }}">{{ $errors->first('branch_phone') ?: 'Phone number is required.' }}</div>
                            </div>
                            <div class="wiz-field" style="flex:1;">
                                <label for="wiz-branch-email">Email <span style="font-weight:500;text-transform:none;letter-spacing:0;color:var(--muted);">(optional)</span></label>
                                <input id="wiz-branch-email" type="email" name="branch_email" value="{{ old('branch_email', auth()->user()->email) }}" maxlength="255" placeholder="branch@example.com" class="wiz-input">
                            </div>
                        </div>
                        <input type="hidden" name="branch_is_active" value="1">
                    </div>

                    {{-- Step 6: Data Storage --}}
                    <div id="wizardStep6" style="display:none;">
                        <h2 class="wiz-card-title">Where should we store your data?</h2>
                        <p class="wiz-card-sub">Choose how your business data is stored and protected.</p>

                        <input type="hidden" name="data_storage_type" id="wizDataStorageType" value="online">
                        <input type="hidden" name="data_agreement_accepted" id="wizDataAgreementAccepted" value="">
                        <div class="wiz-storage-grid">
                            {{-- Online Storage card --}}
                            <div class="wiz-storage-card wiz-storage-card--selected" id="wizStorageOnlineCard" role="radio" aria-checked="true" tabindex="0" onclick="selectWizStorage('online')" onkeydown="if(event.key===' '||event.key==='Enter')selectWizStorage('online')">
                                <div class="wiz-storage-check"><i class="fa fa-check" aria-hidden="true"></i></div>
                                <div class="wiz-storage-card-body">
                                    <div class="wiz-storage-card-name">Online Storage</div>
                                    <div class="wiz-storage-card-sub">SociBiz Managed Cloud</div>
                                    <ul class="wiz-storage-card-feats">
                                        <li><span class="sc-dot"><i class="fa fa-check" aria-hidden="true"></i></span> Enterprise-grade security</li>
                                        <li><span class="sc-dot"><i class="fa fa-check" aria-hidden="true"></i></span> Daily automated backups</li>
                                        <li><span class="sc-dot"><i class="fa fa-check" aria-hidden="true"></i></span> 99.9% uptime reliability</li>
                                        <li><span class="sc-dot"><i class="fa fa-check" aria-hidden="true"></i></span> End-to-end encryption</li>
                                        <li><span class="sc-dot"><i class="fa fa-check" aria-hidden="true"></i></span> 24/7 expert support</li>
                                    </ul>
                                    <span class="wiz-storage-card-badge"><i class="fa fa-star" aria-hidden="true"></i> Recommended</span>
                                </div>
                                <div class="wiz-storage-card-img">
                                    <img src="{{ asset('storage_hosting/online_storage.png') }}" alt="Online Storage illustration">
                                </div>
                            </div>
                            {{-- Self-Hosted card --}}
                            <div class="wiz-storage-card" id="wizStorageSelfCard" role="radio" aria-checked="false" tabindex="0" onclick="selectWizStorage('self_hosted')" onkeydown="if(event.key===' '||event.key==='Enter')selectWizStorage('self_hosted')">
                                <div class="wiz-storage-check"><i class="fa fa-check" aria-hidden="true"></i></div>
                                <div class="wiz-storage-card-body">
                                    <div class="wiz-storage-card-name">Self-Hosted</div>
                                    <div class="wiz-storage-card-sub">Your Own Server</div>
                                    <ul class="wiz-storage-card-feats">
                                        <li><span class="sc-dot"><i class="fa fa-check" aria-hidden="true"></i></span> Full control over your data</li>
                                        <li><span class="sc-dot"><i class="fa fa-check" aria-hidden="true"></i></span> Stored on your infrastructure</li>
                                        <li><span class="sc-dot"><i class="fa fa-check" aria-hidden="true"></i></span> Custom server configuration</li>
                                        <li><span class="sc-dot"><i class="fa fa-check" aria-hidden="true"></i></span> Local or private cloud</li>
                                    </ul>
                                </div>
                                <div class="wiz-storage-card-img">
                                    <img src="{{ asset('storage_hosting/selft_hosted.png') }}" alt="Self-hosted storage illustration">
                                </div>
                            </div>
                        </div>

                        <div id="wizStorageNoSelErr" class="wiz-agreement-err" style="margin-bottom:8px;">Please select a storage option before continuing.</div>
                        @error('data_storage_type')<div class="wiz-agreement-err is-visible" style="margin-bottom:8px;">{{ $message }}</div>@enderror
                        @error('data_agreement_accepted')<div class="wiz-agreement-err is-visible" style="margin-bottom:8px;">{{ $message }}</div>@enderror

                        {{-- Self-hosted selected: Data Vault Config --}}
                        <div id="wizVaultPanel" class="wiz-vault-panel" style="display:none;">
                            <div class="wiz-vault-head">
                                <div class="wiz-vault-head-info">
                                    <p class="wiz-vault-head-title">Data Vault Configuration</p>
                                    <p class="wiz-vault-head-sub">Connect your self-hosted storage server.</p>
                                </div>
                                <button type="button" class="wiz-switch" id="wizVaultSwitch" role="switch" aria-checked="{{ old('vault_enabled') ? 'true' : 'false' }}" aria-label="Enable Data Vault">
                                    <span class="wiz-switch-track" aria-hidden="true"><span class="wiz-switch-knob"></span></span>
                                </button>
                            </div>
                            <input type="hidden" name="vault_enabled" id="wizVaultEnabled" value="{{ old('vault_enabled', '0') }}">
                            <div class="wiz-vault-config-body" id="wizVaultConfigBody" style="{{ old('vault_enabled') ? '' : 'display:none;' }}">
                                <div class="wiz-vault-field">
                                    <label for="wizVaultUrl">Server URL</label>
                                    <input type="url" name="vault_server_url" id="wizVaultUrl" placeholder="https://vault.yourserver.com" value="{{ old('vault_server_url') }}">
                                </div>
                                <div class="wiz-vault-field-row">
                                    <div class="wiz-vault-field">
                                        <label for="wizVaultToken">API Token</label>
                                        <div class="wiz-vault-token-wrap">
                                            <input type="password" name="vault_api_token" id="wizVaultToken" placeholder="••••••••••••" autocomplete="off">
                                            <button type="button" class="wiz-vault-token-eye" id="wizVaultTokenEye" aria-label="Toggle token visibility">
                                                <i class="fa fa-eye" id="wizVaultTokenEyeIco" aria-hidden="true"></i>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="wiz-vault-field">
                                        <label for="wizVaultBackup">Backup Frequency</label>
                                        <select name="vault_backup_frequency" id="wizVaultBackup">
                                            <option value="hourly" {{ old('vault_backup_frequency') === 'hourly' ? 'selected' : '' }}>Hourly</option>
                                            <option value="daily" {{ old('vault_backup_frequency', 'daily') === 'daily' ? 'selected' : '' }}>Daily</option>
                                            <option value="weekly" {{ old('vault_backup_frequency') === 'weekly' ? 'selected' : '' }}>Weekly</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="wiz-vault-field">
                                    <label for="wizVaultEncKey">Encryption Key <span style="font-weight:500;text-transform:none;letter-spacing:0;color:var(--muted);">(optional)</span></label>
                                    <div class="wiz-vault-token-wrap">
                                        <input type="password" name="vault_encryption_key" id="wizVaultEncKey" placeholder="Leave blank to auto-generate" autocomplete="off">
                                        <button type="button" class="wiz-vault-token-eye" aria-label="Toggle key visibility" onclick="(function(b){var i=document.getElementById('wizVaultEncKey');i.type=i.type==='password'?'text':'password';b.querySelector('i').className=i.type==='password'?'fa fa-eye':'fa fa-eye-slash';})(this)">
                                            <i class="fa fa-eye" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Step 7: Payment --}}
                    <div id="wizardStep7" style="display:none;">
                        <h2 class="wiz-card-title">Confirm &amp; pay</h2>
                        <p class="wiz-card-sub">Review your plan below, then complete payment to activate your subscription.</p>

                        <div class="wiz-pay-summary" id="wizPaySummary">
                            <div class="wiz-pay-row">
                                <span class="wiz-pay-row-label">Business</span>
                                <span class="wiz-pay-row-value" id="wizPaySummaryBusiness">-</span>
                            </div>
                            <div class="wiz-pay-row">
                                <span class="wiz-pay-row-label">Category</span>
                                <span class="wiz-pay-row-value" id="wizPaySummaryCategory">-</span>
                            </div>
                            <div class="wiz-pay-row">
                                <span class="wiz-pay-row-label">Package</span>
                                <span class="wiz-pay-row-value" id="wizPaySummaryPackage">-</span>
                            </div>
                            <div class="wiz-pay-row">
                                <span class="wiz-pay-row-label">Users included</span>
                                <span class="wiz-pay-row-value" id="wizPaySummaryUsers">-</span>
                            </div>
                            <div class="wiz-pay-row" id="wizPaySummaryExtraUserRow" style="display:none;">
                                <span class="wiz-pay-row-label">Additional users</span>
                                <span class="wiz-pay-row-value" id="wizPaySummaryExtraUser">-</span>
                            </div>
                            <div class="wiz-pay-row">
                                <span class="wiz-pay-row-label">Data storage</span>
                                <span class="wiz-pay-row-value" id="wizPaySummaryStorage">-</span>
                            </div>
                            <div class="wiz-pay-divider"></div>
                            <div class="wiz-pay-row wiz-pay-row--total">
                                <span class="wiz-pay-row-label">Total due today</span>
                                <span class="wiz-pay-row-value" id="wizPaySummaryTotal">$0.00</span>
                            </div>
                            <div class="wiz-pay-cycle-badge" id="wizPaySummaryCycle">
                                <i class="fa fa-rotate" aria-hidden="true"></i> Billed monthly - recurring subscription
                            </div>
                        </div>

                        <div class="wiz-pay-gateway" id="wizPayGatewayNote">
                            <div class="wiz-pay-gateway-head">
                                <i class="fa fa-lock" aria-hidden="true"></i>
                                <span>Secure payment powered by <strong>Stripe</strong></span>
                            </div>
                            <p class="wiz-pay-gateway-sub">You'll be redirected to Stripe's secure checkout to enter your card details. Your subscription renews automatically every month until you cancel.</p>
                        </div>
                        <div class="wiz-pay-gateway" id="wizPayFreeNote" style="display:none;">
                            <div class="wiz-pay-gateway-head"><i class="fa fa-gift" aria-hidden="true"></i><span>No payment required</span></div>
                            <p class="wiz-pay-gateway-sub" id="wizPayFreeNoteText">Your selected package is free - click Finish setup below to activate your workspace right away.</p>
                        </div>

                        @error('payment')
                            <div class="wiz-field-error" style="margin-top:12px;">{{ $message }}</div>
                        @enderror
                    </div>

                    {{-- Fixed bottom action bar — outside the animated step divs so position:fixed
                         anchors to the viewport (an ancestor with `transform` creates a new
                         containing block for fixed descendants, which broke this before). --}}
                    <div class="wiz-actions-row">
                        {{-- Opens #wizCancelSignupModal; its confirm button submits #wizCancelSignupForm. --}}
                        <button type="button" class="wiz-btn-cancel" id="wizCancelSignupBtn" aria-haspopup="dialog">
                            <i class="fa fa-sign-out" aria-hidden="true"></i> <span class="wiz-btn-cancel-lbl">Cancel &amp; log out</span>
                        </button>
                        <div class="wiz-actions-row-inner wiz-actions-row-inner--end" data-wiz-actions="1">
                            <button type="button" class="wiz-btn-primary" id="nextStepBtn">
                                Continue <i class="fa fa-arrow-right" aria-hidden="true"></i>
                            </button>
                        </div>
                        <div class="wiz-actions-row-inner" data-wiz-actions="2" style="display:none;">
                            <button type="button" class="wiz-btn-back" data-wiz-back="1">
                                <i class="fa fa-arrow-left" aria-hidden="true"></i> Back
                            </button>
                            <button type="button" class="wiz-btn-primary" data-wiz-next="3">
                                Continue <i class="fa fa-arrow-right" aria-hidden="true"></i>
                            </button>
                        </div>
                        <div class="wiz-actions-row-inner" data-wiz-actions="3" style="display:none;">
                            <button type="button" class="wiz-btn-back" data-wiz-back="2">
                                <i class="fa fa-arrow-left" aria-hidden="true"></i> Back
                            </button>
                            <div class="wiz-pkg-summary" style="display:none;"></div>
                            <button type="button" class="wiz-btn-primary" data-wiz-next="4">
                                Continue <i class="fa fa-arrow-right" aria-hidden="true"></i>
                            </button>
                        </div>
                        <div class="wiz-actions-row-inner" data-wiz-actions="4" style="display:none;">
                            <button type="button" class="wiz-btn-back" data-wiz-back="3">
                                <i class="fa fa-arrow-left" aria-hidden="true"></i> Back
                            </button>
                            <div class="wiz-pkg-summary" style="display:none;"></div>
                            <button type="button" class="wiz-btn-primary" data-wiz-next="5">
                                Continue <i class="fa fa-arrow-right" aria-hidden="true"></i>
                            </button>
                        </div>
                        <div class="wiz-actions-row-inner" data-wiz-actions="5" style="display:none;">
                            <button type="button" class="wiz-btn-back" data-wiz-back="4">
                                <i class="fa fa-arrow-left" aria-hidden="true"></i> Back
                            </button>
                            <div class="wiz-pkg-summary" style="display:none;"></div>
                            <button type="button" class="wiz-btn-primary" data-wiz-next="6">
                                Continue <i class="fa fa-arrow-right" aria-hidden="true"></i>
                            </button>
                        </div>
                        <div class="wiz-actions-row-inner" data-wiz-actions="6" style="display:none;">
                            <button type="button" class="wiz-btn-back" data-wiz-back="5">
                                <i class="fa fa-arrow-left" aria-hidden="true"></i> Back
                            </button>
                            <div class="wiz-pkg-summary" style="display:none;"></div>
                            <button type="button" class="wiz-btn-primary" id="wizToPaymentBtn" data-wiz-next="7">
                                Continue <i class="fa fa-arrow-right" aria-hidden="true"></i>
                            </button>
                        </div>
                        <div class="wiz-actions-row-inner" data-wiz-actions="7" style="display:none;">
                            <button type="button" class="wiz-btn-back" data-wiz-back="6">
                                <i class="fa fa-arrow-left" aria-hidden="true"></i> Back
                            </button>
                            <div class="wiz-pkg-summary" style="display:none;"></div>
                            <button type="submit" class="wiz-btn-primary" id="wizFinishBtn">
                                <span id="wizFinishBtnLabel">Proceed to payment</span> <i class="fa fa-arrow-right" id="wizFinishBtnIcon" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>
                </form>
                <form id="wizCancelSignupForm" method="post" action="{{ route('signup.cancel') }}" style="display:none;">
                    @csrf
                </form>
            </div>

        </div>
    </div>

    {{-- Guide character --}}
    <div class="wiz-guide" id="wizGuide" aria-hidden="true">
        <div class="wiz-guide-bubble" id="wizGuideBubble">
            <div class="wiz-guide-bubble-step" id="wizGuideBubbleStep">
                <i class="fa fa-circle-info"></i> <span id="wizGuideBubbleStepLabel">Step 1</span>
            </div>
            <p class="wiz-guide-bubble-text" id="wizGuideBubbleText">
                Hi there! What do you call your business? Choose a name that your customers already know.
            </p>
            <button type="button" class="wiz-guide-close" id="wizGuideClose" aria-label="Dismiss guide">
                <i class="fa fa-xmark" aria-hidden="true"></i> Dismiss
            </button>
        </div>
        <img src="{{ asset('bussiness_man.png') }}" alt="Guide character" class="wiz-guide-char" id="wizGuideChar">
    </div>

    {{-- Cancel sign-up confirmation (reuses the storage-agreement modal styles) --}}
    <div id="wizCancelSignupModal" class="wiz-storage-modal wiz-cancel-modal" hidden aria-modal="true" role="dialog" aria-labelledby="wizCancelSignupTitle" aria-describedby="wizCancelSignupText">
        <div class="wiz-storage-modal__backdrop" data-wiz-cancel-close></div>
        <div class="wiz-cancel-box">
            <h3 class="wiz-cancel-title" id="wizCancelSignupTitle">Cancel sign-up?</h3>
            <p class="wiz-cancel-text" id="wizCancelSignupText">Your account and setup details will be removed and you'll be logged out.</p>
            <div class="wiz-cancel-actions">
                <button type="button" class="wiz-cancel-btn" data-wiz-cancel-close>Keep going</button>
                <button type="submit" form="wizCancelSignupForm" class="wiz-cancel-btn wiz-cancel-btn--danger" id="wizCancelSignupConfirm">Cancel &amp; log out</button>
            </div>
        </div>
    </div>
    <script>
    (function () {
        var modal = document.getElementById('wizCancelSignupModal');
        var openBtn = document.getElementById('wizCancelSignupBtn');
        var form = document.getElementById('wizCancelSignupForm');
        var confirmBtn = document.getElementById('wizCancelSignupConfirm');
        if (!modal || !openBtn || !form) return;

        function open() { modal.hidden = false; confirmBtn.focus(); }
        function close() { modal.hidden = true; openBtn.focus(); }

        openBtn.addEventListener('click', open);
        modal.querySelectorAll('[data-wiz-cancel-close]').forEach(function (el) {
            el.addEventListener('click', close);
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && !modal.hidden) close();
        });
        form.addEventListener('submit', function () {
            confirmBtn.disabled = true;
            confirmBtn.textContent = 'Logging out…';
        });
    })();
    </script>

    {{-- Step 5: Data Storage Agreement Modal (outside form — avoids wiz-card stacking context) --}}
    <div id="wizStorageAgreementModal" class="wiz-storage-modal" hidden aria-modal="true" role="dialog" aria-labelledby="wizStorageAgreementTitle">
        <div class="wiz-storage-modal__backdrop" id="wizStorageAgreementBackdrop"></div>
        <div class="wiz-storage-modal__box">
            <div class="wiz-storage-modal__head">
                <div class="wiz-storage-modal__head-ico"><i class="fa fa-file-contract" aria-hidden="true"></i></div>
                <div style="flex:1;min-width:0;">
                    <h3 class="wiz-storage-modal__title" id="wizStorageAgreementTitle">Data Storage Agreement</h3>
                    <p class="wiz-storage-modal__subtitle" id="wizStorageAgreementSubtitle">SociBiz Online Storage - Terms &amp; Conditions</p>
                </div>
                <button type="button" class="wiz-storage-modal__close" id="wizStorageAgreementClose" aria-label="Close">
                    <i class="fa fa-xmark" aria-hidden="true"></i>
                </button>
            </div>
            <div class="wiz-storage-modal__body" id="wizStorageAgreementBody">
                <p>By choosing SociBiz Online Storage, you agree that your business data - including transactions, employee records, customer information, and reports - will be stored securely on SociBiz servers.</p>
                <p><strong>What we store:</strong> Business profiles, financial transactions, payroll data, customer records, product catalogues, sales history, and operational reports.</p>
                <p><strong>How we protect it:</strong> All data is encrypted at rest (AES-256) and in transit (TLS 1.3). Daily automated backups are retained for 30 days. Access is restricted to your authenticated team members only.</p>
                <p><strong>Your rights:</strong> You may request a full export or deletion of your data at any time. We will never sell or share your data with third parties without your explicit consent.</p>
                <p><strong>Uptime commitment:</strong> We target 99.9% monthly uptime. Scheduled maintenance windows are announced at least 48 hours in advance.</p>
            </div>
            <div class="wiz-storage-modal__foot">
                <label class="wiz-agreement-check-row">
                    <input type="checkbox" id="wizStorageModalCheck">
                    <span class="wiz-agreement-check-lbl">I have read and agree to the Data Storage Terms &amp; Conditions</span>
                </label>
                <div class="wiz-agreement-err" id="wizStorageModalErr">Please tick the box to agree before continuing.</div>
            </div>
            <div class="wiz-storage-modal__actions">
                <button type="button" class="wiz-btn-back" id="wizStorageAgreementCancelBtn">
                    <i class="fa fa-arrow-left" aria-hidden="true"></i> Cancel
                </button>
                <button type="button" class="wiz-btn-primary" id="wizStorageAgreementConfirmBtn" disabled>
                    <i class="fa fa-check" aria-hidden="true"></i> Agree &amp; Select
                </button>
            </div>
        </div>
    </div>

    {{-- Package details popup (filled from the clicked card) --}}
    <div id="wizPkgModal" class="wiz-cat-modal wiz-pkg-modal" hidden aria-modal="true" role="dialog" aria-labelledby="wizPkgModalTitle">
        <div class="wiz-cat-modal__backdrop" data-pkg-modal-close></div>
        <div class="wiz-cat-modal__box" id="wizPkgModalBox">
            <button type="button" class="wiz-cat-modal__close" data-pkg-modal-close aria-label="Close">
                <i class="fa fa-xmark" aria-hidden="true"></i>
            </button>
            <div class="wiz-pkg-head" id="wizPkgModalHead"></div>
            <div class="wiz-pkg-modal__body">
                <p class="wiz-pkg-desc" id="wizPkgModalDesc"></p>
                <div class="wiz-pkg-mod-title" id="wizPkgModalModTitle"></div>
                <ul class="wiz-pkg-mods" id="wizPkgModalMods"></ul>
            </div>
            <div class="wiz-cat-modal__footer">
                <button type="button" class="wiz-btn-back" data-pkg-modal-close>
                    <i class="fa fa-arrow-left" aria-hidden="true"></i> Back
                </button>
                <button type="button" class="wiz-btn-primary" id="wizPkgModalSelectBtn">
                    <i class="fa fa-check" aria-hidden="true"></i> <span id="wizPkgModalSelectLbl">Choose this plan</span>
                </button>
            </div>
        </div>
    </div>

    {{-- Free trial: pick which package's features to try (filled from the non-trial cards) --}}
    <div id="wizTrialModal" class="wiz-cat-modal wiz-trial-modal" hidden aria-modal="true" role="dialog" aria-labelledby="wizTrialModalTitle">
        <div class="wiz-cat-modal__backdrop" data-trial-modal-close></div>
        <div class="wiz-cat-modal__box">
            <button type="button" class="wiz-cat-modal__close" data-trial-modal-close aria-label="Close">
                <i class="fa fa-xmark" aria-hidden="true"></i>
            </button>
            <div class="wiz-trial-modal__head">
                <span class="wiz-trial-modal__kicker"><i class="fa fa-gift" aria-hidden="true"></i> Free trial</span>
                <h3 class="wiz-trial-modal__title" id="wizTrialModalTitle">Which package do you want to try for free?</h3>
                <p class="wiz-trial-modal__sub" id="wizTrialModalSub">Pick one package. Only its features are unlocked during your free trial - no card needed.</p>
            </div>
            <div class="wiz-trial-modal__body">
                <div id="wizTrialModalErr" class="wiz-field-error wiz-trial-modal__err" style="display:none;">Please pick a package to try.</div>
                <div class="wiz-trial-grid" id="wizTrialGrid" role="radiogroup" aria-labelledby="wizTrialModalTitle"></div>
            </div>
            <div class="wiz-cat-modal__footer">
                <span class="wiz-trial-modal__note">You can switch to any plan before the trial ends.</span>
                <button type="button" class="wiz-btn-back" data-trial-modal-close>
                    <i class="fa fa-arrow-left" aria-hidden="true"></i> Back
                </button>
                <button type="button" class="wiz-btn-primary" id="wizTrialModalConfirm" disabled>
                    <i class="fa fa-check" aria-hidden="true"></i> <span id="wizTrialModalConfirmLbl">Start free trial</span>
                </button>
            </div>
        </div>
    </div>

    {{-- Category details modal (outside form, inside wizard shell) --}}
    <div id="wizCatModal" class="wiz-cat-modal" hidden aria-modal="true" role="dialog" aria-labelledby="wizCatModalTitle">
        <div class="wiz-cat-modal__backdrop" id="wizCatModalBackdrop"></div>
        <div class="wiz-cat-modal__box">
            <button type="button" class="wiz-cat-modal__close" id="wizCatModalClose" aria-label="Close">
                <i class="fa fa-xmark" aria-hidden="true"></i>
            </button>
            <div class="wiz-cat-modal__body" id="wizCatModalBody">
                {{-- Filled by JS --}}
            </div>
            <div class="wiz-cat-modal__footer">
                <button type="button" class="wiz-btn-back" id="wizCatModalCloseBtn">
                    <i class="fa fa-arrow-left" aria-hidden="true"></i> Back
                </button>
                <button type="button" class="wiz-btn-primary" id="wizCatModalSelectBtn">
                    <i class="fa fa-check" aria-hidden="true"></i> Select this category
                </button>
            </div>
        </div>
    </div>

    {{-- Feature detail modal --}}
    <div id="wizFeatModal" class="wiz-feat-modal" role="dialog" aria-modal="true" aria-labelledby="wizFeatModalTitle">
        <div class="wiz-feat-modal__backdrop" id="wizFeatModalBackdrop"></div>
        <div class="wiz-feat-modal__shell">
            <div class="wiz-feat-modal__img-wrap">
                <img id="wizFeatModalImg" src="" alt="" class="wiz-feat-modal__img">
            </div>
            <div class="wiz-feat-modal__scroll">
                <div class="wiz-feat-modal__body">
                    <div class="wiz-feat-modal__header">
                        <div class="wiz-feat-modal__icon" id="wizFeatModalIcon" aria-hidden="true"></div>
                        <div class="wiz-feat-modal__header-text">
                            <h2 class="wiz-feat-modal__title" id="wizFeatModalTitle"></h2>
                            <span id="wizFeatModalBadge" class="wiz-feat-modal__badge" style="display:none;"><i class="fa fa-lock" aria-hidden="true"></i> Required</span>
                        </div>
                    </div>
                    <p class="wiz-feat-modal__desc" id="wizFeatModalDesc"></p>
                    <p class="wiz-feat-modal__hl-title">What's included</p>
                    <ul class="wiz-feat-modal__hl-list" id="wizFeatModalHlList"></ul>
                </div>
            </div>
            <div class="wiz-feat-modal__foot">
                <button type="button" class="wiz-feat-modal__close-btn" id="wizFeatModalCloseBtn">
                    <i class="fa fa-arrow-left" aria-hidden="true"></i> Back
                </button>
            </div>
        </div>
    </div>

@elseif(!$hasBankAccountForBusiness)
    <script>document.documentElement.classList.add('business-wizard-active');</script>
    <style>
        .account-notice-shell{
            position:relative;flex:1;min-height:0;width:100%;overflow:hidden;
            display:flex;align-items:center;justify-content:center;
            padding:clamp(24px,5vh,56px) clamp(16px,4vw,32px);box-sizing:border-box;
            background:var(--bg);
        }
        .account-notice-shell::before{
            content:'';position:absolute;inset:0;pointer-events:none;
            background-image:radial-gradient(circle,color-mix(in srgb,var(--primary) 7%,transparent) 1px,transparent 1px);
            background-size:28px 28px;
        }
        .account-notice-blob{position:absolute;border-radius:50%;pointer-events:none;filter:blur(60px);opacity:.45;}
        .account-notice-blob--a{width:320px;height:320px;top:-80px;left:-80px;background:radial-gradient(circle,color-mix(in srgb,var(--primary) 55%,transparent),transparent 70%);}
        .account-notice-blob--b{width:260px;height:260px;bottom:-60px;right:-40px;background:radial-gradient(circle,color-mix(in srgb,var(--primary) 25%,transparent),transparent 70%);}
        .account-notice-card{
            position:relative;z-index:1;text-align:center;width:100%;max-width:440px;
        }
        .account-notice-icon{
            width:52px;height:52px;border-radius:14px;margin:0 auto 18px;
            background:var(--btn-bg);
            display:grid;place-items:center;color:var(--card);font-size:22px;
            box-shadow:0 4px 14px color-mix(in srgb,var(--primary) 38%,transparent);
        }
        .account-notice-title{margin:0 0 8px;font-size:clamp(18px,2.5vw,22px);font-weight:800;color:var(--text);letter-spacing:-.02em;line-height:1.2;}
        .account-notice-sub{margin:0 0 24px;font-size:14px;color:var(--muted);line-height:1.5;}
        .account-notice-btn{
            display:inline-flex;align-items:center;justify-content:center;gap:8px;
            padding:12px 24px;border-radius:11px;border:none;cursor:pointer;
            background:var(--btn-bg);
            color:var(--card);font-size:14px;font-weight:700;text-decoration:none;
            box-shadow:0 4px 14px color-mix(in srgb,var(--primary) 38%,transparent);
            transition:opacity .2s,transform .15s;
        }
        .account-notice-btn:hover{opacity:.9;transform:translateY(-1px);}
        /* Guide character on the no-account panel */
        .acn-guide{
            position:fixed;right:0;bottom:60px;z-index:60;
            display:flex;flex-direction:column;align-items:flex-end;gap:0;
            pointer-events:none;
        }
        @media(max-width:860px){.acn-guide{display:none;}}
        .acn-guide--hidden{display:none!important;}
        .acn-guide-bubble{
            position:relative;margin-right:28px;margin-bottom:10px;
            max-width:240px;padding:14px 16px;border-radius:16px;
            background:var(--card);
            border:1.5px solid var(--border);
            box-shadow:0 8px 28px -8px rgba(0,0,0,.18);
            pointer-events:auto;
            animation:acnBubblePop .45s cubic-bezier(.34,1.56,.64,1) both;
        }
        .acn-guide-bubble::before{
            content:'';position:absolute;bottom:-11px;right:35px;
            width:18px;height:11px;
            background:var(--border);
            clip-path:polygon(0 0,100% 0,50% 100%);
        }
        .acn-guide-bubble::after{
            content:'';position:absolute;bottom:-9px;right:36px;
            width:16px;height:10px;
            background:var(--card);
            clip-path:polygon(0 0,100% 0,50% 100%);
        }
        .acn-guide-bubble-tag{
            display:inline-flex;align-items:center;gap:5px;
            font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;
            color:var(--primary);margin-bottom:6px;
        }
        .acn-guide-bubble-text{font-size:12.5px;line-height:1.55;color:var(--text);font-weight:500;margin:0 0 12px;}
        .acn-guide-reasons{margin:0 0 12px;padding:0;list-style:none;display:flex;flex-direction:column;gap:5px;}
        .acn-guide-reasons li{display:flex;align-items:flex-start;gap:7px;font-size:12px;color:var(--text);line-height:1.4;}
        .acn-guide-reasons li i{color:var(--primary);font-size:11px;margin-top:2px;flex-shrink:0;}
        .acn-guide-close{
            display:flex;align-items:center;justify-content:center;gap:5px;width:100%;
            padding:6px 10px;border-radius:8px;border:1.5px solid var(--border);
            background:transparent;color:var(--muted);font-size:11px;font-weight:700;
            font-family:inherit;cursor:pointer;pointer-events:auto;
            transition:border-color .18s,color .18s,background .18s;
        }
        .acn-guide-close:hover{border-color:color-mix(in srgb,#ef4444 50%,var(--border));color:#ef4444;background:color-mix(in srgb,#ef4444 6%,transparent);}
        .acn-guide-char{width:200px;height:auto;display:block;filter:drop-shadow(0 12px 28px rgba(0,0,0,.22));}
        @keyframes acnBubblePop{from{opacity:0;transform:scale(.88) translateY(10px)}to{opacity:1;transform:scale(1) translateY(0)}}
        @keyframes acnGuideFadeOut{from{opacity:1;transform:translateY(0)}to{opacity:0;transform:translateY(18px)}}
    </style>
    @if($pendingPayment)
        @include('partials.payment-attention-bar', [
            'title' => 'Your subscription payment needs attention.',
            'message' => 'Complete payment to activate your monthly subscription.',
            'payment' => $pendingPayment,
        ])
    @endif
    <div class="account-notice-shell">
        <div class="account-notice-blob account-notice-blob--a" aria-hidden="true"></div>
        <div class="account-notice-blob account-notice-blob--b" aria-hidden="true"></div>
        <div class="account-notice-card">
            <div class="account-notice-icon"><i class="fa fa-building-columns" aria-hidden="true"></i></div>
            <h2 class="account-notice-title">No bank account yet</h2>
            <p class="account-notice-sub">
                Add at least one bank account for <strong>{{ $business?->name ?? 'your business' }}</strong> to unlock your workspace.
            </p>
            <a class="account-notice-btn" href="{{ route('account.onboarding') }}">
                <i class="fa fa-plus" aria-hidden="true"></i> Add bank account
            </a>
        </div>
    </div>
    {{-- Guide character --}}
    <div class="acn-guide" id="acnGuide" aria-hidden="true">
        <div class="acn-guide-bubble" id="acnGuideBubble">
            <div class="acn-guide-bubble-tag">
                <i class="fa fa-circle-info" aria-hidden="true"></i> Why do I need this?
            </div>
            <p class="acn-guide-bubble-text">A bank account connects your business to financial tracking. Here's what it unlocks:</p>
            <ul class="acn-guide-reasons">
                <li><i class="fa fa-circle-check" aria-hidden="true"></i> Record income &amp; expenses automatically</li>
                <li><i class="fa fa-circle-check" aria-hidden="true"></i> Track cash flow and balances in real time</li>
                <li><i class="fa fa-circle-check" aria-hidden="true"></i> Run payroll and pay bills from one place</li>
                <li><i class="fa fa-circle-check" aria-hidden="true"></i> Generate financial reports instantly</li>
            </ul>
            <button type="button" class="acn-guide-close" id="acnGuideClose" aria-label="Dismiss">
                <i class="fa fa-xmark" aria-hidden="true"></i> Dismiss
            </button>
        </div>
        <img src="{{ asset('bussiness_man.png') }}" alt="Guide character" class="acn-guide-char">
    </div>
    <script>
    (function(){
        const guide = document.getElementById('acnGuide');
        const closeBtn = document.getElementById('acnGuideClose');
        if (closeBtn && guide) {
            closeBtn.addEventListener('click', function () {
                guide.style.animation = 'acnGuideFadeOut .3s ease forwards';
                setTimeout(function () { guide.classList.add('acn-guide--hidden'); }, 300);
            });
        }
    })();
    </script>
@else
    @if($errors->has('payment') || $pendingPayment)
        @include('partials.payment-attention-bar', [
            'title' => $errors->first('payment') ?: 'Your subscription payment needs attention.',
            'message' => $pendingPayment ? 'Your business setup is saved - complete payment to activate your monthly subscription.' : null,
            'payment' => $pendingPayment,
        ])
    @endif
    @if(session('status'))
        <div class="card" style="margin-bottom:14px;max-width:100%;padding:0;border:none;">
            <div style="display:flex;gap:12px;align-items:flex-start;padding:14px 16px;border-radius:14px;background:linear-gradient(135deg,#ecfdf5,#dcfce7);border:1px solid #86efac;">
                <div style="width:28px;height:28px;border-radius:999px;background:#22c55e;color:#fff;display:grid;place-items:center;font-weight:700;flex-shrink:0;">✓</div>
                <div>
                    <div style="color:#166534;font-weight:700;">{{ session('status') }}</div>
                    <div style="color:#15803d;font-size:13px;margin-top:2px;">
                        Great job! Your current account is now connected to this business. You can continue with daily operations and financial tracking.
                    </div>
                </div>
            </div>
        </div>
    @endif

    @php extract($homeOverview); @endphp
    <style>
        .home-topbar{display:flex;align-items:center;gap:14px;flex-wrap:wrap;margin-bottom:14px;}
        .home-greeting{font-weight:800;font-size:15px;}
        .home-topbar-sep{color:var(--muted);}
        .home-date{color:var(--muted);font-size:13px;}
        .home-kpi-pills{display:flex;gap:8px;flex-wrap:wrap;margin-left:auto;}
        .kpi-pill{display:flex;align-items:center;gap:6px;border:1px solid var(--border);border-radius:999px;padding:6px 12px;font-size:12.5px;background:var(--card);}
        .kpi-pill strong{font-size:13px;}
        .home-subnav{display:flex;gap:4px;flex-wrap:wrap;border-bottom:1px solid var(--border);margin-bottom:16px;padding-bottom:8px;}
        .home-tab-btn{border:1px solid transparent;background:transparent;color:var(--muted);padding:7px 12px;border-radius:9px;font-size:12.5px;font-weight:600;cursor:pointer;display:flex;align-items:center;gap:6px;}
        .home-tab-btn:hover{background:color-mix(in srgb,var(--border) 40%,transparent);}
        .home-tab-btn.active{background:var(--primary);color:#fff;}
        .home-body{display:flex;gap:18px;align-items:flex-start;}
        .home-main{flex:1;min-width:0;}
        .home-right-panel{width:280px;flex-shrink:0;display:flex;flex-direction:column;gap:14px;}
        .home-view{display:none;flex-direction:column;gap:20px;}
        .home-view.active{display:flex;}
        .hog-hero{display:flex;gap:14px;align-items:center;border:1px solid var(--border);border-radius:16px;padding:18px;background:color-mix(in srgb,var(--primary) 8%,var(--card));}
        .hog-hero-icon{width:44px;height:44px;border-radius:12px;background:var(--primary);color:#fff;display:grid;place-items:center;font-size:18px;flex-shrink:0;}
        .hog-hero-title{font-weight:800;font-size:16px;}
        .hog-hero-sub{color:var(--muted);font-size:12.5px;margin-top:4px;}
        .hog-section-head{display:flex;gap:10px;align-items:center;margin-bottom:10px;}
        .hog-section-icon{width:32px;height:32px;border-radius:9px;display:grid;place-items:center;color:#fff;flex-shrink:0;}
        .hog-icon-blue{background:#2563eb;} .hog-icon-amber{background:#d97706;} .hog-icon-rose{background:#e11d48;}
        .hog-icon-purple{background:#7c3aed;} .hog-icon-teal{background:#0d9488;} .hog-icon-indigo{background:#4f46e5;} .hog-icon-green{background:#16a34a;}
        .hog-section-title{font-weight:800;font-size:14px;}
        .hog-section-desc{color:var(--muted);font-size:12px;}
        .hog-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;}
        .hog-card{border:1px solid var(--border);border-radius:12px;padding:12px;text-align:left;background:var(--card);color:inherit;text-decoration:none;display:block;cursor:pointer;transition:border-color .15s ease;}
        .hog-card:hover{border-color:var(--primary);}
        .hog-card-top{display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;}
        .hog-card-icon{width:28px;height:28px;border-radius:8px;display:grid;place-items:center;color:#fff;font-size:12px;}
        .hog-card-stat{font-weight:800;font-size:13px;}
        .hog-card-name{font-weight:700;font-size:13px;}
        .hog-card-desc{color:var(--muted);font-size:11.5px;margin-top:3px;}
        .hrp-section{border:1px solid var(--border);border-radius:14px;padding:12px;background:var(--card);}
        .hrp-section-title{font-weight:700;font-size:12.5px;margin-bottom:10px;}
        .hrp-stat-row{display:flex;justify-content:space-between;gap:6px;}
        .hrp-stat{text-align:center;flex:1;}
        .hrp-stat-val{font-weight:800;font-size:15px;}
        .hrp-stat-lbl{color:var(--muted);font-size:10.5px;margin-top:2px;}
        .hrp-green{color:#16a34a;} .hrp-amber{color:#d97706;}
        .hrp-bill-row{display:flex;justify-content:space-between;align-items:center;padding:7px 0;border-top:1px solid var(--border);font-size:12px;}
        .hrp-bill-row:first-child{border-top:none;}
        .hrp-bill-overdue{color:#e11d48;font-weight:700;}
        .hrp-actions{display:flex;flex-direction:column;gap:6px;}
        .hrp-action-btn{border:1px solid var(--border);background:transparent;color:var(--text);padding:8px 10px;border-radius:9px;font-size:12px;font-weight:600;text-align:left;display:flex;align-items:center;gap:8px;text-decoration:none;cursor:pointer;}
        .hrp-action-btn:hover{border-color:var(--primary);}
        .home-stat-card{border:1px solid var(--border);border-radius:12px;padding:12px;background:var(--card);}
        .home-stat-card .v{font-weight:800;font-size:17px;}
        .home-stat-card .l{color:var(--muted);font-size:11.5px;margin-top:2px;}
        .home-mini-table{width:100%;border-collapse:collapse;font-size:12.5px;}
        .home-mini-table th{text-align:left;color:var(--muted);font-weight:600;font-size:11px;padding:6px 8px;border-bottom:1px solid var(--border);}
        .home-mini-table td{padding:7px 8px;border-bottom:1px solid var(--border);}
        .home-panel-foot{margin-top:4px;}
        .home-linkbtn{display:inline-flex;align-items:center;gap:6px;font-size:12px;font-weight:700;color:var(--primary);text-decoration:none;}
        .home-empty{color:var(--muted);font-size:12px;padding:10px 0;}

        /* ── Business Flow diagram (positioned canvas, mirrors the Electron app's node chart) ── */
        .flow-canvas-wrap{overflow:auto;border:1px solid var(--border);border-radius:14px;background:color-mix(in srgb,var(--card) 97%,transparent);padding:6px;max-height:640px;cursor:grab;touch-action:none;}
        .flow-canvas-wrap.flow-dragging{cursor:grabbing;user-select:none;}
        .flow-canvas{position:relative;}
        .flow-svg{position:absolute;left:0;top:0;pointer-events:none;}
        .flow-n{position:absolute;box-sizing:border-box;display:flex;align-items:center;justify-content:center;white-space:nowrap;font-family:inherit;}
        .flow-n--root{border-radius:22px;background:var(--primary);color:#fff;font-weight:800;font-size:12.5px;gap:6px;box-shadow:0 6px 16px color-mix(in srgb,var(--primary) 45%,transparent);}
        .flow-n--hub{border-radius:19px;color:#fff;font-weight:700;font-size:11.5px;gap:6px;}
        .flow-n--hub.k-expense{background:#dc2626;}
        .flow-n--hub.k-income{background:#16a34a;}
        .flow-n--hub.k-bills{background:#ef4444;}
        .flow-n--hub.k-loans{background:#7c3aed;}
        .flow-n--hub.k-rentals{background:#ea580c;}
        .flow-n--hub.k-assets{background:#d97706;}
        .flow-badge{background:rgba(255,255,255,.3);border-radius:9px;padding:0 5px;font-size:9.5px;font-weight:800;line-height:15px;}
        .flow-n--leaf{border-radius:16px;font-weight:700;font-size:10.5px;padding:0 10px;overflow:hidden;text-overflow:ellipsis;border:1.5px solid;}
        .flow-n--leaf.k-decor{background:color-mix(in srgb,#f43f5e 12%,var(--card));border-color:color-mix(in srgb,#f43f5e 45%,var(--border));color:#e11d48;}
        .flow-n--leaf.k-income{background:color-mix(in srgb,#16a34a 10%,var(--card));border-color:color-mix(in srgb,#16a34a 40%,var(--border));color:#16a34a;}
        .flow-n--item{flex-direction:column;align-items:flex-start;justify-content:center;gap:3px;padding:6px 10px;border-radius:10px;border:1.5px solid var(--border);background:var(--card);text-align:left;white-space:normal;}
        .flow-n--item .fi-top{display:flex;align-items:center;gap:5px;width:100%;justify-content:space-between;}
        .flow-n--item .fi-name{font-weight:700;font-size:11px;color:var(--text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:118px;}
        .flow-n--item .fi-meta{font-size:9.5px;color:var(--muted);}
        .flow-n--item.k-bill{border-color:#f87171;}
        .flow-n--item.k-loan{border-color:#a78bfa;}
        .flow-n--item.k-rental{border-color:#fb923c;}
        .flow-n--item.k-property{border-color:#fbbf24;}
        .flow-n--item.overdue{border-color:#ef4444;background:color-mix(in srgb,#ef4444 8%,var(--card));}
        .flow-overdue-tag{color:#ef4444;font-weight:800;font-size:8.5px;text-transform:uppercase;letter-spacing:.02em;flex-shrink:0;}
        .flow-n--more{border-radius:10px;border:1.5px dashed var(--border);color:var(--muted);font-size:10px;font-style:italic;}
        a.flow-n{text-decoration:none;color:inherit;cursor:pointer;transition:transform .12s ease,box-shadow .12s ease,filter .12s ease;}
        a.flow-n:hover{filter:brightness(1.08);transform:translateY(-1px) scale(1.035);box-shadow:0 8px 18px rgba(0,0,0,.2);z-index:5;}
        a.flow-n--item:hover,a.flow-n--leaf:hover{border-color:var(--primary);}

        /* ── Zoom controls (mirror the Electron chart's pane controls) ── */
        .flow-viewport{position:relative;}
        .flow-canvas-scaler{transform-origin:0 0;}
        .flow-controls{position:absolute;left:10px;bottom:10px;z-index:20;display:flex;flex-direction:column;background:var(--card);border:1px solid var(--border);border-radius:10px;overflow:hidden;box-shadow:0 6px 18px rgba(0,0,0,.16);}
        .flow-ctrl-btn{width:34px;height:34px;display:flex;align-items:center;justify-content:center;border:none;border-bottom:1px solid var(--border);background:transparent;color:var(--text);cursor:pointer;font-size:12.5px;}
        .flow-ctrl-btn:last-child{border-bottom:none;}
        .flow-ctrl-btn:hover{background:color-mix(in srgb,var(--primary) 10%,transparent);color:var(--primary);}
    </style>

    @php
        $iconColorClass = [
            'blue' => 'hog-icon-blue', 'amber' => 'hog-icon-amber', 'rose' => 'hog-icon-rose',
            'purple' => 'hog-icon-purple', 'teal' => 'hog-icon-teal', 'indigo' => 'hog-icon-indigo', 'green' => 'hog-icon-green',
        ];
    @endphp

    <div class="home-topbar">
        <span class="home-greeting">{{ now()->hour < 12 ? 'Good morning' : (now()->hour < 18 ? 'Good afternoon' : 'Good evening') }}</span>
        <span class="home-topbar-sep">&middot;</span>
        <span class="home-date">{{ now()->format('l, F j, Y') }}</span>
        <div class="home-kpi-pills">
            <div class="kpi-pill"><i class="fa fa-cart-shopping"></i><strong>{{ $kpis['sales'] }}</strong><span>sales</span></div>
            <div class="kpi-pill"><i class="fa fa-dollar-sign"></i><strong>{{ number_format($kpis['revenue'], 2) }}</strong><span>revenue</span></div>
            <div class="kpi-pill"><i class="fa fa-boxes-stacked"></i><strong>{{ $kpis['products'] }}</strong><span>products</span></div>
            <div class="kpi-pill"><i class="fa fa-users"></i><strong>{{ $kpis['customers'] }}</strong><span>customers</span></div>
        </div>
    </div>

    <div class="home-subnav">
        <button type="button" class="home-tab-btn active" data-home-view="overview"><i class="fa fa-compass"></i> Overview</button>
        <button type="button" class="home-tab-btn" data-home-view="quicksetup"><i class="fa fa-layer-group"></i> Quick Setup</button>
        <button type="button" class="home-tab-btn" data-home-view="flow"><i class="fa fa-diagram-project"></i> Business Flow</button>
        <button type="button" class="home-tab-btn" data-home-view="today"><i class="fa fa-sun"></i> Today</button>
        <button type="button" class="home-tab-btn" data-home-view="activity"><i class="fa fa-clock-rotate-left"></i> Recent Activity</button>
        <button type="button" class="home-tab-btn" data-home-view="analytics"><i class="fa fa-chart-line"></i> Analytics</button>
        <button type="button" class="home-tab-btn" data-home-view="expenses"><i class="fa fa-file-invoice-dollar"></i> Expenses</button>
        <button type="button" class="home-tab-btn" data-home-view="profit"><i class="fa fa-sack-dollar"></i> Profit</button>
        <button type="button" class="home-tab-btn" data-home-view="payroll"><i class="fa fa-user-tie"></i> Payroll</button>
        <button type="button" class="home-tab-btn" data-home-view="orders"><i class="fa fa-receipt"></i> Orders</button>
        <button type="button" class="home-tab-btn" data-home-view="crm"><i class="fa fa-handshake"></i> CRM</button>
    </div>

    <div class="home-body">
        <div class="home-main">

            {{-- ── Overview ── --}}
            <div id="home-view-overview" class="home-view active">
                <div class="hog-hero">
                    <div class="hog-hero-icon"><i class="fa fa-compass"></i></div>
                    <div>
                        <div class="hog-hero-title">Welcome to Zeebroo</div>
                        <div class="hog-hero-sub">Your all-in-one system for sales, inventory, finance, HR and services — everything your business needs in one place.</div>
                    </div>
                </div>

                @foreach($overview as $section)
                    @if($section['key'] === null || $featureOn($section['key']))
                        <div class="hog-section-block">
                            <div class="hog-section-head">
                                <div class="hog-section-icon {{ $iconColorClass[$section['color']] ?? 'hog-icon-blue' }}"><i class="fa {{ $section['icon'] }}"></i></div>
                                <div>
                                    <div class="hog-section-title">{{ $section['title'] }}</div>
                                    <div class="hog-section-desc">{{ $section['desc'] }}</div>
                                </div>
                            </div>
                            <div class="hog-grid">
                                @foreach($section['cards'] as $card)
                                    @php
                                        $isHomeSelf = $card['route'] === 'home.index';
                                        $href = $isHomeSelf ? '#' : (Route::has($card['route']) ? route($card['route']) : '#');
                                    @endphp
                                    <a href="{{ $href }}" @if($isHomeSelf) data-home-jump="{{ collect(['Today\'s Summary'=>'today','Recent Activity'=>'activity','Profit Report'=>'profit','Analytics'=>'analytics'])[$card['label']] ?? 'overview' }}" @endif class="hog-card">
                                        <div class="hog-card-top">
                                            <div class="hog-card-icon {{ $iconColorClass[$section['color']] ?? 'hog-icon-blue' }}"><i class="fa {{ $card['icon'] }}"></i></div>
                                            @if(isset($card['stat']))
                                                <span class="hog-card-stat">{{ $card['stat'] }}</span>
                                            @endif
                                        </div>
                                        <div class="hog-card-name">{{ $card['label'] }}</div>
                                        <div class="hog-card-desc">{{ $card['desc'] }}</div>
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endif
                @endforeach
            </div>

            {{-- ── Business Flow ── --}}
            <div id="home-view-flow" class="home-view">
                <div class="hog-section-head">
                    <div class="hog-section-icon hog-icon-green"><i class="fa fa-diagram-project"></i></div>
                    <div><div class="hog-section-title">Business Flow</div><div class="hog-section-desc">How money moves through {{ $navBusiness->name }} this month</div></div>
                </div>

                <div class="flow-viewport">
                    <div class="flow-canvas-wrap" id="flow-wrap">
                        <div class="flow-canvas-scaler" id="flow-scaler">
                            <div class="flow-canvas" id="flow-canvas" data-base-w="{{ $flowChart['width'] }}" data-base-h="{{ $flowChart['height'] }}" style="width:{{ $flowChart['width'] }}px;height:{{ $flowChart['height'] }}px;">
                                <svg class="flow-svg" width="{{ $flowChart['width'] }}" height="{{ $flowChart['height'] }}">
                                    <defs>
                                        @foreach($flowChart['palette'] as $key => $hex)
                                            <marker id="flow-arrow-{{ $key }}" markerWidth="9" markerHeight="7" refX="8" refY="3.5" orient="auto">
                                                <polygon points="0 0, 9 3.5, 0 7" fill="{{ $hex }}" />
                                            </marker>
                                        @endforeach
                                    </defs>
                                    @foreach($flowChart['edges'] as $edge)
                                        <path d="{{ $edge['d'] }}" fill="none" stroke="{{ $edge['color'] }}"
                                              stroke-width="{{ $edge['dashed'] ? 1.6 : 2 }}"
                                              @if($edge['dashed']) stroke-dasharray="5 4" @endif
                                              opacity="{{ $edge['dashed'] ? 0.85 : 0.9 }}"
                                              marker-end="url(#flow-arrow-{{ $edge['key'] }})" />
                                    @endforeach
                                </svg>

                                @foreach($flowChart['nodes'] as $node)
                                    @php
                                        $style = "left:{$node['x']}px;top:{$node['y']}px;width:{$node['w']}px;height:{$node['h']}px;";
                                        $tag = !empty($node['href']) ? 'a' : 'div';
                                        $hrefAttr = !empty($node['href']) ? 'href="'.e($node['href']).'"' : '';
                                    @endphp

                                    @if($node['kind'] === 'root')
                                        <{{ $tag }} {!! $hrefAttr !!} class="flow-n flow-n--root" style="{{ $style }}"><i class="fa fa-building"></i> {{ $node['label'] }}</{{ $tag }}>

                                    @elseif(str_starts_with($node['kind'], 'hub-'))
                                        @php
                                            $hubMeta = [
                                                'hub-expense' => ['k-expense', 'fa-arrow-trend-down'],
                                                'hub-income'  => ['k-income', 'fa-arrow-trend-up'],
                                                'hub-bills'   => ['k-bills', 'fa-file-invoice-dollar'],
                                                'hub-loans'   => ['k-loans', 'fa-hand-holding-dollar'],
                                                'hub-rentals' => ['k-rentals', 'fa-house'],
                                                'hub-assets'  => ['k-assets', 'fa-coins'],
                                            ][$node['kind']];
                                        @endphp
                                        <{{ $tag }} {!! $hrefAttr !!} class="flow-n flow-n--hub {{ $hubMeta[0] }}" style="{{ $style }}">
                                            <i class="fa {{ $hubMeta[1] }}" style="font-size:10px;"></i> {{ $node['label'] }}
                                            @if(!empty($node['badge']))<span class="flow-badge">{{ $node['badge'] }}</span>@endif
                                        </{{ $tag }}>

                                    @elseif($node['kind'] === 'leaf-decor' || $node['kind'] === 'leaf-income')
                                        <{{ $tag }} {!! $hrefAttr !!} class="flow-n flow-n--leaf {{ $node['kind'] === 'leaf-decor' ? 'k-decor' : 'k-income' }}" style="{{ $style }}">{{ $node['label'] }}</{{ $tag }}>

                                    @elseif($node['kind'] === 'item-more')
                                        <{{ $tag }} {!! $hrefAttr !!} class="flow-n flow-n--more" style="{{ $style }}">{{ $node['label'] }}</{{ $tag }}>

                                    @elseif($node['kind'] === 'item-bill')
                                        <{{ $tag }} {!! $hrefAttr !!} class="flow-n flow-n--item k-bill {{ !empty($node['overdue']) ? 'overdue' : '' }}" style="{{ $style }}">
                                            <div class="fi-top">
                                                <span class="fi-name">{{ $node['name'] }}</span>
                                                @if(!empty($node['overdue']))<span class="flow-overdue-tag">Overdue</span>@endif
                                            </div>
                                            <div class="fi-meta">{{ $node['cadence'] }} @if($node['amount'] !== null) &middot; {{ $currency }} {{ number_format($node['amount'], 2) }} @else &middot; Variable @endif</div>
                                        </{{ $tag }}>

                                    @elseif($node['kind'] === 'item-loan')
                                        <{{ $tag }} {!! $hrefAttr !!} class="flow-n flow-n--item k-loan" style="{{ $style }}">
                                            <div class="fi-top"><span class="fi-name">{{ $node['name'] }}</span></div>
                                            <div class="fi-meta">{{ $currency }} {{ number_format($node['monthly'], 2) }} / mo &middot; {{ $node['cadence'] }}</div>
                                        </{{ $tag }}>

                                    @elseif($node['kind'] === 'item-rental')
                                        <{{ $tag }} {!! $hrefAttr !!} class="flow-n flow-n--item k-rental {{ !empty($node['overdue']) ? 'overdue' : '' }}" style="{{ $style }}">
                                            <div class="fi-top">
                                                <span class="fi-name">{{ $node['name'] }}</span>
                                                @if(!empty($node['overdue']))<span class="flow-overdue-tag">Overdue</span>@endif
                                            </div>
                                            <div class="fi-meta">{{ $currency }} {{ number_format($node['monthly'], 2) }} / mo &middot; {{ $node['cadence'] }}</div>
                                        </{{ $tag }}>

                                    @elseif($node['kind'] === 'item-property')
                                        <{{ $tag }} {!! $hrefAttr !!} class="flow-n flow-n--item k-property {{ (!empty($node['expired']) || !empty($node['expiring_soon'])) ? 'overdue' : '' }}" style="{{ $style }}">
                                            <div class="fi-top">
                                                <span class="fi-name">{{ $node['name'] }}</span>
                                                @if(!empty($node['expired']))<span class="flow-overdue-tag">Expired</span>@elseif(!empty($node['expiring_soon']))<span class="flow-overdue-tag">Soon</span>@endif
                                            </div>
                                            <div class="fi-meta">{{ $node['type'] }} &middot; {{ $currency }} {{ number_format($node['cost'], 2) }}</div>
                                        </{{ $tag }}>
                                    @endif
                                @endforeach
                            </div>
                        </div>
                    </div>

                    <div class="flow-controls">
                        <button type="button" class="flow-ctrl-btn" data-flow-zoom="in" title="Zoom in"><i class="fa fa-plus"></i></button>
                        <button type="button" class="flow-ctrl-btn" data-flow-zoom="out" title="Zoom out"><i class="fa fa-minus"></i></button>
                        <button type="button" class="flow-ctrl-btn" data-flow-zoom="fit" title="Fit to screen"><i class="fa fa-expand"></i></button>
                    </div>
                </div>

                @unless($featureOn('bill_management'))
                    <p class="home-empty" style="margin-top:8px;">Bills, loans, rentals and assets are hidden because the Bill Management feature is off for this business.</p>
                @endunless

                <div class="hog-grid">
                    <div class="home-stat-card"><div class="v">{{ $currency }} {{ number_format($flow['income']['pos_sales_monthly'], 2) }}</div><div class="l">Income — POS sales (this month)</div></div>
                    <div class="home-stat-card"><div class="v">{{ $currency }} {{ number_format($flow['expense']['bills_monthly'], 2) }}</div><div class="l">Expense — Bills (monthly)</div></div>
                    <div class="home-stat-card"><div class="v">{{ $currency }} {{ number_format($flow['expense']['loans_monthly'], 2) }}</div><div class="l">Expense — Loans (monthly)</div></div>
                    <div class="home-stat-card"><div class="v">{{ $currency }} {{ number_format($flow['expense']['rentals_monthly'], 2) }}</div><div class="l">Expense — Rentals (monthly)</div></div>
                    <div class="home-stat-card"><div class="v">{{ $currency }} {{ number_format($flow['expense']['total_monthly'], 2) }}</div><div class="l">Total monthly expenses</div></div>
                </div>
                <div class="home-panel-foot">
                    @if(Route::has('account.finance.index'))
                        <a href="{{ route('account.finance.index') }}" class="home-linkbtn">Open full Finance view <i class="fa fa-arrow-right"></i></a>
                    @endif
                </div>
            </div>

            {{-- ── Today ── --}}
            <div id="home-view-today" class="home-view">
                <div class="hog-section-head">
                    <div class="hog-section-icon hog-icon-blue"><i class="fa fa-sun"></i></div>
                    <div><div class="hog-section-title">Today's Summary</div><div class="hog-section-desc">{{ now()->format('l, M j') }}</div></div>
                </div>
                <div class="hog-grid">
                    <div class="home-stat-card"><div class="v">{{ $today['sales']['count'] }}</div><div class="l">Sales</div></div>
                    <div class="home-stat-card"><div class="v">{{ $currency }} {{ number_format($today['sales']['revenue'], 2) }}</div><div class="l">Revenue</div></div>
                    <div class="home-stat-card"><div class="v">{{ $today['sales']['items_sold'] }}</div><div class="l">Items sold</div></div>
                    @foreach($today['sales']['by_method'] as $method => $m)
                        <div class="home-stat-card"><div class="v">{{ $currency }} {{ number_format($m['total'], 2) }}</div><div class="l">{{ ucfirst($method) }} ({{ $m['count'] }})</div></div>
                    @endforeach
                </div>
                <div>
                    <div class="hog-section-title" style="margin-bottom:8px;">Top products today</div>
                    @if(count($today['top_products']))
                        <table class="home-mini-table">
                            <thead><tr><th>Product</th><th>Qty</th><th>Revenue</th></tr></thead>
                            <tbody>
                            @foreach($today['top_products'] as $p)
                                <tr><td>{{ $p['name'] }}</td><td>{{ $p['qty'] }}</td><td>{{ $currency }} {{ number_format($p['revenue'], 2) }}</td></tr>
                            @endforeach
                            </tbody>
                        </table>
                    @else
                        <div class="home-empty">No sales yet today.</div>
                    @endif
                </div>
            </div>

            {{-- ── Recent Activity ── --}}
            <div id="home-view-activity" class="home-view">
                <div class="hog-section-head">
                    <div class="hog-section-icon hog-icon-green"><i class="fa fa-clock-rotate-left"></i></div>
                    <div><div class="hog-section-title">Recent Activity</div><div class="hog-section-desc">Latest transactions and changes across the business</div></div>
                </div>
                @if(count($activity))
                    <table class="home-mini-table">
                        <tbody>
                        @foreach($activity as $item)
                            <tr>
                                <td style="width:26px;"><i class="fa {{ $item['icon'] }}" style="color:var(--muted);"></i></td>
                                <td>{{ $item['label'] }}</td>
                                <td style="color:var(--muted);white-space:nowrap;">{{ optional($item['timestamp'])->diffForHumans() }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                @else
                    <div class="home-empty">No recent activity yet.</div>
                @endif
            </div>

            {{-- ── Analytics ── --}}
            <div id="home-view-analytics" class="home-view">
                <div class="hog-section-head">
                    <div class="hog-section-icon hog-icon-green"><i class="fa fa-chart-line"></i></div>
                    <div><div class="hog-section-title">Analytics</div><div class="hog-section-desc">Daily revenue — last {{ $analytics['period'] }} days</div></div>
                </div>
                @include('crm::partials.line-chart', [
                    'canvasId' => 'home-analytics-chart',
                    'chartLabels' => $analytics['labels'],
                    'chartDatasets' => [[
                        'label' => 'Revenue',
                        'data' => $analytics['revenue'],
                        'borderColor' => '#7c3aed',
                        'backgroundColor' => 'rgba(124,58,237,.14)',
                        'tension' => 0.35,
                        'fill' => true,
                        'pointRadius' => 0,
                    ]],
                ])
            </div>

            {{-- ── Expenses ── --}}
            <div id="home-view-expenses" class="home-view">
                <div class="hog-section-head">
                    <div class="hog-section-icon hog-icon-rose"><i class="fa fa-file-invoice-dollar"></i></div>
                    <div><div class="hog-section-title">Expenses</div><div class="hog-section-desc">Bills, loans and rentals</div></div>
                </div>
                <div class="hog-grid">
                    <div class="home-stat-card">
                        <div class="v">{{ $expenses['bills']['count'] }}</div>
                        <div class="l">Bills @if($expenses['bills']['overdue']) &middot; <span style="color:#e11d48;">{{ $expenses['bills']['overdue'] }} overdue</span> @endif</div>
                        <div style="margin-top:6px;font-size:12px;">{{ $currency }} {{ number_format($expenses['bills']['monthly'], 2) }} / mo</div>
                        @if(Route::has('account.bills.index'))<a href="{{ route('account.bills.index') }}" class="home-linkbtn" style="margin-top:6px;">View all</a>@endif
                    </div>
                    <div class="home-stat-card">
                        <div class="v">{{ $expenses['loans']['count'] }}</div>
                        <div class="l">Loans</div>
                        <div style="margin-top:6px;font-size:12px;">{{ $currency }} {{ number_format($expenses['loans']['monthly'], 2) }} / mo</div>
                        @if(Route::has('account.loans.index'))<a href="{{ route('account.loans.index') }}" class="home-linkbtn" style="margin-top:6px;">View all</a>@endif
                    </div>
                    <div class="home-stat-card">
                        <div class="v">{{ $expenses['rentals']['count'] }}</div>
                        <div class="l">Rentals @if($expenses['rentals']['overdue']) &middot; <span style="color:#e11d48;">{{ $expenses['rentals']['overdue'] }} overdue</span> @endif</div>
                        <div style="margin-top:6px;font-size:12px;">{{ $currency }} {{ number_format($expenses['rentals']['monthly'], 2) }} / mo</div>
                        @if(Route::has('account.rentals.index'))<a href="{{ route('account.rentals.index') }}" class="home-linkbtn" style="margin-top:6px;">View all</a>@endif
                    </div>
                </div>
            </div>

            {{-- ── Profit ── --}}
            <div id="home-view-profit" class="home-view">
                <div class="hog-section-head">
                    <div class="hog-section-icon hog-icon-rose"><i class="fa fa-sack-dollar"></i></div>
                    <div><div class="hog-section-title">Profit</div><div class="hog-section-desc">This month, {{ now()->format('F Y') }}</div></div>
                </div>
                <div class="hog-grid">
                    <div class="home-stat-card"><div class="v">{{ $currency }} {{ number_format($profit['revenue'], 2) }}</div><div class="l">Revenue</div></div>
                    <div class="home-stat-card"><div class="v">{{ $currency }} {{ number_format($profit['cogs'], 2) }}</div><div class="l">Cost of goods sold</div></div>
                    <div class="home-stat-card"><div class="v">{{ $currency }} {{ number_format($profit['gross_profit'], 2) }}</div><div class="l">Gross profit</div></div>
                    <div class="home-stat-card"><div class="v">{{ $currency }} {{ number_format($profit['expenses'], 2) }}</div><div class="l">Monthly expenses</div></div>
                    <div class="home-stat-card"><div class="v" style="color:{{ $profit['net_profit'] >= 0 ? '#16a34a' : '#e11d48' }};">{{ $currency }} {{ number_format($profit['net_profit'], 2) }}</div><div class="l">Net profit</div></div>
                </div>
            </div>

            {{-- ── Payroll ── --}}
            <div id="home-view-payroll" class="home-view">
                <div class="hog-section-head">
                    <div class="hog-section-icon hog-icon-purple"><i class="fa fa-user-tie"></i></div>
                    <div><div class="hog-section-title">Payroll</div><div class="hog-section-desc">Staff and the latest payroll cycle</div></div>
                </div>
                <div class="hog-grid">
                    <div class="home-stat-card"><div class="v">{{ $payroll['department_count'] ?? 0 }}</div><div class="l">Departments</div></div>
                    <div class="home-stat-card"><div class="v">{{ $payroll['employee_count'] ?? 0 }}</div><div class="l">Employees</div></div>
                    @if(!empty($payroll['latest_payroll_run']))
                        <div class="home-stat-card"><div class="v">{{ $currency }} {{ number_format($payroll['latest_payroll_run']['total_net'], 2) }}</div><div class="l">Latest cycle net pay ({{ $payroll['latest_payroll_run']['name'] }})</div></div>
                    @endif
                </div>
                <div class="home-panel-foot">
                    @if(Route::has('hr.payroll.index'))
                        <a href="{{ route('hr.payroll.index') }}" class="home-linkbtn">Open Payroll <i class="fa fa-arrow-right"></i></a>
                    @endif
                </div>
            </div>

            {{-- ── Orders ── --}}
            <div id="home-view-orders" class="home-view">
                <div class="hog-section-head">
                    <div class="hog-section-icon hog-icon-blue"><i class="fa fa-receipt"></i></div>
                    <div><div class="hog-section-title">Orders</div><div class="hog-section-desc">Recent sales and purchase orders</div></div>
                </div>
                <div>
                    <div class="hog-section-title" style="margin-bottom:8px;">Recent sales</div>
                    @if($orders['sales']->count())
                        <table class="home-mini-table">
                            <thead><tr><th>Sale #</th><th>Total</th><th>Status</th><th>Date</th></tr></thead>
                            <tbody>
                            @foreach($orders['sales'] as $s)
                                <tr><td>{{ $s->sale_number }}</td><td>{{ $currency }} {{ number_format((float) $s->total, 2) }}</td><td>{{ ucfirst($s->status) }}</td><td>{{ optional($s->sold_at)->format('M j, Y') }}</td></tr>
                            @endforeach
                            </tbody>
                        </table>
                        @if(Route::has('pos.sales.index'))<a href="{{ route('pos.sales.index') }}" class="home-linkbtn" style="margin-top:8px;">View all sales</a>@endif
                    @else
                        <div class="home-empty">No sales yet.</div>
                    @endif
                </div>
                <div>
                    <div class="hog-section-title" style="margin-bottom:8px;">Recent purchase orders</div>
                    @if($orders['purchases']->count())
                        <table class="home-mini-table">
                            <thead><tr><th>PO #</th><th>Supplier</th><th>Total</th><th>Status</th></tr></thead>
                            <tbody>
                            @foreach($orders['purchases'] as $p)
                                <tr><td>{{ $p->po_number }}</td><td>{{ $p->supplier->name ?? '—' }}</td><td>{{ $currency }} {{ number_format((float) $p->total, 2) }}</td><td>{{ ucfirst(str_replace('_', ' ', $p->status)) }}</td></tr>
                            @endforeach
                            </tbody>
                        </table>
                        @if(Route::has('purchase.index'))<a href="{{ route('purchase.index') }}" class="home-linkbtn" style="margin-top:8px;">View all purchase orders</a>@endif
                    @else
                        <div class="home-empty">No purchase orders yet.</div>
                    @endif
                </div>
            </div>

            {{-- ── CRM ── --}}
            <div id="home-view-crm" class="home-view">
                <div class="hog-section-head">
                    <div class="hog-section-icon hog-icon-indigo"><i class="fa fa-handshake"></i></div>
                    <div><div class="hog-section-title">CRM</div><div class="hog-section-desc">Pipelines, leads, contacts and tasks</div></div>
                </div>
                <div class="hog-grid">
                    <div class="home-stat-card"><div class="v">{{ $crm['projects_count'] }}</div><div class="l">Active pipelines</div></div>
                    <div class="home-stat-card"><div class="v">{{ $crm['open_leads'] }}</div><div class="l">Open leads</div></div>
                    <div class="home-stat-card"><div class="v">{{ $crm['open_tasks'] }}</div><div class="l">Open tasks</div></div>
                    <div class="home-stat-card"><div class="v" style="color:{{ $crm['overdue_tasks'] ? '#e11d48' : 'inherit' }};">{{ $crm['overdue_tasks'] }}</div><div class="l">Overdue tasks</div></div>
                </div>
                <div>
                    <div class="hog-section-title" style="margin-bottom:8px;">Recent contacts</div>
                    @if($crm['recent_contacts']->count())
                        <table class="home-mini-table">
                            <tbody>
                            @foreach($crm['recent_contacts'] as $c)
                                <tr><td>{{ $c->name }}</td><td style="color:var(--muted);">{{ $c->created_at->diffForHumans() }}</td></tr>
                            @endforeach
                            </tbody>
                        </table>
                    @else
                        <div class="home-empty">No contacts yet.</div>
                    @endif
                    @if(Route::has('crm.projects.index'))<a href="{{ route('crm.projects.index') }}" class="home-linkbtn" style="margin-top:8px;">Open CRM</a>@endif
                </div>
            </div>

            {{-- ── Quick Setup ── --}}
            <div id="home-view-quicksetup" class="home-view">
                <div id="overview-add-panel-wrap" style="display:none;justify-content:flex-end;align-items:center;margin-bottom:8px;">
                    <button type="button" id="overview-add-panel-btn" class="linkbtn" style="padding:7px 11px;font-size:12px;border-radius:8px;">
                        <i class="fa fa-plus" style="margin-right:6px;"></i>Add panel
                    </button>
                </div>
                <div id="overview-panels-stack" style="display:grid;gap:14px;">
                <div class="card overview-panel-card" data-panel-id="expense" style="max-width:100%;position:relative;">
                    <span class="overview-panel-handle" title="Drag panel"><i class="fa fa-grip-lines" aria-hidden="true"></i></span>
                    <h2 class="overview-panel-title" data-panel-title="expense" style="margin:0 0 8px;">Do you want manage your business expenses?</h2>
                    <p class="muted overview-panel-subtitle" data-panel-subtitle="expense" style="margin:0 0 14px;">Choose expense categories to start tracking your business spending professionally.</p>
                    <div id="overview-expense-grid" class="overview-panel-grid" data-panel-key="expense" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px;">
                        @if($loanOverviewTooltip && ($loanOverviewTooltip['hasLoans'] ?? false))
                        <style>
                            #dash-loan-summary-pop{position:fixed;z-index:220;opacity:0;visibility:hidden;width:min(340px,calc(100vw - 20px));max-height:70vh;overflow:auto;pointer-events:none;
                                transition:opacity .14s ease,visibility .14s ease;
                                padding:14px 16px;border-radius:14px;border:1px solid var(--border);background:color-mix(in srgb,var(--card) 98%,transparent);
                                box-shadow:0 20px 50px rgba(0,0,0,.38);backdrop-filter:blur(8px);font-size:12px;line-height:1.45;}
                            #dash-loan-summary-pop.dash-loan-summary-pop--on{opacity:1;visibility:visible;}
                            #dash-loan-summary-pop .dls-title{font-weight:800;font-size:13px;margin:0 0 6px;letter-spacing:-.02em;}
                            #dash-loan-summary-pop .dls-sub{color:var(--muted);margin:0 0 12px;font-size:11px;}
                            #dash-loan-summary-pop .dls-loan{border-top:1px solid color-mix(in srgb,var(--border) 80%,transparent);padding:10px 0 10px;margin:0;}
                            #dash-loan-summary-pop .dls-loan:first-of-type{border-top:0;padding-top:0;}
                            #dash-loan-summary-pop .dls-loan-name{font-weight:700;font-size:13px;margin:0 0 2px;}
                            #dash-loan-summary-pop .dls-row{display:flex;justify-content:space-between;gap:10px;margin-top:4px;color:var(--muted);flex-wrap:wrap;}
                            #dash-loan-summary-pop .dls-strong{color:var(--text);font-weight:700;}
                            #dash-loan-summary-pop .dls-foot{margin-top:12px;padding-top:10px;border-top:1px solid var(--border);font-weight:800;font-size:13px;display:flex;justify-content:space-between;gap:8px;}
                            #dash-loan-summary-pop .dls-hint{font-size:10px;color:var(--muted);margin-top:10px;line-height:1.4;}
                            #dash-loan-summary-trigger{outline:none;border-radius:12px;}
                        </style>
                        @endif
                        @if($loanOverviewTooltip && ($loanOverviewTooltip['hasLoans'] ?? false))
                        <span id="dash-loan-summary-trigger" class="overview-tile-item" data-tile-id="expense-loan" style="display:block;margin:0;padding:0;">
                        @endif
                        <a class="{{ ($loanOverviewTooltip && ($loanOverviewTooltip['hasLoans'] ?? false)) ? '' : 'overview-tile-item' }}" data-tile-id="{{ ($loanOverviewTooltip && ($loanOverviewTooltip['hasLoans'] ?? false)) ? '' : 'expense-loan' }}" href="{{ route('account.loans.index') }}" style="border:1px solid var(--border);border-radius:12px;padding:12px;text-decoration:none;color:inherit;display:block;transition:border-color .2s ease;"
                           onmouseover="this.style.borderColor='var(--primary)'" onmouseout="this.style.borderColor='var(--border)'">
                            <div style="font-weight:700;"><i class="fa fa-hand-holding-dollar" style="margin-right:6px;"></i>Loan</div>
                            <div class="muted" style="font-size:12px;margin-top:4px;">Track repayments and interest payments.</div>
                        </a>
                        @if($loanOverviewTooltip && ($loanOverviewTooltip['hasLoans'] ?? false))
                        </span>
                        @endif
                        <a class="overview-tile-item" data-tile-id="expense-rental" href="{{ route('account.rentals.index') }}" style="border:1px solid var(--border);border-radius:12px;padding:12px;text-decoration:none;color:inherit;display:block;transition:border-color .2s ease;"
                           onmouseover="this.style.borderColor='var(--primary)'" onmouseout="this.style.borderColor='var(--border)'">
                            <div style="font-weight:700;"><i class="fa fa-house" style="margin-right:6px;"></i>Rentenal</div>
                            <div class="muted" style="font-size:12px;margin-top:4px;">Manage office/shop monthly rental costs.</div>
                        </a>
                        <a class="overview-tile-item" data-tile-id="expense-property" href="{{ route('account.properties.index') }}" style="border:1px solid var(--border);border-radius:12px;padding:12px;text-decoration:none;color:inherit;display:block;transition:border-color .2s ease;"
                           onmouseover="this.style.borderColor='var(--primary)'" onmouseout="this.style.borderColor='var(--border)'">
                            <div style="font-weight:700;"><i class="fa fa-building" style="margin-right:6px;"></i>Property</div>
                            <div class="muted" style="font-size:12px;margin-top:4px;">Track property and lease-related expenses.</div>
                        </a>
                        <a class="overview-tile-item" data-tile-id="expense-bills" href="{{ route('account.bills.index') }}" style="border:1px solid var(--border);border-radius:12px;padding:12px;text-decoration:none;color:inherit;display:block;transition:border-color .2s ease;"
                           onmouseover="this.style.borderColor='var(--primary)'" onmouseout="this.style.borderColor='var(--border)'">
                            <div style="font-weight:700;"><i class="fa fa-file-invoice-dollar" style="margin-right:6px;"></i>Bills</div>
                            <div class="muted" style="font-size:12px;margin-top:4px;">Record utility and service bill payments on a schedule.</div>
                        </a>
                        <a class="overview-tile-item" data-tile-id="expense-employee-salary" href="{{ route('hr.onboarding') }}" style="border:1px solid var(--border);border-radius:12px;padding:12px;text-decoration:none;color:inherit;display:block;transition:border-color .2s ease;"
                           onmouseover="this.style.borderColor='var(--primary)'" onmouseout="this.style.borderColor='var(--border)'">
                            <div style="font-weight:700;"><i class="fa fa-users-gear" style="margin-right:6px;"></i>Employee Salary</div>
                            <div class="muted" style="font-size:12px;margin-top:4px;">Start the payroll wizard or say you manage staff outside SociBiz.</div>
                        </a>
                        <a class="overview-tile-item" data-tile-id="expense-modification" href="{{ route('modification.index') }}" style="border:1px solid var(--border);border-radius:12px;padding:12px;text-decoration:none;color:inherit;display:block;transition:border-color .2s ease;"
                           onmouseover="this.style.borderColor='var(--primary)'" onmouseout="this.style.borderColor='var(--border)'">
                            <div style="font-weight:700;"><i class="fa fa-screwdriver-wrench" style="margin-right:6px;"></i>Modification</div>
                            <div class="muted" style="font-size:12px;margin-top:4px;">Capture renovation or improvement costs.</div>
                        </a>
                        <a class="overview-tile-item" data-tile-id="expense-purchases" href="{{ Route::has('purchase.index') ? route('purchase.index') : route('product.index') }}" style="border:1px solid var(--border);border-radius:12px;padding:12px;text-decoration:none;color:inherit;display:block;transition:border-color .2s ease;"
                           onmouseover="this.style.borderColor='var(--primary)'" onmouseout="this.style.borderColor='var(--border)'">
                            <div style="font-weight:700;"><i class="fa fa-file-invoice" style="margin-right:6px;"></i>Purchase orders</div>
                            <div class="muted" style="font-size:12px;margin-top:4px;">Create POs, place with suppliers, and receive stock.</div>
                        </a>
                        @if(Route::has('filemanager.index'))
                        <a class="overview-tile-item" data-tile-id="expense-files" href="{{ route('filemanager.index') }}" style="border:1px solid var(--border);border-radius:12px;padding:12px;text-decoration:none;color:inherit;display:block;transition:border-color .2s ease;"
                           onmouseover="this.style.borderColor='var(--primary)'" onmouseout="this.style.borderColor='var(--border)'">
                            <div style="font-weight:700;"><i class="fa fa-folder-open" style="margin-right:6px;"></i>Files</div>
                            <div class="muted" style="font-size:12px;margin-top:4px;">Upload and organize business documents.</div>
                        </a>
                        @endif
                        <div class="overview-tile-item" data-tile-id="expense-legal" style="border:1px solid var(--border);border-radius:12px;padding:12px;">
                            <div style="font-weight:700;"><i class="fa fa-scale-balanced" style="margin-right:6px;"></i>Legal</div>
                            <div class="muted" style="font-size:12px;margin-top:4px;">Manage legal and compliance-related fees.</div>
                        </div>
                        <div class="overview-tile-item" data-tile-id="expense-transport" style="border:1px solid var(--border);border-radius:12px;padding:12px;">
                            <div style="font-weight:700;"><i class="fa fa-truck" style="margin-right:6px;"></i>Transport</div>
                            <div class="muted" style="font-size:12px;margin-top:4px;">Record logistics and travel expenses.</div>
                        </div>
                        <div class="overview-tile-item" data-tile-id="expense-marketing" style="border:1px solid var(--border);border-radius:12px;padding:12px;">
                            <div style="font-weight:700;"><i class="fa fa-bullhorn" style="margin-right:6px;"></i>Marketing</div>
                            <div class="muted" style="font-size:12px;margin-top:4px;">Track campaign and marketing spend.</div>
                        </div>
                        <div class="overview-tile-item" data-tile-id="expense-promotions" style="border:1px solid var(--border);border-radius:12px;padding:12px;">
                            <div style="font-weight:700;"><i class="fa fa-gift" style="margin-right:6px;"></i>Promotions</div>
                            <div class="muted" style="font-size:12px;margin-top:4px;">Manage discounts and promo-related costs.</div>
                        </div>
                        <div class="overview-tile-item" data-tile-id="expense-other" style="border:1px solid var(--border);border-radius:12px;padding:12px;">
                            <div style="font-weight:700;"><i class="fa fa-layer-group" style="margin-right:6px;"></i>Other Expenses</div>
                            <div class="muted" style="font-size:12px;margin-top:4px;">Capture any uncategorized business expenses.</div>
                        </div>
                    </div>
                </div>
                <div class="card overview-panel-card" data-panel-id="income" style="max-width:100%;position:relative;">
                    <span class="overview-panel-handle" title="Drag panel"><i class="fa fa-grip-lines" aria-hidden="true"></i></span>
                    <h2 class="overview-panel-title" data-panel-title="income" style="margin:0 0 8px;">Hows your income?</h2>
                    <p class="muted overview-panel-subtitle" data-panel-subtitle="income" style="margin:0 0 14px;">Monitor your revenue performance and growth metrics in one place.</p>
                    <div id="overview-income-grid" class="overview-panel-grid" data-panel-key="income" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px;">
                        @if(Route::has('pos.register'))
                        <a class="overview-tile-item" data-tile-id="income-sales" href="{{ route('pos.register') }}" style="border:1px solid var(--border);border-radius:12px;padding:12px;text-decoration:none;color:inherit;display:block;transition:border-color .2s ease;"
                            onmouseover="this.style.borderColor='color-mix(in srgb,var(--primary) 45%,var(--border))'" onmouseout="this.style.borderColor='var(--border)'">
                            <div style="font-weight:700;"><i class="fa fa-chart-line" style="margin-right:6px;"></i>Sales</div>
                            <div class="muted" style="font-size:12px;margin-top:4px;">Open the online retail POS terminal and track sales.</div>
                        </a>
                        @else
                        <div class="overview-tile-item" data-tile-id="income-sales" style="border:1px solid var(--border);border-radius:12px;padding:12px;">
                            <div style="font-weight:700;"><i class="fa fa-chart-line" style="margin-right:6px;"></i>Sales</div>
                            <div class="muted" style="font-size:12px;margin-top:4px;">Track total sales trends and daily performance.</div>
                        </div>
                        @endif
                        <div class="overview-tile-item" data-tile-id="income-report" style="border:1px solid var(--border);border-radius:12px;padding:12px;">
                            <div style="font-weight:700;"><i class="fa fa-file-lines" style="margin-right:6px;"></i>Income Report</div>
                            <div class="muted" style="font-size:12px;margin-top:4px;">Review detailed income summaries by period.</div>
                        </div>
                        <div class="overview-tile-item" data-tile-id="income-customer-growth" style="border:1px solid var(--border);border-radius:12px;padding:12px;">
                            <div style="font-weight:700;"><i class="fa fa-user-plus" style="margin-right:6px;"></i>Customer Growth</div>
                            <div class="muted" style="font-size:12px;margin-top:4px;">Measure new customer acquisition over time.</div>
                        </div>
                        <div class="overview-tile-item" data-tile-id="income-credit-recovery" style="border:1px solid var(--border);border-radius:12px;padding:12px;">
                            <div style="font-weight:700;"><i class="fa fa-money-bill-wave" style="margin-right:6px;"></i>Credit Recovery</div>
                            <div class="muted" style="font-size:12px;margin-top:4px;">Follow outstanding credit collection progress.</div>
                        </div>
                        <div class="overview-tile-item" data-tile-id="income-lead-management" style="border:1px solid var(--border);border-radius:12px;padding:12px;">
                            <div style="font-weight:700;"><i class="fa fa-funnel-dollar" style="margin-right:6px;"></i>Lead Management</div>
                            <div class="muted" style="font-size:12px;margin-top:4px;">Track lead pipeline and conversion value.</div>
                        </div>
                    </div>
                </div>
                </div>
            </div>

        </div>

        {{-- ── Right sidebar ── --}}
        <div class="home-right-panel">
            <div class="hrp-section">
                <div class="hrp-section-title"><i class="fa fa-sun"></i> Today</div>
                <div class="hrp-stat-row">
                    <div class="hrp-stat"><div class="hrp-stat-val">{{ $rightPanel['today']['sales'] }}</div><div class="hrp-stat-lbl">Sales</div></div>
                    <div class="hrp-stat"><div class="hrp-stat-val hrp-green">{{ number_format($rightPanel['today']['revenue'], 0) }}</div><div class="hrp-stat-lbl">Revenue</div></div>
                    <div class="hrp-stat"><div class="hrp-stat-val hrp-amber">{{ $rightPanel['today']['items_sold'] }}</div><div class="hrp-stat-lbl">Items sold</div></div>
                </div>
            </div>

            <div class="hrp-section">
                <div class="hrp-section-title"><i class="fa fa-calendar-exclamation"></i> Upcoming Bills</div>
                @if(count($rightPanel['upcoming_bills']))
                    @foreach($rightPanel['upcoming_bills'] as $bill)
                        <div class="hrp-bill-row">
                            <span class="{{ $bill['overdue'] ? 'hrp-bill-overdue' : '' }}">{{ $bill['name'] }}</span>
                            <span class="{{ $bill['overdue'] ? 'hrp-bill-overdue' : '' }}" style="color:var(--muted);">{{ $bill['overdue'] ? 'Overdue' : $bill['cadence'] }}</span>
                        </div>
                    @endforeach
                @else
                    <div class="home-empty">No bills yet.</div>
                @endif
            </div>

            <div class="hrp-section">
                <div class="hrp-section-title"><i class="fa fa-bolt"></i> Quick Actions</div>
                <div class="hrp-actions">
                    @if(Route::has('pos.register'))<a href="{{ route('pos.register') }}" class="hrp-action-btn"><i class="fa fa-cart-plus"></i> New Sale</a>@endif
                    @if(Route::has('product.index'))<a href="{{ route('product.index') }}" class="hrp-action-btn"><i class="fa fa-plus"></i> Add Product</a>@endif
                    @if(Route::has('account.bills.index'))<a href="{{ route('account.bills.index') }}" class="hrp-action-btn"><i class="fa fa-file-invoice-dollar"></i> New Bill</a>@endif
                    @if(Route::has('purchase.index'))<a href="{{ route('purchase.index') }}" class="hrp-action-btn"><i class="fa fa-file-invoice"></i> Purchase Orders</a>@endif
                    @if(Route::has('product.barcodes.index'))<a href="{{ route('product.barcodes.index') }}" class="hrp-action-btn"><i class="fa fa-barcode"></i> Print Barcodes</a>@endif
                </div>
            </div>
        </div>
    </div>

    <script>
    (function () {
        var buttons = document.querySelectorAll('.home-tab-btn');
        var views = document.querySelectorAll('.home-view');

        function activate(name) {
            buttons.forEach(function (b) { b.classList.toggle('active', b.dataset.homeView === name); });
            views.forEach(function (v) { v.classList.toggle('active', v.id === 'home-view-' + name); });
            if (name === 'flow' && window.flowDiagramFit) { setTimeout(window.flowDiagramFit, 30); }
        }

        buttons.forEach(function (btn) {
            btn.addEventListener('click', function () { activate(btn.dataset.homeView); });
        });

        document.querySelectorAll('[data-home-jump]').forEach(function (el) {
            el.addEventListener('click', function (e) {
                e.preventDefault();
                activate(el.dataset.homeJump);
            });
        });
    })();

    (function () {
        var canvas = document.getElementById('flow-canvas');
        var scaler = document.getElementById('flow-scaler');
        var wrap = document.getElementById('flow-wrap');
        if (!canvas || !scaler || !wrap) return;

        var baseW = parseFloat(canvas.dataset.baseW, 10) || canvas.offsetWidth;
        var baseH = parseFloat(canvas.dataset.baseH, 10) || canvas.offsetHeight;
        var scale = 1;

        function apply() {
            canvas.style.transform = 'scale(' + scale + ')';
            scaler.style.width = (baseW * scale) + 'px';
            scaler.style.height = (baseH * scale) + 'px';
        }

        function fit() {
            var availW = wrap.clientWidth - 16;
            scale = availW > 0 ? Math.max(0.3, Math.min(1, availW / baseW)) : 1;
            apply();
            wrap.scrollLeft = 0;
            wrap.scrollTop = 0;
        }

        document.querySelectorAll('[data-flow-zoom]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var action = btn.dataset.flowZoom;
                if (action === 'in') { scale = Math.min(2, scale + 0.15); apply(); }
                else if (action === 'out') { scale = Math.max(0.3, scale - 0.15); apply(); }
                else { fit(); }
            });
        });

        window.flowDiagramFit = fit;
        window.addEventListener('resize', function () {
            var flowView = document.getElementById('home-view-flow');
            if (flowView && flowView.classList.contains('active')) fit();
        });

        // ── Click-and-drag panning (mirrors the Electron chart's draggable canvas) ──
        var dragging = false, startX = 0, startY = 0, startLeft = 0, startTop = 0;

        wrap.addEventListener('pointerdown', function (e) {
            if (e.target.closest('.flow-n') || e.target.closest('.flow-controls')) return;
            dragging = true;
            wrap.classList.add('flow-dragging');
            startX = e.clientX; startY = e.clientY;
            startLeft = wrap.scrollLeft; startTop = wrap.scrollTop;
            wrap.setPointerCapture(e.pointerId);
        });
        wrap.addEventListener('pointermove', function (e) {
            if (!dragging) return;
            wrap.scrollLeft = startLeft - (e.clientX - startX);
            wrap.scrollTop = startTop - (e.clientY - startY);
        });
        ['pointerup', 'pointercancel'].forEach(function (evt) {
            wrap.addEventListener(evt, function () {
                dragging = false;
                wrap.classList.remove('flow-dragging');
            });
        });
    })();
    </script>

@endif

@php
$wizFeatMetaForJs = array_values(array_map(function ($f) {
    return ['key' => $f['key'], 'label' => $f['label'], 'icon' => $f['icon']];
}, $wizFeatureItems));
@endphp
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>

<script>
// Step 5 storage selection — global so onclick attributes can reach it
var _wizStoragePendingType = 'online';

var _wizStorageContent = {
    online: {
        title:    'Data Storage Agreement',
        subtitle: 'SociBiz Online Storage - Terms & Conditions',
        body:     '<p>By choosing SociBiz Online Storage, you agree that your business data - including transactions, employee records, customer information, and reports - will be stored securely on SociBiz servers.</p><p><strong>What we store:</strong> Business profiles, financial transactions, payroll data, customer records, product catalogues, sales history, and operational reports.</p><p><strong>How we protect it:</strong> All data is encrypted at rest (AES-256) and in transit (TLS 1.3). Daily automated backups are retained for 30 days. Access is restricted to your authenticated team members only.</p><p><strong>Your rights:</strong> You may request a full export or deletion of your data at any time. We will never sell or share your data with third parties without your explicit consent.</p><p><strong>Uptime commitment:</strong> We target 99.9% monthly uptime. Scheduled maintenance windows are announced at least 48 hours in advance.</p>',
        label:    'I have read and agree to the Data Storage Terms &amp; Conditions',
    },
    self_hosted: {
        title:    'Self-Hosted Data Agreement',
        subtitle: 'SociBiz Self-Hosted - Data Responsibility Terms',
        body:     '<p>By choosing Self-Hosted Storage, you take full responsibility for the security, integrity, availability, and backup of all business data stored on your own server or private infrastructure.</p><p><strong>Your responsibilities:</strong> You must ensure your server is properly secured with firewall rules, authentication controls, and access restrictions. Regular backups and a disaster recovery plan are entirely your obligation.</p><p><strong>Data Vault connection:</strong> Enabling the Data Vault connects your SociBiz workspace to your self-hosted server using the API token you provide. All data transmitted between SociBiz and your vault is encrypted in transit (TLS 1.3).</p><p><strong>Software maintenance:</strong> You are responsible for keeping your server software, OS, and dependencies up to date to prevent security vulnerabilities.</p><p><strong>Liability:</strong> SociBiz is not liable for any data loss, breach, or service unavailability arising from your self-hosted configuration. Support is limited to configuration guidance; SociBiz cannot access or manage your infrastructure directly.</p>',
        label:    'I understand and accept responsibility for my self-hosted data',
    },
};

function selectWizStorage(type) {
    openWizStorageAgreementModal(type);
}

function openWizStorageAgreementModal(type) {
    _wizStoragePendingType = type || 'online';
    var content    = _wizStorageContent[_wizStoragePendingType] || _wizStorageContent.online;
    var modal      = document.getElementById('wizStorageAgreementModal');
    var titleEl    = document.getElementById('wizStorageAgreementTitle');
    var subEl      = document.getElementById('wizStorageAgreementSubtitle');
    var bodyEl     = document.getElementById('wizStorageAgreementBody');
    var checkLbl   = modal ? modal.querySelector('.wiz-agreement-check-lbl') : null;
    var check      = document.getElementById('wizStorageModalCheck');
    var confirmBtn = document.getElementById('wizStorageAgreementConfirmBtn');
    var errEl      = document.getElementById('wizStorageModalErr');
    if (!modal) return;
    if (titleEl)   titleEl.textContent  = content.title;
    if (subEl)     subEl.textContent    = content.subtitle;
    if (bodyEl)    bodyEl.innerHTML     = content.body;
    if (checkLbl)  checkLbl.innerHTML   = content.label;
    if (check)     check.checked        = false;
    if (confirmBtn) confirmBtn.disabled = true;
    if (errEl)     errEl.classList.remove('is-visible');
    modal.hidden = false;
    document.body.style.overflow = 'hidden';
}
(function () {
    const wizardForm = document.getElementById('businessWizardForm');
    if (!wizardForm) return;

    const steps = {
        1: document.getElementById('wizardStep1'),
        2: document.getElementById('wizardStep2'),
        3: document.getElementById('wizardStep3'),
        4: document.getElementById('wizardStep4'),
        5: document.getElementById('wizardStep5'),
        6: document.getElementById('wizardStep6'),
        7: document.getElementById('wizardStep7'),
    };
    const dots = {
        1: document.getElementById('wizDot1'),
        2: document.getElementById('wizDot2'),
        3: document.getElementById('wizDot3'),
        4: document.getElementById('wizDot4'),
        5: document.getElementById('wizDot5'),
        6: document.getElementById('wizDot6'),
        7: document.getElementById('wizDot7'),
    };
    const lbls = {
        1: document.getElementById('wizLbl1'),
        2: document.getElementById('wizLbl2'),
        3: document.getElementById('wizLbl3'),
        4: document.getElementById('wizLbl4'),
        5: document.getElementById('wizLbl5'),
        6: document.getElementById('wizLbl6'),
        7: document.getElementById('wizLbl7'),
    };
    const lines = {
        1: document.getElementById('wizStepLine1'),
        2: document.getElementById('wizStepLine2'),
        3: document.getElementById('wizStepLine3'),
        4: document.getElementById('wizStepLine4'),
        5: document.getElementById('wizStepLine5'),
        6: document.getElementById('wizStepLine6'),
    };
    const actionGroups = wizardForm.querySelectorAll('[data-wiz-actions]');

    // The bottom bar is position:fixed and its height changes (wrapping on mobile,
    // package summary appearing) — publish its real height so the panel can
    // reserve exactly that much space and nothing hides underneath it.
    const wizActionsBar = wizardForm.querySelector('.wiz-actions-row');
    if (wizActionsBar) {
        const syncWizActionsHeight = function () {
            document.documentElement.style.setProperty('--wiz-actions-h', wizActionsBar.offsetHeight + 'px');
        };
        syncWizActionsHeight();
        if (window.ResizeObserver) {
            new ResizeObserver(syncWizActionsHeight).observe(wizActionsBar);
        } else {
            window.addEventListener('resize', syncWizActionsHeight);
        }
    }
    let wizStorageAdvancePending = false;

    function setWizStep(num, goingBack) {
        Object.keys(steps).forEach(function (key) {
            const n = parseInt(key, 10);
            if (!steps[n]) return;
            if (n === num) {
                steps[n].style.display = 'block';
                steps[n].classList.remove('wiz-slide', 'wiz-slide-back');
                steps[n].classList.add(goingBack ? 'wiz-slide-back' : 'wiz-slide');
            } else {
                steps[n].style.display = 'none';
            }
            if (dots[n]) dots[n].className = 'wiz-step-dot' + (n === num ? ' wiz-step-dot--current' : (n < num ? ' wiz-step-dot--done' : ''));
            if (lbls[n]) lbls[n].classList.toggle('wiz-step-lbl--active', n === num);
        });
        Object.keys(lines).forEach(function (key) {
            const n = parseInt(key, 10);
            if (lines[n]) lines[n].classList.toggle('wiz-step-connector--done', n < num);
        });
        actionGroups.forEach(function (group) {
            group.style.display = parseInt(group.getAttribute('data-wiz-actions'), 10) === num ? 'flex' : 'none';
        });
        updateGuide(num);
    }

    // Guide character bubble
    const wizGuide           = document.getElementById('wizGuide');
    const wizGuideBubble     = document.getElementById('wizGuideBubble');
    const wizGuideBubbleText = document.getElementById('wizGuideBubbleText');
    const wizGuideBubbleStepLabel = document.getElementById('wizGuideBubbleStepLabel');
    const wizGuideCloseBtn   = document.getElementById('wizGuideClose');

    if (wizGuideCloseBtn && wizGuide) {
        wizGuideCloseBtn.addEventListener('click', function () {
            wizGuide.style.animation = 'wizGuideFadeOut .3s ease forwards';
            setTimeout(function () { wizGuide.classList.add('wiz-guide--hidden'); }, 300);
        });
    }
    const guideMessages = {
        1: { step: 'Step 1 of 7', text: 'Hi there! What do you call your business? Use the name your customers already know.' },
        2: { step: 'Step 2 of 7', text: 'Pick the category that best describes what you do - it helps me set up the right modules for you!' },
        3: { step: 'Step 3 of 7', text: 'Pick a package - its features unlock automatically on the next step.' },
        4: { step: 'Step 4 of 7', text: 'Here are the features included in your package. Required ones stay on - you can change plans any time later.' },
        5: { step: 'Step 5 of 7', text: 'Almost done! Tell me where you operate - single location or multiple branches?' },
        6: { step: 'Step 6 of 7', text: 'Choose how your data is stored - our secure cloud or your own server.' },
        7: { step: 'Step 7 of 7', text: 'Last step! Review your total and complete payment to activate your monthly subscription.' },
    };
    function updateGuide(num) {
        if (!wizGuideBubble || !wizGuideBubbleText) return;
        const msg = guideMessages[num];
        if (!msg) return;
        wizGuideBubbleText.textContent = msg.text;
        if (wizGuideBubbleStepLabel) wizGuideBubbleStepLabel.textContent = msg.step;
        wizGuideBubble.classList.remove('wiz-bubble-change');
        void wizGuideBubble.offsetWidth; // reflow to retrigger animation
        wizGuideBubble.classList.add('wiz-bubble-change');
    }

    function setGuideBubble(stepLabel, text) {
        if (!wizGuideBubble || wizGuide?.classList.contains('wiz-guide--hidden')) return;
        if (wizGuideBubbleStepLabel) wizGuideBubbleStepLabel.textContent = stepLabel;
        wizGuideBubbleText.textContent = text;
        wizGuideBubble.classList.remove('wiz-bubble-change');
        void wizGuideBubble.offsetWidth;
        wizGuideBubble.classList.add('wiz-bubble-change');
    }

    // Category card hover — show richer info in guide bubble
    document.querySelectorAll('.wiz-cat-card').forEach(function (card) {
        card.addEventListener('mouseenter', function () {
            const btn      = card.querySelector('.wiz-cat-btn-detail');
            if (!btn) return;
            const label    = btn.getAttribute('data-cat-label') || '';
            const users    = btn.getAttribute('data-cat-users') || '';
            const fullDesc = btn.getAttribute('data-cat-fulldesc') || '';
            const short    = fullDesc.length > 120 ? fullDesc.slice(0, 118) + '…' : fullDesc;
            setGuideBubble(label + ' · ' + users + ' businesses', short);
        });
        card.addEventListener('mouseleave', function () {
            const msg = guideMessages[2];
            if (msg) setGuideBubble(msg.step, msg.text);
        });
    });

    wizardForm.querySelectorAll('[data-wiz-next]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const target = parseInt(btn.getAttribute('data-wiz-next'), 10);
            if (target === 3) {
                const catInput = document.getElementById('wizard-company-category');
                if (catInput && !catInput.value) {
                    const firstCard = wizardForm.querySelector('.wiz-cat-card');
                    if (firstCard) firstCard.focus();
                    return;
                }
            }
            if (target === 4) {
                const pkgInput = document.getElementById('wizPackageIdInput');
                const pkgErr = document.getElementById('wizPkgNoSelErr');
                if (pkgInput && !pkgInput.value) {
                    if (pkgErr) pkgErr.style.display = 'block';
                    const firstPkgCard = wizardForm.querySelector('.wiz-pkg-card');
                    if (firstPkgCard) firstPkgCard.focus();
                    return;
                }
                // Free trial needs the package to try.
                const trialPkgInput = document.getElementById('wizTrialPackageIdInput');
                const selCard = wizardForm.querySelector('.wiz-pkg-card[data-pkg-id="' + pkgInput.value + '"]');
                if (selCard && selCard.classList.contains('wiz-pkg-card--trial') && trialPkgInput && !trialPkgInput.value) {
                    if (typeof window.wizOpenTrialPicker === 'function') window.wizOpenTrialPicker();
                    return;
                }
                if (pkgErr) pkgErr.style.display = 'none';
            }
            if (target === 5) {
                const branchNameInput = document.getElementById('wiz-branch-name');
                const bizNameInput = wizardForm.querySelector('input[name="name"]');
                if (branchNameInput && bizNameInput && !branchNameInput.value.trim()) {
                    branchNameInput.value = bizNameInput.value.trim();
                }
            }
            if (target === 6) {
                const phoneInput = document.getElementById('wiz-branch-phone');
                const phoneErr = document.getElementById('wizBranchPhoneErr');
                if (phoneInput && !phoneInput.value.trim()) {
                    if (phoneErr) phoneErr.style.display = 'block';
                    phoneInput.focus();
                    return;
                }
                if (phoneErr) phoneErr.style.display = 'none';
            }
            if (target === 7) {
                const typeInput = document.getElementById('wizDataStorageType');
                const agreeInput = document.getElementById('wizDataAgreementAccepted');
                if (!typeInput || !typeInput.value) {
                    const noSelErr = document.getElementById('wizStorageNoSelErr');
                    if (noSelErr) noSelErr.classList.add('is-visible');
                    return;
                }
                if (typeInput.value === 'online' && (!agreeInput || agreeInput.value !== '1')) {
                    wizStorageAdvancePending = true;
                    openWizStorageAgreementModal('online');
                    return;
                }
                if (typeof populateWizPaymentSummary === 'function') {
                    populateWizPaymentSummary();
                }
            }
            setWizStep(target, false);
        });
    });
    wizardForm.querySelectorAll('[data-wiz-back]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const target = parseInt(btn.getAttribute('data-wiz-back'), 10);
            setWizStep(target, true);
        });
    });

    const nextStepBtn = document.getElementById('nextStepBtn');
    if (nextStepBtn) {
        nextStepBtn.addEventListener('click', function () {
            const nameInput = wizardForm.querySelector('input[name="name"]');
            if (!nameInput.value.trim()) { nameInput.focus(); return; }
            setWizStep(2, false);
        });
    }

    // Feature preview cards (step 4) — read-only, driven entirely by the package
    // selected on step 3. Not user-clickable; see the package grid wiring below.
    function isFeatureOn(card) {
        return card.classList.contains('wiz-feat-card--on');
    }
    function toggleFeatureCard(card, forceOn) {
        if (card.classList.contains('wiz-feat-card--required')) return;
        const on = typeof forceOn === 'boolean' ? forceOn : !isFeatureOn(card);
        card.classList.toggle('wiz-feat-card--on', on);
        card.setAttribute('aria-checked', on ? 'true' : 'false');
        const badge = card.querySelector('.wiz-feat-badge');
        if (badge) badge.textContent = on ? 'Enabled' : 'Disabled';
        const checkbox = card.querySelector('input[type="checkbox"]');
        if (checkbox) checkbox.checked = on;
    }
    function refreshFeatSidebar() {
        let count = 0;
        wizardForm.querySelectorAll('.wiz-feat-card[data-feature]').forEach(function (card) {
            const key = card.getAttribute('data-feature');
            const on = card.classList.contains('wiz-feat-card--on');
            const required = card.classList.contains('wiz-feat-card--required');
            if (on) count++;
            const item = document.getElementById('wizSidebarItem_' + key);
            const status = document.getElementById('wizSidebarStatus_' + key);
            if (!item) return;
            item.classList.toggle('wiz-feat-sidebar-item--off', !on);
            if (status) {
                if (required) {
                    status.className = 'wiz-feat-sidebar-status wiz-feat-sidebar-status--req';
                    status.innerHTML = '<i class="fa fa-lock" aria-hidden="true"></i> Required';
                } else if (on) {
                    status.className = 'wiz-feat-sidebar-status wiz-feat-sidebar-status--on';
                    status.innerHTML = '<i class="fa fa-circle-check" aria-hidden="true"></i> Enabled';
                } else {
                    status.className = 'wiz-feat-sidebar-status wiz-feat-sidebar-status--off';
                    status.innerHTML = '<i class="fa fa-circle-xmark" aria-hidden="true"></i> Disabled';
                }
            }
        });
        const countBadge = document.getElementById('wizFeatEnabledCount');
        if (countBadge) countBadge.textContent = count;
    }
    function applyPackageFeatures(featureKeys) {
        const keys = featureKeys || [];
        wizardForm.querySelectorAll('.wiz-feat-card[data-feature]').forEach(function (card) {
            if (card.classList.contains('wiz-feat-card--required')) return;
            toggleFeatureCard(card, keys.indexOf(card.getAttribute('data-feature')) !== -1);
        });
        refreshFeatSidebar();
    }
    refreshFeatSidebar();

    // Package cards (step 3) → select + drive the step 4 feature preview
    const pkgInput = document.getElementById('wizPackageIdInput');
    if (pkgInput) {
        function escPkg(s) {
            return String(s ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }
        function pkgPriceHtml(card) {
            if (card.getAttribute('data-pkg-free') === '1') return '<span class="wiz-pkg-price">Free</span>';
            const symbol = escPkg(card.getAttribute('data-pkg-currency-symbol') || '$');
            const price = parseFloat(card.getAttribute('data-pkg-price') || '0');
            const discAttr = card.getAttribute('data-pkg-discounted');
            const disc = discAttr ? parseFloat(discAttr) : null;
            if (disc !== null && !isNaN(disc) && disc < price) {
                return '<span class="wiz-pkg-price">' + symbol + disc.toFixed(2) + '<span class="wiz-pkg-price-suffix">/mo</span></span>'
                    + '<span class="wiz-pkg-price-strike">' + symbol + price.toFixed(2) + '</span>';
            }
            return '<span class="wiz-pkg-price">' + symbol + price.toFixed(2) + '<span class="wiz-pkg-price-suffix">/mo</span></span>';
        }
        // "Up to 3 users · +$5.00 per extra user" for the footer chip.
        function pkgUsersHtml(card) {
            const users = card.getAttribute('data-pkg-users-label') || '';
            if (!users) return '';
            const extra = card.getAttribute('data-pkg-extra-user-label') || '';
            return '<span class="wiz-pkg-summary-users"><i class="fa fa-users" aria-hidden="true"></i>'
                + escPkg(users) + (extra ? ' · ' + escPkg(extra) : '') + '</span>';
        }
        // Keeps the footer chip (shown on every step from Package onward) in
        // sync with whichever package is currently selected.
        function updateWizPkgSummary(card, triedCard) {
            const summaries = document.querySelectorAll('.wiz-pkg-summary');
            if (!summaries.length) return;
            const name = (card ? (card.getAttribute('data-pkg-name') || '') : '')
                + (triedCard ? ' - ' + (triedCard.getAttribute('data-pkg-name') || '') + ' features' : '');
            const html = card
                ? '<i class="fa fa-box-open" aria-hidden="true"></i>'
                    + '<span class="wiz-pkg-summary-name">' + escPkg(name) + '</span>'
                    + '<div class="wiz-pkg-price-row">' + pkgPriceHtml(card) + '</div>'
                    + pkgUsersHtml(card)
                : '';
            summaries.forEach(function (el) {
                el.innerHTML = html;
                el.style.display = card ? 'flex' : 'none';
            });

            // Features step sidebar: user allowance of the selected package.
            const usersItem  = document.getElementById('wizSidebarUsers');
            const usersLabel = document.getElementById('wizSidebarUsersLabel');
            const usersExtra = document.getElementById('wizSidebarUsersExtra');
            const usersText  = card ? (card.getAttribute('data-pkg-users-label') || '') : '';
            const extraText  = card ? (card.getAttribute('data-pkg-extra-user-label') || '') : '';
            if (usersItem) usersItem.style.display = usersText ? 'flex' : 'none';
            if (usersLabel) usersLabel.textContent = usersText;
            if (usersExtra) {
                usersExtra.textContent = extraText;
                usersExtra.style.display = extraText ? 'flex' : 'none';
            }
        }
        const trialInput = document.getElementById('wizTrialPackageIdInput');
        function isTrialCard(card) { return !!card && card.classList.contains('wiz-pkg-card--trial'); }
        function pkgCardById(id) {
            return id ? wizardForm.querySelector('.wiz-pkg-card[data-pkg-id="' + id + '"]:not(.wiz-pkg-card--trial)') : null;
        }

        // Selecting the free trial first asks which package to try (see the
        // trial picker below); its features are what the trial unlocks.
        function selectPackage(card, triedId) {
            const tried = isTrialCard(card) ? pkgCardById(triedId) : null;
            if (isTrialCard(card) && !tried) { openTrialModal(card); return; }

            wizardForm.querySelectorAll('.wiz-pkg-card').forEach(function (c) {
                c.classList.toggle('wiz-pkg-card--on', c === card);
                c.setAttribute('aria-checked', c === card ? 'true' : 'false');
            });
            pkgInput.value = card.getAttribute('data-pkg-id');
            if (trialInput) trialInput.value = tried ? tried.getAttribute('data-pkg-id') : '';

            const pickNote = document.getElementById('wizTrialPickNote');
            if (pickNote) {
                pickNote.classList.toggle('is-set', !!tried);
                document.getElementById('wizTrialPickName').textContent = tried ? (tried.getAttribute('data-pkg-name') || '') : '';
            }

            const errEl = document.getElementById('wizPkgNoSelErr');
            if (errEl) errEl.style.display = 'none';
            let features = [];
            try { features = JSON.parse((tried || card).getAttribute('data-pkg-features') || '[]'); } catch (e) {}
            applyPackageFeatures(features);
            updateWizPkgSummary(card, tried);
        }

        // Free trial picker: every other package, in full detail.
        const trialModal = document.getElementById('wizTrialModal');
        let trialModalCard = null;
        let trialPick = '';
        const trialFeatOpen = new Set();
        let trialModalHideTimer = null;
        function renderTrialOptions() {
            const grid = document.getElementById('wizTrialGrid');
            const cards = wizardForm.querySelectorAll('.wiz-pkg-card:not(.wiz-pkg-card--trial)');
            const trialSrc = trialModalCard || wizardForm.querySelector('.wiz-pkg-card--trial');
            const trialDays = trialSrc ? (trialSrc.getAttribute('data-pkg-trial-days') || '') : '';
            grid.innerHTML = Array.prototype.map.call(cards, function (c) {
                const id = c.getAttribute('data-pkg-id');
                const desc = c.getAttribute('data-pkg-desc') || '';
                const users = c.getAttribute('data-pkg-users-label') || '';
                let labels = [];
                try { labels = JSON.parse(c.getAttribute('data-pkg-labels') || '[]'); } catch (e) {}
                const price = c.getAttribute('data-pkg-free') === '1'
                    ? 'Free'
                    : pkgPriceHtml(c).replace(/<span class="wiz-pkg-price-strike">.*?<\/span>/, '').replace(/<[^>]+>/g, '');
                const on = id === trialPick;
                const featOpen = trialFeatOpen.has(id);
                const featId = 'wizTrialFeat-' + escPkg(id);
                return '<div class="wiz-trial-opt' + (on ? ' wiz-trial-opt--on' : '') + '" role="radio" tabindex="0"'
                    + ' aria-checked="' + (on ? 'true' : 'false') + '" data-trial-opt="' + escPkg(id) + '">'
                    + '<span class="wiz-trial-opt__radio" aria-hidden="true"><i class="fa fa-check"></i></span>'
                    + '<span class="wiz-trial-opt__name">' + escPkg(c.getAttribute('data-pkg-name') || '') + '</span>'
                    + '<span class="wiz-trial-opt__pricing">'
                        + '<span class="wiz-trial-opt__free"><i class="fa fa-gift" aria-hidden="true"></i> '
                            + (trialDays ? 'Free for ' + escPkg(trialDays) + ' days' : 'Free trial') + '</span>'
                        + '<s class="wiz-trial-opt__was" aria-label="Regular price ' + escPkg(price) + '">' + escPkg(price) + '</s>'
                    + '</span>'
                    + '<span class="wiz-trial-opt__price">' + (trialDays ? 'After ' + escPkg(trialDays) + ' days: ' : 'After the trial: ')
                        + '<strong>' + escPkg(price) + '</strong></span>'
                    + (users ? '<span class="wiz-trial-opt__users"><i class="fa fa-users" aria-hidden="true"></i> ' + escPkg(users) + '</span>' : '')
                    + (desc ? '<p class="wiz-trial-opt__desc">' + escPkg(desc) + '</p>' : '')
                    + (labels.length
                        ? '<button type="button" class="wiz-trial-feat-toggle" data-trial-feat="' + escPkg(id) + '"'
                            + ' aria-expanded="' + (featOpen ? 'true' : 'false') + '" aria-controls="' + featId + '">'
                            + '<span data-trial-feat-lbl>' + (featOpen ? 'Hide features' : 'View features') + '</span>'
                            + '<span class="wiz-trial-feat-count"> (' + labels.length + (labels.length === 1 ? ' module' : ' modules') + ')</span>'
                            + '<i class="fa fa-chevron-down" aria-hidden="true"></i>'
                            + '</button>'
                            + '<div class="wiz-trial-feat' + (featOpen ? ' wiz-trial-feat--open' : '') + '" id="' + featId + '"' + (featOpen ? '' : ' aria-hidden="true"') + '>'
                            + '<div class="wiz-trial-feat__inner"><ul class="wiz-pkg-mods">'
                            + labels.map(function (l, i) { return '<li style="--i:' + i + '">' + escPkg(l) + '</li>'; }).join('')
                            + '</ul></div></div>'
                        : '')
                    + '</div>';
            }).join('');
            const confirmBtn = document.getElementById('wizTrialModalConfirm');
            const picked = pkgCardById(trialPick);
            confirmBtn.disabled = !picked;
            document.getElementById('wizTrialModalConfirmLbl').textContent = picked
                ? 'Try ' + (picked.getAttribute('data-pkg-name') || '') + ' free'
                : 'Start free trial';
        }
        function openTrialModal(card) {
            if (!trialModal) return;
            trialModalCard = card;
            trialPick = trialInput ? trialInput.value : '';
            trialFeatOpen.clear();
            const days = card.getAttribute('data-pkg-trial-days') || '';
            if (days) {
                document.getElementById('wizTrialModalSub').textContent =
                    'Pick one package. Only its features are unlocked during your ' + days + '-day free trial - no card needed.';
            }
            document.getElementById('wizTrialModalErr').style.display = 'none';
            renderTrialOptions();
            clearTimeout(trialModalHideTimer);
            trialModal.hidden = false;
            void trialModal.offsetWidth; // commit the start state so the open transition runs
            trialModal.classList.add('wiz-trial-modal--in');
            document.addEventListener('keydown', trialModalEsc);
            const first = trialModal.querySelector('.wiz-trial-opt--on') || trialModal.querySelector('.wiz-trial-opt');
            if (first) first.focus();
        }
        function closeTrialModal() {
            if (!trialModal || trialModal.hidden) return;
            trialModal.classList.remove('wiz-trial-modal--in');
            clearTimeout(trialModalHideTimer);
            const reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            trialModalHideTimer = setTimeout(function () { trialModal.hidden = true; }, reduce ? 0 : 320);
            document.removeEventListener('keydown', trialModalEsc);
            if (trialModalCard) trialModalCard.focus();
            trialModalCard = null;
        }
        function trialModalEsc(e) { if (e.key === 'Escape') closeTrialModal(); }
        if (trialModal) {
            trialModal.querySelectorAll('[data-trial-modal-close]').forEach(function (el) {
                el.addEventListener('click', closeTrialModal);
            });
            const trialGrid = document.getElementById('wizTrialGrid');
            trialGrid.addEventListener('click', function (e) {
                const toggle = e.target.closest('[data-trial-feat]');
                if (toggle) {
                    e.stopPropagation();
                    const fid = toggle.getAttribute('data-trial-feat');
                    const nowOpen = !trialFeatOpen.has(fid);
                    if (nowOpen) trialFeatOpen.add(fid); else trialFeatOpen.delete(fid);
                    // Toggle in place (no re-render) so the expand/collapse can animate.
                    const panel = document.getElementById(toggle.getAttribute('aria-controls'));
                    toggle.setAttribute('aria-expanded', nowOpen ? 'true' : 'false');
                    const lbl = toggle.querySelector('[data-trial-feat-lbl]');
                    if (lbl) lbl.textContent = nowOpen ? 'Hide features' : 'View features';
                    if (panel) {
                        panel.classList.toggle('wiz-trial-feat--open', nowOpen);
                        if (nowOpen) panel.removeAttribute('aria-hidden'); else panel.setAttribute('aria-hidden', 'true');
                    }
                    return;
                }
                const opt = e.target.closest('[data-trial-opt]');
                if (!opt) return;
                trialPick = opt.getAttribute('data-trial-opt');
                renderTrialOptions();
                const again = trialModal.querySelector('[data-trial-opt="' + trialPick + '"]');
                if (again) again.focus();
            });
            trialGrid.addEventListener('keydown', function (e) {
                if (e.key !== 'Enter' && e.key !== ' ') return;
                const opt = e.target.closest('[data-trial-opt]');
                if (!opt || e.target !== opt) return;
                e.preventDefault();
                opt.click();
            });
            document.getElementById('wizTrialModalConfirm').addEventListener('click', function () {
                if (!pkgCardById(trialPick)) {
                    document.getElementById('wizTrialModalErr').style.display = 'block';
                    return;
                }
                const card = trialModalCard;
                closeTrialModal();
                if (card) selectPackage(card, trialPick);
            });
        }
        window.wizOpenTrialPicker = function () {
            const card = wizardForm.querySelector('.wiz-pkg-card--trial');
            if (card) openTrialModal(card);
        };
        // Package details popup
        const pkgModal = document.getElementById('wizPkgModal');
        let pkgModalCard = null;
        function openPkgModal(card) {
            if (!pkgModal) return;
            pkgModalCard = card;
            const isTrial = card.classList.contains('wiz-pkg-card--trial');
            document.getElementById('wizPkgModalBox').classList.toggle('wiz-pkg-theme--trial', isTrial);
            const head = document.getElementById('wizPkgModalHead');
            const srcHead = card.querySelector('.wiz-pkg-head');
            head.innerHTML = srcHead ? srcHead.innerHTML : '';
            const title = head.querySelector('.wiz-pkg-name');
            if (title) title.id = 'wizPkgModalTitle';

            const desc = card.getAttribute('data-pkg-desc') || '';
            const descEl = document.getElementById('wizPkgModalDesc');
            descEl.textContent = desc;
            descEl.style.display = desc ? '' : 'none';

            let labels = [];
            try { labels = JSON.parse(card.getAttribute('data-pkg-labels') || '[]'); } catch (e) {}
            document.getElementById('wizPkgModalModTitle').textContent =
                labels.length + (labels.length === 1 ? ' module' : ' modules') + ' included';
            document.getElementById('wizPkgModalMods').innerHTML =
                labels.map(function (l) { return '<li>' + escPkg(l) + '</li>'; }).join('');

            document.getElementById('wizPkgModalSelectLbl').textContent =
                card.classList.contains('wiz-pkg-card--on') ? 'Selected - continue' : (isTrial ? 'Start free trial' : 'Choose this plan');
            pkgModal.hidden = false;
            document.addEventListener('keydown', pkgModalEsc);
        }
        function closePkgModal() {
            if (!pkgModal) return;
            pkgModal.hidden = true;
            document.removeEventListener('keydown', pkgModalEsc);
            if (pkgModalCard) pkgModalCard.focus();
            pkgModalCard = null;
        }
        function pkgModalEsc(e) { if (e.key === 'Escape') closePkgModal(); }
        if (pkgModal) {
            pkgModal.querySelectorAll('[data-pkg-modal-close]').forEach(function (el) {
                el.addEventListener('click', closePkgModal);
            });
            document.getElementById('wizPkgModalSelectBtn').addEventListener('click', function () {
                const card = pkgModalCard;
                closePkgModal();
                // An already-selected trial keeps its pick; otherwise the trial opens its picker.
                if (card) selectPackage(card, isTrialCard(card) && card.classList.contains('wiz-pkg-card--on') && trialInput ? trialInput.value : undefined);
            });
        }

        wizardForm.querySelectorAll('.wiz-pkg-card').forEach(function (card) {
            card.addEventListener('click', function (e) {
                if (e.target.closest('[data-pkg-details]')) {
                    e.stopPropagation();
                    // The trial's "Details" shows the packages it can unlock.
                    if (isTrialCard(card)) openTrialModal(card); else openPkgModal(card);
                    return;
                }
                if (e.target.closest('[data-trial-change]')) { e.stopPropagation(); openTrialModal(card); return; }
                // Clicking the selected trial again keeps its pick (use "Change" to switch).
                selectPackage(card, isTrialCard(card) && card.classList.contains('wiz-pkg-card--on') && trialInput ? trialInput.value : undefined);
            });
            card.addEventListener('keydown', function (e) {
                if (e.target !== card) return; // let the Details buttons handle their own keys
                if (e.key === ' ' || e.key === 'Enter') {
                    e.preventDefault();
                    selectPackage(card, isTrialCard(card) && card.classList.contains('wiz-pkg-card--on') && trialInput ? trialInput.value : undefined);
                }
            });
        });
        // Re-apply the previously selected package's features on page reload
        // (e.g. after a validation error further down the wizard). A trial
        // without a valid tried package is left unselected so it gets picked again.
        if (pkgInput.value) {
            const preselected = wizardForm.querySelector('.wiz-pkg-card[data-pkg-id="' + pkgInput.value + '"]');
            if (preselected && isTrialCard(preselected) && !pkgCardById(trialInput ? trialInput.value : '')) {
                preselected.classList.remove('wiz-pkg-card--on');
                preselected.setAttribute('aria-checked', 'false');
                pkgInput.value = '';
                if (trialInput) trialInput.value = '';
            } else if (preselected) {
                selectPackage(preselected, trialInput ? trialInput.value : undefined);
            }
        }
    }

    // Step 7 (Payment) summary — built from what was chosen on steps 1-6.
    function populateWizPaymentSummary() {
        const bizNameInput = wizardForm.querySelector('input[name="name"]');
        const bizNameEl = document.getElementById('wizPaySummaryBusiness');
        if (bizNameEl) bizNameEl.textContent = (bizNameInput && bizNameInput.value.trim()) || '-';

        const catCard = wizardForm.querySelector('.wiz-cat-card--on');
        const catNameEl = document.getElementById('wizPaySummaryCategory');
        if (catNameEl) {
            const catNameNode = catCard ? catCard.querySelector('.wiz-cat-name') : null;
            catNameEl.textContent = catNameNode ? catNameNode.textContent.trim() : '-';
        }

        const pkgIdInput = document.getElementById('wizPackageIdInput');
        const pkgCard = pkgIdInput && pkgIdInput.value
            ? wizardForm.querySelector('.wiz-pkg-card[data-pkg-id="' + pkgIdInput.value + '"]')
            : null;

        const pkgNameEl   = document.getElementById('wizPaySummaryPackage');
        const totalEl     = document.getElementById('wizPaySummaryTotal');
        const cycleBadge  = document.getElementById('wizPaySummaryCycle');
        const gatewayNote = document.getElementById('wizPayGatewayNote');
        const freeNote    = document.getElementById('wizPayFreeNote');
        const finishLabel = document.getElementById('wizFinishBtnLabel');
        const finishIcon  = document.getElementById('wizFinishBtnIcon');

        let isFree = true;
        let amount = 0;
        let pkgName = '-';
        let symbol = '$';

        if (pkgCard) {
            pkgName = pkgCard.getAttribute('data-pkg-name') || '-';
            isFree = pkgCard.getAttribute('data-pkg-free') === '1';
            symbol = pkgCard.getAttribute('data-pkg-currency-symbol') || '$';
            const price    = parseFloat(pkgCard.getAttribute('data-pkg-price') || '0');
            const discAttr = pkgCard.getAttribute('data-pkg-discounted');
            const disc     = discAttr ? parseFloat(discAttr) : null;
            amount = (disc !== null && !isNaN(disc) && disc < price) ? disc : price;
            if (amount <= 0) isFree = true;
        }

        const trialDays = pkgCard ? (pkgCard.getAttribute('data-pkg-trial-days') || '') : '';
        const freeNoteText = document.getElementById('wizPayFreeNoteText');
        if (freeNoteText) {
            freeNoteText.textContent = trialDays
                ? 'Your free trial runs for ' + trialDays + ' days with no card needed. Before it ends, choose a plan to keep going.'
                : 'Your selected package is free - click Finish setup below to activate your workspace right away.';
        }
        const trialPkgInput = document.getElementById('wizTrialPackageIdInput');
        const triedCard = trialDays && trialPkgInput && trialPkgInput.value
            ? wizardForm.querySelector('.wiz-pkg-card[data-pkg-id="' + trialPkgInput.value + '"]:not(.wiz-pkg-card--trial)')
            : null;
        const triedName = triedCard ? (triedCard.getAttribute('data-pkg-name') || '') : '';
        if (pkgNameEl) pkgNameEl.textContent = pkgCard
            ? (pkgName + (trialDays ? ' (' + trialDays + '-day free trial' + (triedName ? ', trying ' + triedName + ' features' : '') + ')' : (isFree ? ' (Free)' : '')))
            : '-';
        if (freeNoteText && triedName) {
            freeNoteText.textContent = 'Your free trial unlocks the ' + triedName + ' features for ' + trialDays
                + ' days with no card needed. Before it ends, choose a plan to keep going.';
        }

        const usersEl       = document.getElementById('wizPaySummaryUsers');
        const extraUserRow  = document.getElementById('wizPaySummaryExtraUserRow');
        const extraUserEl   = document.getElementById('wizPaySummaryExtraUser');
        const extraUserText = pkgCard ? (pkgCard.getAttribute('data-pkg-extra-user-label') || '') : '';
        if (usersEl) usersEl.textContent = pkgCard ? (pkgCard.getAttribute('data-pkg-users-label') || '-') : '-';
        if (extraUserEl) extraUserEl.textContent = extraUserText;
        if (extraUserRow) extraUserRow.style.display = extraUserText ? 'flex' : 'none';
        if (totalEl)   totalEl.textContent   = isFree ? (symbol + '0.00') : (symbol + amount.toFixed(2) + ' / mo');
        if (cycleBadge)  cycleBadge.style.display  = isFree ? 'none'  : 'inline-flex';
        if (gatewayNote) gatewayNote.style.display = isFree ? 'none'  : 'block';
        if (freeNote)    freeNote.style.display    = isFree ? 'block' : 'none';
        if (finishLabel) finishLabel.textContent   = isFree ? 'Finish setup' : 'Proceed to payment';
        if (finishIcon)  finishIcon.className      = isFree ? 'fa fa-check' : 'fa fa-arrow-right';

        const storageType = document.getElementById('wizDataStorageType');
        const storageEl   = document.getElementById('wizPaySummaryStorage');
        if (storageEl) {
            storageEl.textContent = (storageType && storageType.value === 'self_hosted')
                ? 'Self-Hosted (your own server)'
                : 'Online Storage (SociBiz Cloud)';
        }
    }

    // Category card grid → select + details modal
    const categoryInput = document.getElementById('wizard-company-category');
    const wizCatModal = document.getElementById('wizCatModal');
    const wizCatModalBody = document.getElementById('wizCatModalBody');
    const wizCatModalSelectBtn = document.getElementById('wizCatModalSelectBtn');
    const wizCatModalClose = document.getElementById('wizCatModalClose');
    const wizCatModalCloseBtn = document.getElementById('wizCatModalCloseBtn');
    const wizCatModalBackdrop = document.getElementById('wizCatModalBackdrop');

    // Swap any category icon whose class has no glyph in the loaded icon font
    // (missing, misspelled or Pro-only) for a placeholder, so no tile is left blank.
    const WIZ_CAT_ICON_PLACEHOLDER = 'fa-building';
    function wizCatIconFallback(root) {
        (root || document).querySelectorAll('.wiz-cat-ico i, .wiz-cat-modal__ico i').forEach(function (i) {
            const content = window.getComputedStyle(i, '::before').getPropertyValue('content');
            if (!content || content === 'none' || content === 'normal' || content === '""') {
                i.className = 'fa ' + WIZ_CAT_ICON_PLACEHOLDER;
            }
        });
    }
    if (document.readyState === 'complete') wizCatIconFallback();
    else window.addEventListener('load', function () { wizCatIconFallback(); });

    if (categoryInput) {
        let categoryMap = {};
        try { categoryMap = JSON.parse(categoryInput.getAttribute('data-wiz-category-map') || '{}'); } catch (e) {}

        const wizFeatAllMeta = @json($wizFeatMetaForJs);

        function applyCategoryRecommendation(slug) {
            const recommended = categoryMap[slug] || ['account_management'];
            wizardForm.querySelectorAll('.wiz-feat-card[data-feature]').forEach(function (card) {
                if (card.classList.contains('wiz-feat-card--required')) return;
                toggleFeatureCard(card, recommended.indexOf(card.getAttribute('data-feature')) !== -1);
            });
            refreshFeatSidebar();
        }

        function selectCategory(slug) {
            categoryInput.value = slug;
            document.querySelectorAll('.wiz-cat-card').forEach(function (c) {
                const on = c.getAttribute('data-cat-slug') === slug;
                c.classList.toggle('wiz-cat-card--on', on);
                const btn = c.querySelector('.wiz-cat-btn-select span');
                if (btn) btn.textContent = on ? 'Selected' : 'Select';
                const ico = c.querySelector('.wiz-cat-btn-select i');
                if (ico) ico.className = 'fa ' + (on ? 'fa-check' : 'fa-arrow-right');
            });
            applyCategoryRecommendation(slug);
        }

        document.querySelectorAll('.wiz-cat-btn-select').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.stopPropagation();
                selectCategory(btn.getAttribute('data-cat-slug'));
            });
        });
        // Clicking anywhere else on the card selects it too (Details keeps opening the popup).
        document.querySelectorAll('.wiz-cat-card').forEach(function (card) {
            card.addEventListener('click', function (e) {
                if (e.target.closest('.wiz-cat-btn-detail, .wiz-cat-btn-select')) return;
                selectCategory(card.getAttribute('data-cat-slug'));
            });
        });

        // Details modal
        let modalCurrentSlug = null;

        function openCatModal(btn) {
            const slug        = btn.getAttribute('data-cat-slug');
            const label       = btn.getAttribute('data-cat-label');
            const icon        = btn.getAttribute('data-cat-icon');
            const users       = btn.getAttribute('data-cat-users');
            const fullDesc    = btn.getAttribute('data-cat-fulldesc');
            const highlights  = JSON.parse(btn.getAttribute('data-cat-highlights') || '[]');
            const activeMods  = JSON.parse(btn.getAttribute('data-cat-mods') || '[]');
            modalCurrentSlug  = slug;

            const highlightsHtml = highlights.map(function (h) {
                return '<li><i class="fa fa-circle-check" aria-hidden="true"></i>' + h + '</li>';
            }).join('');

            const modsHtml = wizFeatAllMeta.map(function (feat) {
                const on = activeMods.indexOf(feat.key) !== -1;
                return '<span class="wiz-cat-modal__mod ' + (on ? 'wiz-cat-modal__mod--on' : 'wiz-cat-modal__mod--off') + '">'
                    + '<i class="fa ' + feat.icon + '" aria-hidden="true"></i> ' + feat.label + '</span>';
            }).join('');

            wizCatModalBody.innerHTML =
                '<div class="wiz-cat-modal__hero">'
                + '<div class="wiz-cat-modal__ico"><i class="fa ' + icon + '" aria-hidden="true"></i></div>'
                + '<div><h2 class="wiz-cat-modal__title" id="wizCatModalTitle">' + label + '</h2>'
                + '<p class="wiz-cat-modal__users"><i class="fa fa-users" aria-hidden="true"></i> ' + users + ' businesses using this</p></div>'
                + '</div>'
                + '<p class="wiz-cat-modal__fulldesc">' + fullDesc + '</p>'
                + '<div class="wiz-cat-modal__section">'
                + '<p class="wiz-cat-modal__section-title">What you can do</p>'
                + '<ul class="wiz-cat-modal__highlights">' + highlightsHtml + '</ul>'
                + '</div>'
                + '<div class="wiz-cat-modal__section">'
                + '<p class="wiz-cat-modal__section-title">Modules for this category</p>'
                + '<div class="wiz-cat-modal__mods">' + modsHtml + '</div>'
                + '</div>';

            const isSelected = categoryInput.value === slug;
            wizCatModalSelectBtn.innerHTML = isSelected
                ? '<i class="fa fa-check" aria-hidden="true"></i> Selected'
                : '<i class="fa fa-check" aria-hidden="true"></i> Select this category';
            wizCatModalSelectBtn.disabled = isSelected;

            wizCatModal.removeAttribute('hidden');
            wizCatIconFallback(wizCatModalBody);
            document.body.style.overflow = 'hidden';
        }

        function closeCatModal() {
            wizCatModal.setAttribute('hidden', '');
            document.body.style.overflow = '';
            modalCurrentSlug = null;
        }

        document.querySelectorAll('.wiz-cat-btn-detail').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.stopPropagation();
                openCatModal(btn);
            });
        });

        wizCatModalSelectBtn && wizCatModalSelectBtn.addEventListener('click', function () {
            if (modalCurrentSlug) selectCategory(modalCurrentSlug);
            wizCatModalSelectBtn.innerHTML = '<i class="fa fa-check" aria-hidden="true"></i> Selected';
            wizCatModalSelectBtn.disabled = true;
        });

        wizCatModalClose    && wizCatModalClose.addEventListener('click', closeCatModal);
        wizCatModalCloseBtn && wizCatModalCloseBtn.addEventListener('click', closeCatModal);
        wizCatModalBackdrop && wizCatModalBackdrop.addEventListener('click', closeCatModal);
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && wizCatModal && !wizCatModal.hasAttribute('hidden')) closeCatModal();
        });

        // Skip the category-based pre-suggestion once a package is selected — the
        // package's feature list is authoritative and must not be overwritten.
        if (categoryInput.value && !(pkgInput && pkgInput.value)) applyCategoryRecommendation(categoryInput.value);

        // Search bar filter
        const catSearchInput = document.getElementById('wizCatSearch');
        const catSearchClear = document.getElementById('wizCatSearchClear');
        const catNoResults   = document.getElementById('wizCatNoResults');
        if (catSearchInput) {
            catSearchInput.addEventListener('input', function () {
                const q = catSearchInput.value.trim().toLowerCase();
                catSearchClear.hidden = q.length === 0;
                let visible = 0;
                document.querySelectorAll('.wiz-cat-card').forEach(function (card) {
                    const slug  = card.getAttribute('data-cat-slug') || '';
                    const name  = (card.querySelector('.wiz-cat-name')?.textContent || '').toLowerCase();
                    const desc  = (card.querySelector('.wiz-cat-desc')?.textContent || '').toLowerCase();
                    const match = !q || name.includes(q) || desc.includes(q) || slug.includes(q);
                    card.style.display = match ? '' : 'none';
                    if (match) visible++;
                });
                if (catNoResults) catNoResults.hidden = visible > 0;
            });
            catSearchClear.addEventListener('click', function () {
                catSearchInput.value = '';
                catSearchInput.dispatchEvent(new Event('input'));
                catSearchInput.focus();
            });
        }
    }

    // Feature search (step 3)
    const featSearchInput = document.getElementById('wizFeatSearch');
    const featSearchClear = document.getElementById('wizFeatSearchClear');
    const featNoResults   = document.getElementById('wizFeatNoResults');
    if (featSearchInput) {
        featSearchInput.addEventListener('input', function () {
            const q = featSearchInput.value.trim().toLowerCase();
            featSearchClear.hidden = q.length === 0;
            let visible = 0;
            document.querySelectorAll('.wiz-feat-card').forEach(function (card) {
                const name = (card.querySelector('.wiz-feat-name')?.textContent || '').toLowerCase();
                const desc = (card.querySelector('.wiz-feat-desc')?.textContent || '').toLowerCase();
                const match = !q || name.includes(q) || desc.includes(q);
                card.style.display = match ? '' : 'none';
                if (match) visible++;
            });
            if (featNoResults) featNoResults.hidden = visible > 0;
        });
        featSearchClear.addEventListener('click', function () {
            featSearchInput.value = '';
            featSearchInput.dispatchEvent(new Event('input'));
            featSearchInput.focus();
        });
    }

    // Location toggle (step 4)
    const mwSwitch = document.getElementById('wiz-mw-switch');
    const mwVal = document.getElementById('wiz-mw-val');
    const mwLblOff = document.getElementById('wizMwLblOff');
    if (mwSwitch && mwVal) {
        mwSwitch.addEventListener('click', function () {
            const on = mwSwitch.getAttribute('aria-checked') !== 'true';
            mwSwitch.setAttribute('aria-checked', on ? 'true' : 'false');
            mwVal.value = on ? '1' : '0';
            if (mwLblOff) mwLblOff.textContent = on ? 'Multiple locations' : 'Single location';
        });
    }

    @if($errors->has('data_storage_type') || $errors->has('data_agreement_accepted') || $errors->has('vault_server_url') || $errors->has('vault_api_token'))
        setWizStep(6, false);
    @elseif($errors->has('branch_name') || $errors->has('branch_phone') || $errors->has('multi_warehouse_branch'))
        setWizStep(5, false);
    @elseif($errors->has('package_id'))
        setWizStep(3, false);
    @elseif($errors->has('company_category_slug'))
        setWizStep(2, false);
    @endif

    // ── Step 5: vault switch ──────────────────────────────────────────
    const wizVaultSwitch     = document.getElementById('wizVaultSwitch');
    const wizVaultConfigBody = document.getElementById('wizVaultConfigBody');
    const wizVaultEnabled    = document.getElementById('wizVaultEnabled');
    if (wizVaultSwitch) {
        wizVaultSwitch.addEventListener('click', function () {
            const on = this.getAttribute('aria-checked') !== 'true';
            this.setAttribute('aria-checked', on ? 'true' : 'false');
            if (wizVaultEnabled)    wizVaultEnabled.value = on ? '1' : '0';
            if (wizVaultConfigBody) wizVaultConfigBody.style.display = on ? '' : 'none';
        });
    }
    const wizVaultTokenEye = document.getElementById('wizVaultTokenEye');
    if (wizVaultTokenEye) {
        wizVaultTokenEye.addEventListener('click', function () {
            const inp = document.getElementById('wizVaultToken');
            const ico = document.getElementById('wizVaultTokenEyeIco');
            if (!inp) return;
            inp.type = inp.type === 'password' ? 'text' : 'password';
            if (ico) ico.className = inp.type === 'password' ? 'fa fa-eye' : 'fa fa-eye-slash';
        });
    }

    // ── Step 5: storage agreement modal ──────────────────────────────
    (function () {
        var modal      = document.getElementById('wizStorageAgreementModal');
        var backdrop   = document.getElementById('wizStorageAgreementBackdrop');
        var closeBtn   = document.getElementById('wizStorageAgreementClose');
        var cancelBtn  = document.getElementById('wizStorageAgreementCancelBtn');
        var confirmBtn = document.getElementById('wizStorageAgreementConfirmBtn');
        var modalCheck = document.getElementById('wizStorageModalCheck');
        var modalErr   = document.getElementById('wizStorageModalErr');
        if (!modal) return;

        function closeAgreementModal(cancelled) {
            modal.hidden = true;
            document.body.style.overflow = '';
            if (cancelled) wizStorageAdvancePending = false;
        }

        function confirmAgreement() {
            if (!modalCheck || !modalCheck.checked) {
                if (modalErr) modalErr.classList.add('is-visible');
                return;
            }
            var type       = _wizStoragePendingType;
            var typeInput  = document.getElementById('wizDataStorageType');
            var agreeInput = document.getElementById('wizDataAgreementAccepted');
            var onlineCard = document.getElementById('wizStorageOnlineCard');
            var selfCard   = document.getElementById('wizStorageSelfCard');
            var vaultEl    = document.getElementById('wizVaultPanel');
            var noSelErr   = document.getElementById('wizStorageNoSelErr');
            if (typeInput)  typeInput.value = type;
            if (agreeInput) agreeInput.value = '1';
            var isSelf = type === 'self_hosted';
            if (onlineCard) { onlineCard.classList.toggle('wiz-storage-card--selected', !isSelf); onlineCard.setAttribute('aria-checked', isSelf ? 'false' : 'true'); }
            if (selfCard)   { selfCard.classList.toggle('wiz-storage-card--selected',   isSelf);  selfCard.setAttribute('aria-checked',  isSelf ? 'true'  : 'false'); }
            if (vaultEl)    vaultEl.style.display = isSelf ? '' : 'none';
            if (isSelf) {
                var vSwitch  = document.getElementById('wizVaultSwitch');
                var vBody    = document.getElementById('wizVaultConfigBody');
                var vEnabled = document.getElementById('wizVaultEnabled');
                if (vSwitch)  vSwitch.setAttribute('aria-checked', 'true');
                if (vBody)    vBody.style.display = '';
                if (vEnabled) vEnabled.value = '1';
            }
            if (noSelErr) noSelErr.classList.remove('is-visible');
            closeAgreementModal();
            if (wizStorageAdvancePending) {
                wizStorageAdvancePending = false;
                if (typeof populateWizPaymentSummary === 'function') populateWizPaymentSummary();
                setWizStep(7, false);
            }
        }

        modalCheck && modalCheck.addEventListener('change', function () {
            if (confirmBtn) confirmBtn.disabled = !this.checked;
            if (modalErr)   modalErr.classList.toggle('is-visible', !this.checked);
        });
        closeBtn   && closeBtn.addEventListener('click',   function () { closeAgreementModal(true); });
        cancelBtn  && cancelBtn.addEventListener('click',  function () { closeAgreementModal(true); });
        backdrop   && backdrop.addEventListener('click',   function () { closeAgreementModal(true); });
        confirmBtn && confirmBtn.addEventListener('click', confirmAgreement);
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && !modal.hidden) closeAgreementModal(true);
        });
    })();

    // ── Step 5: form submit guard ─────────────────────────────────────
    wizardForm.addEventListener('submit', function (e) {
        const typeInput = document.getElementById('wizDataStorageType');
        if (!typeInput || typeInput.value === '') {
            e.preventDefault();
            setWizStep(6, false);
            const noSelErr = document.getElementById('wizStorageNoSelErr');
            if (noSelErr) noSelErr.classList.add('is-visible');
            return;
        }
        if (typeInput.value === 'online') {
            const agreeInput = document.getElementById('wizDataAgreementAccepted');
            if (!agreeInput || agreeInput.value !== '1') {
                e.preventDefault();
                setWizStep(6, false);
                openWizStorageAgreementModal();
            }
        }
    });

    // ── Feature detail modal ──────────────────────────────────────────
    (function () {
        var modal     = document.getElementById('wizFeatModal');
        var backdrop  = document.getElementById('wizFeatModalBackdrop');
        var closeBtn  = document.getElementById('wizFeatModalCloseBtn');
        var imgEl     = document.getElementById('wizFeatModalImg');
        var iconEl    = document.getElementById('wizFeatModalIcon');
        var badgeEl   = document.getElementById('wizFeatModalBadge');
        var titleEl   = document.getElementById('wizFeatModalTitle');
        var descEl    = document.getElementById('wizFeatModalDesc');
        var hlList    = document.getElementById('wizFeatModalHlList');
        if (!modal) return;

        function openFeatModal(btn) {
            var label      = btn.getAttribute('data-feat-label') || '';
            var icon       = btn.getAttribute('data-feat-icon') || 'fa-star';
            var img        = btn.getAttribute('data-feat-img') || '';
            var fullDesc   = btn.getAttribute('data-feat-fulldesc') || '';
            var required   = btn.getAttribute('data-feat-required') === '1';
            var highlights = [];
            try { highlights = JSON.parse(btn.getAttribute('data-feat-highlights') || '[]'); } catch (e) {}

            imgEl.src = img;
            imgEl.alt = label;
            iconEl.innerHTML = '<i class="fa ' + icon + '" aria-hidden="true"></i>';
            titleEl.textContent = label;
            descEl.textContent  = fullDesc;
            badgeEl.style.display = required ? 'inline-flex' : 'none';

            hlList.innerHTML = '';
            highlights.forEach(function (hl) {
                var li = document.createElement('li');
                li.className = 'wiz-feat-modal__hl-item';
                li.innerHTML = '<span class="wiz-feat-modal__hl-dot"><i class="fa fa-check" aria-hidden="true"></i></span><span>' + hl + '</span>';
                hlList.appendChild(li);
            });

            modal.classList.add('is-open');
            document.body.style.overflow = 'hidden';
            closeBtn && closeBtn.focus();
        }

        function closeFeatModal() {
            modal.classList.remove('is-open');
            document.body.style.overflow = '';
        }

        document.addEventListener('click', function (e) {
            var btn = e.target.closest('.wiz-feat-detail-btn');
            if (btn) {
                e.stopPropagation();
                openFeatModal(btn);
            }
        });

        closeBtn && closeBtn.addEventListener('click', closeFeatModal);
        backdrop && backdrop.addEventListener('click', closeFeatModal);
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && modal.classList.contains('is-open')) closeFeatModal();
        });
    })();
})();
</script>
@if($business && $hasBankAccountForBusiness)
<script>
(function () {
    if (typeof Sortable === 'undefined') return;
    const businessId = @json($business?->id);
    const prefix = 'overview.sort.order.' + String(businessId || 'global') + '.';

    const style = document.createElement('style');
    style.textContent = [
        '.overview-tile-item{position:relative;}',
        '.overview-tile-handle{position:absolute;top:8px;right:8px;width:22px;height:22px;display:inline-flex;align-items:center;justify-content:center;border:1px solid var(--border);border-radius:8px;background:color-mix(in srgb,var(--card) 92%,transparent);color:var(--muted);cursor:grab;z-index:3;}',
        '.overview-tile-handle:active{cursor:grabbing;}',
        '.overview-tile-handle:hover{border-color:color-mix(in srgb,var(--primary) 35%,var(--border));color:var(--text);}',
        '.overview-tile-handle i{font-size:11px;line-height:1;}',
        '.overview-panel-card{padding-top:18px;}',
        '.overview-panel-handle{position:absolute;top:8px;right:8px;width:24px;height:24px;display:inline-flex;align-items:center;justify-content:center;border:1px solid var(--border);border-radius:8px;background:color-mix(in srgb,var(--card) 92%,transparent);color:var(--muted);cursor:grab;z-index:4;}',
        '.overview-panel-handle:active{cursor:grabbing;}',
        '.overview-panel-handle:hover{border-color:color-mix(in srgb,var(--primary) 35%,var(--border));color:var(--text);}',
        '.overview-panel-title{cursor:text;}',
        '.overview-panel-title.overview-panel-title--editing{outline:2px solid color-mix(in srgb,var(--primary) 35%,transparent);outline-offset:2px;border-radius:6px;padding:2px 6px;margin:-2px -6px 6px;}',
        '.overview-panel-subtitle{cursor:text;}',
        '.overview-panel-subtitle.overview-panel-subtitle--editing{outline:2px solid color-mix(in srgb,var(--primary) 28%,transparent);outline-offset:2px;border-radius:6px;padding:2px 6px;margin:-2px -6px 8px;}',
        '.overview-panel-empty{border:1px dashed color-mix(in srgb,var(--primary) 22%,var(--border));border-radius:10px;padding:12px;font-size:12px;color:var(--muted);text-align:center;}',
        '.overview-panel-sort-ghost{opacity:.7;}',
        '.overview-sort-ghost{opacity:.6;transform:scale(.99);}',
        '.overview-sort-chosen{box-shadow:0 8px 22px -14px rgba(0,0,0,.45);}'
    ].join('');
    document.head.appendChild(style);
    let dragMoved = false;

    function ensureHandles(gridEl) {
        Array.from(gridEl.querySelectorAll('.overview-tile-item')).forEach(function (tile) {
            if (tile.querySelector('.overview-tile-handle')) return;
            const handle = document.createElement('span');
            handle.className = 'overview-tile-handle';
            handle.setAttribute('title', 'Drag to reorder');
            handle.innerHTML = '<i class="fa fa-grip-vertical" aria-hidden="true"></i>';
            tile.appendChild(handle);
        });
    }

    function saveOrder(gridEl, key) {
        const ids = Array.from(gridEl.children)
            .map((el) => el.getAttribute('data-tile-id'))
            .filter((v) => !!v);
        localStorage.setItem(prefix + key, JSON.stringify(ids));
    }

    function applyOrder(gridEl, key) {
        const raw = localStorage.getItem(prefix + key);
        if (!raw) return;
        let ids = [];
        try { ids = JSON.parse(raw); } catch (e) { return; }
        if (!Array.isArray(ids)) return;
        const nodes = Array.from(gridEl.children);
        const map = new Map(nodes.map((n) => [n.getAttribute('data-tile-id'), n]));
        ids.forEach((id) => {
            const node = map.get(id);
            if (node) gridEl.appendChild(node);
        });
    }

    function saveAllOrders() {
        document.querySelectorAll('.overview-panel-grid[data-panel-key]').forEach(function (grid) {
            saveOrder(grid, getGridKey(grid));
        });
    }

    function savePanelOrder(stackEl) {
        const ids = Array.from(stackEl.children)
            .map((el) => el.getAttribute('data-panel-id'))
            .filter((v) => !!v);
        localStorage.setItem(prefix + 'panels', JSON.stringify(ids));
    }
    function extraPanelsStorageKey() {
        return prefix + 'extraPanels';
    }

    function titleStorageKey(panelKey) {
        return prefix + 'panelTitle.' + panelKey;
    }
    function subtitleStorageKey(panelKey) {
        return prefix + 'panelSubtitle.' + panelKey;
    }

    function wirePanelTitleInlineEdit() {
        document.querySelectorAll('.overview-panel-title[data-panel-title]').forEach(function (titleEl) {
            if (titleEl.dataset.inlineWiredTitle === '1') return;
            titleEl.dataset.inlineWiredTitle = '1';
            var panelKey = titleEl.getAttribute('data-panel-title');
            if (!panelKey) return;
            var original = titleEl.textContent.trim();
            var saved = localStorage.getItem(titleStorageKey(panelKey));
            if (saved && saved.trim() !== '') {
                titleEl.textContent = saved;
            }

            function beginEdit() {
                if (titleEl.isContentEditable) return;
                titleEl.classList.add('overview-panel-title--editing');
                titleEl.contentEditable = 'true';
                titleEl.dataset.originalTitle = titleEl.textContent.trim() || original;
                var range = document.createRange();
                range.selectNodeContents(titleEl);
                var sel = window.getSelection();
                sel.removeAllRanges();
                sel.addRange(range);
            }

            function finishEdit(cancel) {
                if (!titleEl.isContentEditable) return;
                var fallback = titleEl.dataset.originalTitle || original;
                var next = cancel ? fallback : titleEl.textContent.replace(/\s+/g, ' ').trim();
                if (next === '') next = fallback;
                titleEl.textContent = next;
                titleEl.contentEditable = 'false';
                titleEl.classList.remove('overview-panel-title--editing');
                localStorage.setItem(titleStorageKey(panelKey), next);
                persistExtraPanels();
            }

            titleEl.addEventListener('dblclick', function (e) {
                e.preventDefault();
                beginEdit();
            });
            titleEl.addEventListener('blur', function () { finishEdit(false); });
            titleEl.addEventListener('keydown', function (e) {
                if (!titleEl.isContentEditable) return;
                if (e.key === 'Enter') {
                    e.preventDefault();
                    titleEl.blur();
                } else if (e.key === 'Escape') {
                    e.preventDefault();
                    finishEdit(true);
                }
            });
        });
    }

    function wirePanelSubtitleInlineEdit() {
        document.querySelectorAll('.overview-panel-subtitle[data-panel-subtitle]').forEach(function (subtitleEl) {
            if (subtitleEl.dataset.inlineWiredSubtitle === '1') return;
            subtitleEl.dataset.inlineWiredSubtitle = '1';
            var panelKey = subtitleEl.getAttribute('data-panel-subtitle');
            if (!panelKey) return;
            var original = subtitleEl.textContent.trim();
            var saved = localStorage.getItem(subtitleStorageKey(panelKey));
            if (saved && saved.trim() !== '') {
                subtitleEl.textContent = saved;
            }

            function beginEdit() {
                if (subtitleEl.isContentEditable) return;
                subtitleEl.classList.add('overview-panel-subtitle--editing');
                subtitleEl.contentEditable = 'true';
                subtitleEl.dataset.originalSubtitle = subtitleEl.textContent.trim() || original;
                var range = document.createRange();
                range.selectNodeContents(subtitleEl);
                var sel = window.getSelection();
                sel.removeAllRanges();
                sel.addRange(range);
            }

            function finishEdit(cancel) {
                if (!subtitleEl.isContentEditable) return;
                var fallback = subtitleEl.dataset.originalSubtitle || original;
                var next = cancel ? fallback : subtitleEl.textContent.replace(/\s+/g, ' ').trim();
                if (next === '') next = fallback;
                subtitleEl.textContent = next;
                subtitleEl.contentEditable = 'false';
                subtitleEl.classList.remove('overview-panel-subtitle--editing');
                localStorage.setItem(subtitleStorageKey(panelKey), next);
                persistExtraPanels();
            }

            subtitleEl.addEventListener('dblclick', function (e) {
                e.preventDefault();
                beginEdit();
            });
            subtitleEl.addEventListener('blur', function () { finishEdit(false); });
            subtitleEl.addEventListener('keydown', function (e) {
                if (!subtitleEl.isContentEditable) return;
                if (e.key === 'Enter') {
                    e.preventDefault();
                    subtitleEl.blur();
                } else if (e.key === 'Escape') {
                    e.preventDefault();
                    finishEdit(true);
                }
            });
        });
    }

    function applyPanelOrder(stackEl) {
        const raw = localStorage.getItem(prefix + 'panels');
        if (!raw) return;
        let ids = [];
        try { ids = JSON.parse(raw); } catch (e) { return; }
        if (!Array.isArray(ids)) return;
        const nodes = Array.from(stackEl.children);
        const map = new Map(nodes.map((n) => [n.getAttribute('data-panel-id'), n]));
        ids.forEach((id) => {
            const node = map.get(id);
            if (node) stackEl.appendChild(node);
        });
    }

    function getGridKey(gridEl) {
        return gridEl.getAttribute('data-panel-key') || 'expense';
    }

    function initGrid(grid) {
        if (!grid) return;
        const key = getGridKey(grid);
        applyOrder(grid, key);
        ensureHandles(grid);
        Sortable.create(grid, {
            draggable: '.overview-tile-item',
            handle: '.overview-tile-handle',
            group: 'overview-panels',
            animation: 170,
            ghostClass: 'overview-sort-ghost',
            chosenClass: 'overview-sort-chosen',
            onStart: function () { dragMoved = false; },
            onMove: function () { dragMoved = true; },
            onEnd: function (evt) {
                const targetGrid = evt.to;
                const sourceGrid = evt.from;
                if (sourceGrid) saveOrder(sourceGrid, getGridKey(sourceGrid));
                if (targetGrid) saveOrder(targetGrid, getGridKey(targetGrid));
                saveAllOrders();
            }
        });
    }

    function persistExtraPanels() {
        const stack = document.getElementById('overview-panels-stack');
        if (!stack) return;
        const extras = Array.from(stack.querySelectorAll('.overview-panel-card[data-panel-extra="1"]')).map(function (card) {
            const id = card.getAttribute('data-panel-id') || '';
            const titleEl = card.querySelector('.overview-panel-title');
            const subtitleEl = card.querySelector('.overview-panel-subtitle');
            return {
                id: id,
                title: (titleEl ? titleEl.textContent : 'New panel').trim() || 'New panel',
                subtitle: (subtitleEl ? subtitleEl.textContent : 'Drag items here').trim() || 'Drag items here',
            };
        }).filter(function (x) { return !!x.id; });
        localStorage.setItem(extraPanelsStorageKey(), JSON.stringify(extras));
    }

    function createExtraPanelCard(panel) {
        const panelId = panel.id;
        const card = document.createElement('div');
        card.className = 'card overview-panel-card';
        card.setAttribute('data-panel-id', panelId);
        card.setAttribute('data-panel-extra', '1');
        card.style.cssText = 'max-width:100%;position:relative;';
        card.innerHTML =
            '<span class="overview-panel-handle" title="Drag panel"><i class="fa fa-grip-lines" aria-hidden="true"></i></span>' +
            '<h2 class="overview-panel-title" data-panel-title="' + panelId + '" style="margin:0 0 8px;">' + panel.title + '</h2>' +
            '<p class="muted overview-panel-subtitle" data-panel-subtitle="' + panelId + '" style="margin:0 0 14px;">' + panel.subtitle + '</p>' +
            '<div class="overview-panel-grid" data-panel-key="' + panelId + '" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px;">' +
            '<div class="overview-panel-empty">Drag items here</div>' +
            '</div>';
        return card;
    }

    function loadExtraPanels() {
        const stack = document.getElementById('overview-panels-stack');
        if (!stack) return;
        const raw = localStorage.getItem(extraPanelsStorageKey());
        if (!raw) return;
        let panels = [];
        try { panels = JSON.parse(raw); } catch (e) { return; }
        if (!Array.isArray(panels)) return;
        panels.forEach(function (panel) {
            if (!panel || !panel.id) return;
            if (stack.querySelector('[data-panel-id="' + panel.id + '"]')) return;
            const card = createExtraPanelCard({
                id: String(panel.id),
                title: String(panel.title || 'New panel'),
                subtitle: String(panel.subtitle || 'Drag items here')
            });
            stack.appendChild(card);
            const grid = card.querySelector('.overview-panel-grid');
            initGrid(grid);
        });
    }

    function wireAddPanelButton() {
        const btn = document.getElementById('overview-add-panel-btn');
        const btnWrap = document.getElementById('overview-add-panel-wrap');
        const stack = document.getElementById('overview-panels-stack');
        if (!btn || !stack || !btnWrap) return;

        function showAddPanelButton() {
            btnWrap.style.display = 'flex';
        }

        stack.addEventListener('dblclick', function () {
            showAddPanelButton();
        });

        btn.addEventListener('click', function () {
            const id = 'custom-' + Date.now();
            const card = createExtraPanelCard({
                id: id,
                title: 'New panel',
                subtitle: 'Double-click title/description to edit. Drag items here.'
            });
            stack.appendChild(card);
            const grid = card.querySelector('.overview-panel-grid');
            initGrid(grid);
            wirePanelTitleInlineEdit();
            wirePanelSubtitleInlineEdit();
            persistExtraPanels();
            savePanelOrder(stack);
        });
    }

    initGrid(document.getElementById('overview-expense-grid'));
    initGrid(document.getElementById('overview-income-grid'));
    loadExtraPanels();
    const panelStack = document.getElementById('overview-panels-stack');
    if (panelStack) {
        applyPanelOrder(panelStack);
        Sortable.create(panelStack, {
            draggable: '.overview-panel-card',
            handle: '.overview-panel-handle',
            animation: 170,
            ghostClass: 'overview-panel-sort-ghost',
            onEnd: function () {
                savePanelOrder(panelStack);
                persistExtraPanels();
            }
        });
    }
    wirePanelTitleInlineEdit();
    wirePanelSubtitleInlineEdit();
    wireAddPanelButton();
    document.addEventListener('click', function (e) {
        if (!dragMoved) return;
        dragMoved = false;
        e.preventDefault();
        e.stopPropagation();
    }, true);
})();
</script>
@endif
@if($loanOverviewTooltip && ($loanOverviewTooltip['hasLoans'] ?? false))
<script>
(function () {
    const payload = @json($loanOverviewTooltip);
    const trigger = document.getElementById('dash-loan-summary-trigger');
    if (!trigger || !payload || !payload.hasLoans) return;

    function esc(s) {
        return String(s ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function money(code, amount) {
        const c = code ? esc(code) + '&nbsp;' : '';
        return c + esc(String(amount ?? ''));
    }

    const pop = document.createElement('div');
    pop.id = 'dash-loan-summary-pop';
    pop.setAttribute('role', 'tooltip');
    pop.setAttribute('aria-hidden', 'true');
    document.body.appendChild(pop);

    let hideTimer;

    function buildHtml() {
        const biz = esc(payload.businessName || '');
        const cur = payload.currency || '';
        let body = '';

        if (!payload.hasLoans) {
            body += '<p class="dls-title">Loan summary</p>';
            body += '<p class="dls-sub">' + biz + ' — no loans yet. Open Loans to track repayments.</p>';
        } else {
            body += '<p class="dls-title">' + biz + '</p>';
            body += '<p class="dls-sub">' + esc(String(payload.loanCount)) + ' loan';
            body += payload.loanCount === 1 ? '' : 's';
            body += ' · installments use nominal APR amortization or flat total interest (same rules as Loan Management preview).</p>';

            payload.loans.forEach(function (L) {
                body += '<div class="dls-loan">';
                body += '<p class="dls-loan-name">' + esc(L.name);
                body += ' <span style="opacity:.72;font-weight:600;font-size:11px;">' + esc(L.bankName) + '</span></p>';
                body += '<div class="dls-row"><span>Principal</span><span class="dls-strong">' + money(cur, L.principalFormatted) + '</span></div>';
                body += '<div class="dls-row"><span>Interest</span><span>' + esc(L.rateTypeLabel) + '&nbsp;' + esc(L.rateDisplay) + '</span></div>';
                body += '<div class="dls-row"><span>Schedule</span><span>' + esc(L.cadenceLabel) + ' · ' + esc(String(L.periods)) + ' periods <span style="opacity:.85;">(' + esc(L.periodsSource) + ')</span></span></div>';
                body += '<div class="dls-row"><span>Per period</span><span class="dls-strong">' + money(cur, L.installmentFormatted) + '</span></div>';
                body += '<div class="dls-row"><span>Budget equiv. monthly</span><span class="dls-strong">' + money(cur, L.approxMonthlyFormatted) + '</span></div>';
                const dt = [];
                if (L.firstDue) dt.push(esc(L.firstDue));
                if (L.ending) dt.push(esc(L.ending));
                if (dt.length) {
                    body += '<div class="dls-row"><span>Dates</span><span>' + dt.join(' → ') + '</span></div>';
                }
                body += '</div>';
            });

            body += '<div class="dls-foot"><span>Approx. monthly (all loans)</span><span>' + money(cur, payload.formattedTotalMonthly) + '</span></div>';
            body += '<p class="dls-hint">Monthly budgeting scales daily installments ×30 and yearly ÷12.</p>';
        }

        pop.innerHTML = body;
    }

    function positionPop() {
        const margin = 8;
        const rect = trigger.getBoundingClientRect();
        const pw = pop.offsetWidth || 320;
        let left = rect.left + rect.width / 2 - pw / 2;
        left = Math.max(margin, Math.min(left, window.innerWidth - margin - pw));
        let top = rect.bottom + margin;
        const ph = pop.offsetHeight;
        if (ph && top + ph > window.innerHeight - margin && rect.top > ph + margin) {
            top = rect.top - ph - margin;
        }
        pop.style.left = Math.round(left) + 'px';
        pop.style.top = Math.round(top) + 'px';
    }

    function repositionIfVisible() {
        if (pop.classList.contains('dash-loan-summary-pop--on')) positionPop();
    }

    window.addEventListener('resize', repositionIfVisible);
    window.addEventListener('scroll', repositionIfVisible, true);

    function showTip() {
        window.clearTimeout(hideTimer);
        buildHtml();
        pop.classList.add('dash-loan-summary-pop--on');
        pop.setAttribute('aria-hidden', 'false');
        positionPop();
        window.requestAnimationFrame(function () { positionPop(); });
    }

    function hideTip() {
        hideTimer = window.setTimeout(function () {
            pop.classList.remove('dash-loan-summary-pop--on');
            pop.setAttribute('aria-hidden', 'true');
        }, 200);
    }

    trigger.addEventListener('mouseenter', showTip);
    trigger.addEventListener('mouseleave', hideTip);
})();
</script>
@endif
@endsection
