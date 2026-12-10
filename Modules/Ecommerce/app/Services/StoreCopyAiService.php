<?php

namespace Modules\Ecommerce\Services;

use Modules\Ecommerce\Models\Listing;
use Modules\Ecommerce\Models\Store;
use Modules\Ecommerce\Support\RichText;
use Modules\Pos\Services\PosGeminiClient;

/**
 * "Write with AI" for the website builder: drafts store copy (About us story, banner
 * text, FAQ answers, chat replies...) from what the store already has (name, tagline,
 * about text, online products) plus an optional hint from the owner.
 *
 * Customer reviews are deliberately not offered: made-up reviews would mislead shoppers.
 */
class StoreCopyAiService
{
    /** kind => [what to write, max characters, output: text|html|list] */
    public const KINDS = [
        'about'         => ['The "About us" story for the homepage and About page. 2 to 4 short paragraphs.', 2000, 'html'],
        'store_about'   => ['A short "About the store" description (also shown in the footer). 2 to 4 sentences, plain text.', 600, 'text'],
        'banner'        => ['One or two short sentences for a promotional banner on the homepage.', 200, 'text'],
        'whatsapp'      => ['One short sentence inviting shoppers to order or ask questions on WhatsApp.', 160, 'text'],
        'faq_answer'    => ['A clear, friendly answer to the customer question given below. 1 to 4 sentences, plain text.', 800, 'text'],
        'faq_list'      => ['Frequently asked questions shoppers of this store would ask, each with a short answer.', 0, 'list'],
        'chat_welcome'  => ['A short, warm welcome message for the website chat helper. One or two sentences.', 200, 'text'],
        'chat_fallback' => ['A short, polite message the chat helper shows when it has no answer, inviting the customer to contact the shop.', 200, 'text'],
        'chat_answer'   => ['A short, friendly chat reply to the customer question given below. 1 to 3 sentences, plain text.', 600, 'text'],
        'chat_list'     => ['Questions customers often type into a shop chat box, each with a short reply.', 0, 'list'],
        'page'          => ['A store web page with the page title given below (for example a delivery, returns, privacy, terms or warranty page). Start with a short intro, then sections with <h2> headings, short paragraphs and bullet lists. End with how to contact the shop.', 5000, 'html'],
    ];

    public function __construct(private readonly PosGeminiClient $gemini) {}

    /**
     * @param  array{kind: string, hint?: ?string, current?: ?string, question?: ?string, title?: ?string, existing?: ?array}  $in
     * @return array{text?: string, items?: array<int, array{q: string, a: string}>, error?: string, status?: int}
     */
    public function write(Store $store, array $in): array
    {
        $kind = $in['kind'];
        [$task, $max, $out] = self::KINDS[$kind];

        if (in_array($kind, ['faq_answer', 'chat_answer'], true) && trim((string) ($in['question'] ?? '')) === '') {
            return ['error' => 'Type the question first, then ask AI for an answer.', 'status' => 422];
        }
        if ($kind === 'page' && trim((string) ($in['title'] ?? '')) === '') {
            return ['error' => 'Type the page title first, then ask AI to write it.', 'status' => 422];
        }

        $res = $this->gemini->generate([
            'contents'         => [['role' => 'user', 'parts' => [['text' => $this->prompt($store, $kind, $task, $max, $out, $in)]]]],
            'generationConfig' => ['temperature' => 0.8, 'responseMimeType' => 'application/json'],
        ]);

        // Never 502/503/504 here: the desktop app reads those as "server unreachable" and goes offline.
        if (! $res['successful']) {
            return match (true) {
                $res['status'] === 0   => ['error' => 'AI writing is not set up on the server yet.', 'status' => 422],
                $res['status'] === 429 => ['error' => 'AI is busy right now. Try again in a minute.', 'status' => 429],
                in_array($res['status'], [401, 402, 403], true) => ['error' => 'AI writing is not available right now (the AI account needs attention). Please contact support.', 'status' => 422],
                default                => ['error' => 'AI could not write this right now. Try again.', 'status' => 422],
            };
        }

        $cand = $res['json']['candidates'][0] ?? null;
        if (in_array(strtoupper((string) ($cand['finishReason'] ?? '')), ['SAFETY', 'BLOCKLIST', 'PROHIBITED_CONTENT'], true)) {
            return ['error' => 'AI could not write this. Try different words in your note.', 'status' => 422];
        }
        $raw    = collect($cand['content']['parts'] ?? [])->pluck('text')->filter()->implode('');
        $raw    = preg_replace(['/^\s*```(?:json)?\s*/i', '/\s*```\s*$/'], '', (string) $raw);
        $parsed = json_decode(trim((string) $raw), true);

        if ($out === 'list') {
            $items = collect(is_array($parsed['items'] ?? null) ? $parsed['items'] : [])
                ->filter(fn ($i) => is_array($i))
                ->map(fn ($i) => [
                    'q' => $this->plain($i['q'] ?? '', $kind === 'chat_list' ? 150 : 200),
                    'a' => $this->plain($i['a'] ?? '', $kind === 'chat_list' ? 600 : 800),
                ])
                ->filter(fn ($i) => $i['q'] !== '' && $i['a'] !== '')
                ->take(8)->values()->all();

            return $items ? ['items' => $items] : ['error' => 'AI did not return any questions. Try again.', 'status' => 422];
        }

        $text = is_array($parsed) ? (string) ($parsed['text'] ?? '') : '';
        $text = $out === 'html'
            ? (string) RichText::forStorage($this->paragraphs($text))
            : $this->plain($text, $max);

        return $text !== '' ? ['text' => $text] : ['error' => 'AI returned an empty reply. Try again.', 'status' => 422];
    }

