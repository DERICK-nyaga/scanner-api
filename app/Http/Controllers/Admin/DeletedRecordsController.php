<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DeletedRecord;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class DeletedRecordsController extends Controller
{
    public function index(Request $request): View
    {
        $query = DeletedRecord::with('station:id,name,unique_identifier')->latest();

        if ($request->filled('type')) {
            $query->where('model_label', $request->string('type'));
        }

        if ($request->filled('mode')) {
            $query->where('deletion_mode', $request->string('mode'));
        }

        if ($request->input('state') === 'restorable') {
            $query->where('deletion_mode', 'soft')->whereNull('restored_at');
        } elseif ($request->input('state') === 'restored') {
            $query->whereNotNull('restored_at');
        }

        if ($request->filled('search')) {
            $term = '%' . trim((string) $request->input('search')) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('record_key', 'like', $term)
                    ->orWhere('deleted_by_email', 'like', $term)
                    ->orWhere('snapshot', 'like', $term);
            });
        }

        $records = $query->paginate(25)->withQueryString();
        $types = DeletedRecord::query()->select('model_label')->distinct()->orderBy('model_label')->pluck('model_label');

        $stats = [
            'total'      => DeletedRecord::count(),
            'soft_open'  => DeletedRecord::where('deletion_mode', 'soft')->whereNull('restored_at')->count(),
            'restored'   => DeletedRecord::whereNotNull('restored_at')->count(),
            'permanent'  => DeletedRecord::whereIn('deletion_mode', ['force', 'hard', 'external'])->count(),
        ];

        return view('admin.deleted_records.index', compact('records', 'types', 'stats'));
    }

    public function restore(DeletedRecord $deletedRecord): RedirectResponse
    {
        abort_unless($deletedRecord->deletion_mode === 'soft' && $deletedRecord->restored_at === null, 422, 'Record cannot be restored.');

        $modelClass = $deletedRecord->model_type;
        $snapshotId = $deletedRecord->snapshot['id'] ?? null;

        abort_unless(class_exists($modelClass) && $snapshotId, 404);

        $model = $modelClass::withTrashed()->find($snapshotId);
        abort_unless($model && in_array(SoftDeletes::class, class_uses_recursive($model), true), 404);

        $model->restore();

        $deletedRecord->update([
            'restored_at'    => now(),
            'restored_by_id' => Auth::id(),
        ]);

        return back()->with('success', "{$deletedRecord->model_label} #{$snapshotId} restored.");
    }
}