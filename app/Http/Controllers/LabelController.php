<?php

namespace App\Http\Controllers;

use App\Models\Label;
use App\Models\LabelAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class LabelController extends Controller
{
    public function store(Request $request)
    {
        abort_unless(Auth::user()?->canAccess('manage_cases'), 403);
        $data = $this->validated($request);
        if (Label::whereRaw('lower(name) = ?', [strtolower(trim($data['name']))])->exists()) {
            return back()->withErrors(['name' => 'A label with this name already exists.'])->withInput();
        }
        $label = DB::transaction(function () use ($data): Label {
            $label = Label::create(['name' => trim($data['name']), 'color' => $data['color'], 'created_by' => Auth::id()]);
            LabelAudit::create(['label_id' => $label->id, 'user_id' => Auth::id(), 'action' => 'created', 'label_name' => $label->name, 'label_color' => $label->color]);

            return $label;
        });

        return back()->with('success', "Label '{$label->name}' created.");
    }

    public function update(Request $request, Label $label)
    {
        abort_unless(Auth::user()?->canAccess('manage_cases'), 403);
        $data = $this->validated($request);
        if (Label::where('id', '!=', $label->id)->whereRaw('lower(name) = ?', [strtolower(trim($data['name']))])->exists()) {
            return back()->withErrors(['name' => 'A label with this name already exists.'])->withInput();
        }
        DB::transaction(function () use ($label, $data): void {
            $label->update(['name' => trim($data['name']), 'color' => $data['color']]);
            LabelAudit::create(['label_id' => $label->id, 'user_id' => Auth::id(), 'action' => 'updated', 'label_name' => $label->name, 'label_color' => $label->color]);
        });

        return back()->with('success', 'Label updated.');
    }

    public function destroy(Label $label)
    {
        abort_unless(Auth::user()?->canAccess('manage_cases'), 403);
        DB::transaction(function () use ($label): void {
            LabelAudit::create(['label_id' => $label->id, 'user_id' => Auth::id(), 'action' => 'deleted', 'label_name' => $label->name, 'label_color' => $label->color]);
            $label->delete();
        });

        return back()->with('success', 'Label deleted. Case records were preserved.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:80', 'regex:/\S/u'],
            'color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ]);
    }
}
