<?php

namespace Modules\Ecommerce\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Ecommerce\Models\Store;
use ZipArchive;

/**
 * Custom website templates (Website Design > Quick start > Custom template).
 *
 * The owner downloads the starter template (a working HTML/CSS/JS shop on the public Shop API,
 * with README.md and API.md), a developer changes it, and the owner uploads the .zip back. The
 * upload is checked (files, paths, manifest, links, Shop API use) and, when it passes, kept in
 * private storage and served at /shop/{slug} instead of the built-in design once switched on.
 *
 * Uploaded files are someone else's code running on this domain, so every file is served with a
 * CSP "sandbox" header (no allow-same-origin): the page gets an opaque origin and can never read
 * this site's cookies or storage. It talks to the Shop API with CORS like any other website.
 *
 * Export: a copy of the website (custom template, or the built-in design as one HTML page) set up
 * to load products and send orders through the Shop API, for hosting on another server.
 */
class CustomTemplateService
{
    public const MAX_ZIP_BYTES      = 20 * 1024 * 1024;
    public const MAX_UNPACKED_BYTES = 60 * 1024 * 1024;
    public const MAX_FILE_BYTES     = 15 * 1024 * 1024;
    public const MAX_FILES          = 800;

    /** File types a template may contain, with the type they are served as. */
    public const TYPES = [
        'html' => 'text/html; charset=utf-8', 'htm' => 'text/html; charset=utf-8',
        'css'  => 'text/css; charset=utf-8', 'js' => 'text/javascript; charset=utf-8', 'mjs' => 'text/javascript; charset=utf-8',
        'json' => 'application/json', 'map' => 'application/json', 'webmanifest' => 'application/manifest+json',
        'txt'  => 'text/plain; charset=utf-8', 'md' => 'text/plain; charset=utf-8', 'xml' => 'application/xml',
        'png'  => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp',
        'avif' => 'image/avif', 'svg' => 'image/svg+xml', 'ico' => 'image/x-icon',
        'woff' => 'font/woff', 'woff2' => 'font/woff2', 'ttf' => 'font/ttf', 'otf' => 'font/otf', 'eot' => 'application/vnd.ms-fontobject',
        'mp4'  => 'video/mp4', 'webm' => 'video/webm', 'mp3' => 'audio/mpeg',
    ];

    /** Sent with every template file: opaque origin, so the template cannot touch this site's session. */
    public const SANDBOX = 'sandbox allow-scripts allow-forms allow-popups allow-popups-to-escape-sandbox allow-modals allow-downloads allow-top-navigation-by-user-activation';

    /**
     * Visitor storage. A sandboxed page has no localStorage, so zeebroo.js keeps the cart in
     * window.name - but browsers clear window.name when a tab moves to another origin, and every
     * sandboxed page load is a new opaque origin. So window.name is kept on the server instead,
     * per visitor: an HttpOnly cookie (sent on the page request itself, which is first-party)
     * names the visitor, the page gets the saved value back, and each change is saved at once.
     */
    public const VISITOR_COOKIE    = 'zb_visit';
    public const VISITOR_DAYS      = 30;
    public const MAX_VISITOR_BYTES = 60 * 1024;

    /**
     * Website extras: parts of the built-in design the owner can add to a custom template, set up
     * in Website Design like the rest (chat box from its Chat box part, WhatsApp from Store Setup).
     * They come from this server as one script (/shop/{slug}/extras.js), added to every page.
     */
    public const EXTRAS = ['chat', 'whatsapp'];

    /** Template link patterns the chat box uses ({id} = product id or page key). The starter template's routes. */
    public const DEFAULT_LINKS = ['shop' => '#/shop', 'product' => '#/p/{id}', 'track' => '#/track', 'page' => '#/page/{id}', 'contact' => '#/contact'];

    /**
     * Added to preview pages before their own scripts: orders and contact messages are answered
     * with a message instead of being sent (the template shows it like any other error).
     */
    private const PREVIEW_GUARD = '<script>(function(w){var msg="This is a preview - orders and messages are not sent.",'
        . 're=/\/(checkout|contact)(\?|#|$)/,f=w.fetch;'
        . 'if(f){w.fetch=function(i,o){var m=String((o&&o.method)||(i&&i.method)||"GET").toUpperCase(),u=String((i&&i.url)||i);'
        . 'if(m!=="GET"&&m!=="HEAD"&&re.test(u))return Promise.resolve(new Response(JSON.stringify({message:msg}),{status:422,headers:{"Content-Type":"application/json"}}));'
        . 'return f.apply(this,arguments)}}'
        . 'var X=w.XMLHttpRequest&&w.XMLHttpRequest.prototype,op=X&&X.open;'
        . 'if(op){X.open=function(m,u){if(String(m).toUpperCase()!=="GET"&&re.test(String(u)))throw new Error(msg);return op.apply(this,arguments)}}'
        . '})(window);</script>';

