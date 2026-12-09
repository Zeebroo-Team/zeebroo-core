<?php

namespace Modules\Mail\Support;

/**
 * Ready-made mail templates offered in every business's template library.
 *
 * Bodies are plain text (the compose box is a textarea and sending wraps it with
 * nl2br + the business letterhead). Two kinds of fill-ins:
 *   {{token}}  - filled automatically at send time (PosMailPlaceholderRenderer)
 *   [LIKE THIS] - campaign details the user replaces before sending
 *
 * These are never stored per business: "Customize" copies one into mail_templates.
 */
final class MailTemplatePresets
{
    public const CATEGORIES = [
        'sales'        => ['label' => 'Sales & Promotions',      'icon' => 'fa-tags'],
        'seasonal'     => ['label' => 'Seasonal & Events',       'icon' => 'fa-calendar-days'],
        'customers'    => ['label' => 'Customer Care',           'icon' => 'fa-heart'],
        'orders'       => ['label' => 'Orders & Payments',       'icon' => 'fa-receipt'],
        'services'     => ['label' => 'Services & Appointments', 'icon' => 'fa-screwdriver-wrench'],
        'loyalty'      => ['label' => 'Loyalty & Feedback',      'icon' => 'fa-star'],
        'updates'      => ['label' => 'Business Updates',        'icon' => 'fa-bullhorn'],
    ];

    /** Tokens the renderer fills in; shown as insert chips in the editor. */
    public const TOKENS = [
        '{{customer_name}}'  => 'Full name',
        '{{first_name}}'     => 'First name',
        '{{business_name}}'  => 'Your business name',
        '{{business_email}}' => 'Your sender email',
        '{{today}}'          => 'Today\'s date',
    ];

