<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\InviteMemberRequest;
use App\Http\Requests\UpdateMemberRequest;
use App\Http\Resources\InvitationResource;
use App\Http\Resources\MemberResource;
use App\Http\Resources\TenantResource;
use App\Models\Membership;
use App\Models\Tenant;
use App\Models\User;
use App\Services\InvitationService;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

final class MemberController extends Controller
{
    public function __construct(private readonly TenantContext $context) {}

    public function index(): AnonymousResourceCollection
    {
        $tenant = $this->tenant();
        $this->authorize('view', $tenant);

        return MemberResource::collection($tenant->memberships()->with('user')->orderBy('created_at')->get());
    }

    public function invite(InviteMemberRequest $request, InvitationService $invitations): JsonResponse
    {
        $tenant = $this->tenant();
        $this->authorize('invite', $tenant);
        /** @var User $user */
        $user = $request->user();

        $invitation = $invitations->invite($tenant, $user, $request->string('email')->toString(), Role::from($request->string('role')->toString()));

        return (new InvitationResource($invitation->load('invitedBy')))->response()->setStatusCode(201);
    }

    public function invitations(): AnonymousResourceCollection
    {
        $tenant = $this->tenant();
        $this->authorize('invite', $tenant);

        return InvitationResource::collection($tenant->invitations()->with('invitedBy')->whereNull('accepted_at')->latest()->get());
    }

    /** Accept is deliberately outside tenant context: the user is not a member yet. */
    public function accept(Request $request, string $token, InvitationService $invitations): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $membership = $invitations->accept($token, $user);

        return response()->json(['tenant' => new TenantResource($membership->tenant)], 201);
    }

    public function update(UpdateMemberRequest $request, Membership $membership): MemberResource
    {
        $tenant = $this->tenant();
        $this->authorize('updateMember', [$tenant, $membership]);

        $membership->update(['role' => Role::from($request->string('role')->toString())]);

        return new MemberResource($membership->load('user'));
    }

    public function destroy(Membership $membership): Response
    {
        $tenant = $this->tenant();
        $this->authorize('removeMember', [$tenant, $membership]);

        $membership->delete();

        // If the removed user had this tenant as default, clear it.
        User::query()->whereKey($membership->user_id)->where('current_tenant_id', $tenant->id)->update(['current_tenant_id' => null]);

        return response()->noContent();
    }

    private function tenant(): Tenant
    {
        /** @var Tenant */
        return $this->context->get();
    }
}
