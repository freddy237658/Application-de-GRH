<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\Users\InviteUserAction;
use App\Enums\TokenPurpose;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\UserTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Comptes de l'organisation courante. Lecture pour tous, modifications réservées aux administrateurs.
 * Un administrateur ne peut ni changer son propre rôle ni se désactiver : l'organisation garde donc
 * toujours au moins un administrateur actif.
 */
class UserController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = User::query()->orderBy('name');

        if ($q = trim((string) $request->query('q'))) {
            $query->where(fn ($w) => $w->where('name', 'ilike', "%{$q}%")->orWhere('email', 'ilike', "%{$q}%"));
        }
        if ($status = UserStatus::tryFrom((string) $request->query('status'))) {
            $query->where('status', $status);
        }

        return UserResource::collection($query->paginate(25));
    }

    public function show(User $user): UserResource
    {
        return new UserResource($user);
    }

    public function store(UserRequest $request, InviteUserAction $invite): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $user = $invite->execute(
            $actor,
            $request->string('name')->trim()->toString(),
            $request->string('email')->toString(),
            UserRole::from($request->string('role')->toString()),
        );

        return (new UserResource($user))->response()->setStatusCode(201);
    }

    public function update(UserRequest $request, User $user): UserResource|JsonResponse
    {
        $role = UserRole::from($request->string('role')->toString());
        if ($this->isSelf($request, $user) && $role !== $user->role) {
            return $this->refuseSelf();
        }

        $before = ['name' => $user->name, 'role' => $user->role->value];
        $user->update(['name' => $request->string('name')->trim()->toString(), 'role' => $role]);
        $this->audit->log('user.updated', $user, before: $before, after: ['name' => $user->name, 'role' => $role->value]);

        return new UserResource($user);
    }

    public function deactivate(Request $request, User $user, UserTokenService $tokens): UserResource|JsonResponse
    {
        if ($this->isSelf($request, $user)) {
            return $this->refuseSelf();
        }

        $before = $user->status->value;
        $user->update(['status' => UserStatus::Disabled]);
        $tokens->revoke($user, TokenPurpose::Invitation);
        $this->audit->log('user.deactivated', $user, before: ['status' => $before], after: ['status' => 'disabled']);

        return new UserResource($user);
    }

    public function activate(User $user): UserResource
    {
        // Un compte qui n'avait jamais accepté son invitation redevient « invité ».
        $status = $user->invited_at && ! $user->hasVerifiedEmail() ? UserStatus::Invited : UserStatus::Active;
        $user->update(['status' => $status]);
        $this->audit->log('user.activated', $user, after: ['status' => $status->value]);

        return new UserResource($user);
    }

    public function resendInvitation(Request $request, User $user, InviteUserAction $invite): JsonResponse
    {
        if ($user->status !== UserStatus::Invited) {
            return response()->json(['message' => 'Ce compte n\'est pas en attente d\'activation.', 'code' => 'not_invited'], 422);
        }

        /** @var User $actor */
        $actor = $request->user();
        $invite->send($actor, $user);
        $user->forceFill(['invited_at' => now()])->save();
        $this->audit->log('user.invitation_resent', $user);

        return response()->json(['message' => "Invitation renvoyée à {$user->email}."]);
    }

    private function isSelf(Request $request, User $user): bool
    {
        return $request->user()?->getKey() === $user->getKey();
    }

    private function refuseSelf(): JsonResponse
    {
        return response()->json([
            'message' => 'Vous ne pouvez pas modifier votre propre rôle ni désactiver votre compte.',
            'code' => 'cannot_modify_self',
        ], 422);
    }
}
