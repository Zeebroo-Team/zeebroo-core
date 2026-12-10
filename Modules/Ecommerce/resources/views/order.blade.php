@php
    use Modules\Ecommerce\Models\Order;
    use Modules\Ecommerce\Models\Store;

    // Order confirmation page. One markup; the "thanks" layout part picks how it is arranged
    // (op-receipt, op-split, op-banner, op-simple) through CSS grid areas below.
    $preview  = $preview ?? false;
    $images   = collect($images ?? []);
    $variant  = $layout['thanks'] ?? 'receipt';
    $cur      = $store->currency ?: '';
    $money    = fn ($n) => trim($cur . ' ' . number_format((float) $n, 2));
    $qty      = fn ($q) => rtrim(rtrim(number_format((float) $q, 3), '0'), '.');
    $isOnline = $order->isOnlinePayment();
    $isPaid   = $order->payment_status === 'paid';
    $awaiting = ! $preview && $isOnline && ! $isPaid && ! $cancelled && $order->placed_at?->gt(now()->subMinutes(10));
    $orderOff = $order->status === 'cancelled';
    $count    = $order->items->sum(fn ($i) => (float) $i->quantity);
    $home     = $preview ? '#' : $store->publicUrl();

    // Headline, sub-line, icon and tone for the order's current state.
    [$icon, $tone, $title, $sub] = match (true) {
        $orderOff  => ['fa-circle-xmark', 'bad',  'This order was cancelled', 'Please contact us if you have any questions about it.'],
        $isPaid    => ['fa-circle-check', 'ok',   'Payment received - thank you!', 'Your order is confirmed. We will let you know when it is on the way.'],
        $cancelled => ['fa-circle-xmark', 'bad',  'Payment was not completed', 'Your order is saved. Please contact us to complete payment, or place a new order.'],
        $awaiting  => ['fa-spinner fa-spin', 'wait', 'Confirming your payment...', 'This page refreshes automatically.'],
        $isOnline  => ['fa-clock', 'wait',      'Payment pending', 'We have not received payment confirmation yet. We will contact you if anything is needed.'],
        default    => ['fa-circle-check', 'ok', 'Order received - thank you!', 'We will contact you' . ($order->customer_phone ? ' on ' . $order->customer_phone : '') . ' to confirm delivery.'],
    };

    // Progress steps (hidden for cancelled orders).
    $steps   = ['pending' => ['Placed', 'fa-receipt'], 'confirmed' => ['Confirmed', 'fa-thumbs-up'], 'processing' => ['Packed', 'fa-box'], 'shipped' => ['On the way', 'fa-truck-fast'], 'delivered' => ['Delivered', 'fa-house-circle-check']];
    $stepAt  = array_search($order->status, array_keys($steps), true);
    $stepAt  = $stepAt === false ? 0 : $stepAt;

    $payBadge = $isPaid ? ['Paid', 'ok'] : ($order->payment_status === 'refunded' ? ['Refunded', 'muted'] : ($order->payment_method === 'cod' ? ['Pay on delivery', 'muted'] : ['Not paid yet', 'wait']));
    $showBank = $order->payment_method === 'bank_transfer' && ! $isPaid && $store->bank_transfer_details;
@endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Order {{ $order->order_no }} - {{ $store->name }}</title>
@if($store->logo_url)<link rel="icon" href="{{ $store->logo_url }}">@endif
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
@if(isset(Store::FONTS[$template]))
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family={{ Store::FONTS[$template] }}&display=swap">
@endif
@include('ecommerce::partials.styles')
@if($awaiting)
    {{-- Gateway confirmations can arrive a few seconds after the customer returns. --}}
    <meta http-equiv="refresh" content="6">
@endif
<style>
.op-head .sf-head-in{justify-content:space-between}
.op-head-links{display:flex;align-items:center;gap:16px;font-size:14px}
.op-head-links a{color:var(--muted);text-decoration:none;display:inline-flex;align-items:center;gap:6px;white-space:nowrap}
.op-head-links a:hover{color:var(--accent)}
.op-page{max-width:1040px;margin:0 auto;padding:32px 16px 64px}
.op-wrap{display:grid;gap:18px;grid-template-columns:minmax(0,1fr);grid-template-areas:"hero" "steps" "items" "details" "actions"}
.op-main{display:contents}
.op-card{background:var(--card);border:1px solid var(--border);border-radius:var(--radius);padding:22px}
.op-card-h{display:flex;align-items:center;justify-content:space-between;gap:10px;margin:0 0 6px;font-size:15px;font-weight:750;font-family:var(--font-head)}
.op-card-h small{font-family:var(--font);font-weight:500;font-size:13px;color:var(--muted)}

