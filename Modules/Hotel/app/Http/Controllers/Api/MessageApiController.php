<?php

namespace Modules\Hotel\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Models\HotelMessage;
use Modules\Hotel\Services\HotelGuestPageService;
use Modules\Hotel\Services\HotelMessageService;
use Modules\Hotel\Support\HotelMessageTexts;

/** Messages to the guest of a booking, and the texts they start from. */
class MessageApiController extends HotelApiController
{
    public function __construct(private readonly HotelMessageService $messages) {}

    public function index(Request $request, int $booking): JsonResponse
    {
        $business = $this->staff($request);

        return $this->answer($business, $this->booking($business, $booking));
    }

    public function send(Request $request, int $booking): JsonResponse
    {
        $business = $this->staff($request);
        $email = $request->input('channel') === 'email';
        $data = $request->validate([
            'kind'    => ['required', Rule::in(array_keys(HotelMessageTexts::NAMES))],
            'channel' => ['required', Rule::in(['email', 'whatsapp'])],
            'to'      => ['required', 'string', ...($email ? ['email', 'max:191'] : ['max:40'])],
            'subject' => [$email ? 'required' : 'nullable', 'string', 'max:200', 'not_regex:/[\r\n]/'],
            'text'    => ['required', 'string', 'max:5000'],
        ], ['to.required' => $email ? 'Enter the email address.' : 'Enter the phone number.', 'to.email' => 'Check the email address.'], ['text' => 'message']);
        $message = $this->messages->send($business, $this->booking($business, $booking), $data, $this->by($request));

        return $this->answer($business, $this->booking($business, $booking), [
            'result'   => $this->format($message),
            'whatsapp' => $email ? null : $this->messages->whatsappNumber($business, $data['to']),
        ]);
    }

    /** An own text to one guest who is in the hotel. The app sends it to the chosen guests one by one. */
    public function notice(Request $request, int $booking): JsonResponse
    {
        $business = $this->business($request, 'hotel_front_desk');
        $data = $request->validate([
            'to'      => ['required', 'string', 'email', 'max:191'],
            'subject' => ['required', 'string', 'max:200', 'not_regex:/[\r\n]/'],
            'text'    => ['required', 'string', 'max:5000'],
        ], ['to.required' => 'Enter the email address.', 'to.email' => 'Check the email address.'], ['text' => 'message']);

        return response()->json(['data' => ['result' => $this->format($this->messages->notice($business, $this->booking($business, $booking), $data, $this->by($request)))]]);
    }

    public function settings(Request $request): JsonResponse
    {
        return $this->settingsAnswer($this->business($request, 'hotel_rooms'));
    }

    public function saveSettings(Request $request): JsonResponse
    {
        $business = $this->business($request, 'hotel_rooms');
        $rules = [
            'check_in_time'  => ['nullable', 'date_format:H:i'],
            'check_out_time' => ['nullable', 'date_format:H:i'],
            'rules'          => ['nullable', 'string', 'max:2000'],
            'texts'          => ['required', 'array'],
        ];
        $names = ['rules' => 'hotel rules'];
        foreach (HotelMessageTexts::NAMES as $kind => $name) {
            $rules["texts.$kind.subject"] = ['required', 'string', 'max:150', 'not_regex:/[\r\n]/'];
            $rules["texts.$kind.text"] = ['required', 'string', 'max:3000'];
            $names["texts.$kind.subject"] = "subject of \"$name\"";
            $names["texts.$kind.text"] = "text of \"$name\"";
        }
        $this->messages->save($business, $request->validate($rules, [], $names));

        return $this->settingsAnswer($business);
    }

    private function staff(Request $request): Business
    {
        return $this->business($request, 'hotel_front_desk', 'hotel_bookings');
    }

    private function booking(Business $business, int $id): HotelBooking
    {
        return HotelBooking::with(HotelBooking::PARTS)->where('business_id', $business->id)->findOrFail($id);
    }

    /** @param array<string, mixed> $more */
    private function answer(Business $business, HotelBooking $booking, array $more = []): JsonResponse
    {
        return response()->json(['data' => $more + [
            'messages' => $this->messages->messages($business, $booking),
            'email'    => $booking->customer?->email,
            'phone'    => $booking->customer?->phone ?? $booking->guest_phone,
            'history'  => HotelMessage::where('booking_id', $booking->id)->latest('id')->limit(50)->get()->map($this->format(...)),
            'house'    => $this->messages->house($business) + ['guest_page' => app(HotelGuestPageService::class)->isOn($business)], // for the registration card
        ]]);
    }

    private function settingsAnswer(Business $business): JsonResponse
    {
        return response()->json(['data' => $this->messages->house($business) + [
            'texts'  => $this->messages->texts($business),
            'first'  => collect(HotelMessageTexts::NAMES)->map(fn (string $name, string $kind) => HotelMessageTexts::first($kind)),
            'names'  => HotelMessageTexts::NAMES,
            'words'  => HotelMessageTexts::WORDS,
        ]]);
    }

    /** @return array<string, mixed> */
    private function format(HotelMessage $m): array
    {
        return [
            'id'      => (int) $m->id,
            'kind'    => $m->kind,
            'name'    => HotelMessageTexts::NAMES[$m->kind] ?? ($m->kind === HotelMessageService::NOTICE ? 'Message to guests' : $m->kind),
            'channel' => $m->channel,
            'to'      => $m->recipient,
            'subject' => $m->subject,
            'text'    => $m->body,
            'status'  => $m->status,
            'error'   => $m->error,
            'by'      => $m->sent_by,
            'at'      => $m->created_at?->toIso8601String(),
        ];
    }
}