    private const DISK = 'local';
    private const ROOT = 'ecom-templates';

    public function __construct(private readonly StorefrontService $storefront) {}

    // ── Details ─────────────────────────────────────────────────────────────

    /** What the desktop shows about the uploaded template, or null when there is none. */
    public function info(Store $store): ?array
    {
        $t = $store->custom_template;
        if (empty($t['dir'])) {
            return null;
        }

        return [
            'name'        => $t['name'] ?? 'Custom template',
            'version'     => $t['version'] ?? null,
            'author'      => $t['author'] ?? null,
            'file_name'   => $t['file_name'] ?? null,
            'files'       => (int) ($t['files'] ?? 0),
            'size'        => (int) ($t['size'] ?? 0),
            'uploaded_at' => $t['uploaded_at'] ?? null,
            'checks'      => $t['checks'] ?? [],
            'active'      => (bool) $store->custom_template_active,
            'extras'      => $this->extrasInfo($store),
            // The start page for the desktop's live preview (works before the template is switched on).
            'preview_url' => url('/shop/' . $store->slug . '/preview'),
        ];
    }

    /**
     * Config a template page gets: where the Shop API is and which shop to load. preview = the
     * desktop's live preview (/shop/{slug}/preview/...), where orders and messages are not sent.
     */
    public function config(Store $store, bool $hosted, bool $preview = false): array
    {
        $cfg = [
            'api'    => url('/api/v1/shop'),
            'shop'   => $store->slug,
            'hosted' => $hosted,
            'assets' => $hosted ? url('/shop/' . $store->slug . ($preview ? '/preview' : '/site')) . '/' : '',
        ];
        if ($preview) {
            $cfg['preview'] = true;
        }

        return $cfg;
    }

    // ── Upload ──────────────────────────────────────────────────────────────