    private function prompt(Store $store, string $kind, string $task, int $max, string $out, array $in): string
    {
        $line = fn ($v, int $n) => mb_substr(trim(preg_replace('/\s+/u', ' ', RichText::plainText((string) $v))), 0, $n);

        $products = Listing::where('business_id', $store->business_id)
            ->where('is_published', true)
            ->with('product:id,name')
            ->orderBy('sort_order')->limit(25)->get()
            ->map(fn ($l) => $line($l->displayTitle(), 60))->filter()->unique()->implode(', ');

        $facts = array_filter([
            'Store name: ' . $line($store->name, 120),
            $store->tagline ? 'Tagline: ' . $line($store->tagline, 200) : null,
            $store->about && $kind !== 'store_about' ? 'About the store (from the owner): ' . $line($store->about, 1500) : null,
            $store->address ? 'Location: ' . $line($store->address, 200) : null,
            $products ? 'Some products sold online: ' . $products : null,
            ...($kind === 'page' ? $this->shopFacts($store, $line) : []),
        ]);
        $title = $line($in['title'] ?? '', 120);

        $current  = $line($in['current'] ?? '', 2000);
        $hint     = $line($in['hint'] ?? '', 500);
        $question = $line($in['question'] ?? '', 200);
        $existing = collect($in['existing'] ?? [])->map(fn ($q) => $line($q, 150))->filter()->take(30)->implode(' | ');

        $format = match ($out) {
            'list' => 'Return JSON: {"items":[{"q":"question","a":"answer"}, ...]} with 5 items. Answers 1 to 3 sentences, plain text.',
            'html' => 'Return JSON: {"text":"..."} where text uses simple HTML only: <p>, <strong>, <em>, <ul>, <ol>, <li>' . ($kind === 'page' ? ', <h2>, <h3>' : '') . '. Keep the readable text under ' . $max . ' characters.',
            default => 'Return JSON: {"text":"..."} with plain text only (no HTML, no markdown), under ' . $max . ' characters.',
        };

        return implode("\n", array_filter([
            'You write website copy for a small online shop. Write in the same language as the store facts.',
            '',
            'Task: ' . $task,
            '',
            'Store facts:',
            ...array_map(fn ($f) => '- ' . $f, $facts),
            $title !== '' ? "\nPage title: " . $title : null,
            $question !== '' ? "\nCustomer question: " . $question : null,
            $current !== '' ? "\nThe owner's current text (improve or rewrite it, keep its facts): " . $current : null,
            $existing !== '' ? "\nQuestions already added (do not repeat them): " . $existing : null,
            $hint !== '' ? "\nNote from the owner (follow it): " . $hint : null,
            '',
            'Rules:',
            '- Never invent facts such as years in business, awards, staff numbers, prices, delivery times or policies. If a detail is unknown, keep it general or tell the customer to contact the shop.',
            '- Friendly, clear and simple words. No emojis. Do not use the em dash character; use a plain hyphen with spaces instead.',
            '- ' . $format,
            '- Respond with the JSON object only.',
        ], fn ($l) => $l !== null));
    }

    /**
     * Delivery, payment and contact details from Store Setup, for policy pages.
     *
     * @return array<int, string>
     */
    private function shopFacts(Store $store, \Closure $line): array
    {
        $cur   = $store->currency ?: '';
        $money = fn ($v) => trim(number_format((float) $v, 2) . ' ' . $cur);
        $pay   = array_filter([$store->cod_enabled ? 'cash on delivery' : null, $store->bank_transfer_enabled ? 'bank transfer' : null]);

        return array_values(array_filter([
            (float) $store->shipping_flat_rate > 0 ? 'Delivery charge: ' . $money($store->shipping_flat_rate) . ' per order' : 'Delivery charge: not set',
            $store->free_shipping_over ? 'Free delivery on orders over ' . $money($store->free_shipping_over) : null,
            $store->min_order_amount ? 'Minimum order: ' . $money($store->min_order_amount) : null,
            $pay ? 'Offline payment options: ' . implode(', ', $pay) . ' (card payments may also be offered at checkout)' : null,
            $store->contact_phone ? 'Phone: ' . $line($store->contact_phone, 40) : null,
            $store->whatsapp_number ? 'WhatsApp: ' . $line($store->whatsapp_number, 40) : null,
            $store->contact_email ? 'Email: ' . $line($store->contact_email, 120) : null,
            $store->business_hours ? 'Opening hours: ' . $line($store->business_hours, 200) : null,
            'Customers can track orders on the website with their order number.',
        ]));
    }

    /** One line of plain text, tidy and length-limited. */
    private function plain(mixed $v, int $max): string
    {
        $t = trim(preg_replace('/\s*[—–]\s*/u', ' - ', strip_tags((string) $v)));
        $t = preg_replace("/[ \t]+/u", ' ', $t);

        return mb_strlen($t) > $max ? rtrim(mb_substr($t, 0, $max - 3)) . '...' : $t;
    }

    /** AI HTML, or plain text turned into paragraphs. */
    private function paragraphs(string $v): string
    {
        $v = (string) preg_replace('/\s*[—–]\s*/u', ' - ', trim($v));

        return RichText::isHtml($v) ? $v : RichText::toHtml($v);
    }
}
