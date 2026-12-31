<?php

namespace Modules\Hotel\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\CRM\Support\LeadImportReader;
use Modules\Hotel\Services\HotelBookingImportService;

/**
 * Bookings from a CSV or Excel file: read it, match its rooms, check every row, then add them.
 * The app keeps the rows between the steps; nothing is saved before store().
 */
class BookingImportApiController extends HotelApiController
{
    private const PERMISSION = 'hotel_bookings';

    private const MAX_BYTES = 2 * 1024 * 1024;

    public function __construct(private readonly HotelBookingImportService $import) {}

    /** The file comes as base64, so a browser and the desktop app send it the same way. */
    public function read(Request $request): JsonResponse
    {
        $business = $this->business($request, self::PERMISSION);
        $data = $request->validate(['name' => ['required', 'string', 'max:255'], 'content' => ['required', 'string']],
            ['content.required' => 'The file is empty.']);
        $extension = strtolower(pathinfo($data['name'], PATHINFO_EXTENSION));
        if (! in_array($extension, LeadImportReader::EXTENSIONS, true)) {
            $this->fail('Choose a CSV or Excel file.');
        }
        $bytes = strlen($data['content']) > self::MAX_BYTES * 1.4 ? null : base64_decode($data['content'], true);
        if ($bytes === false) {
            $this->fail('The file could not be read. Choose it again.');
        }
        if ($bytes === null || strlen($bytes) > self::MAX_BYTES) {
            $this->fail('The file is bigger than 2 MB. Split it into smaller files.');
        }

        $path = tempnam(sys_get_temp_dir(), 'hotel-import');
        try {
            file_put_contents($path, $bytes);

            return response()->json(['data' => $this->import->read($business, $path, $extension)]);
        } finally {
            @unlink($path);
        }
    }

    public function check(Request $request): JsonResponse
    {
        $business = $this->business($request, self::PERMISSION);
        [$rows, $rooms, $order] = $this->validated($request, $business, HotelBookingImportService::MAX_ROWS);

        return response()->json(['data' => $this->import->check($business, $rows, $rooms, $order, $this->today($request))]);
    }

    /** A few rows at a time, so a long file does not run into a time limit and the app can show how far it is. */
    public function store(Request $request): JsonResponse
    {
        $business = $this->business($request, self::PERMISSION);
        [$rows, $rooms, $order] = $this->validated($request, $business, HotelBookingImportService::BATCH);

        return response()->json(['data' => $this->import->save($business, $rows, $rooms, $order, $this->today($request), $this->user($request, $business))]);
    }

    /** @return array{0: list<array<string, mixed>>, 1: list<array{name: string, type_id: ?int}>, 2: string} */
    private function validated(Request $request, Business $business, int $max): array
    {
        $data = $request->validate([
            'rows'            => ['required', 'array', 'max:'.$max],
            'rows.*'          => ['array'],
            'rooms'           => ['present', 'array', 'max:'.HotelBookingImportService::MAX_ROWS],
            'rooms.*.name'    => ['required', 'string', 'max:2000'],
            'rooms.*.type_id' => ['nullable', 'integer'], // null: skip these bookings
            'date_order'      => ['required', Rule::in(['dmy', 'mdy'])],
        ]);

        return [$this->import->clean($data['rows']), $data['rooms'], $data['date_order']];
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
