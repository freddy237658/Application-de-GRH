<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\Device\CreatePairingCodeAction;
use App\Enums\DeviceStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\DeviceResource;
use App\Models\Device;
use App\Models\DevicePairingCode;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

/** Kiosques et appareils (écran 12 du cahier). */
class DeviceController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['status' => ['nullable', 'in:pending,active,revoked']]);

        return DeviceResource::collection(
            Device::query()
                ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
                ->orderByRaw("case status when 'active' then 0 when 'pending' then 1 else 2 end")
                ->orderBy('name')
                ->get()
        );
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $device = new Device($data);
        $device->created_by = $this->actor($request)->id;
        $device->save();
        $this->audit->log('device.created', $device, after: $data);

        return (new DeviceResource($device->refresh()))->response()->setStatusCode(201);
    }

    public function show(Device $device): DeviceResource
    {
        return new DeviceResource($device);
    }

    public function update(Request $request, Device $device): DeviceResource
    {
        $data = $this->validated($request, $device);
        $before = $device->only(['name', 'location_label']);
        $device->update($data);
        $this->audit->log('device.updated', $device, before: $before, after: $data);

        return new DeviceResource($device);
    }

    /** Zone du kiosque : centre (carte ou dernière position de la tablette) et rayon en mètres. */
    public function zone(Request $request, Device $device): DeviceResource
    {
        $data = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'radius_m' => ['required', 'integer', 'between:20,5000'],
        ]);
        $before = $device->only(['zone_latitude', 'zone_longitude', 'zone_radius_m']);
        $device->forceFill(['zone_latitude' => round((float) $data['latitude'], 6), 'zone_longitude' => round((float) $data['longitude'], 6), 'zone_radius_m' => (int) $data['radius_m']])->save();
        $this->audit->log('device.zone_set', $device, before: $before, after: $data);

        return new DeviceResource($device->refresh());
    }

    public function removeZone(Device $device): DeviceResource
    {
        $before = $device->only(['zone_latitude', 'zone_longitude', 'zone_radius_m']);
        $device->forceFill(['zone_latitude' => null, 'zone_longitude' => null, 'zone_radius_m' => null])->save();
        $this->audit->log('device.zone_removed', $device, before: $before);

        return new DeviceResource($device->refresh());
    }

    public function pairingCode(Request $request, Device $device, CreatePairingCodeAction $create): JsonResponse
    {
        $result = $create->execute($device, $this->actor($request));

        return response()->json([
            'code' => $result['code'],
            'expires_at' => $result['expires_at']->toIso8601String(),
            'ttl_seconds' => (int) config('innovpointage.pairing_code_ttl_minutes') * 60,
            'device' => new DeviceResource($device),
        ]);
    }

    /** Révocation immédiate : le jeton est effacé, le kiosque ne peut plus échanger avec l'API. */
    public function revoke(Request $request, Device $device): DeviceResource|JsonResponse
    {
        if ($device->status === DeviceStatus::Revoked) {
            return response()->json(['message' => 'Ce kiosque est déjà révoqué.', 'code' => 'device_already_revoked'], 422);
        }

        $before = ['status' => $device->status->value, 'queue' => $device->last_known_queue_size];
        DB::transaction(function () use ($device, $request) {
            DevicePairingCode::query()->where('device_id', $device->id)->whereNull('used_at')->update(['used_at' => now()]);
            $device->forceFill([
                'status' => DeviceStatus::Revoked,
                'token_hash' => null,
                'revoked_at' => now(),
                'revoked_by' => $this->actor($request)->id,
            ])->save();
        });
        $this->audit->log('device.revoked', $device, before: $before, after: ['status' => 'revoked']);

        return new DeviceResource($device);
    }

    /** @return array{name: string, location_label: string|null} */
    private function validated(Request $request, ?Device $device = null): array
    {
        /** @var array{name: string, location_label: string|null} */
        return $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'location_label' => ['nullable', 'string', 'max:150'],
        ], ['name.required' => 'Donnez un nom au kiosque, par exemple « Accueil siège ».']);
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