/* Status */
.op-hero{grid-area:hero;text-align:center;padding:8px 0 4px}
.op-ic{width:68px;height:68px;border-radius:50%;display:inline-grid;place-items:center;font-size:32px;margin-bottom:14px;background:color-mix(in srgb,var(--ok) 14%,transparent);color:var(--ok)}
.op-ic.bad{background:color-mix(in srgb,var(--danger) 12%,transparent);color:var(--danger)}
.op-ic.wait{background:color-mix(in srgb,var(--accent) 12%,transparent);color:var(--accent)}
.op-hero h1{margin:0 0 8px;font-size:clamp(24px,3.4vw,32px);line-height:1.2;font-weight:var(--head-weight)}
.op-hero p{margin:0 auto;color:var(--muted);max-width:520px;font-size:15px}
.op-meta{display:flex;flex-wrap:wrap;justify-content:center;gap:8px;margin-top:16px}
.op-chip{display:inline-flex;align-items:center;gap:7px;padding:7px 13px;border-radius:999px;background:var(--card);border:1px solid var(--border);font-size:13px;color:var(--muted)}
.op-chip b{color:var(--text);font-weight:700}
.op-chip button{border:0;background:none;color:var(--muted);cursor:pointer;padding:0 0 0 2px;font-size:12px}
.op-chip button:hover{color:var(--accent)}

/* Progress */
.op-steps{grid-area:steps;padding:20px 18px}
.op-steps ol{list-style:none;margin:0;padding:0;display:grid;grid-template-columns:repeat(5,1fr)}
.op-steps li{position:relative;display:grid;justify-items:center;gap:8px;text-align:center;font-size:12.5px;color:var(--muted)}
.op-steps li::before{content:"";position:absolute;top:17px;right:50%;width:100%;height:3px;background:var(--border);z-index:0}
.op-steps li:first-child::before{display:none}
.op-steps li.done::before,.op-steps li.now::before{background:var(--accent)}
.op-steps .dot{position:relative;z-index:1;width:36px;height:36px;border-radius:50%;display:grid;place-items:center;background:var(--card);border:2px solid var(--border);font-size:14px}
.op-steps li.done .dot,.op-steps li.now .dot{background:var(--accent);border-color:var(--accent);color:var(--on-accent)}
.op-steps li.now{color:var(--text);font-weight:700}
.op-steps li.now .dot{box-shadow:0 0 0 5px color-mix(in srgb,var(--accent) 20%,transparent)}

/* Items + totals */
.op-items{grid-area:items;align-self:start}
.op-line{display:grid;grid-template-columns:56px minmax(0,1fr) auto;gap:14px;align-items:center;padding:14px 0;border-bottom:1px solid var(--border)}
.op-line:last-of-type{border-bottom:0}
.op-img{position:relative;width:56px;height:56px;border-radius:calc(var(--radius) * .6);background:color-mix(in srgb,var(--text) 5%,var(--card));border:1px solid var(--border);display:grid;place-items:center;color:var(--muted)}
.op-img img{width:100%;height:100%;object-fit:cover;border-radius:inherit}
.op-img em{position:absolute;top:-7px;right:-7px;min-width:20px;height:20px;padding:0 5px;border-radius:999px;background:var(--text);color:var(--card);font:700 11px/20px var(--font);text-align:center;font-style:normal}
.op-name{min-width:0}
.op-name b{display:block;font-size:14.5px;font-weight:600;line-height:1.35;overflow-wrap:anywhere}
.op-name small{color:var(--muted);font-size:12.5px}
.op-amt{font-weight:700;font-size:14.5px;white-space:nowrap;text-align:right}
.op-tot{margin-top:6px;padding-top:12px;border-top:1px solid var(--border)}
.op-tot div{display:flex;justify-content:space-between;gap:10px;padding:4px 0;font-size:14px;color:var(--muted)}
.op-tot div span:last-child{color:var(--text)}
.op-tot .grand{margin-top:8px;padding-top:12px;border-top:1px solid var(--border);font-size:18px;font-weight:800;color:var(--text)}

