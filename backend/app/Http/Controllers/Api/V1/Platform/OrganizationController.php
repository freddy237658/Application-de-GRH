<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Actions\Organization\ProvisionOrganizationAction;
use App\Actions\Users\InviteUserAction;
use App\Enums\BadgeStatus;
use App\Enums\DeviceStatus;
use App\Enums\OrganizationStatus;
use App\Enums\RecordStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\OrganizationRequest;
use App\Http\Resources\PlatformOrganizationResource;
use App\Http\Resources\UserResource;
use App\Models\Device;
use App\Models\Organization;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Organisations clientes, gérées par l'équipe INNOVTECH.
 * Aucune organisation courante n'est fixée ici : chaque requête filtre explicitement par organization_id.
 */
class OrganizationController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = $this->withCounts(Organization::query())->orderBy('name');

        if ($q = trim((string) $request->query('q'))) {
            $query->where(fn (Builder $w) => $w->where('name', 'ilike', "%{$q}%")
                ->orWhere('slug', 'ilike', "%{$q}%")
                ->orWhere('city', 'ilike', "%{$q}%"));
        }
        if ($status = OrganizationStatus::tryFrom((string) $request->query('status'))) {
            $query->where('status', $status);
        }

        return PlatformOrganizationResource::collection($query->paginate(20));
    }

    public function store(OrganizationRequest $request, ProvisionOrganizationAction $provision, InviteUserAction $invite): JsonResponse
    {
        /** @var User $operator */
        $operator = $request->user();

        $organization = DB::transaction(function () use ($request, $provision, $operator) {
            $organization = $provision->createOrganization(
                $request->string('name')->trim()->toString(),
                $request->filled('slug') ? $request->string('slug')->toString() : null,
                $request->string('timezone')->toString(),
            );
            $organization->fill($request->only('city', 'contact_phone'))->save();

            $this->audit->log('organization.created', $organization, after: [
                'name' => $organization->name, 'slug' => $organization->slug, 'source' => 'platform',
            ], actor: $operator, organizationId: $organization->id);

            return $organization;
        });

        // L'administrateur reçoit un lien d'activation : il choisit lui-même son mot de passe.
        $invite->into(
            $organization->id,
            $operator,
            $request->string('admin_name')->trim()->toString(),
            $request->string('admin_email')->toString(),
            UserRole::OrgAdmin,
        );

        return (new PlatformOrganizationResource($this->reload($organization)))->response()->setStatusCode(201);
    }

    public function show(Organization $organization): JsonResponse
    {
        $orgId = $organization->id;

        $users = User::withoutGlobalScopes()->where('organization_id', $orgId)
            ->orderByRaw("role = 'org_admin' desc")->orderBy('name')->get();

        $devices = Device::withoutGlobalScopes()->where('organization_id', $orgId)
            ->where('status', DeviceStatus::Active)->get(['id', 'organization_id', 'status', 'last_seen_at']);

        $activity = DB::table('audit_logs as a')
            ->leftJoin('users as u', 'u.id', '=', 'a.actor_id')
            ->where('a.organization_id', $orgId)
            ->orderByDesc('a.created_at')->orderByDesc('a.id')
            ->limit(15)
            ->get(['a.action', 'a.actor_type', 'a.created_at', 'u.name as actor_name']);

        return response()->json([
            'data' => new PlatformOrganizationResource($this->reload($organization)),
            'users' => UserResource::collection($users),
            'stats' => [
                'employees_active' => DB::table('employees')->where('organization_id', $orgId)->where('status', RecordStatus::Active->value)->count(),
                'departments' => DB::table('departments')->where('organization_id', $orgId)->count(),
                'badges_active' => DB::table('employee_badges')->where('organization_id', $orgId)->where('status', BadgeStatus::Active->value)->count(),
                'devices_active' => $devices->count(),
                'devices_online' => $devices->filter(fn (Device $d) => $d->isOnline())->count(),
                'last_login_at' => $users->max('last_login_at')?->toIso8601String(),
            ],
            'activity' => $activity->map(fn ($row) => [
                'action' => $row->action,
                'actor' => $row->actor_type === 'operator' ? 'INNOVTECH' : ($row->actor_name ?? 'Système'),
                'at' => Carbon::parse($row->created_at)->toIso8601String(),
            ]),
        ]);
    }

    public function update(OrganizationRequest $request, Organization $organization): PlatformOrganizationResource
    {
        $fields = ['name', 'slug', 'timezone', 'city', 'contact_phone'];
        $before = $organization->only($fields);

        $organization->fill([
            'name' => $request->string('name')->trim()->toString(),
            'slug' => $request->filled('slug') ? $request->string('slug')->toString() : $organization->slug,
            'timezone' => $request->string('timezone')->toString(),
            'city' => $request->input('city'),
            'contact_phone' => $request->input('contact_phone'),
        ])->save();

        $this->audit->log('organization.updated', $organization, before: $before, after: $organization->only($fields), organizationId: $organization->id);

        return new PlatformOrganizationResource($this->reload($organization));
    }

    /** Suspension : connexions, sessions ouvertes et kiosques de l'organisation sont coupés immédiatement. */
    public function suspend(Request $request, Organization $organization): PlatformOrganizationResource|JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']], [
            'reason.required' => 'Indiquez le motif de la suspension.',
            'reason.min' => 'Le motif doit faire au moins 5 caractères.',
        ]);

        if (! $organization->isActive()) {
            return response()->json(['message' => 'Cette organisation est déjà suspendue.', 'code' => 'already_suspended'], 422);
        }

        $organization->forceFill([
            'status' => OrganizationStatus::Suspended,
            'suspended_at' => now(),
            'suspension_reason' => trim($data['reason']),
        ])->save();

        $this->audit->log('organization.suspended', $organization, after: ['reason' => $organization->suspension_reason], organizationId: $organization->id);

        return new PlatformOrganizationResource($this->reload($organization));
    }

    public function activate(Organization $organization): PlatformOrganizationResource|JsonResponse
    {
        if ($organization->isActive()) {
            return response()->json(['message' => 'Cette organisation est déjà active.', 'code' => 'already_active'], 422);
        }

        $before = ['status' => $organization->status->value, 'reason' => $organization->suspension_reason];
        $organization->forceFill(['status' => OrganizationStatus::Active, 'suspended_at' => null, 'suspension_reason' => null])->save();
        $this->audit->log('organization.reactivated', $organization, before: $before, organizationId: $organization->id);

        return new PlatformOrganizationResource($this->reload($organization));
    }

    /** Invite un administrateur supplémentaire (par exemple si le premier a quitté l'entreprise). */
    public function inviteAdmin(Request $request, Organization $organization, InviteUserAction $invite): JsonResponse
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')],
        ], ['email.unique' => 'Un compte existe déjà avec cette adresse.']);

        /** @var User $operator */
        $operator = $request->user();
        $user = $invite->into($organization->id, $operator, trim($data['name']), $data['email'], UserRole::OrgAdmin);

        return (new UserResource($user))->response()->setStatusCode(201);
    }

    public function resendInvitation(Request $request, Organization $organization, string $user, InviteUserAction $invite): JsonResponse
    {
        $account = User::withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->where('public_id', Str::isUuid($user) ? $user : null)
            ->first();

        if (! $account) {
            return response()->json(['message' => 'Compte introuvable.'], 404);
        }
        if ($account->status !== UserStatus::Invited) {
            return response()->json(['message' => 'Ce compte n\'est pas en attente d\'activation.', 'code' => 'not_invited'], 422);
        }

        /** @var User $operator */
        $operator = $request->user();
        $invite->send($operator, $account);
        $account->forceFill(['invited_at' => now()])->save();
        $this->audit->log('user.invitation_resent', $account, organizationId: $organization->id);

        return response()->json(['message' => "Invitation renvoyée à {$account->email}."]);
    }

    /**
     * @param  Builder<Organization>  $query
     * @return Builder<Organization>
     */
    private function withCounts(Builder $query): Builder
    {
        return $query
            ->withCount([
                'employees' => fn (Builder $q) => $q->where('status', RecordStatus::Active->value),
                'users',
                'devices' => fn (Builder $q) => $q->where('status', DeviceStatus::Active->value),
            ])
            // Premier administrateur créé : affiché comme contact principal.
            ->with(['users' => fn (HasMany $q) => $q->where('role', UserRole::OrgAdmin->value)->orderBy('id')]);
    }

    private function reload(Organization $organization): Organization
    {
        return $this->withCounts(Organization::query())->findOrFail($organization->id);
    }
}
