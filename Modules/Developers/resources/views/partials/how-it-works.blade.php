{{-- How it works guide for webhooks. Same content as the desktop app's How it works tab (electron_app/renderer/index.html), with web wording. Keep both in step. --}}
@verbatim
          <div class="dev-how-nav" id="dev-how-nav" role="tablist">
            <div class="dev-how-seg">
              <button type="button" class="active" data-how-go="overview">Overview</button>
              <button type="button" data-how-go="test">Testing</button>
              <button type="button" data-how-go="server">Your server</button>
              <button type="button" data-how-go="request">Request &amp; body</button>
              <button type="button" data-how-go="events">Events</button>
              <button type="button" data-how-go="signature">Signature</button>
              <button type="button" data-how-go="deliveries">Deliveries &amp; retries</button>
              <button type="button" data-how-go="help">Help</button>
            </div>
          </div>
            <div class="dev-how-page is-on" data-how-page="overview">
            <!-- 1. What is a webhook -->
            <div class="mac-section">
              <div class="mac-section-title">What is a webhook?</div>
              <div class="mac-group dev-group dev-how-text">
                <p>A webhook is a message we send to <b>your</b> server the moment something happens in your business. Instead of your program asking us "anything new?" every few minutes (polling), we tell it straight away.</p>
                <p>Technically it is a normal <b>HTTP POST request</b> with a <b>JSON body</b>, sent to a URL you choose. Your server reads the JSON, does its own work (save to a database, send an email, update a spreadsheet) and answers <code class="dev-ic">200 OK</code>.</p>
                <div class="dev-flow">
                  <div class="dev-flow-box"><i class="fa fa-store"></i><b>Your business</b><small>A sale is made</small></div>
                  <div class="dev-flow-arrow">
                    <span>POST JSON</span><i class="fa fa-arrow-right-long"></i>
                    <i class="fa fa-arrow-left-long is-back"></i><span>200 OK</span>
                  </div>
                  <div class="dev-flow-box"><i class="fa fa-server"></i><b>Your server</b><small>https://your-site.com/webhook</small></div>
                </div>
              </div>
            </div>

            <!-- 2. Steps -->
            <div class="mac-section">
              <div class="mac-section-title">How to set one up</div>
              <div class="mac-group dev-group dev-how-steps">
                <div class="dev-how-step"><span class="dev-how-num">1</span><span><b>Make an endpoint on your server</b><small>A URL that accepts POST requests, for example https://your-site.com/zeebroo/webhook. Copy a code sample from the Signature page to start.</small></span></div>
                <div class="dev-how-step"><span class="dev-how-num">2</span><span><b>Add the webhook here</b><small>Click New webhook, give it a name, paste the URL and tick the events you want. You only get the events you tick.</small></span></div>
                <div class="dev-how-step"><span class="dev-how-num">3</span><span><b>Copy the signing secret</b><small>The secret is on the webhook card: click the eye to see it or the copy button to copy it. Save it on your server as an environment variable, such as ZEEBROO_WEBHOOK_SECRET. Lost it? Regenerate secret on the card makes a new one.</small></span></div>
                <div class="dev-how-step"><span class="dev-how-num">4</span><span><b>Send a test</b><small>Click the Send test button on the webhook card. Your URL gets a webhook.test event right away, so you can check it works before real data arrives.</small></span></div>
                <div class="dev-how-step"><span class="dev-how-num">5</span><span><b>Go live</b><small>From now on, each ticked event is sent to your URL within a few seconds of it happening.</small></span></div>
              </div>
            </div>
            </div>
            <div class="dev-how-page" data-how-page="test">
            <!-- 2b. How to test -->
            <div class="mac-section">
              <div class="mac-section-title">How to test</div>
              <div class="cwa-note cwa-note--warn"><i class="fa fa-triangle-exclamation"></i><span><b>You need your own server to test with.</b> We send webhooks to a URL you give us, but we do not give you a test server. Use your own endpoint, a tunnel to your own computer, or a free inspector site. The URL must be public: localhost, 127.0.0.1 and private network addresses are blocked.</span></div>
            </div>

            <div class="mac-section">
              <div class="mac-section-title">1. Get a URL that receives webhooks</div>
              <div class="mac-group dev-group">
                <div class="mac-row"><span class="mac-row-label">Just see what we send<small>Open a free inspector such as webhook.site. It gives you a public URL and shows every request it gets. Good for a first look. Do not use it for real customer data.</small></span></div>
                <div class="mac-row"><span class="mac-row-label">Your own code on your computer<small>Run your endpoint on your computer (a code sample is on the Signature page), then open a tunnel so we can reach it. The tunnel gives you a public https:// URL.</small></span></div>
                <div class="mac-row"><span class="mac-row-label">Your own test or staging server<small>Put your endpoint on a server that is already on the internet, for example https://test.your-site.com/zeebroo/webhook.</small></span></div>
              </div>
              <div class="dev-code-wrap">
                <div class="dev-code-hd"><span>Tunnel with ngrok - if your endpoint runs on port 8000</span><button type="button" class="dev-code-copy"><i class="fa fa-copy"></i> Copy</button></div>
<pre class="dev-code">ngrok http 8000</pre>
              </div>
              <div class="dev-code-wrap">
                <div class="dev-code-hd"><span>Or Cloudflare Tunnel - same idea, no account needed</span><button type="button" class="dev-code-copy"><i class="fa fa-copy"></i> Copy</button></div>
<pre class="dev-code">cloudflared tunnel --url http://localhost:8000</pre>
              </div>
              <p class="dev-how-sub">Both print a public https:// address. Add your endpoint's path to it, for example https://abc123.ngrok-free.app/zeebroo/webhook.</p>
            </div>

            <div class="mac-section">
              <div class="mac-section-title">2. Try it</div>
              <div class="mac-group dev-group dev-how-steps">
                <div class="dev-how-step"><span class="dev-how-num">1</span><span><b>Add a webhook with that URL</b><small>Click New webhook, paste the URL, tick the events you want and save. Copy the signing secret into your server.</small></span></div>
                <div class="dev-how-step"><span class="dev-how-num">2</span><span><b>Send a test</b><small>Click the Send test button on the webhook card. Your URL gets a webhook.test event at once, and you see if your server answered 2xx.</small></span></div>
                <div class="dev-how-step"><span class="dev-how-num">3</span><span><b>Make a real event</b><small>Make a sale, an invoice, or whatever event you ticked. It arrives within a few seconds.</small></span></div>
                <div class="dev-how-step"><span class="dev-how-num">4</span><span><b>Check the delivery log</b><small>Open Recent deliveries on the webhook card. Green dots worked. Click a row to see what we sent and what your server answered. Use Send again after you change your code.</small></span></div>
                <div class="dev-how-step"><span class="dev-how-num">5</span><span><b>Test a failure</b><small>Make your endpoint answer 500 for a moment, then send a test. The delivery gets a red dot in Recent deliveries. Change it back when you are done.</small></span></div>
              </div>
              <div class="cwa-note"><i class="fa fa-circle-info"></i><span>A real event that stays orange in the log for more than a few minutes is waiting on our side, not yours. If it does not change, contact Zeebroo support.</span></div>
              <div class="cwa-note"><i class="fa fa-lightbulb"></i><span><b>Hint:</b> if you run Zeebroo on your own server and deliveries stay orange (Pending), the queue worker is not running. Start it in a terminal in the Zeebroo folder and keep it open.</span></div>
              <div class="dev-code-wrap">
                <div class="dev-code-hd"><span>Start the queue worker - sends the waiting webhooks</span><button type="button" class="dev-code-copy"><i class="fa fa-copy"></i> Copy</button></div>
<pre class="dev-code">php artisan queue:work</pre>
              </div>
            </div>
            </div>
            <div class="dev-how-page" data-how-page="server">
            <!-- 3. Your URL -->
            <div class="mac-section">
              <div class="mac-section-title">What your URL must do</div>
              <div class="mac-group dev-group">
                <div class="mac-row"><span class="mac-row-label">Be reachable from the internet<small>Use a public http:// or https:// address. https is strongly advised. localhost, 127.0.0.1 and private network addresses (192.168.x.x, 10.x.x.x) are blocked.</small></span></div>
                <div class="mac-row"><span class="mac-row-label">Not redirect<small>Redirects are not followed. If http:// redirects to https://, put the https:// address in the webhook.</small></span></div>
                <div class="mac-row"><span class="mac-row-label">Answer with a 2xx code<small>200, 201, 202 or 204 all mean "received". Any other code (400, 401, 404, 500 ...) counts as a failed delivery.</small></span></div>
                <div class="mac-row"><span class="mac-row-label">Answer within 10 seconds<small>If your work takes longer, save the event, answer 200 first, then do the slow work in the background (a queue or job).</small></span></div>
                <div class="mac-row"><span class="mac-row-label">No login needed<small>Do not put the URL behind a login or a CSRF check. The signature (see the Signature page) is how you know the request is really from us.</small></span></div>
              </div>
              <div class="cwa-note"><i class="fa fa-lightbulb"></i><span>Testing on your own computer? Use a tunnel such as ngrok or Cloudflare Tunnel to get a public URL, or paste a free inspector URL (for example webhook.site) to just see what we send.</span></div>
            </div>
            </div>
            <div class="dev-how-page" data-how-page="request">
            <!-- 4. The request -->
            <div class="mac-section">
              <div class="mac-section-title">The request we send</div>
              <div class="mac-group dev-group dev-how-copyrows">
                <div class="mac-row"><span class="mac-row-label">Method<small>POST</small></span></div>
                <div class="mac-row"><span class="mac-row-label">Content-Type<small>application/json</small></span></div>
                <div class="mac-row"><span class="mac-row-label">User-Agent<small>Zeebroo-Webhooks/1.0</small></span></div>
                <div class="mac-row"><span class="mac-row-label">X-Zeebroo-Event<small>The event name, the same as "event" in the body. Example: sale.created</small></span></div>
                <div class="mac-row"><span class="mac-row-label">X-Zeebroo-Delivery<small>A unique id for this one delivery, shown in Recent deliveries. The 3 automatic tries of one delivery share it, but Send again gets a new one. To skip duplicates use "id" in the body, which never changes.</small></span></div>
                <div class="mac-row"><span class="mac-row-label">X-Zeebroo-Timestamp<small>When this attempt was sent, in Unix seconds. Example: 1766398500</small></span></div>
                <div class="mac-row"><span class="mac-row-label">X-Zeebroo-Signature<small>sha256= followed by an HMAC-SHA256 hex string. See the Signature page.</small></span></div>
              </div>
            </div>

            <!-- 5. The body -->
            <div class="mac-section">
              <div class="mac-section-title">The JSON body</div>
              <div class="mac-group dev-group dev-how-copyrows">
                <div class="mac-row"><span class="mac-row-label">id<small>Unique id of the event (UUID). Store it to ignore the same event twice.</small></span></div>
                <div class="mac-row"><span class="mac-row-label">event<small>What happened. Use it to decide what your code does.</small></span></div>
                <div class="mac-row"><span class="mac-row-label">created_at<small>When the event happened, ISO 8601 with time zone.</small></span></div>
                <div class="mac-row"><span class="mac-row-label">business<small>The id and name of the business it came from. Handy if one server serves several shops.</small></span></div>
                <div class="mac-row"><span class="mac-row-label">data<small>The details. Its shape depends on the event. Read it with a fallback, because new fields can be added later.</small></span></div>
              </div>
              <div class="dev-code-wrap">
                <div class="dev-code-hd"><span>Example: sale.created</span><button type="button" class="dev-code-copy"><i class="fa fa-copy"></i> Copy</button></div>
<pre class="dev-code">{
  "id": "8f3b6c2e-4a1d-4b7e-9c55-1d2e3f4a5b6c",
  "event": "sale.created",
  "created_at": "2026-12-22T10:15:00+05:30",
  "business": { "id": 12, "name": "My Shop" },
  "data": {
    "sale": {
      "id": 5512,
      "reference": "INV-000123",
      "total": 2450.00,
      "subtotal": 2450.00,
      "payment_method": "cash",
      "status": "completed",
      "created_at": "2026-12-22T10:15:00+05:30",
      "items": [
        { "product_id": 88, "name": "Coffee 250g", "qty": 2, "unit_price": 1225.00, "total": 2450.00 }
      ]
    },
    "customer": { "id": 301, "name": "Nimal Perera", "email": "nimal@example.com", "phone": "0771234567" }
  }
}</pre>
              </div>
              <div class="dev-code-wrap">
                <div class="dev-code-hd"><span>Example: webhook.test (the Send test button)</span><button type="button" class="dev-code-copy"><i class="fa fa-copy"></i> Copy</button></div>
<pre class="dev-code">{
  "id": "0c9e1f7a-2b3c-4d5e-8f90-a1b2c3d4e5f6",
  "event": "webhook.test",
  "created_at": "2026-12-22T10:20:00+05:30",
  "business": { "id": 12, "name": "My Shop" },
  "data": { "message": "This is a test event from Zeebroo. Your webhook is set up." }
}</pre>
              </div>
            </div>
            </div>
            <div class="dev-how-page" data-how-page="events">
            <!-- 6. Events -->
            <div class="mac-section">
              <div class="mac-section-title">Events you can use</div>
              <p class="dev-how-sub">Only features turned on for your business are listed. Turn on a feature in Feature Manager to get its events.</p>
@endverbatim
              <div id="dev-how-events" class="dev-how-events">
                @forelse($eventGroups as $group)
                    <div class="dev-how-evgroup">
                        <div class="dev-how-evgroup-hd"><i class="fa {{ $group['icon'] }}"></i><span>{{ $group['label'] }}</span></div>
                        @foreach($group['events'] as $ev)
                            <div class="dev-how-ev"><code>{{ $ev['key'] }}</code><button type="button" class="dev-copy-mini" data-copy-text="{{ $ev['key'] }}" title="Copy {{ $ev['key'] }}"><i class="fa fa-copy"></i></button><span>{{ $ev['description'] ?: $ev['label'] }}</span></div>
                        @endforeach
                    </div>
                @empty
                    <div class="dev-how-evgroup"><div class="dev-how-ev"><span>No events yet. Turn on a feature such as Point of Sale to get events.</span></div></div>
                @endforelse
              </div>
@verbatim
            </div>
            </div>
            <div class="dev-how-page" data-how-page="signature">
            <!-- 7. Signature -->
            <div class="mac-section">
              <div class="mac-section-title">Check the signature</div>
              <div class="mac-group dev-group dev-how-text">
                <p>Anyone who finds your URL could send it fake data. The signature proves a request really came from us and was not changed on the way. Check it on <b>every</b> request before you use the data:</p>
                <ol class="dev-how-ol">
                  <li>Read the <b>raw body</b> exactly as it arrived. Do not decode the JSON and encode it again first - even one changed space breaks the signature.</li>
                  <li>Join the timestamp header, a dot, and the raw body: <code class="dev-ic">timestamp + "." + rawBody</code></li>
                  <li>Make an HMAC-SHA256 of that text with your signing secret, as lowercase hex, and put <code class="dev-ic">sha256=</code> in front.</li>
                  <li>Compare it with the X-Zeebroo-Signature header using a constant-time compare (hash_equals, timingSafeEqual, compare_digest), not <code class="dev-ic">==</code>.</li>
                  <li>Refuse requests whose timestamp is more than 5 minutes old, so an old request cannot be replayed.</li>
                  <li>If any check fails, answer <code class="dev-ic">401</code> and stop.</li>
                </ol>
              </div>

              <div class="dev-code-tabs">
                <div class="dev-seg dev-seg--sm" role="tablist">
                  <button type="button" class="active" data-code-lang="php">PHP</button><button type="button" data-code-lang="laravel">Laravel</button><button type="button" data-code-lang="node">Node.js</button><button type="button" data-code-lang="python">Python</button>
                </div>

                <div class="dev-code-wrap" data-code-pane="php">
                  <div class="dev-code-hd"><span>webhook.php - plain PHP, no framework</span><button type="button" class="dev-code-copy"><i class="fa fa-copy"></i> Copy</button></div>
<pre class="dev-code">&lt;?php
$secret    = getenv('ZEEBROO_WEBHOOK_SECRET');   // keep the secret out of your code
$rawBody   = file_get_contents('php://input');   // 1. the raw body, before json_decode
$timestamp = $_SERVER['HTTP_X_ZEEBROO_TIMESTAMP'] ?? '';
$signature = $_SERVER['HTTP_X_ZEEBROO_SIGNATURE'] ?? '';

// 2 + 3. Build the signature the same way we do
$expected = 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $rawBody, $secret);

// 4. Constant-time compare, 5. refuse old requests
if (!hash_equals($expected, $signature) || abs(time() - (int) $timestamp) &gt; 300) {
    http_response_code(401);   // 6. stop here
    exit('Bad signature');
}

// The data is safe to use now
$event = json_decode($rawBody, true);

switch ($event['event']) {
    case 'sale.created':
        $sale = $event['data']['sale'];
        // e.g. save $sale['reference'] and $sale['total'] to your database
        break;
    case 'webhook.test':
        // the Send test button - nothing to do
        break;
}

http_response_code(200);
echo 'ok';</pre>
                </div>

                <div class="dev-code-wrap" data-code-pane="laravel" style="display:none">
                  <div class="dev-code-hd"><span>routes/api.php - API routes have no CSRF check</span><button type="button" class="dev-code-copy"><i class="fa fa-copy"></i> Copy</button></div>
<pre class="dev-code">use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/zeebroo/webhook', function (Request $request) {
    $raw       = $request-&gt;getContent();                       // raw body
    $timestamp = (string) $request-&gt;header('X-Zeebroo-Timestamp', '');
    $secret    = config('services.zeebroo.webhook_secret');      // from .env

    $expected = 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $raw, $secret);

    if (! hash_equals($expected, (string) $request-&gt;header('X-Zeebroo-Signature'))
        || abs(time() - (int) $timestamp) &gt; 300) {
        abort(401, 'Bad signature');
    }

    $event = $request-&gt;json()-&gt;all();

    // Skip an event you already handled (a retry keeps the same id)
    if (cache()-&gt;has('zeebroo:' . $event['id'])) {
        return response()-&gt;json(['ok' =&gt; true]);
    }
    cache()-&gt;put('zeebroo:' . $event['id'], true, now()-&gt;addDay());

    // Slow work goes to a queued job you write, so you answer within 10 seconds
    // \App\Jobs\HandleZeebrooEvent::dispatch($event);

    return response()-&gt;json(['ok' =&gt; true]);
});</pre>
                </div>

                <div class="dev-code-wrap" data-code-pane="node" style="display:none">
                  <div class="dev-code-hd"><span>server.js - Node.js with Express (npm install express)</span><button type="button" class="dev-code-copy"><i class="fa fa-copy"></i> Copy</button></div>
