<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\Badge\IssueBadgeAction;
use App\Actions\Badge\RevokeBadgeAction;
use App\Enums\BadgeStatus;
use App\Enums\RecordStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\BadgeResource;
use App\Models\Employee;
use App\Models\EmployeeBadge;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Badge\BadgePdfRenderer;
use App\Support\CurrentOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Badges QR (écran 05 du cahier) : liste des employés avec l'état de leur badge,
 * émission, renouvellement, révocation et impression PDF (individuelle ou par lot).
 */
class BadgeController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** Employés actifs avec leur badge courant ; filtre « none » = sans badge actif. */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'badge' => ['nullable', 'in:active,expired,revoked,replaced,none'],
            'department' => ['nullable', 'uuid'],
            'q' => ['nullable', 'string', 'max:100'],
            'include_inactive' => ['nullable', 'boolean'],
        ]);

        $employees = Employee::query()
            ->with(['department', 'latestBadge'])
            ->unless($request->boolean('include_inactive'), fn ($q) => $q->where('status', RecordStatus::Active))
            ->when($request->query('department'), fn ($q, $d) => $q->whereHas('department', fn ($w) => $w->where('public_id', $d)))
            ->when($request->query('q'), function ($q, $term) {
                $like = '%'.$term.'%';
                $q->where(fn ($w) => $w->where('employee_number', 'ilike', $like)
                    ->orWhereRaw("(first_name || ' ' || last_name) ilike ?", [$like])
                    ->orWhereHas('badges', fn ($b) => $b->where('badge_number', 'ilike', $like)));
            })
            ->when($request->query('badge'), function ($q, $state) {
                $usable = fn ($b) => $b->where('status', 'active')->where(fn ($e) => $e->whereNull('expires_at')->orWhere('expires_at', '>', now()));
                match ($state) {
                    'none' => $q->whereDoesntHave('badges', $usable),
                    'active' => $q->whereHas('badges', $usable),
                    'expired' => $q->whereHas('latestBadge', fn ($b) => $b->where('status', 'expired')->orWhere(fn ($e) => $e->where('status', 'active')->where('expires_at', '<=', now()))),
                    default => $q->whereHas('latestBadge', fn ($b) => $b->where('status', $state)),
                };
            })
            ->orderBy('last_name')->orderBy('first_name')
            ->paginate(min((int) $request->query('per_page', 25), 100));

        $stats = EmployeeBadge::query()
            ->join('employees', 'employees.id', '=', 'employee_badges.employee_id')
            ->where('employees.status', 'active')
            ->where('employee_badges.status', 'active')
            ->selectRaw('count(*) filter (where expires_at is null or expires_at > now()) as active, count(*) filter (where expires_at <= now()) as expired')
            ->first();
        $activeEmployees = Employee::query()->where('status', RecordStatus::Active)->count();

        return response()->json([
            'data' => $employees->getCollection()->map(fn (Employee $e) => [
                'employee' => [
                    'id' => $e->public_id,
                    'full_name' => $e->fullName(),
                    'employee_number' => $e->employee_number,
                    'job_title' => $e->job_title,
                    'status' => $e->status->value,
                    'department' => $e->department?->name,
                ],
                'badge' => $e->latestBadge ? (new BadgeResource($e->latestBadge))->resolve() : null,
            ]),
            'meta' => [
                'current_page' => $employees->currentPage(),
                'last_page' => $employees->lastPage(),
                'per_page' => $employees->perPage(),
                'total' => $employees->total(),
            ],
            'stats' => [
                'active' => (int) ($stats->active ?? 0),
                'expired' => (int) ($stats->expired ?? 0),
                'without_badge' => max(0, $activeEmployees - (int) ($stats->active ?? 0)),
            ],
        ]);
    }

    public function history(Employee $employee): AnonymousResourceCollection
    {
        return BadgeResource::collection($employee->badges()->get());
    }

    public function store(Request $request, Employee $employee, IssueBadgeAction $issue): JsonResponse
    {
        $badge = $issue->execute($employee, $this->actor($request));

        return (new BadgeResource($badge))->response()->setStatusCode(201);
    }

    public function renew(Request $request, EmployeeBadge $badge, IssueBadgeAction $issue): JsonResponse
    {
        if ($badge->status !== BadgeStatus::Active && $badge->status !== BadgeStatus::Expired) {
            return response()->json(['message' => 'Seul le badge en cours peut être renouvelé.', 'code' => 'badge_not_current'], 422);
        }
        $new = $issue->execute($badge->employee, $this->actor($request), renew: true);

        return (new BadgeResource($new))->response()->setStatusCode(201);
    }

    public function revoke(Request $request, EmployeeBadge $badge, RevokeBadgeAction $revoke): BadgeResource
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']], [
            'reason.required' => 'Indiquez le motif de la révocation (perte, vol, départ…).',
        ]);

        return new BadgeResource($revoke->execute($badge, $this->actor($request), $data['reason']));
    }

    /** PDF d'un ou plusieurs badges actifs ; marque l'impression. */
    public function print(Request $request, BadgePdfRenderer $renderer, CurrentOrganization $current): Response
    {
        $data = $request->validate([
            'badge_ids' => ['required', 'array', 'min:1', 'max:300'],
            'badge_ids.*' => ['uuid', 'distinct'],
            'format' => ['nullable', Rule::in(BadgePdfRenderer::FORMATS)],
        ]);

        $badges = EmployeeBadge::query()->with('employee')->whereIn('public_id', $data['badge_ids'])->get()
            ->filter->isUsable()
            ->sortBy(fn (EmployeeBadge $b) => $b->employee->last_name.' '.$b->employee->first_name)
            ->values();

        if ($badges->count() !== count($data['badge_ids'])) {
            return response()->json([
                'message' => 'Seuls les badges actifs et non expirés de votre organisation peuvent être imprimés.',
                'code' => 'badge_not_printable',
            ], 422);
        }

        $organization = $current->get();
        abort_unless($organization !== null, 403);

        try {
            $pdf = $renderer->render($organization, $badges, $data['format'] ?? 'card');
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => 'badge_secret_changed'], 409);
        }

        DB::transaction(function () use ($badges) {
            EmployeeBadge::query()->whereIn('id', $badges->pluck('id'))
                ->update(['printed_at' => now(), 'print_count' => DB::raw('print_count + 1')]);
        });
        $this->audit->log('badge.printed', after: [
            'count' => $badges->count(),
            'badges' => $badges->pluck('badge_number')->all(),
            'format' => $data['format'] ?? 'card',
        ]);

        $name = $badges->count() === 1 ? 'badge-'.$badges->first()->badge_number.'.pdf' : 'badges-'.now()->format('Ymd-His').'.pdf';

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