    /**
     * Check an uploaded template .zip and, when every check passes, install it as the store's
     * custom template (replacing the old one; whether the website shows it does not change).
     *
     * @return array{ok: bool, checks: array<int, array{key:string,label:string,status:string,detail:?string}>, template: ?array}
     */
    public function install(Store $store, UploadedFile $file): array
    {
        $checks = [];
        $add    = function (string $key, string $label, string $status, ?string $detail = null) use (&$checks) {
            $checks[] = compact('key', 'label', 'status', 'detail');
        };
        // A full closure, not fn(): it must see the checks added after it was made.
        $fail = function () use (&$checks) {
            return ['ok' => false, 'checks' => $checks, 'template' => null];
        };

        // 1. A readable .zip of a sensible size.
        if (strtolower($file->getClientOriginalExtension()) !== 'zip') {
            $add('zip', 'Template is a .zip file', 'fail', 'Upload the template folder packed as a .zip file.');

            return $fail();
        }
        if ($file->getSize() > self::MAX_ZIP_BYTES) {
            $add('zip', 'Template is a .zip file', 'fail', 'The file is larger than 20 MB. Make images smaller and leave out files the website does not use.');

            return $fail();
        }
        $zip = new ZipArchive();
        if ($zip->open($file->getRealPath(), ZipArchive::CHECKCONS) !== true) {
            $add('zip', 'Template is a .zip file', 'fail', 'The file could not be opened as a .zip. Pack the template folder again and retry.');

            return $fail();
        }
        $add('zip', 'Template is a .zip file', 'ok', $this->bytes($file->getSize()));

        // 2. Read the list of files: skip system / hidden files, refuse unsafe paths and file types.
        [$entries, $prefix, $skipped, $unsafe, $blocked, $total] = $this->scan($zip);

        if ($unsafe) {
            $add('paths', 'Safe file paths', 'fail', 'These paths are not allowed: ' . $this->list($unsafe));
        } else {
            $add('paths', 'Safe file paths', 'ok');
        }
        if ($blocked) {
            $add('types', 'Only website files', 'fail', 'Remove these files (only HTML, CSS, JavaScript, JSON, images, fonts and media are allowed): ' . $this->list($blocked));
        } else {
            $add('types', 'Only website files', 'ok', $skipped ? 'Left out hidden and system files: ' . $this->list($skipped) : null);
        }
        if (count($entries) > self::MAX_FILES || $total > self::MAX_UNPACKED_BYTES) {
            $add('size', 'Template size', 'fail', 'Up to ' . self::MAX_FILES . ' files and 60 MB unpacked. This one has ' . count($entries) . ' files, ' . $this->bytes($total) . '.');
        } elseif ($big = collect($entries)->filter(fn ($e) => $e['size'] > self::MAX_FILE_BYTES)->keys()->all()) {
            $add('size', 'Template size', 'fail', 'Each file can be up to 15 MB. Too large: ' . $this->list($big));
        } else {
            $add('size', 'Template size', 'ok', count($entries) . ' files, ' . $this->bytes($total));
        }

        // 3. manifest.json with a name, version and a Shop API version this server supports.
        $manifest = null;
        if (! isset($entries['manifest.json'])) {
            $add('manifest', 'manifest.json', 'fail', 'Add a manifest.json file next to index.html (see README.md in the starter template).');
        } else {
            $manifest = json_decode((string) $zip->getFromIndex($entries['manifest.json']['index']), true);
            $problem  = match (true) {
                ! is_array($manifest)                                          => 'manifest.json is not valid JSON.',
                ! is_string($manifest['name'] ?? null) || trim($manifest['name']) === '' => 'manifest.json needs a "name".',
                ! is_scalar($manifest['version'] ?? null) || trim((string) $manifest['version']) === '' => 'manifest.json needs a "version", for example "1.0.0".',
                (int) ($manifest['zeebroo_api'] ?? 1) > ShopApiService::VERSION => 'This template needs Shop API version ' . (int) $manifest['zeebroo_api'] . '. This server supports version ' . ShopApiService::VERSION . '.',
                default                                                        => null,
            };
            $add('manifest', 'manifest.json', $problem ? 'fail' : 'ok', $problem ?? (mb_substr(trim($manifest['name']), 0, 80) . ' v' . mb_substr(trim((string) $manifest['version']), 0, 20)));
            if ($problem) {
                $manifest = null;
            }
        }

        // 4. The start page.
        $entry = is_string($manifest['entry'] ?? null) ? $this->normalize($manifest['entry']) : 'index.html';
        if (! $entry || ! preg_match('/\.html?$/i', $entry) || ! isset($entries[$entry])) {
            $add('entry', 'Start page', 'fail', 'The start page "' . ($entry ?: ($manifest['entry'] ?? '')) . '" was not found. Put index.html in the top folder of the .zip.');
            $entry = null;
        } else {
            $add('entry', 'Start page', 'ok', $entry);
        }

        // 5. Every HTML page loads the Shop API helper, and every local file a page or style sheet links to exists.
        $html     = collect($entries)->filter(fn ($e, $path) => preg_match('/\.html?$/i', $path));
        $missing  = [];
        $rooted   = [];
        $noSdk    = [];
        $allText  = '';
        foreach ($entries as $path => $e) {
            if (! preg_match('/\.(html?|css|m?js)$/i', $path) || $e['size'] > 3 * 1024 * 1024) {
                continue;
            }
            $text = (string) $zip->getFromIndex($e['index']);
            $allText .= "\n" . $text;
            $isHtml = (bool) preg_match('/\.html?$/i', $path);
            if ($isHtml && ! preg_match('/<script[^>]+src\s*=\s*["\'][^"\']*zeebroo(\.min)?\.js(\?[^"\']*)?["\']/i', $text)) {
                $noSdk[] = $path;
            }
            if ($isHtml || str_ends_with(strtolower($path), '.css')) {
                foreach ($this->localLinks($text, $isHtml) as $link) {
                    if (str_starts_with($link, '/')) {
                        $rooted[] = $path . ': ' . $link;
                        continue;
                    }
                    $target = $this->resolve(dirname($path), $link);
                    if ($target === null || ! isset($entries[$target])) {
                        $missing[] = $path . ': ' . $link;
                    }
                }
            }
        }
        if ($html->isEmpty()) {
            $add('sdk', 'Uses the Shop API (zeebroo.js)', 'fail', 'No HTML pages were found.');
        } elseif ($noSdk) {
            $add('sdk', 'Uses the Shop API (zeebroo.js)', 'fail', 'These pages do not load zeebroo.js: ' . $this->list($noSdk));
        } elseif (! isset($entries['zeebroo.js']) && ! preg_match('/src\s*=\s*["\']https?:[^"\']*zeebroo/i', $allText)) {
            $add('sdk', 'Uses the Shop API (zeebroo.js)', 'fail', 'zeebroo.js is missing. Keep the zeebroo.js file from the starter template in the top folder.');
        } else {
            $add('sdk', 'Uses the Shop API (zeebroo.js)', 'ok');
        }
        if ($rooted) {
            $add('links', 'Linked files', 'fail', 'Use paths relative to the page (assets/style.css, not /assets/style.css): ' . $this->list(array_unique($rooted)));
        } elseif ($missing) {
            $add('links', 'Linked files', 'fail', 'These linked files are not in the .zip: ' . $this->list(array_unique($missing)));
        } else {
            $add('links', 'Linked files', 'ok', 'Every linked file was found');
        }

        // 6. Shop features (a warning only: a catalogue-only website is allowed).
        $hasCatalog  = (bool) preg_match('/\.(catalog|load|product|productsIn)\s*\(/', $allText);
        $hasCheckout = (bool) preg_match('/\.checkout\s*\(/', $allText);
        $missingFeat = array_filter([$hasCatalog ? null : 'show products (Zeebroo.catalog or Zeebroo.load)',$hasCheckout ? null : 'take orders (Zeebroo.checkout)']);
        $add('features', 'Shop features', $missingFeat ? 'warn' : 'ok', $missingFeat ? 'The template does not seem to ' . implode(' or ', $missingFeat) . '.' : 'Shows products and takes orders');

        $ok = ! collect($checks)->contains('status', 'fail');
        if (! $ok) {
            $zip->close();

            return $fail();
        }

        // Install: unpack into a new folder, keep the original .zip, then drop the old template.
        $dir = self::ROOT . '/' . $store->id . '/' . Str::lower(Str::random(16));
        $disk = Storage::disk(self::DISK);
        foreach ($entries as $path => $e) {
            $disk->put($dir . '/site/' . $path, (string) $zip->getFromIndex($e['index']));
        }
        $zip->close();
        $disk->putFileAs($dir, $file, 'package.zip');

        $prev = $store->custom_template ?: [];
        $old  = $prev['dir'] ?? null;
        $store->custom_template = [
            'dir'         => $dir,
            'entry'       => $entry,
            'name'        => mb_substr(trim($manifest['name']), 0, 80),
            'version'     => mb_substr(trim((string) $manifest['version']), 0, 20),
            'author'      => is_string($manifest['author'] ?? null) ? mb_substr(trim($manifest['author']), 0, 80) : null,
            'file_name'   => mb_substr($file->getClientOriginalName(), 0, 120),
            'files'       => count($entries),
            'size'        => $total,
            'uploaded_at' => now()->toIso8601String(),
            'checks'      => $checks,
            'links'       => $this->manifestLinks($manifest['links'] ?? null),
            // A new version keeps the website extras the owner switched on.
            'extras'      => is_array($prev['extras'] ?? null) ? $prev['extras'] : [],
        ];
        $store->save();
        if ($old && $old !== $dir && str_starts_with($old, self::ROOT . '/' . $store->id . '/')) {
            $disk->deleteDirectory($old);
        }

        return [
            'ok'       => true,
            'checks'   => $checks,
            'template' => $this->info($store),
            // The version this upload replaced, so the desktop can say "Updated from v1.0.0".
            'previous' => $old ? ['name' => $prev['name'] ?? null, 'version' => $prev['version'] ?? null] : null,
        ];
    }