<pre class="dev-code">const express = require('express');
const crypto  = require('crypto');

const app    = express();
const SECRET = process.env.ZEEBROO_WEBHOOK_SECRET;

// express.raw keeps the body as bytes. Do NOT use express.json() on this route,
// because you need the exact bytes to check the signature.
app.post('/zeebroo/webhook', express.raw({ type: 'application/json' }), (req, res) =&gt; {
  const timestamp = req.get('X-Zeebroo-Timestamp') || '';
  const signature = req.get('X-Zeebroo-Signature') || '';
  const rawBody   = req.body.toString('utf8');

  const expected = 'sha256=' + crypto
    .createHmac('sha256', SECRET)
    .update(timestamp + '.' + rawBody)
    .digest('hex');

  const sameLength = expected.length === signature.length;
  const valid = sameLength &amp;&amp; crypto.timingSafeEqual(Buffer.from(expected), Buffer.from(signature));
  const fresh = Math.abs(Date.now() / 1000 - Number(timestamp)) &lt;= 300;

  if (!valid || !fresh) return res.status(401).send('Bad signature');

  const event = JSON.parse(rawBody);

  if (event.event === 'sale.created') {
    const sale = event.data.sale;
    console.log('New sale', sale.reference, sale.total);
  }

  res.sendStatus(200);
});

