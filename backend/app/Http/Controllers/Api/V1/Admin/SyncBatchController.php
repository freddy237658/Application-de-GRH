<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\AttendanceLog;
use App\Models\Device;
use App\Models\DeviceSyncBatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Synchronisations des kiosques (cahier module 13) : lots reçus, conflits, files en attente. */
class SyncBatchController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = DeviceSyncBatch::query()->with('device:id,organization_id,public_id,name')->orderByDesc('updated_at')->orderByDesc('id');
        if ($device = $request->query('device')) {
            $query->whereHas('device', fn ($q) => $q->where('public_id', $device));
        }
        $page = $query->paginate(25);

        $devices = Device::query()->orderBy('name')->get()->map(fn (Device $d) => [
            'id' => $d->public_id,
            'name' => $d->name,
            'status' => $d->status->value,
            'last_seen_at' => $d->last_seen_at?->toIso8601String(),
            'online' => $d->isOnline(),
            'queue_size' => $d->last_known_queue_size,
            'clock_skew_seconds' => $d->last_clock_skew_seconds,
            'last_sync_at' => ($last = DeviceSyncBatch::query()->where('device_id', $d->id)->max('updated_at')) ? Carbon::parse($last)->toIso8601String() : null,
            'offline_events_7d' => AttendanceLog::query()->where('device_id', $d->id)->where('was_offline', true)->where('received_at', '>', now()->subDays(7))->count(),
        ]);

        return response()->json([
            'devices' => $devices,
            'data' => collect($page->items())->map(fn (DeviceSyncBatch $b) => [
                'id' => $b->batch_uuid,
                'device' => $b->device?->name,
                'received_at' => $b->received_at->toIso8601String(),
                'updated_at' => $b->updated_at->toIso8601String(),
                'events' => $b->events_count,
                'accepted' => $b->accepted_count,
                'duplicates' => $b->duplicate_count,
                'conflicts' => $b->conflict_count,
                'rejected' => $b->rejected_count,
                'status' => $b->status,
                'status_label' => DeviceSyncBatch::STATUSES[$b->status] ?? $b->status,
                'errors' => $b->error_summary,
            ]),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }
}
