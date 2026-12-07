<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Instrument;
use App\Models\Report;
use App\Models\ReportStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CatalogController extends Controller
{
    public function statuses()
    {
        return response()->json(['data' => ReportStatus::orderBy('position')->orderBy('label')->get()]);
    }

    public function visibleStatuses()
    {
        return response()->json(['data' => ReportStatus::where('visible', true)->orderBy('position')->orderBy('label')->get(['key', 'label'])]);
    }

    public function saveStatus(Request $request, ?ReportStatus $status = null)
    {
        $data = $request->validate([
            'label' => 'required|string|max:80', 'position' => 'required|integer|min:0|max:9999',
            'visible' => 'required|boolean', 'notify' => 'required|boolean',
        ]);
        $status ??= new ReportStatus(['key' => (string) Str::uuid()]);
        $status->fill($data)->save();

        return response()->json(['data' => $status]);
    }

    public function saveInstrument(Request $request, ?Instrument $instrument = null)
    {
        $data = $request->validate([
            'label' => 'required|string|max:80', 'position' => 'required|integer|min:0|max:9999',
            'icon' => 'nullable|image|mimes:png,jpeg,webp|max:2048|dimensions:max_width=2048,max_height=2048',
            'clear_icon' => 'sometimes|boolean',
        ]);
        $instrument ??= new Instrument(['key' => (string) Str::uuid()]);
        $old = $instrument->icon_path;
        $instrument->fill($data);
        if ($request->hasFile('icon')) {
            $instrument->icon_path = $request->file('icon')->store('instrument-icons', 'local');
            abort_unless($instrument->icon_path, 500, 'Не удалось сохранить иконку');
        } elseif ($request->boolean('clear_icon')) {
            $instrument->icon_path = null;
        }
        $instrument->save();
        if ($old !== $instrument->icon_path) {
            $this->removeUpload($old);
        }

        return response()->json(['data' => ['key' => $instrument->key, 'icon_url' => $instrument->iconUrl()]]);
    }

    public function deleteStatus(Request $request, ReportStatus $status)
    {
        DB::transaction(function () use ($request, $status) {
            $reports = Report::where('status', $status->key);
            if ($reports->exists()) {
                $replacement = $request->validate(['replacement' => 'required|string|exists:report_statuses,key']);
                abort_if($replacement['replacement'] === $status->key, 422, 'Выберите другой статус');
                $reports->update(['status' => $replacement['replacement']]);
            }
            $status->delete();
        });

        return response()->noContent();
    }

    public function deleteInstrument(Request $request, Instrument $instrument)
    {
        DB::transaction(function () use ($request, $instrument) {
            if ($instrument->reports()->exists()) {
                $data = $request->validate(['replacement' => 'required|string|exists:instruments,key']);
                $replacement = Instrument::where('key', $data['replacement'])->firstOrFail();
                abort_if($replacement->is($instrument), 422, 'Выберите другой материал');
                $instrument->reports()->update(['instrument_id' => $replacement->id]);
            }
            $instrument->delete();
        });
        $this->removeUpload($instrument->icon_path);

        return response()->noContent();
    }

    private function removeUpload(?string $path): void
    {
        if (str_starts_with($path ?? '', 'instrument-icons/')) {
            Storage::disk('local')->delete($path);
        }
    }
}
