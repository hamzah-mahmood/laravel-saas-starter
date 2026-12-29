<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Events\MemberInvited;
use App\Listeners\SendInvitationEmail;
use App\Mail\InvitationMail;
use App\Models\Invitation;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;

it('lets an admin invite a member and queues the email', function (): void {
    Mail::fake();
    [$admin, $tenant] = $this->actingAsMember(Role::Admin);

    $this->postJson('/api/v1/invitations', ['email' => 'New.Person@Example.com', 'role' => 'member'], $this->tenantHeaders($tenant))
        ->assertCreated()
        ->assertJsonPath('data.email', 'new.person@example.com')
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonMissingPath('data.token');

    Mail::assertSent(InvitationMail::class, fn (InvitationMail $mail) => $mail->hasTo('new.person@example.com'));
});

it('dispatches the invitation email through a queued listener', function (): void {
    Event::fake([MemberInvited::class]);
    [$admin, $tenant] = $this->actingAsMember(Role::Admin);

    $this->postJson('/api/v1/invitations', ['email' => 'a@example.com', 'role' => 'member'], $this->tenantHeaders($tenant))->assertCreated();

    Event::assertDispatched(MemberInvited::class);
    Event::assertListening(MemberInvited::class, SendInvitationEmail::class);
});

it('forbids members from inviting and admins from granting owner', function (): void {
    Mail::fake();
    [$member, $tenant] = $this->actingAsMember(Role::Member);
    $this->postJson('/api/v1/invitations', ['email' => 'x@example.com', 'role' => 'member'], $this->tenantHeaders($tenant))->assertForbidden();

    [$admin, $tenant2] = $this->actingAsMember(Role::Admin);
    $this->postJson('/api/v1/invitations', ['email' => 'x@example.com', 'role' => 'owner'], $this->tenantHeaders($tenant2))->assertForbidden();
});

it('accepts an invitation only with the matching email and only once', function (): void {
    Mail::fake();
    $tenant = Tenant::factory()->create();
    $inviter = User::factory()->create();
    $tenant->addMember($inviter, Role::Owner);
    $invitation = Invitation::factory()->create(['tenant_id' => $tenant->id, 'invited_by_id' => $inviter->id, 'email' => 'invitee@example.com', 'role' => Role::Admin]);
    $token = $invitation->token;

    $stranger = User::factory()->create(['email' => 'stranger@example.com']);
    Sanctum::actingAs($stranger);
    $this->postJson("/api/v1/invitations/{$token}/accept")->assertForbidden();

    $invitee = User::factory()->create(['email' => 'invitee@example.com']);
    Sanctum::actingAs($invitee);
    $this->postJson("/api/v1/invitations/{$token}/accept")->assertCreated()->assertJsonPath('tenant.role', 'admin');

    expect($invitee->fresh()->roleIn($tenant))->toBe(Role::Admin)
        ->and($invitee->fresh()->current_tenant_id)->toBe($tenant->id);

    $this->postJson("/api/v1/invitations/{$token}/accept")->assertStatus(410);
});

it('rejects expired invitations and bogus tokens', function (): void {
    $invitation = Invitation::factory()->expired()->create(['email' => 'late@example.com']);
    Sanctum::actingAs(User::factory()->create(['email' => 'late@example.com']));

    $this->postJson("/api/v1/invitations/{$invitation->token}/accept")->assertStatus(410);
    $this->postJson('/api/v1/invitations/not-a-token/accept')->assertStatus(410);
});

it('refuses to invite an existing member', function (): void {
    Mail::fake();
    [$owner, $tenant] = $this->actingAsMember(Role::Owner);
    $existing = User::factory()->create();
    $tenant->addMember($existing, Role::Member);

    $this->postJson('/api/v1/invitations', ['email' => $existing->email, 'role' => 'member'], $this->tenantHeaders($tenant))->assertStatus(409);
});

it('manages member roles with owner protection', function (): void {
    [$owner, $tenant] = $this->actingAsMember(Role::Owner);
    $member = User::factory()->create();
    $membership = $tenant->addMember($member, Role::Member);
    $ownerMembership = $owner->membershipFor($tenant);

    $this->getJson('/api/v1/members', $this->tenantHeaders($tenant))->assertOk()->assertJsonCount(2, 'data');

    $this->patchJson("/api/v1/members/{$membership->id}", ['role' => 'admin'], $this->tenantHeaders($tenant))
        ->assertOk()->assertJsonPath('data.role', 'admin');

    // Owner's role cannot be edited or removed through these endpoints.
    $this->patchJson("/api/v1/members/{$ownerMembership->id}", ['role' => 'member'], $this->tenantHeaders($tenant))->assertForbidden();
    $this->deleteJson("/api/v1/members/{$ownerMembership->id}", [], $this->tenantHeaders($tenant))->assertForbidden();

    $this->deleteJson("/api/v1/members/{$membership->id}", [], $this->tenantHeaders($tenant))->assertNoContent();
    expect($member->fresh()->belongsToTenant($tenant))->toBeFalse();
});

it('lets a member leave but not remove others', function (): void {
    [$member, $tenant] = $this->actingAsMember(Role::Member);
    $peer = User::factory()->create();
    $peerMembership = $tenant->addMember($peer, Role::Member);

    $this->deleteJson("/api/v1/members/{$peerMembership->id}", [], $this->tenantHeaders($tenant))->assertForbidden();
    $this->deleteJson("/api/v1/members/{$member->membershipFor($tenant)->id}", [], $this->tenantHeaders($tenant))->assertNoContent();
});
