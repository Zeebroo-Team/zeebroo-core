{{-- Opens the bank's Mastercard Gateway hosted payment page (MPGS Hosted Checkout). --}}
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Secure payment - {{ $store->name }}</title>
@if($store->logo_url)<link rel="icon" href="{{ $store->logo_url }}">@endif
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
body{margin:0;min-height:100vh;display:grid;place-items:center;background:#f7f7fb;color:#1f2937;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}
.pay{max-width:420px;margin:16px;padding:32px 28px;background:#fff;border:1px solid #e5e7eb;border-radius:14px;text-align:center}
.pay i.big{font-size:36px;color:{{ $store->theme_color ?: '#7c3aed' }};margin-bottom:14px}
.pay h1{font-size:20px;margin:0 0 8px}
.pay p{margin:0;color:#6b7280;font-size:14px;line-height:1.5}
.pay a{display:inline-block;margin-top:18px;color:{{ $store->theme_color ?: '#7c3aed' }};font-size:14px}
#pay-err{display:none;color:#dc2626;margin-top:14px}
</style>
<script src="{{ $scriptUrl }}" data-error="payError" data-cancel="{{ $cancelUrl }}"></script>
</head>
<body>
<div class="pay">
    <i class="fa fa-lock big"></i>
    <h1>Opening secure payment...</h1>
    <p>Order <b>{{ $order->order_no }}</b> - you are being taken to the bank's secure card page.</p>
    <p id="pay-err">The card page could not be opened. Please try again, or contact us to pay another way.</p>
    <a href="{{ $cancelUrl }}">Back to your order</a>
</div>
<script>
function payError() { document.getElementById('pay-err').style.display = 'block'; }
try {
    Checkout.configure({ session: { id: @json($sessionId) } });
    Checkout.showPaymentPage();
} catch (e) { payError(); }
</script>
</body>
</html>
