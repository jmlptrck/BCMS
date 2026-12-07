<?php

namespace App\Http\Controllers;

use App\Models\Resident;
use App\Models\SystemSetting;
use Illuminate\Http\Request;

class ResidentController extends Controller
{
    public function index(Request $request)
    {
        $query = Resident::query();

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('full_name', 'like', "%{$search}%")
                    ->orWhere('address', 'like', "%{$search}%")
                    ->orWhere('purok', 'like', "%{$search}%")
                    ->orWhere('contact_number', 'like', "%{$search}%");
            });
        }

        $residents = $query->latest()->paginate(12);

        return view('residents.index', compact('residents'));
    }

    public function create()
    {
        return view('residents.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'address' => ['required', 'string', 'max:255'],
            'purok' => ['required', 'string', 'max:255'],
            'contact_number' => ['nullable', 'string', 'max:50'],
            'birth_date' => ['nullable', 'date'],
            'gender' => ['nullable', 'in:Male,Female,Prefer not to say'],
            'remarks' => ['nullable', 'string'],
            'status' => ['nullable', 'in:Active,Inactive'],
        ]);

        $validated['barangay'] = SystemSetting::value(
            'barangay_name',
            config('barangay.defaults.barangay_name'),
        );

        Resident::create($validated);

        return redirect()->route('residents.index')->with('success', 'Resident profile created successfully.');
    }

    public function show(Resident $resident)
    {
        $resident->load(['complainantCases.category', 'respondentCases.category']);

        return view('residents.show', compact('resident'));
    }

    public function edit(Resident $resident)
    {
        return view('residents.edit', compact('resident'));
    }

    public function update(Request $request, Resident $resident)
    {
        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'address' => ['required', 'string', 'max:255'],
            'purok' => ['required', 'string', 'max:255'],
            'contact_number' => ['nullable', 'string', 'max:50'],
            'birth_date' => ['nullable', 'date'],
            'gender' => ['nullable', 'in:Male,Female,Prefer not to say'],
            'remarks' => ['nullable', 'string'],
            'status' => ['nullable', 'in:Active,Inactive'],
        ]);

        $resident->update($validated);

        return redirect()->route('residents.show', $resident)->with('success', 'Resident information updated successfully.');
    }

    public function destroy(Resident $resident)
    {
        if ($resident->complainantCases()->exists()
            || $resident->respondentCases()->exists()
            || $resident->caseParties()->exists()) {
            return redirect()->route('residents.index')
                ->with('error', 'This resident is linked to complaint records and cannot be deleted.');
        }

        $resident->delete();

        return redirect()->route('residents.index')->with('success', 'Resident removed successfully.');
    }
}