    public function setActive(Store $store, bool $active): Store
    {
        $store->custom_template_active = $active && ! empty($store->custom_template['dir']);
        $store->save();

        return $store;
    }

    public function remove(Store $store): Store
    {
        // One template per store: its whole folder goes.
        Storage::disk(self::DISK)->deleteDirectory(self::ROOT . '/' . $store->id);
        $store->custom_template        = null;
        $store->custom_template_active = false;
        $store->save();

        return $store;
    }

    /** Absolute path of the uploaded .zip as it was sent, or null. */
    public function packagePath(Store $store): ?string
    {
        $dir  = $store->custom_template['dir'] ?? null;
        $disk = Storage::disk(self::DISK);

        return $dir && $disk->exists($dir . '/package.zip') ? $disk->path($dir . '/package.zip') : null;
    }

    // ── Website extras (chat box, WhatsApp button) ──────────────────────────

    /** The owner's switches: extra => on. Off until switched on (the template may have its own). */
    public function extras(Store $store): array
    {
        $saved = $store->custom_template['extras'] ?? [];

        return collect(self::EXTRAS)->mapWithKeys(fn ($k) => [$k => (bool) ($saved[$k] ?? false)])->all();
    }

    /** What has to be set up before an extra can show, or null when it is ready. */
    public function extraBlocker(Store $store, string $extra): ?string
    {
        return match ($extra) {
            'chat'     => $store->resolvedLayout()['chat'] === 'none' ? 'Pick a chat box design in the Chat box part first.' : null,
            'whatsapp' => $store->whatsappLink() ? null : 'Add your WhatsApp number in Store Setup first.',
            default    => 'Not available.',
        };
    }

    /** Extras the website shows: switched on and set up. */
    public function activeExtras(Store $store): array
    {
        return array_keys(array_filter($this->extras($store), fn ($on, $k) => $on && ! $this->extraBlocker($store, $k), ARRAY_FILTER_USE_BOTH));
    }