    /**
     * @return list<array{key:string, category:string, name:string, subject:string, body:string}>
     */
    public static function all(): array
    {
        $sign = "\n\nWarm regards,\n{{business_name}}";

        return [
            // ── Sales & Promotions ────────────────────────────────────────────
            [
                'key' => 'sale_flash', 'category' => 'sales', 'name' => 'Flash Sale',
                'subject' => 'Flash sale: [DISCOUNT]% off for [HOURS] hours only',
                'body' => "Hi {{first_name}},\n\nOur flash sale is live! For the next [HOURS] hours only, enjoy [DISCOUNT]% off [PRODUCTS OR CATEGORY].\n\nWhen: [START DATE/TIME] to [END DATE/TIME]\nWhere: In store and online\nCode: [PROMO CODE]\n\nStock is limited, so grab your favourites before they are gone." . $sign,
            ],
            [
                'key' => 'sale_seasonal', 'category' => 'sales', 'name' => 'Big Season Sale',
                'subject' => 'Our [SEASON] sale starts now - up to [DISCOUNT]% off',
                'body' => "Hi {{first_name}},\n\nOur biggest [SEASON] sale of the year is here. Save up to [DISCOUNT]% across the store.\n\nHighlights:\n- [PRODUCT 1] now [PRICE 1]\n- [PRODUCT 2] now [PRICE 2]\n- [PRODUCT 3] now [PRICE 3]\n\nThe sale runs until [END DATE]. Visit us or reply to this email to reserve an item." . $sign,
            ],
            [
                'key' => 'sale_new_arrival', 'category' => 'sales', 'name' => 'New Arrivals',
                'subject' => 'Just arrived at {{business_name}}: [PRODUCT/COLLECTION]',
                'body' => "Hi {{first_name}},\n\nWe are excited to share our latest arrivals: [PRODUCT/COLLECTION].\n\n[ONE OR TWO LINES ABOUT WHAT MAKES IT SPECIAL]\n\nPrice from: [PRICE]\nAvailable from: [DATE]\n\nAs one of our valued customers, you get first look. Drop by or reply to this email to hold one for you." . $sign,
            ],
            [
                'key' => 'sale_bogo', 'category' => 'sales', 'name' => 'Buy One Get One',
                'subject' => 'Buy one, get one [FREE / 50% OFF] this week',
                'body' => "Hi {{first_name}},\n\nThis week only: buy any [PRODUCT OR CATEGORY] and get a second one [FREE / AT 50% OFF].\n\nValid: [START DATE] to [END DATE]\nTerms: [ANY CONDITIONS, e.g. lower priced item is discounted]\n\nBring a friend and share the deal!" . $sign,
            ],
            [
                'key' => 'sale_clearance', 'category' => 'sales', 'name' => 'Clearance / Stock Out',
                'subject' => 'Clearance sale - everything must go',
                'body' => "Hi {{first_name}},\n\nWe are clearing out stock to make room for new items. Prices are slashed by up to [DISCOUNT]% on selected [PRODUCTS OR CATEGORY].\n\nOnce it is gone, it is gone. The clearance ends on [END DATE] or while stock lasts.\n\nSee you soon!" . $sign,
            ],
            [
                'key' => 'sale_exclusive', 'category' => 'sales', 'name' => 'VIP / Member Offer',
                'subject' => 'An exclusive offer just for you, {{first_name}}',
                'body' => "Hi {{first_name}},\n\nAs one of our most loyal customers, we wanted to say thank you with an offer that is just for you:\n\n[OFFER, e.g. 20% off your next purchase]\n\nUse code [PROMO CODE] or show this email at the counter. Valid until [END DATE].\n\nThank you for choosing {{business_name}}." . $sign,
            ],
            [
                'key' => 'sale_cart_reminder', 'category' => 'sales', 'name' => 'Quotation Follow-up',
                'subject' => 'Following up on your quotation from {{business_name}}',
                'body' => "Hi {{first_name}},\n\nThank you for your interest in [PRODUCT/SERVICE]. I wanted to follow up on the quotation we shared on [DATE].\n\nQuotation no: [QUOTE NUMBER]\nTotal: [AMOUNT]\nValid until: [EXPIRY DATE]\n\nIf you have any questions or would like to adjust anything, just reply to this email. We would be happy to help." . $sign,
            ],

            // ── Seasonal & Events ─────────────────────────────────────────────
            [
                'key' => 'season_new_year', 'category' => 'seasonal', 'name' => 'New Year Greetings',
                'subject' => 'Happy New Year from all of us at {{business_name}}',
                'body' => "Dear {{first_name}},\n\nAs the year comes to a close, we want to thank you for your support. It has been a pleasure serving you.\n\nTo welcome the new year, enjoy [OFFER] on your next visit until [END DATE].\n\nWishing you and your family a happy, healthy and prosperous new year!" . $sign,
            ],
            [
                'key' => 'season_festival', 'category' => 'seasonal', 'name' => 'Festival Offer',
                'subject' => '[FESTIVAL] specials at {{business_name}}',
                'body' => "Hi {{first_name}},\n\nCelebrate [FESTIVAL] with us! We have put together special offers for the season:\n\n- [OFFER 1]\n- [OFFER 2]\n- [OFFER 3]\n\nOpening hours during the festive period: [HOURS].\n\nWishing you a joyful [FESTIVAL]!" . $sign,
            ],
            [
                'key' => 'season_birthday', 'category' => 'seasonal', 'name' => 'Birthday Wishes',
                'subject' => 'Happy birthday, {{first_name}}! A gift from us inside',
                'body' => "Happy birthday, {{first_name}}!\n\nEveryone at {{business_name}} wishes you a wonderful day.\n\nTo celebrate, here is a little gift: [GIFT, e.g. 15% off your next purchase]. Just show this email or use code [PROMO CODE] before [END DATE].\n\nHave a great year ahead!" . $sign,
            ],
            [
                'key' => 'event_invite', 'category' => 'seasonal', 'name' => 'Event Invitation',
                'subject' => 'You are invited: [EVENT NAME]',
                'body' => "Hi {{first_name}},\n\nWe would love for you to join us at [EVENT NAME].\n\nDate: [DATE]\nTime: [TIME]\nVenue: [LOCATION]\n\n[WHAT TO EXPECT, e.g. live demos, refreshments, special event-only prices]\n\nPlease reply to this email to confirm your spot. Seats are limited." . $sign,
            ],

            // ── Customer Care ─────────────────────────────────────────────────
            [
                'key' => 'care_welcome', 'category' => 'customers', 'name' => 'Welcome New Customer',
                'subject' => 'Welcome to {{business_name}}, {{first_name}}!',
                'body' => "Hi {{first_name}},\n\nThank you for choosing {{business_name}}. We are glad to have you with us.\n\nHere is what you can expect from us:\n- [BENEFIT 1, e.g. quality products at fair prices]\n- [BENEFIT 2, e.g. friendly after-sales support]\n- [BENEFIT 3, e.g. member-only offers]\n\nIf you ever need anything, simply reply to this email or call us on [PHONE]." . $sign,
            ],
            [
                'key' => 'care_thank_you', 'category' => 'customers', 'name' => 'Thank You for Purchase',
                'subject' => 'Thank you for shopping with us',
                'body' => "Hi {{first_name}},\n\nThank you for your recent purchase at {{business_name}}. We hope you love it!\n\nIf you have any questions about your [PRODUCT], or need help getting started, just reply to this email.\n\nWe look forward to seeing you again soon." . $sign,
            ],
            [
                'key' => 'care_win_back', 'category' => 'customers', 'name' => 'We Miss You',
                'subject' => 'We miss you, {{first_name}} - here is [OFFER] to come back',
                'body' => "Hi {{first_name}},\n\nIt has been a while since your last visit and we miss you!\n\nA lot has changed: [WHAT IS NEW, e.g. new products, longer hours].\n\nTo welcome you back, enjoy [OFFER] on your next purchase. Use code [PROMO CODE] before [END DATE].\n\nHope to see you soon." . $sign,
            ],
            [
                'key' => 'care_complaint_reply', 'category' => 'customers', 'name' => 'Complaint Response',
                'subject' => 'We are sorry - about your recent experience',
                'body' => "Dear {{first_name}},\n\nThank you for letting us know about [ISSUE]. We are sorry this happened and we take your feedback seriously.\n\nHere is what we are doing about it:\n[ACTION TAKEN OR PROPOSED SOLUTION]\n\nIf there is anything else we can do, please reply to this email or call us on [PHONE]. We truly value you as a customer." . $sign,
            ],

            // ── Orders & Payments ─────────────────────────────────────────────
            [
                'key' => 'order_ready', 'category' => 'orders', 'name' => 'Order Ready for Pickup',
                'subject' => 'Your order [ORDER NUMBER] is ready',
                'body' => "Hi {{first_name}},\n\nGood news! Your order [ORDER NUMBER] is ready for pickup.\n\nPickup location: [ADDRESS]\nOpening hours: [HOURS]\nAmount due: [AMOUNT OR 'Paid']\n\nPlease bring this email or your receipt when you come in." . $sign,
            ],
            [
                'key' => 'order_shipped', 'category' => 'orders', 'name' => 'Order Dispatched',
                'subject' => 'Your order [ORDER NUMBER] is on its way',
                'body' => "Hi {{first_name}},\n\nYour order [ORDER NUMBER] has been dispatched.\n\nCourier: [COURIER]\nTracking number: [TRACKING NUMBER]\nEstimated delivery: [DATE]\n\nIf anything is not right when it arrives, reply to this email and we will sort it out." . $sign,
            ],
            [
                'key' => 'payment_reminder', 'category' => 'orders', 'name' => 'Payment Reminder',
                'subject' => 'Friendly reminder: invoice [INVOICE NUMBER] is due',
                'body' => "Dear {{first_name}},\n\nThis is a friendly reminder that invoice [INVOICE NUMBER] for [AMOUNT] is due on [DUE DATE].\n\nPayment options:\n[BANK DETAILS / PAYMENT LINK / PAY IN STORE]\n\nIf you have already paid, please ignore this message and thank you. If you have any questions, just reply to this email." . $sign,
            ],
            [
                'key' => 'payment_overdue', 'category' => 'orders', 'name' => 'Overdue Payment',
                'subject' => 'Overdue: invoice [INVOICE NUMBER]',
                'body' => "Dear {{first_name}},\n\nOur records show that invoice [INVOICE NUMBER] for [AMOUNT] was due on [DUE DATE] and is still outstanding.\n\nPlease arrange payment at your earliest convenience using:\n[PAYMENT DETAILS]\n\nIf there is a problem with the invoice or you need a payment plan, please reply and we will work it out together." . $sign,
            ],
            [
                'key' => 'payment_received', 'category' => 'orders', 'name' => 'Payment Received',
                'subject' => 'Payment received - thank you',
                'body' => "Hi {{first_name}},\n\nWe have received your payment of [AMOUNT] for [INVOICE / ORDER NUMBER] on [DATE]. Thank you!\n\nYour account is now [UP TO DATE / BALANCE: AMOUNT].\n\nWe appreciate your business." . $sign,
            ],
            [
                'key' => 'installment_due', 'category' => 'orders', 'name' => 'Installment Due',
                'subject' => 'Your installment of [AMOUNT] is due on [DUE DATE]',
                'body' => "Hi {{first_name}},\n\nA quick reminder that installment [NUMBER] of [TOTAL INSTALLMENTS] for your [PRODUCT] is due on [DUE DATE].\n\nAmount: [AMOUNT]\nRemaining balance after this payment: [BALANCE]\n\nYou can pay in store or via [PAYMENT METHOD]. Thank you for staying on track!" . $sign,
            ],

            // ── Services & Appointments ───────────────────────────────────────
            [
                'key' => 'appt_confirm', 'category' => 'services', 'name' => 'Appointment Confirmation',
                'subject' => 'Your appointment on [DATE] is confirmed',
                'body' => "Hi {{first_name}},\n\nYour appointment with {{business_name}} is confirmed.\n\nService: [SERVICE]\nDate: [DATE]\nTime: [TIME]\nLocation: [ADDRESS]\n\nNeed to reschedule? Just reply to this email at least [HOURS] hours before your appointment." . $sign,
            ],
            [
                'key' => 'appt_reminder', 'category' => 'services', 'name' => 'Appointment Reminder',
                'subject' => 'Reminder: see you [TOMORROW / ON DATE] at [TIME]',
                'body' => "Hi {{first_name}},\n\nThis is a reminder of your upcoming appointment.\n\nService: [SERVICE]\nDate: [DATE]\nTime: [TIME]\n\nPlease arrive a few minutes early. If you can no longer make it, let us know by replying to this email." . $sign,
            ],
            [
                'key' => 'repair_ready', 'category' => 'services', 'name' => 'Repair Job Completed',
                'subject' => 'Your [ITEM] is repaired and ready for collection',
                'body' => "Hi {{first_name}},\n\nGood news! The repair on your [ITEM] (job [JOB NUMBER]) is complete.\n\nWork done: [SUMMARY]\nTotal: [AMOUNT]\nAdvance paid: [ADVANCE]\nBalance due: [BALANCE]\n\nYou can collect it during our opening hours: [HOURS]." . $sign,
            ],
            [
                'key' => 'service_due', 'category' => 'services', 'name' => 'Service Due Reminder',
                'subject' => 'Time for your [SERVICE] - book now',
                'body' => "Hi {{first_name}},\n\nIt has been [PERIOD] since your last [SERVICE], so it is a good time to book your next one.\n\nRegular servicing helps [BENEFIT, e.g. avoid costly repairs].\n\nReply to this email or call [PHONE] to pick a time that suits you." . $sign,
            ],

            // ── Loyalty & Feedback ────────────────────────────────────────────
            [
                'key' => 'feedback_request', 'category' => 'loyalty', 'name' => 'Feedback Request',
                'subject' => 'How did we do, {{first_name}}?',
                'body' => "Hi {{first_name}},\n\nThank you for visiting {{business_name}}. We would love to hear about your experience.\n\nCould you spare one minute to share your feedback? [REVIEW OR SURVEY LINK]\n\nYour comments help us serve you better. Thank you!" . $sign,
            ],
            [
                'key' => 'loyalty_points', 'category' => 'loyalty', 'name' => 'Loyalty Points Update',
                'subject' => 'You have [POINTS] points waiting',
                'body' => "Hi {{first_name}},\n\nYou have earned [POINTS] loyalty points with {{business_name}}!\n\nThat is worth [VALUE] off your next purchase. Points expire on [EXPIRY DATE], so come in and treat yourself.\n\nThank you for being a loyal customer." . $sign,
            ],
            [
                'key' => 'referral', 'category' => 'loyalty', 'name' => 'Refer a Friend',
                'subject' => 'Share {{business_name}} and you both get [REWARD]',
                'body' => "Hi {{first_name}},\n\nLoving {{business_name}}? Tell a friend!\n\nWhen a friend makes their first purchase and mentions your name, you both get [REWARD].\n\nThere is no limit, so the more friends you refer, the more you save." . $sign,
            ],

            // ── Business Updates ──────────────────────────────────────────────
            [
                'key' => 'update_newsletter', 'category' => 'updates', 'name' => 'Monthly Newsletter',
                'subject' => '{{business_name}} news - [MONTH]',
                'body' => "Hi {{first_name}},\n\nHere is what is happening at {{business_name}} this month:\n\n1. [HEADLINE 1]\n[SHORT DETAIL]\n\n2. [HEADLINE 2]\n[SHORT DETAIL]\n\n3. [HEADLINE 3]\n[SHORT DETAIL]\n\nThanks for being part of our community. See you soon!" . $sign,
            ],
            [
                'key' => 'update_hours', 'category' => 'updates', 'name' => 'Opening Hours Change',
                'subject' => 'Updated opening hours from [DATE]',
                'body' => "Hi {{first_name}},\n\nPlease note that our opening hours will change from [DATE]:\n\n[DAYS]: [HOURS]\n[DAYS]: [HOURS]\n\n[REASON, optional]\n\nThank you for your understanding." . $sign,
            ],
            [
                'key' => 'update_new_branch', 'category' => 'updates', 'name' => 'New Branch Opening',
                'subject' => 'We are opening a new branch in [LOCATION]!',
                'body' => "Hi {{first_name}},\n\nWe are thrilled to announce our new branch at [ADDRESS], opening on [DATE].\n\nTo celebrate, enjoy [OPENING OFFER] during the opening week.\n\nWe can not wait to welcome you!" . $sign,
            ],
            [
                'key' => 'update_price_change', 'category' => 'updates', 'name' => 'Price Update Notice',
                'subject' => 'An update on our prices',
                'body' => "Dear {{first_name}},\n\nWe want to let you know in advance that prices for [PRODUCTS / SERVICES] will change from [DATE].\n\n[REASON, e.g. rising supplier costs]\n\nUntil then, current prices still apply. Thank you for your continued support and understanding." . $sign,
            ],
        ];
    }

    /**
     * @return list<array{key:string, label:string, icon:string}>
     */
    public static function categories(): array
    {
        $out = [];
        foreach (self::CATEGORIES as $key => $meta) {
            $out[] = ['key' => $key, 'label' => $meta['label'], 'icon' => $meta['icon']];
        }

        return $out;
    }
}
