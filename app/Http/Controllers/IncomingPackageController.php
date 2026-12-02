<?php

namespace App\Http\Controllers;

use App\Models\IncomingPackage;
use App\Models\Station;
use Illuminate\Http\Request;

class IncomingPackageController extends Controller
{

    public function index(Request $request)
    {
        $stations = Station::all();
        $stationFilter = $request->input('station');
        $search = $request->input('search');

        $query = IncomingPackage::latest();

        if ($stationFilter) {
            $query->where('station', $stationFilter);
        }

        if ($search) {
            $query->where(function($q) use ($search) {
                $q->where('tracking_number', 'like', "%{$search}%")
                ->orWhere('linehaul_id', 'like', "%{$search}%")
                ->orWhere('courier_phone', 'like', "%{$search}%");
            });
        }

        $incomingPackages = $query->paginate(50)->withQueryString();

        return view('admin.incoming.index', compact('incomingPackages', 'stations', 'stationFilter', 'search'));
    }
    
    public function create()
    {
        $stations = Station::all();
        return view('admin.incoming.create', compact('stations'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'station'            => 'nullable|string',
            'linehaul_id'        => 'required|string',
            'courier_email'      => 'nullable|email',
            'courier_phone'      => 'required|string|max:20',
            'tracking_numbers'   => 'required|array|min:1',
            'tracking_numbers.*' => 'required|string|max:255',
        ]);

        $successCount = 0;

        foreach ($validated['tracking_numbers'] as $trackingNumber) {
            $trackingNumber = trim($trackingNumber);
            if (empty($trackingNumber)) continue;

            $existing = IncomingPackage::where('tracking_number', $trackingNumber)->first();

            if (!$existing) {
                IncomingPackage::create([
                    'station'         => $validated['station'] ?? null,
                    'tracking_number' => $trackingNumber,
                    'linehaul_id'     => $validated['linehaul_id'],
                    'courier_email'   => $validated['courier_email'] ?? null,
                    'courier_phone'   => $validated['courier_phone'],
                    'status'          => 'Received at Station',
                    'arrival_date'    => now(),
                ]);
                $successCount++;
            }
        }

        return back()->with('success', "Successfully registered {$successCount} incoming package(s) into station inventory.");
    }
}