    /** {extra: on} - switch extras on or off (unknown keys are ignored). */
    public function setExtras(Store $store, array $changes): Store
    {
        $t = $store->custom_template;
        if (empty($t['dir'])) {
            return $store;
        }
        $changes     = array_map(fn ($v) => (bool) $v, array_intersect_key($changes, array_flip(self::EXTRAS)));
        $t['extras'] = array_merge($this->extras($store), $changes);
        $store->custom_template = $t;
        $store->save();

        return $store;
    }

    /** The extras script (/shop/{slug}/extras.js): styles, markup and the chat helper for the extras that are on. */
    public function extrasScript(Store $store): string
    {
        $on = empty($store->custom_template['dir']) ? [] : $this->activeExtras($store);
        if (! $on) {
            return "/* No website extras are switched on. */\n";
        }
        $chatOn = in_array('chat', $on, true);
        $chat   = $store->resolvedChatbot();
        $faq    = (collect($store->resolvedSections())->firstWhere('type', 'faq') ?? [])['items'] ?? [];

        return view('ecommerce::extras-script', [
            'store'      => $store,
            'chat'       => $chat,
            'chatOn'     => $chatOn,
            'chatLook'   => $store->resolvedLayout()['chat'],
            'chatCfg'    => $chatOn ? $store->chatClientConfig($chat, $faq) : null,
            'wa'         => in_array('whatsapp', $on, true) ? $store->whatsappLink('Hi ' . $store->name . '!') : null,
            'links'      => ($store->custom_template['links'] ?? []) + self::DEFAULT_LINKS,
            'pay'        => $chatOn && $store->is_published ? $this->storefront->paymentOptions($store) : [],
            'pages'      => collect($store->filledPages())->map(fn ($p) => $p['title']),
            'catalogUrl' => url('/api/v1/shop/' . $store->slug . '/catalog'),
        ])->render();
    }

    private function extrasInfo(Store $store): array
    {
        return collect($this->extras($store))
            ->map(fn ($on, $k) => ['on' => $on, 'blocked' => $this->extraBlocker($store, $k)])
            ->all();
    }

    /** Load the extras script at the end of a page, when any extra is on. */
    private function injectExtras(string $html, Store $store): string
    {
        if (! $this->activeExtras($store)) {
            return $html;
        }
        $src = url('/shop/' . $store->slug . '/extras.js') . '?v=' . ($store->updated_at?->timestamp ?? 0);
        $tag = '<script src="' . e($src) . '" defer></script>';
        $at  = strripos($html, '</body>');

        return $at === false ? $html . "\n" . $tag : substr($html, 0, $at) . $tag . "\n" . substr($html, $at);
    }

    /**
     * Optional "links" in manifest.json: where the chat box sends customers on this template
     * ({"product": "#/p/{id}", ...}). Hash routes, relative pages or http(s) addresses only.
     */
    private function manifestLinks(mixed $links): array
    {
        if (! is_array($links)) {
            return [];
        }
        $out = [];
        foreach (array_keys(self::DEFAULT_LINKS) as $k) {
            $v = is_string($links[$k] ?? null) ? trim($links[$k]) : '';
            $scheme = (bool) preg_match('/^[a-z][a-z0-9+.-]*:/i', $v);
            if ($v === '' || strlen($v) > 200 || preg_match('/[\s"\'<>\\\\`]/', $v) || str_starts_with($v, '/')
                || ($scheme && ! preg_match('#^https?://#i', $v))) {
                continue;
            }
            $out[$k] = $v;
        }

        return $out;
    }

    // ── Serving (/shop/{slug} and /shop/{slug}/site/{path}) ──────────────────

    /**
     * A file of the store's template as [body, content type], or null when it does not exist.
     * $path null = the start page, served at /shop/{slug}: its relative links are pointed at
     * /shop/{slug}/site/ so they still work from there. HTML pages get the Shop API config and
     * the website extras the owner switched on (chat box, WhatsApp button).
     * $preview = the desktop's live preview (/shop/{slug}/preview/...): same files, no visitor
     * storage, and a guard that stops orders and contact messages being sent.
     */
    public function file(Store $store, ?string $path, ?string $visitor = null, bool $preview = false): ?array
    {
        $t = $store->custom_template;
        if (empty($t['dir'])) {
            return null;
        }
        $atRoot = $path === null || $path === '';
        $path   = $atRoot ? ($t['entry'] ?? 'index.html') : $this->normalize($path);
        $ext    = $path ? strtolower(pathinfo($path, PATHINFO_EXTENSION)) : '';
        $disk   = Storage::disk(self::DISK);
        if (! $path || ! isset(self::TYPES[$ext]) || ! $disk->exists($t['dir'] . '/site/' . $path)) {
            return null;
        }
        $body = (string) $disk->get($t['dir'] . '/site/' . $path);
        if (in_array($ext, ['html', 'htm'], true)) {
            if ($atRoot) {
                $body = $this->rebase($body, '/shop/' . $store->slug . ($preview ? '/preview/' : '/site/'), dirname($path));
            }
            $extra = $preview ? self::PREVIEW_GUARD : ($visitor ? $this->visitorScript($store, $visitor) : '');
            $body  = $this->injectExtras($this->injectConfig($body, $this->config($store, true, $preview), $extra), $store);
        }

        return [$body, self::TYPES[$ext]];
    }