/* Details */
.op-details{grid-area:details;align-self:start}
.op-dl{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px;margin:10px 0 0}
.op-dl div{min-width:0}
.op-dl dt{display:flex;align-items:center;gap:7px;font-size:12px;text-transform:uppercase;letter-spacing:.06em;color:var(--muted);margin-bottom:5px}
.op-dl dd{margin:0;font-size:14px;line-height:1.55;overflow-wrap:anywhere}
.op-badge{display:inline-block;margin-top:4px;padding:2px 9px;border-radius:999px;font-size:12px;font-weight:700;background:color-mix(in srgb,var(--text) 8%,transparent);color:var(--muted)}
.op-badge.ok{background:color-mix(in srgb,var(--ok) 14%,transparent);color:var(--ok)}
.op-badge.wait{background:color-mix(in srgb,var(--accent) 14%,transparent);color:var(--accent)}
.op-bank{margin-top:18px;padding:14px 16px;border-radius:calc(var(--radius) * .7);background:color-mix(in srgb,var(--accent) 7%,var(--card));border:1px dashed color-mix(in srgb,var(--accent) 45%,var(--border))}
.op-bank p{margin:0 0 8px;font-size:13px;color:var(--muted)}
.op-bank .op-bank-details{margin:0 0 8px;font-size:14px;line-height:1.6;color:var(--text)}
.op-bank .op-bank-details p,.op-bank .op-bank-details ul,.op-bank .op-bank-details ol{margin:0 0 .4em;font-size:14px;color:var(--text)}