app.listen(3000, () =&gt; console.log('Listening on http://localhost:3000'));</pre>
                </div>

                <div class="dev-code-wrap" data-code-pane="python" style="display:none">
                  <div class="dev-code-hd"><span>app.py - Python with Flask (pip install flask)</span><button type="button" class="dev-code-copy"><i class="fa fa-copy"></i> Copy</button></div>
<pre class="dev-code">import hashlib, hmac, json, os, time
from flask import Flask, request, abort

app = Flask(__name__)
SECRET = os.environ['ZEEBROO_WEBHOOK_SECRET'].encode()

@app.post('/zeebroo/webhook')
def zeebroo_webhook():
    raw       = request.get_data()   # the exact bytes that were sent
    timestamp = request.headers.get('X-Zeebroo-Timestamp', '')
    signature = request.headers.get('X-Zeebroo-Signature', '')

    message  = timestamp.encode() + b'.' + raw
    expected = 'sha256=' + hmac.new(SECRET, message, hashlib.sha256).hexdigest()

    if not hmac.compare_digest(expected, signature):
        abort(401)
    if not timestamp.isdigit() or abs(time.time() - int(timestamp)) &gt; 300:
        abort(401)

    event = json.loads(raw)

    if event['event'] == 'sale.created':
        sale = event['data']['sale']
        print('New sale', sale['reference'], sale['total'])

    return 'ok', 200</pre>
                </div>
              </div>
            </div>
            </div>
            <div class="dev-how-page" data-how-page="deliveries">
            <!-- 8. Retries -->
            <div class="mac-section">
              <div class="mac-section-title">Retries, duplicates and order</div>
              <div class="mac-group dev-group">
                <div class="mac-row"><span class="mac-row-label">Retries<small>If your server is down or does not answer 2xx, we try again after 30 seconds and again after 5 minutes. That is 3 tries in total.</small></span></div>
                <div class="mac-row"><span class="mac-row-label">Failed count<small>Goes up by one when all 3 tries for an event fail. It goes back to 0 after the next delivery that works.</small></span></div>
                <div class="mac-row"><span class="mac-row-label">Turned off<small>After 10 failed events in a row the webhook turns itself off, so we stop sending to a broken URL. Fix your server, then turn it back on with the switch on the card.</small></span></div>
                <div class="mac-row"><span class="mac-row-label">Duplicates<small>Rarely, the same event can arrive twice (for example your server saved it but answered too late). Keep the body "id" values you have handled and skip repeats. Send again in Recent deliveries also sends the same "id".</small></span></div>
                <div class="mac-row"><span class="mac-row-label">Order<small>Events can arrive out of order, especially after a retry. Use created_at in the body, not the time it arrived.</small></span></div>
                <div class="mac-row"><span class="mac-row-label">Paused<small>A paused webhook gets nothing, and events from that time are not sent later. A turned-off feature shows its events as Feature off.</small></span></div>
              </div>
            </div>

            <!-- 8b. Delivery log -->
            <div class="mac-section">
              <div class="mac-section-title">See every delivery</div>
              <div class="mac-group dev-group">
                <div class="mac-row"><span class="mac-row-label">Open the log<small>Open Recent deliveries at the bottom of a webhook card. Every send is there, also tests, newest first.</small></span></div>
                <div class="mac-row"><span class="mac-row-label">Colours<small>Green: your server answered 2xx. Red: it failed after all tries. Orange: waiting to be sent or waiting for the next try.</small></span></div>
                <div class="mac-row"><span class="mac-row-label">Open one delivery<small>Click a row to see the error, the HTTP code, how many tries, how long your server took, the headers and JSON we sent, and the first 2 KB of your reply. Each part has a Copy button.</small></span></div>
                <div class="mac-row"><span class="mac-row-label">Send again<small>Sends the same JSON again now, as a new delivery. Use it after you fix your server. It never counts as a failure.</small></span></div>
                <div class="mac-row"><span class="mac-row-label">Kept for 30 days<small>Older deliveries are removed every night, and each webhook keeps at most the last 500. This page shows the last 20; the desktop app shows them all.</small></span></div>
              </div>
            </div>
            </div>
            <div class="dev-how-page" data-how-page="help">
            <!-- 9. Troubleshooting -->
            <div class="mac-section">
              <div class="mac-section-title">Not working? Check these</div>
              <div class="mac-group dev-group">
                <div class="mac-row"><span class="mac-row-label">Start with the delivery log<small>Open Recent deliveries on the webhook card and click the row with the red dot. The error and your server's reply usually say what is wrong.</small></span></div>
                <div class="mac-row"><span class="mac-row-label">Signature never matches<small>You are probably signing parsed JSON. Use the raw body. Also check there is no space or new line around the secret in your .env file.</small></span></div>
                <div class="mac-row"><span class="mac-row-label">Signature stopped matching<small>Someone made a new secret with Regenerate secret. The old one stops working at once. Copy the new one to your server.</small></span></div>
                <div class="mac-row"><span class="mac-row-label">Test says "private or local address"<small>The URL points to localhost or your own network. Use a public URL or a tunnel.</small></span></div>
                <div class="mac-row"><span class="mac-row-label">Test says "Could not reach your server"<small>Wrong URL, the server is off, a firewall blocks it, an SSL certificate problem, or it took longer than 10 seconds.</small></span></div>
                <div class="mac-row"><span class="mac-row-label">Test says HTTP 301, 302<small>Your URL redirects. Use the final address, usually with https:// or a trailing slash.</small></span></div>
                <div class="mac-row"><span class="mac-row-label">Test says HTTP 401, 403, 419<small>A login, firewall or CSRF check blocks the request. Let this one URL through without them.</small></span></div>
                <div class="mac-row"><span class="mac-row-label">Test says HTTP 404, 405<small>The path is wrong or the route only accepts GET. Make sure it accepts POST.</small></span></div>
                <div class="mac-row"><span class="mac-row-label">Test says HTTP 500<small>Your code threw an error. Check your server's error log.</small></span></div>
                <div class="mac-row"><span class="mac-row-label">Test works, real events never come<small>Check the event is ticked on the webhook, the webhook is Active, and the feature is not shown as Feature off. If the delivery stays orange in the log, it is waiting to be sent: try again in a minute.</small></span></div>
              </div>
            </div>

            <div class="cwa-note cwa-note--warn"><i class="fa fa-shield-halved"></i><span>Treat the signing secret like a password. Keep it on your server only, never in website JavaScript, a mobile app or a public repository. If it leaks, click the Regenerate secret button to make a new one.</span></div>
            </div>
@endverbatim
