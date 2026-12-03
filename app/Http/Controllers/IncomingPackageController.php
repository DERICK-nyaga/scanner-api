<?php

namespace App\Http\Controllers;

use App\Models\IncomingPackage;
use App\Models\Station;
use App\Models\User;
use Illuminate\Http\Request;

class IncomingPackageController extends Controller
{
    public function index(Request $request)
    {
        $operator = $request->user();
        $isPrivileged = $operator && in_array($operator->role, ['admin', 'superadmin'], true);
        $assignedStationId = $operator instanceof Station ? $operator->id : ($operator instanceof User ? $operator->current_station_id : null);
        $assignedStation = $assignedStationId ? Station::query()->find($assignedStationId) : null;
        abort_if(! $isPrivileged && ! $assignedStation, 403);
        $stations = $isPrivileged ? Station::query()->get() : collect([$assignedStation]);
        $stationFilter = $request->input('station');
        $search = $request->input('search');

        $query = IncomingPackage::latest();

        if (! $isPrivileged) {
            $query->where('station', $assignedStation->name);
            $stationFilter = $assignedStation->name;
        } elseif ($stationFilter) {
            $query->where('station', $stationFilter);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('tracking_number', 'like', "%{$search}%")
                    ->orWhere('linehaul_id', 'like', "%{$search}%")
                    ->orWhere('courier_phone', 'like', "%{$search}%");
            });
        }

        $incomingPackages = $query->paginate(50)->withQueryString();

        return view('admin.incoming.index', compact('incomingPackages', 'stations', 'stationFilter', 'search'));
    }

    public function create(Request $request)
    {
        $operator = $request->user();
        $isPrivileged = $operator && in_array($operator->role, ['admin', 'superadmin'], true);
        $assignedStationId = $operator instanceof Station ? $operator->id : ($operator instanceof User ? $operator->current_station_id : null);
        $assignedStation = $assignedStationId ? Station::query()->find($assignedStationId) : null;
        abort_if(! $isPrivileged && ! $assignedStation, 403);
        $stations = $isPrivileged ? Station::query()->get() : collect([$assignedStation]);

        return view('admin.incoming.create', compact('stations', 'isPrivileged'));
    }

    public function store(Request $request)
    {
        $operator = $request->user();
        $isPrivileged = $operator && in_array($operator->role, ['admin', 'superadmin'], true);
        $assignedStationId = $operator instanceof Station ? $operator->id : ($operator instanceof User ? $operator->current_station_id : null);
        $assignedStation = $assignedStationId ? Station::query()->find($assignedStationId) : null;
        abort_if(! $isPrivileged && ! $assignedStation, 403);

        $validated = $request->validate([
            'station' => 'nullable|string',
            'linehaul_id' => 'required|string',
            'courier_email' => 'nullable|email',
            'courier_phone' => 'required|string|max:20',
            'tracking_numbers' => 'required|array|min:1',
            'tracking_numbers.*' => 'required|string|max:255',
        ]);
        if (! $isPrivileged) {
            $validated['station'] = $assignedStation->name;
        } elseif (! empty($validated['station']) && ! Station::query()->where('name', $validated['station'])->exists()) {
            return back()->withErrors(['station' => 'Select a valid station.']);
        }

        $successCount = 0;

        foreach ($validated['tracking_numbers'] as $trackingNumber) {
            $trackingNumber = trim($trackingNumber);
            if (empty($trackingNumber)) {
                continue;
            }

            $existing = IncomingPackage::where('tracking_number', $trackingNumber)->first();

            if (! $existing) {
                IncomingPackage::create([
                    'station' => $validated['station'] ?? null,
                    'tracking_number' => $trackingNumber,
                    'linehaul_id' => $validated['linehaul_id'],
                    'courier_email' => $validated['courier_email'] ?? null,
                    'courier_phone' => $validated['courier_phone'],
                    'status' => 'Received at Station',
                    'arrival_date' => now(),
                ]);
                $successCount++;
            }
        }

        return back()->with('success', "Successfully registered {$successCount} incoming package(s) into station inventory.");
    }
}