/* Actions */
.op-actions{grid-area:actions;display:flex;flex-wrap:wrap;gap:10px;align-self:start}
.op-actions .sf-primary{width:auto;flex:1 1 auto;margin:0;padding:13px 20px;white-space:nowrap}
.op-btn{flex:1 1 auto;white-space:nowrap;display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:12px 18px;border-radius:var(--btn-radius);border:1px solid var(--border);background:var(--card);color:var(--text);font:600 14px var(--font);text-decoration:none;cursor:pointer}
.op-btn:hover{border-color:var(--accent);color:var(--accent)}
.op-btn.wa{background:#25d366;border-color:#25d366;color:#fff}
.op-btn.wa:hover{filter:brightness(.95);color:#fff}
.op-foot{text-align:center;color:var(--muted);font-size:12.5px;padding:0 16px 30px}

/* ── Receipt: one centred card, receipt-style dashed rules ── */
.op-receipt .op-page{max-width:660px}
.op-receipt .op-wrap{gap:0;background:var(--card);border:1px solid var(--border);border-radius:var(--radius);padding:34px 30px 28px;box-shadow:0 18px 50px -24px rgba(0,0,0,.18)}
.op-receipt .op-card{border:0;border-radius:0;padding:22px 0;background:none;border-top:2px dashed var(--border)}
.op-receipt .op-hero{padding-bottom:24px}
.op-receipt .op-chip{background:var(--bg)}
.op-receipt .op-actions{padding-top:22px;border-top:2px dashed var(--border)}

/* ── Two columns: message left, sticky summary right ── */
.op-split .op-wrap{grid-template-columns:minmax(0,1.15fr) minmax(0,.85fr);grid-template-rows:auto auto auto 1fr;grid-template-areas:"hero items" "steps items" "details items" "actions items";gap:18px 28px}
.op-split .op-hero{text-align:left;padding:6px 0 8px}
.op-split .op-hero p{margin:0}
.op-split .op-meta{justify-content:flex-start}
.op-split .op-items{position:sticky;top:84px}

/* ── Brand banner: big colour block, then cards side by side ── */
.op-banner .op-wrap{grid-template-columns:minmax(0,1.2fr) minmax(0,.8fr);grid-template-rows:auto auto auto 1fr;grid-template-areas:"hero hero" "steps steps" "items details" "items actions"}
.op-banner .op-hero{background:linear-gradient(130deg,var(--accent),color-mix(in srgb,var(--accent) 55%,#111));color:var(--on-accent);border-radius:var(--radius);padding:44px 24px 40px}
.op-banner .op-hero p{color:inherit;opacity:.88}
.op-banner .op-ic{background:rgba(255,255,255,.2);color:inherit}
.op-banner .op-chip{background:rgba(255,255,255,.16);border-color:rgba(255,255,255,.28);color:inherit}
.op-banner .op-chip b,.op-banner .op-chip button{color:inherit}

/* ── Simple: short and calm, no photos or progress ── */
.op-simple .op-page{max-width:560px}
.op-simple .op-wrap{grid-template-areas:"hero" "items" "details" "actions"}
.op-simple .op-steps{display:none}
.op-simple .op-ic{background:none;width:auto;height:auto;font-size:44px;margin-bottom:10px}
.op-simple .op-card{border:0;background:none;padding:0}
.op-simple .op-items{border-top:1px solid var(--border);border-bottom:1px solid var(--border);padding:6px 0 12px}
.op-simple .op-line{grid-template-columns:minmax(0,1fr) auto;padding:10px 0}
.op-simple .op-img{display:none}
.op-simple .op-card-h{display:none}
.op-simple .op-dl{margin:0}
.op-simple .op-actions{flex-direction:column}
.op-simple .op-actions > *{flex:0 0 auto}

@media (max-width:760px){
  .op-page{padding:22px 14px 48px}
  .op-split .op-wrap,.op-banner .op-wrap{grid-template-columns:minmax(0,1fr);grid-template-rows:none;grid-template-areas:"hero" "steps" "items" "details" "actions"}
  .op-split .op-items{position:static}
  .op-split .op-hero{text-align:center}
  .op-split .op-meta{justify-content:center}
  .op-receipt .op-wrap{padding:26px 18px 20px}
  .op-steps li{font-size:11px}
  .op-steps .dot{width:30px;height:30px;font-size:12px}
  .op-steps li::before{top:14px}
  .op-dl{grid-template-columns:minmax(0,1fr)}
}
@media (max-width:480px){
  .op-head-links span{display:none}
  .op-head-links a i{font-size:17px}
  .op-actions{flex-direction:column}
  .op-actions > *{flex:0 0 auto}
  .op-line{grid-template-columns:48px minmax(0,1fr) auto;gap:10px}
  .op-img{width:48px;height:48px}
}
@media print{
  .sf-head,.op-actions,.op-foot,.op-chip button{display:none!important}
  body{background:#fff}
  .op-page{padding:0}
}
</style>
</head>
<body class="tpl-{{ $template }} op-{{ $variant }}">
<header class="sf-head op-head">
    <div class="sf-head-in">
        <a class="sf-brand" href="{{ $home }}">
            @if($store->logo_url)<img src="{{ $store->logo_url }}" alt="">@endif
            <span>{{ $store->name }}</span>
        </a>
        <nav class="op-head-links">
            <a href="{{ $preview ? '#' : $home . '#track' }}"><i class="fa fa-location-dot"></i><span>Track order</span></a>
            <a href="{{ $home }}"><i class="fa fa-arrow-left"></i><span>Back to shop</span></a>
        </nav>
    </div>
</header>

<main class="op-page">
    <div class="op-wrap">
        <div class="op-main">
            <section class="op-hero">
                <span class="op-ic {{ $tone }}"><i class="fa {{ $icon }}"></i></span>
                <h1>{{ $title }}</h1>
                <p>{{ $sub }}</p>
                <div class="op-meta">
                    <span class="op-chip">Order <b id="op-no">{{ $order->order_no }}</b><button type="button" data-copy="{{ $order->order_no }}" title="Copy order number" aria-label="Copy order number"><i class="fa-regular fa-copy"></i></button></span>
                    @if($order->placed_at)<span class="op-chip"><i class="fa-regular fa-calendar"></i> {{ $order->placed_at->format('j M Y, g:i A') }}</span>@endif
                    <span class="op-chip"><i class="fa fa-wallet"></i> {{ $methodLabel }}</span>
                </div>
            </section>

            @unless($orderOff)
                <section class="op-card op-steps" aria-label="Order progress">
                    <ol>
                        @foreach($steps as $key => [$label, $stepIcon])
                            <li class="{{ $loop->index < $stepAt ? 'done' : ($loop->index === $stepAt ? 'now' : '') }}">
                                <span class="dot"><i class="fa {{ $loop->index < $stepAt ? 'fa-check' : $stepIcon }}"></i></span>
                                <span>{{ $label }}</span>
                            </li>
                        @endforeach
                    </ol>
                </section>
            @endunless

            <section class="op-card op-details">
                <h2 class="op-card-h">Order details</h2>
                <dl class="op-dl">
                    <div>
                        <dt><i class="fa fa-location-dot"></i> Delivering to</dt>
                        <dd><strong>{{ $order->customer_name }}</strong><br>{{ $order->shipping_address }}@if($order->shipping_city)<br>{{ $order->shipping_city }}@endif</dd>
                    </div>
                    <div>
                        <dt><i class="fa fa-phone"></i> Contact</dt>
                        <dd>{{ $order->customer_phone ?: '-' }}@if($order->customer_email)<br>{{ $order->customer_email }}@endif</dd>
                    </div>
                    <div>
                        <dt><i class="fa fa-wallet"></i> Payment</dt>
                        <dd>{{ $methodLabel }}<br><span class="op-badge {{ $payBadge[1] }}">{{ $payBadge[0] }}</span></dd>
                    </div>
                    <div>
                        <dt><i class="fa fa-truck"></i> Status</dt>
                        <dd>{{ $orderOff ? 'Cancelled' : $steps[$order->status][0] ?? ucfirst($order->status) }}@if($order->tracking_no)<br>Tracking: <strong>{{ $order->tracking_no }}</strong>@endif</dd>
                    </div>
                    {{-- Answers to the store's extra checkout fields --}}
                    @foreach(is_array($order->custom_fields) ? $order->custom_fields : [] as $answer)
                        <div>
                            <dt><i class="fa fa-list-check"></i> {{ $answer['label'] ?? '' }}</dt>
                            <dd>{{ ($answer['value'] ?? '') !== '' ? $answer['value'] : '-' }}</dd>
                        </div>
                    @endforeach
                </dl>
                @if($showBank)
                    <div class="op-bank">
                        <p><i class="fa fa-building-columns"></i> Please transfer <strong>{{ $money($order->total) }}</strong> to:</p>
                        <div class="sf-rich op-bank-details">{!! \Modules\Ecommerce\Support\RichText::toHtml($store->bank_transfer_details) !!}</div>{{-- cleaned by RichText::toHtml --}}
                        <p style="margin:0">Use <strong>{{ $order->order_no }}</strong> as the payment reference.</p>
                    </div>
                @endif
            </section>

            <div class="op-actions">
                <a class="sf-primary" href="{{ $home }}"><i class="fa fa-bag-shopping"></i> Continue shopping</a>
                @if($waLink)
                    <a class="op-btn wa" href="{{ $preview ? '#' : $waLink }}" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i> Send on WhatsApp</a>
                @endif
                <button type="button" class="op-btn" data-print><i class="fa fa-print"></i> Print</button>
            </div>
        </div>

        <aside class="op-card op-items">
            <h2 class="op-card-h">Order summary <small>{{ $qty($count) }} {{ $count == 1 ? 'item' : 'items' }}</small></h2>
            @foreach($order->items as $item)
                @php $img = $item->product_id ? $images->get($item->product_id) : null; @endphp
                <div class="op-line">
                    <span class="op-img">
                        @if($img)<img src="{{ $img }}" alt="" loading="lazy">@else<i class="fa fa-box-open"></i>@endif
                        @if((float) $item->quantity > 1)<em>{{ $qty($item->quantity) }}</em>@endif
                    </span>
                    <div class="op-name">
                        <b>{{ $item->name }}</b>
                        <small>{{ $money($item->unit_price) }} x {{ $qty($item->quantity) }}</small>
                    </div>
                    <span class="op-amt">{{ $money($item->line_total) }}</span>
                </div>
            @endforeach
            <div class="op-tot">
                <div><span>Subtotal</span><span>{{ $money($order->subtotal) }}</span></div>
                <div><span>Delivery</span><span>{{ (float) $order->shipping_fee ? $money($order->shipping_fee) : 'Free' }}</span></div>
                <div class="grand"><span>Total</span><span>{{ $money($order->total) }}</span></div>
            </div>
        </aside>
    </div>
</main>
<p class="op-foot">Keep your order number <strong>{{ $order->order_no }}</strong> to track your order. Questions? Contact {{ $store->name }}@if($store->contact_phone) on {{ $store->contact_phone }}@endif.</p>

<script>
(function () {
  const preview = @json($preview);
  document.addEventListener('click', e => {
    const copy = e.target.closest('[data-copy]');
    if (copy) {
      navigator.clipboard?.writeText(copy.dataset.copy).then(() => {
        copy.innerHTML = '<i class="fa fa-check"></i>';
        setTimeout(() => { copy.innerHTML = '<i class="fa-regular fa-copy"></i>'; }, 1500);
      }).catch(() => {});
      return;
    }
    if (preview) { if (e.target.closest('a, button')) e.preventDefault(); return; }
    if (e.target.closest('[data-print]')) window.print();
  });
})();
</script>
</body>
</html>