    // ── Visitor storage (window.name kept on the server) ────────────────────

    /** The visitor token from the cookie when it is one this server issued for this store, else a new one. */
    public function visitorToken(Store $store, ?string $cookie): string
    {
        if ($cookie !== null && $this->validVisitorToken($store, $cookie)) {
            return $cookie;
        }
        $rand = Str::random(24);

        return $rand . '.' . $this->visitorSignature($store, $rand);
    }

    public function validVisitorToken(Store $store, string $token): bool
    {
        if (! preg_match('/^([A-Za-z0-9]{24})\.([a-f0-9]{32})$/', $token, $m)) {
            return false;
        }

        return hash_equals($this->visitorSignature($store, $m[1]), $m[2]);
    }

    /** Save the page's window.name. seq orders saves that arrive out of order: an older one is dropped. */
    public function saveVisitorData(Store $store, string $token, string $value, int $seq): void
    {
        $key = $this->visitorKey($store, $token);
        $old = Cache::get($key);
        if (is_array($old) && (int) ($old['seq'] ?? 0) > $seq) {
            return;
        }
        Cache::put($key, ['value' => $value, 'seq' => $seq], now()->addDays(self::VISITOR_DAYS));
    }

    private function visitorData(Store $store, string $token): ?string
    {
        $saved = Cache::get($this->visitorKey($store, $token));

        return is_array($saved) && is_string($saved['value'] ?? null) ? $saved['value'] : null;
    }

    private function visitorKey(Store $store, string $token): string
    {
        return 'ecom-visitor:' . $store->id . ':' . $token;
    }

    private function visitorSignature(Store $store, string $rand): string
    {
        return substr(hash_hmac('sha256', 'ecom-visitor|' . $store->id . '|' . $rand, (string) config('app.key')), 0, 32);
    }

    /**
     * Runs before the page's own scripts: window.name starts as the saved value and every
     * change is sent to the Shop API (keepalive, so it still arrives when the page is left).
     */
    private function visitorScript(Store $store, string $token): string
    {
        $flags = JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP;
        $url   = url('/api/v1/shop/' . $store->slug . '/visitor-storage');

        return '<script>(function(w){var t=' . json_encode($token, $flags) . ',u=' . json_encode($url, $flags)
            . ',v=' . json_encode($this->visitorData($store, $token), $flags) . ',n=0;'
            . 'if(v===null){try{v=String(w.name||"")}catch(e){v=""}}'
            . 'try{Object.defineProperty(w,"name",{configurable:true,enumerable:true,get:function(){return v},set:function(x){x=String(x);if(x===v)return;v=x;'
            . 'if(x.length>' . self::MAX_VISITOR_BYTES . ')return;n=(n+1)%1000;'
            . 'try{fetch(u,{method:"POST",keepalive:true,headers:{"Content-Type":"text/plain"},body:JSON.stringify({token:t,value:x,seq:Date.now()*1000+n})}).catch(function(){})}catch(e){}}})}catch(e){}'
            . '})(window);</script>';
    }

    // ── Starter template and export ─────────────────────────────────────────

