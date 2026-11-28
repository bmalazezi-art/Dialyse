<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\DayNote;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Save (or with an empty text: remove) the note of one day. */
class DayNoteController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'text' => ['nullable', 'string', 'max:300'],
        ]);
        $text = trim((string) ($data['text'] ?? ''));
        $note = DayNote::whereDate('date', $data['date'])->first();
        $old = $note?->text;

        if ($text === '') {
            $note?->delete();
        } else {
            $note ??= new DayNote(['date' => $data['date']]);
            $note->fill(['text' => $text, 'updated_by' => $request->user()->id])->save();
        }

        if ($old !== ($text === '' ? null : $text)) {
            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'DayNote.'.($text === '' ? 'deleted' : 'saved'),
                'auditable_type' => (new DayNote)->getMorphClass(),
                'auditable_id' => $note?->id ?? 0,
                'subject_date' => $data['date'],
                'reason' => $text === '' ? 'day_note_deleted' : 'day_note_saved',
                'old_values' => ['text' => $old],
                'new_values' => ['text' => $text === '' ? null : $text],
                'description' => sprintf('Day note %s: %s', $data['date'], $text === '' ? '(removed)' : $text),
            ]);
        }

        return back();
    }

    /** Mark / unmark a day as Plasmapherese day in SLK (SLK then needs a 3rd person). */
    public function plasmapheresis(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'plasmapheresis' => ['required', 'boolean'],
        ]);
        $on = (bool) $data['plasmapheresis'];
        \App\Models\DayFlag::updateOrCreate(['date' => $data['date']], ['plasmapheresis' => $on]);

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'DayFlag.plasmapheresis',
            'auditable_type' => (new \App\Models\DayFlag)->getMorphClass(),
            'auditable_id' => 0,
            'subject_date' => $data['date'],
            'reason' => $on ? 'plasmapheresis_on' : 'plasmapheresis_off',
            'description' => sprintf('Plasmapheresis in SLK %s: %s', $data['date'], $on ? 'yes' : 'no'),
        ]);

        return back();
    }
}
