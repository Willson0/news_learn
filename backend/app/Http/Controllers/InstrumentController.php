<?php

namespace App\Http\Controllers;

use App\Models\Instrument;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;

class InstrumentController extends Controller
{
    public function icon(Instrument $instrument)
    {
        if (str_starts_with($instrument->icon_path ?? '', 'material-icons/')) {
            return response()->file(public_path($instrument->icon_path));
        }
        abort_unless(str_starts_with($instrument->icon_path ?? '', 'instrument-icons/'), 404);

        return Storage::disk('local')->response($instrument->icon_path, null, [], 'inline');
    }

    public function index(): JsonResponse
    {
        $instruments = Instrument::orderBy('position')->get()
            ->map(fn (Instrument $i) => [
                'key' => $i->key,
                'label' => $i->label,
                'category' => $i->category,
                'position' => $i->position,
                'icon_url' => $i->iconUrl(),
            ]);

        return response()->json(['data' => $instruments]);
    }
}