    /** The starter template as a .zip (temporary file), set up for this store. */
    public function starterZip(Store $store): string
    {
        $src = module_path('Ecommerce', 'resources/starter-template');
        $out = $this->tempZipPath('starter');
        $zip = new ZipArchive();
        $zip->open($out, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach (File::allFiles($src) as $f) {
            $rel = str_replace('\\', '/', $f->getRelativePathname());
            $zip->addFromString($rel, $rel === 'zeebroo.config.js' ? $this->configFile($store) : $f->getContents());
        }
        $zip->close();

        return $out;
    }

    /**
     * A copy of the website for another server (temporary .zip). source "custom" = the uploaded
     * template, "builder" = the built-in design as one page. Both read products and send orders
     * through this server's Shop API.
     */
    public function exportZip(Store $store, string $source): string
    {
        $out = $this->tempZipPath('website');
        $zip = new ZipArchive();
        $zip->open($out, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $cfg = $this->config($store, false);

        if ($source === 'custom') {
            $dir  = $store->custom_template['dir'];
            $disk = Storage::disk(self::DISK);
            foreach ($disk->allFiles($dir . '/site') as $file) {
                $rel  = substr($file, strlen($dir . '/site/'));
                $body = (string) $disk->get($file);
                if ($rel === 'zeebroo.config.js') {
                    $body = $this->configFile($store);
                } elseif (preg_match('/\.html?$/i', $rel)) {
                    // Website extras still load from this server (with their own settings).
                    $body = $this->injectExtras($this->injectConfig($body, $cfg), $store);
                }
                $zip->addFromString($rel, $body);
            }
        } else {
            $html = view('ecommerce::storefront', $this->storefront->pageData($store) + [
                'exported' => true,
                'apiBase'  => $cfg['api'] . '/' . $store->slug,
            ])->render();
            $zip->addFromString('index.html', $html);
        }
        $zip->addFromString('README.txt', $this->exportReadme($store, $source));
        $zip->close();

        return $out;
    }

    // ── Helpers ─────────────────────────────────────────────────────────────

    /**
     * Files of the zip as path => [index, size]. A single top folder holding manifest.json
     * (a zipped folder) is taken off the paths.
     */
    private function scan(ZipArchive $zip): array
    {
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $st = $zip->statIndex($i);
            if ($st && ! str_ends_with($st['name'], '/')) {
                $names[$i] = ['name' => str_replace('\\', '/', $st['name']), 'size' => (int) $st['size']];
            }
        }
        $prefix = '';
        $hasRootManifest = collect($names)->contains(fn ($n) => $n['name'] === 'manifest.json' || $n['name'] === 'index.html');
        if (! $hasRootManifest) {
            $tops = collect($names)->map(fn ($n) => explode('/', $n['name'])[0])
                ->reject(fn ($t) => $t === '__MACOSX')->unique()->values();
            if ($tops->count() === 1 && collect($names)->every(fn ($n) => str_contains($n['name'], '/') || str_starts_with($n['name'], '__MACOSX'))) {
                $prefix = $tops[0] . '/';
            }
        }

        $entries = $skipped = $unsafe = $blocked = [];
        $total   = 0;
        foreach ($names as $i => $n) {
            $raw = $n['name'];
            if (str_starts_with($raw, '__MACOSX/')) {
                continue;
            }
            if ($prefix !== '' && str_starts_with($raw, $prefix)) {
                $raw = substr($raw, strlen($prefix));
            }
            $path = $this->normalize($raw);
            if ($path === null) {
                $unsafe[] = $n['name'];
                continue;
            }
            $base = basename($path);
            if (collect(explode('/', $path))->contains(fn ($seg) => str_starts_with($seg, '.')) || in_array(strtolower($base), ['thumbs.db', 'desktop.ini'], true)) {
                $skipped[] = $path;
                continue;
            }
            if (! isset(self::TYPES[strtolower(pathinfo($path, PATHINFO_EXTENSION))])) {
                $blocked[] = $path;
                continue;
            }
            $entries[$path] = ['index' => $i, 'size' => $n['size']];
            $total += $n['size'];
        }

        return [$entries, $prefix, $skipped, $unsafe, $blocked, $total];
    }

    /** A safe relative path (forward slashes, no "..", no drive or leading slash), or null. */
    private function normalize(string $path): ?string
    {
        $path = str_replace('\\', '/', trim($path));
        if ($path === '' || str_contains($path, "\0") || str_starts_with($path, '/') || preg_match('/^[a-z]+:/i', $path)) {
            return null;
        }
        $out = [];
        foreach (explode('/', $path) as $seg) {
            if ($seg === '' || $seg === '.') {
                continue;
            }
            if ($seg === '..' || strlen($seg) > 120 || preg_match('/[<>:"|?*\x00-\x1f]/', $seg)) {
                return null;
            }
            $out[] = $seg;
        }

        return $out ? implode('/', $out) : null;
    }

    /** A link relative to a folder, as a path in the template, or null if it leaves the template. */
    private function resolve(string $dir, string $link): ?string
    {
        $link = preg_replace('/[?#].*$/', '', $link);
        $parts = $dir === '.' || $dir === '' ? [] : explode('/', $dir);
        foreach (explode('/', rawurldecode($link)) as $seg) {
            if ($seg === '' || $seg === '.') {
                continue;
            }
            if ($seg === '..') {
                if (! $parts) {
                    return null;
                }
                array_pop($parts);
                continue;
            }
            $parts[] = $seg;
        }

        return $parts ? implode('/', $parts) : null;
    }

    /** Local file links in a page (src, href, poster) or style sheet (url()). External, data and hash links are left out. */
    private function localLinks(string $text, bool $html): array
    {
        $found = [];
        if ($html) {
            // Scripts' and comments' contents are not markup.
            $text = preg_replace(['/<!--.*?-->/s', '/(<script\b[^>]*>).*?(<\/script>)/is'], ['', '$1$2'], $text);
            preg_match_all('/\s(?:src|href|poster)\s*=\s*(["\'])(.*?)\1/i', $text, $m);
            $found = $m[2];
        }
        preg_match_all('/url\(\s*(["\']?)([^"\')]+)\1\s*\)/i', $text, $u);
        $found = array_merge($found, $u[2]);

        return collect($found)->map(fn ($l) => trim(html_entity_decode($l, ENT_QUOTES | ENT_HTML5)))
            ->filter(fn ($l) => $l !== '' && ! preg_match('#^([a-z][a-z0-9+.-]*:|//|\#|\{|\$)#i', $l) && ! str_contains($l, '${'))
            ->unique()->values()->all();
    }

    /** Point a page's relative src / href / poster links at $base (for the start page served at /shop/{slug}). */
    private function rebase(string $html, string $base, string $dir): string
    {
        $prefix = $base . ($dir === '.' || $dir === '' ? '' : $dir . '/');

        return preg_replace_callback('/(\s(?:src|href|poster|action)\s*=\s*)(["\'])(.*?)\2/i', function ($m) use ($prefix) {
            $url = trim($m[3]);
            if ($url === '' || preg_match('#^([a-z][a-z0-9+.-]*:|//|\#|/|\{|\$)#i', $url)) {
                return $m[0];
            }

            return $m[1] . $m[2] . $prefix . $url . $m[2];
        }, $html);
    }

    /** Put the Shop API config in a page, before any of its scripts run. */
    private function injectConfig(string $html, array $config, string $extra = ''): string
    {
        $tag = '<script>window.ZEEBROO_CONFIG=' . json_encode($config, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) . ';</script>' . $extra;
        if (preg_match('/<head\b[^>]*>/i', $html, $m, PREG_OFFSET_CAPTURE)) {
            $at = $m[0][1] + strlen($m[0][0]);

            return substr($html, 0, $at) . "\n" . $tag . substr($html, $at);
        }

        return $tag . "\n" . $html;
    }

    /** zeebroo.config.js for working on the template locally, or hosting a copy elsewhere. */
    private function configFile(Store $store): string
    {
        $cfg = $this->config($store, false);

        return "// Which shop this website loads, and where its Shop API is.\n"
            . "// When the website runs on " . parse_url(url('/'), PHP_URL_HOST) . " these are filled in for you.\n"
            . "window.ZEEBROO_CONFIG = window.ZEEBROO_CONFIG || {\n"
            . "  api: " . json_encode($cfg['api'], JSON_UNESCAPED_SLASHES) . ",\n"
            . "  shop: " . json_encode($cfg['shop']) . ",\n"
            . "  hosted: false,\n"
            . "  assets: ''\n"
            . "};\n";
    }

    private function exportReadme(Store $store, string $source): string
    {
        $api = $this->config($store, false)['api'] . '/' . $store->slug;

        return implode("\n", [
            $store->name . ' - website export',
            str_repeat('=', mb_strlen($store->name) + 17),
            '',
            'Exported ' . now()->format('Y-m-d H:i') . ' (' . ($source === 'custom' ? 'custom template' : 'built-in design') . ').',
            '',
            'Upload every file in this folder to any web server or static host',
            '(shared hosting, Netlify, Vercel, GitHub Pages, S3 ...). No server code is needed.',
            '',
            'The website reads products, prices and stock live from your shop and sends orders,',
            'order tracking and contact messages to it, so orders still arrive in your app:',
            '',
            '  ' . $api,
            '',
            'After online payment, customers see their receipt on ' . parse_url(url('/'), PHP_URL_HOST) . '.',
            $source === 'custom'
                ? 'Changes to your products show straight away. Export again after you upload a new template.'
                : 'Products, prices and stock update live. Export again after you change the design, categories or pages.',
            '',
        ]);
    }

    private function tempZipPath(string $what): string
    {
        $dir = storage_path('app/private/tmp');
        File::ensureDirectoryExists($dir);

        return $dir . '/' . $what . '-' . Str::random(12) . '.zip';
    }

    private function list(array $items): string
    {
        $items = array_values($items);
        $more  = count($items) - 5;

        return implode(', ', array_slice($items, 0, 5)) . ($more > 0 ? " and {$more} more" : '');
    }

    private function bytes(int $n): string
    {
        return $n >= 1048576 ? round($n / 1048576, 1) . ' MB' : max(1, (int) round($n / 1024)) . ' KB';
    }
}
