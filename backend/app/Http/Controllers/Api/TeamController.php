<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\TenantInvitation;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class TeamController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $audit
    ) {}

    public function index(): JsonResponse
    {
        $tenantId = $this->tenantContext->id();

        $members = TenantMembership::with(['user:id,name,email,status,last_login_at', 'role:id,name,display_name'])
            ->where('tenant_id', $tenantId)
            ->get();

        $invitations = TenantInvitation::with(['role:id,name,display_name', 'invitedBy:id,name,email'])
            ->where('status', 'pending')
            ->latest()
            ->get();

        $roles = Role::where('scope', 'tenant')->get(['id', 'name', 'display_name', 'description']);

        return response()->json([
            'members' => $members,
            'invitations' => $invitations,
            'roles' => $roles,
        ]);
    }

    public function invite(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'role_name' => ['required', 'string', 'exists:roles,name'],
        ]);

        $tenant = $this->tenantContext->get();
        $plan = $tenant->activeSubscription?->plan;
        $currentCount = TenantMembership::where('tenant_id', $tenant->id)->count();

        if ($plan && $currentCount >= $plan->max_team_members) {
            return response()->json([
                'message' => "Team member limit ({$plan->max_team_members}) reached for your current subscription plan.",
            ], 422);
        }

        $role = Role::where('name', $validated['role_name'])->where('scope', 'tenant')->firstOrFail();

        $invitation = TenantInvitation::create([
            'tenant_id' => $tenant->id,
            'email' => strtolower($validated['email']),
            'role_id' => $role->id,
            'invited_by_user_id' => $request->user()->id,
            'token' => Str::random(48),
            'status' => 'pending',
            'expires_at' => now()->addDays(7),
        ]);

        $this->audit->log('team.invited', 'TenantInvitation', $invitation->id, [
            'email' => $invitation->email,
            'role' => $role->name,
        ]);

        return response()->json([
            'message' => 'Invitation created successfully.',
            'invitation' => $invitation->load('role'),
        ], 201);
    }

    public function acceptInvitation(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
        ]);

        $invitation = TenantInvitation::withoutGlobalScope('tenant')
            ->where('token', $validated['token'])
            ->where('status', 'pending')
            ->first();

        if (! $invitation || $invitation->expires_at->isPast()) {
            return response()->json(['message' => 'Invitation is invalid or expired.'], 422);
        }

        $user = $request->user();
        if (strtolower($user->email) !== strtolower($invitation->email)) {
            return response()->json(['message' => 'This invitation belongs to a different email address.'], 403);
        }

        TenantMembership::updateOrCreate(
            ['tenant_id' => $invitation->tenant_id, 'user_id' => $user->id],
            ['role_id' => $invitation->role_id, 'status' => 'active', 'joined_at' => now()]
        );

        $invitation->update([
            'status' => 'accepted',
            'accepted_at' => now(),
        ]);

        $this->audit->log('team.invitation_accepted', 'TenantInvitation', $invitation->id, [], $invitation->tenant_id, $user->id);

        return response()->json(['message' => 'Invitation accepted. You now have access to the workspace.']);
    }

    public function updateRole(Request $request, int $membershipId): JsonResponse
    {
        $validated = $request->validate([
            'role_name' => ['required', 'string', 'exists:roles,name'],
        ]);

        $membership = TenantMembership::where('tenant_id', $this->tenantContext->id())
            ->findOrFail($membershipId);

        if ($membership->user_id === $this->tenantContext->get()->owner_user_id) {
            return response()->json(['message' => 'Cannot change the role of the workspace owner.'], 422);
        }

        $role = Role::where('name', $validated['role_name'])->where('scope', 'tenant')->firstOrFail();
        $membership->update(['role_id' => $role->id]);

        $this->audit->log('team.role_updated', 'TenantMembership', $membership->id, ['role' => $role->name]);

        return response()->json(['membership' => $membership->load(['user', 'role'])]);
    }

    public function removeMember(int $membershipId): JsonResponse
    {
        $membership = TenantMembership::where('tenant_id', $this->tenantContext->id())
            ->findOrFail($membershipId);

        if ($membership->user_id === $this->tenantContext->get()->owner_user_id) {
            return response()->json(['message' => 'Cannot remove the workspace owner.'], 422);
        }

        $membership->delete();
        $this->audit->log('team.member_removed', 'TenantMembership', $membershipId);

        return response()->json(['message' => 'Team member removed.']);
    }
}
