<?php

namespace Tests\Feature;

use App\Domain\Draw\Contracts\DrawService;
use App\Domain\Events\EventService;
use App\Domain\Invitations\InvitationService;
use App\Domain\Participants\ParticipantService;
use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\Invitation;
use App\Models\Participant;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SecretSantaTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $driver = config('database.default');
        $settings = config("database.connections.$driver");
        $isolated = empty($settings['url']) && (
            ($driver === 'sqlite' && $settings['database'] === ':memory:')
            || ($driver === 'mysql' && str_starts_with($settings['database'], 'santa_test_')
                && $settings['host'] === '127.0.0.1' && empty($settings['unix_socket']))
        );
        if (! $isolated) {
            throw new \RuntimeException('Tests require SQLite in memory or a dedicated loopback santa_test_* schema.');
        }
    }

    protected function migrateDatabases(): void
    {
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $this->assertDatabaseCount('events', 0);
        $this->assertDatabaseCount('users', 0);
    }

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    private function event(EventStatus $status = EventStatus::Configuration): Event
    {
        $event = app(EventService::class)->create(['name' => 'English Class']);
        $event->status = $status;
        $event->save();

        return $event;
    }

    private function participant(Event $event, string $name = 'Student'): Participant
    {
        return app(ParticipantService::class)->add($event, ['name' => $name]);
    }

    private function enter(Participant $participant): Invitation
    {
        $code = app(InvitationService::class)->issue($participant);
        $this->post('/join', ['code' => $code])->assertRedirect(route('join.name'));
        $this->post('/join/name', ['name' => $participant->name])->assertRedirect(route('secret.show'));

        $invitation = $participant->invitations()->latest('id')->firstOrFail();
        $this->assertAuthenticatedAs($participant, 'participant');
        $this->assertSame($invitation->id, session('invitation_id'));
        $this->assertTrue(auth('participant')->user()->isRegistered());
        $this->assertTrue($invitation->isActive());
        $this->assertSame($invitation->participant_id, auth('participant')->user()->id);

        return $invitation;
    }

    private function register(Participant $participant): Invitation
    {
        $service = app(InvitationService::class);

        return $service->registerName($service->findForCode($service->issue($participant)), $participant->name);
    }

    private function draw(Event $event): void
    {
        app(EventService::class)->closeRegistration($event);
        app(DrawService::class)->draw($event);
    }

    public function test_seed_creates_exactly_eight_editable_students_and_is_idempotent(): void
    {
        $this->seed();
        $this->seed();
        $this->assertDatabaseCount('events', 1);
        $this->assertDatabaseCount('participants', 8);
        $this->assertDatabaseCount('gift_lists', 8);
        $this->assertDatabaseCount('users', 0);
        $this->assertSame(EventStatus::Configuration, Event::first()->status);
    }

    public function test_admin_pages_require_an_authenticated_administrator(): void
    {
        $event = $this->event();
        $this->get('/admin/events')->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get('/admin/events')->assertForbidden();
        $this->post(route('admin.participants.store', $event), ['name' => 'Intruder'])->assertForbidden();
        $this->actingAs($this->admin())->get('/admin/events')->assertOk();
        $this->get(route('admin.events.show', $event))->assertOk();
    }

    public function test_admin_authentication_and_logout(): void
    {
        $admin = $this->admin();
        $this->post('/admin/login', ['email' => $admin->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->post('/admin/login', ['email' => $admin->email, 'password' => 'password'])->assertRedirect(route('admin.events.index'));
        $this->assertAuthenticatedAs($admin, 'web');
        $this->post('/admin/logout')->assertRedirect('/');
        $this->assertGuest('web');
    }

    public function test_non_admin_cannot_login_to_teacher_panel(): void
    {
        $user = User::factory()->create();
        $this->post('/admin/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest('web');
    }

    public function test_admin_creation_command_hashes_password_and_sets_role(): void
    {
        $this->artisan('santa:admin', ['email' => 'teacher@example.test'])
            ->expectsQuestion('Administrator name', 'Teacher')
            ->expectsQuestion('Password (at least 12 characters, mixed case and a number)', 'SecurePassword123!')
            ->expectsQuestion('Confirm password', 'SecurePassword123!')
            ->assertSuccessful();
        $admin = User::first();
        $this->assertTrue($admin->is_admin);
        $this->assertTrue(Hash::check('SecurePassword123!', $admin->password));
    }

    public function test_admin_can_create_and_update_event_but_cannot_mass_assign_state(): void
    {
        $this->actingAs($this->admin())->post('/admin/events', ['name' => 'Winter Class', 'status' => 'finished'])->assertRedirect();
        $event = Event::first();
        $this->assertSame(EventStatus::Configuration, $event->status);
        $this->patch(route('admin.events.update', $event), ['name' => 'Christmas Class', 'exchange_date' => '2026-12-18'])->assertRedirect();
        $this->assertSame('Christmas Class', $event->fresh()->name);
    }

    public function test_participants_can_grow_beyond_eight_and_are_paginated(): void
    {
        $event = $this->event();
        $this->actingAs($this->admin());
        for ($i = 1; $i <= 25; $i++) {
            $this->post(route('admin.participants.store', $event), ['name' => 'Classmate '.$i, 'email' => 'student'.$i.'@example.test'])->assertSessionHasNoErrors();
        }
        $this->assertDatabaseCount('participants', 25);
        $this->get(route('admin.events.show', $event).'?page=2')->assertOk()->assertSee('Classmate 25');
    }

    public function test_participants_are_editable_before_closure_and_email_is_normalized(): void
    {
        $event = $this->event();
        $participant = $this->participant($event);
        $this->actingAs($this->admin())->patch(route('admin.participants.update', [$event, $participant]), ['name' => 'Alice', 'email' => 'ALICE@example.test'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('participants', ['name' => 'Alice', 'email' => 'alice@example.test']);
        $other = $this->participant($event);
        $this->patch(route('admin.participants.update', [$event, $other]), ['name' => 'Duplicate', 'email' => 'Alice@example.test'])->assertSessionHasErrors('email');
    }

    public function test_event_state_transitions_and_closed_registration_block_mutations(): void
    {
        $event = $this->event();
        $a = $this->participant($event, 'Alice');
        $b = $this->participant($event, 'Bob');
        $this->actingAs($this->admin());
        $this->post(route('admin.events.close', $event))->assertSessionHasErrors('event');
        $this->post(route('admin.events.open', $event))->assertSessionHasNoErrors();
        $this->post(route('admin.events.open', $event))->assertSessionHasErrors('event');
        $this->register($a);
        $this->register($b);
        $this->post(route('admin.events.close', $event))->assertSessionHasNoErrors();
        $this->assertSame(EventStatus::Drawing, $event->fresh()->status);
        $this->assertNotNull($event->fresh()->registration_closed_at);
        $this->post(route('admin.participants.store', $event), ['name' => 'Late student', 'email' => 'late@example.test'])->assertSessionHasErrors('event');
        $this->patch(route('admin.participants.update', [$event, $a]), ['name' => 'Changed', 'email' => 'alice@example.test'])->assertSessionHasErrors('event');
        $this->patch(route('admin.events.update', $event), ['name' => 'Changed', 'email' => 'alice@example.test'])->assertSessionHasErrors('event');
        $this->post(route('admin.events.open', $event))->assertSessionHasErrors('event');
        $this->assertDatabaseCount('participants', 2);
        $this->assertDatabaseCount('assignments', 0);
    }

    public function test_registration_cannot_close_with_fewer_than_two_people(): void
    {
        $event = $this->event(EventStatus::Registration);
        $this->participant($event);
        $this->actingAs($this->admin())->post(route('admin.events.close', $event))->assertSessionHasErrors('event');
        $this->assertSame(EventStatus::Registration, $event->fresh()->status);
    }

    public function test_service_reloads_state_instead_of_trusting_stale_event(): void
    {
        $stale = $this->event();
        Event::whereKey($stale->id)->update(['status' => 'drawing']);
        $this->expectException(ValidationException::class);
        app(ParticipantService::class)->add($stale, ['name' => 'Late']);
    }

    public function test_finished_event_rejects_new_participants(): void
    {
        $event = $this->event(EventStatus::Finished);
        $this->actingAs($this->admin())->post(route('admin.participants.store', $event), ['name' => 'Late', 'email' => 'late@example.test'])->assertSessionHasErrors('event');
    }

    public function test_nested_binding_prevents_cross_event_edits_or_invitations(): void
    {
        $event = $this->event();
        $other = $this->participant($this->event());
        $this->actingAs($this->admin())->patch(route('admin.participants.update', [$event, $other]), ['name' => 'Intruder'])->assertNotFound();
        $this->post(route('admin.invitations.issue', [$event, $other]))->assertNotFound();
    }

    public function test_codes_are_hashed_hidden_and_replaced(): void
    {
        $event = $this->event(EventStatus::Registration);
        $participant = $this->participant($event);
        $first = app(InvitationService::class)->issue($participant);
        $this->assertMatchesRegularExpression('/\A[0-9]{8}\z/', $first);
        $invitation = Invitation::first();
        $this->assertSame(hash('sha256', $first), $invitation->code_hash);
        $this->assertArrayNotHasKey('code_hash', $invitation->toArray());
        $second = app(InvitationService::class)->issue($participant);
        $this->assertNotSame($first, $second);
        $this->post('/join', ['code' => $first])->assertSessionHasErrors('code');
        $this->post('/join', ['code' => $second])->assertRedirect(route('join.name'));
    }

    private function lastDeliveredCode(string $email): string
    {
        $message = Mail::mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        $this->assertSame([$email], array_map(fn ($address) => $address->getAddress(), $message->getTo()));
        $this->assertSame(1, preg_match('/es: ([0-9]{8})/', $message->getTextBody(), $matches));

        return $matches[1];
    }

    public function test_replacement_code_is_delivered_privately_and_invalidates_the_old_code(): void
    {
        $event = $this->event(EventStatus::Registration);
        $entry = app(InvitationService::class)->registerByOrganizer($event, ['name' => 'Alice', 'email' => 'alice@example.test']);
        $participant = $event->participants()->firstOrFail();

        $this->actingAs($this->admin())->post(route('admin.invitations.issue', [$event, $participant]))
            ->assertSessionMissing('issued_invitations')->assertSessionHasNoErrors();

        $code = $this->lastDeliveredCode('alice@example.test');
        $this->assertNull(app(InvitationService::class)->findForCode($entry['code']));
        $this->assertSame($participant->id, app(InvitationService::class)->findForCode($code)->participant_id);
        $this->get(route('admin.events.show', $event))->assertDontSee($code);
    }

    public function test_keyed_invitation_digest_is_used_for_lookup_without_storing_the_short_code(): void
    {
        $pepper = str_repeat('a', 64);
        config(['santa.invitation_pepper' => $pepper]);
        $participant = $this->participant($this->event(EventStatus::Registration));
        $service = app(InvitationService::class);
        $code = $service->issue($participant);
        $stored = Invitation::firstOrFail();

        $this->assertSame(hash_hmac('sha256', hash('sha256', $code), $pepper), $stored->code_hash);
        $this->assertSame($stored->id, $service->findForCode($code)?->id);
        config(['santa.invitation_pepper' => str_repeat('b', 64)]);
        $this->assertNull($service->findForCode($code));
    }

    public function test_expired_unknown_and_configuration_codes_are_rejected_without_flashing_secret(): void
    {
        $participant = $this->participant($this->event());
        $code = app(InvitationService::class)->issue($participant);
        $this->post('/join', ['code' => $code])->assertSessionHasErrors('code')->assertSessionMissing('_old_input.code');
        $participant->event->update(['name' => 'Still configured']);
        $event = $participant->event;
        $event->status = EventStatus::Registration;
        $event->save();
        Invitation::query()->update(['expires_at' => now()->subMinute()]);
        $this->post('/join', ['code' => $code])->assertSessionHasErrors('code');
        $this->post('/join', ['code' => str_repeat('a', 64)])->assertSessionHasErrors('code');
        $this->assertGuest('participant');
    }

    public function test_rotating_code_revokes_existing_participant_session(): void
    {
        $participant = $this->participant($this->event(EventStatus::Registration));
        $this->enter($participant);
        $this->get('/my-secret')->assertOk();
        app(InvitationService::class)->issue($participant);
        $this->get('/my-wishlist')->assertRedirect(route('join'));
        $this->assertGuest('participant');
    }

    public function test_session_expires_with_invitation(): void
    {
        $participant = $this->participant($this->event(EventStatus::Registration));
        $invitation = $this->enter($participant);
        $invitation->expires_at = now()->subMinute();
        $invitation->save();
        $this->get('/my-wishlist')->assertRedirect(route('join'));
    }

    public function test_participant_can_manage_only_own_wishlist_and_not_admin_panel(): void
    {
        $event = $this->event(EventStatus::Registration);
        $alice = $this->participant($event, 'Alice');
        $bob = $this->participant($event, 'Bob');
        $this->enter($alice);
        $this->register($bob);
        $this->draw($event);
        $this->get('/christmas-tree')->assertRedirect(route('secret.show'));
        $this->post('/my-secret/reveal')->assertRedirect(route('secret.show'));
        $this->get('/christmas-tree')->assertOk();
        $this->get('/admin/events')->assertRedirect(route('login'));
        $this->put('/christmas-tree/wishlist', ['wishes' => ['Tea', null, null, null, null], 'participant_id' => $bob->id, 'gift_list_id' => $bob->giftList->id])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('gift_items', ['title' => 'Tea', 'gift_list_id' => $alice->giftList->id]);
        $this->assertDatabaseMissing('gift_items', ['gift_list_id' => $bob->giftList->id]);
        $this->put('/christmas-tree/hook', ['hook' => 2])->assertSessionHasErrors('hook');
        $this->put('/christmas-tree/hook', ['hook' => 9, 'participant_id' => $bob->id])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('gift_lists', ['participant_id' => $alice->id, 'ornament_hook' => 9]);
        $this->assertDatabaseHas('gift_lists', ['participant_id' => $bob->id, 'ornament_hook' => null]);
    }

    public function test_wishlist_validates_lengths_and_escapes_content(): void
    {
        $event = $this->event(EventStatus::Registration);
        $participant = $this->participant($event, 'Alice');
        $this->enter($participant);
        $this->register($this->participant($event, 'Bob'));
        $this->draw($event);
        $this->post('/my-secret/reveal')->assertRedirect(route('secret.show'));
        $this->put('/christmas-tree/wishlist', ['wishes' => [str_repeat('x', 151), null, null, null, null]])->assertSessionHasErrors('wishes.0');
        $this->put('/christmas-tree/wishlist', ['wishes' => ['<script>alert(1)</script>', null, null, null, null]])->assertSessionHasNoErrors();
        $this->get('/christmas-tree')->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_finished_wishlist_is_locked_until_revelation(): void
    {
        $event = $this->event(EventStatus::Registration);
        $participant = $this->participant($event, 'Alice');
        $this->enter($participant);
        $this->register($this->participant($event, 'Bob'));
        $this->draw($event);
        $wishes = ['wishes' => ['Tea', null, null, null, null]];
        $this->put('/christmas-tree/wishlist', $wishes)->assertRedirect(route('secret.show'));
        $this->assertDatabaseCount('gift_items', 0);
        $this->post('/my-secret/reveal')->assertRedirect(route('secret.show'));
        $this->put('/christmas-tree/wishlist', $wishes)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('gift_items', 1);
    }

    public function test_login_and_invitation_endpoints_are_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/admin/login', ['email' => 'none@example.test', 'password' => 'bad'])->assertStatus(302);
        }
        $this->post('/admin/login', ['email' => 'none@example.test', 'password' => 'bad'])->assertTooManyRequests();
        for ($i = 0; $i < 10; $i++) {
            $this->post('/join', ['code' => str_repeat('0', 64)])->assertStatus(302);
        }
        $this->post('/join', ['code' => str_repeat('0', 64)])->assertTooManyRequests();
    }

    public function test_public_responses_have_security_headers_and_no_participant_data(): void
    {
        $this->participant($this->event(), 'Confidential Student');
        $response = $this->get('/')->assertOk()->assertDontSee('Confidential Student');
        $response->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'DENY');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString("frame-ancestors 'none'", $response->headers->get('Content-Security-Policy'));
    }

    public function test_draw_requires_closed_registration_and_never_regenerates_a_result(): void
    {
        $event = $this->event(EventStatus::Registration);
        $participants = collect(range(1, 10))->map(fn (int $number) => $this->participant($event, 'Student '.$number));
        $this->actingAs($this->admin())->post(route('admin.events.draw', $event))->assertSessionHasErrors('event');
        $this->assertDatabaseCount('assignments', 0);
        $participants->each(fn (Participant $participant) => $this->register($participant));
        app(EventService::class)->closeRegistration($event);
        $this->post(route('admin.events.draw', $event))->assertSessionHasNoErrors();

        $pairs = DB::table('assignments')->orderBy('giver_id')->get();
        $this->assertCount(10, $pairs);
        $this->assertEqualsCanonicalizing($participants->pluck('id')->all(), $pairs->pluck('receiver_id')->all());
        $this->assertEqualsCanonicalizing($participants->pluck('id')->all(), $pairs->pluck('giver_id')->all());
        $this->assertTrue($pairs->every(fn ($pair) => $pair->giver_id !== $pair->receiver_id && $pair->revealed_at === null));
        $this->post(route('admin.events.draw', $event))->assertSessionHasErrors('event');
        $this->assertEquals($pairs, DB::table('assignments')->orderBy('giver_id')->get());
    }

    public function test_reveal_is_authenticated_and_persists_only_the_current_participants_result(): void
    {
        $event = $this->event(EventStatus::Registration);
        $alice = $this->participant($event, 'Alice');
        $bob = $this->participant($event, 'Bob');
        $this->postJson('/my-secret/reveal')->assertRedirect(route('join'));
        $this->enter($alice);
        $this->register($bob);
        $this->draw($event);
        $this->get('/my-secret')->assertDontSee('Bob');
        $this->postJson('/my-secret/reveal', ['participant_id' => $bob->id, 'receiver_id' => $alice->id])
            ->assertOk()->assertExactJson(['name' => 'Bob']);
        $this->postJson('/my-secret/reveal')->assertUnprocessable();
        $this->assertDatabaseHas('assignments', ['giver_id' => $bob->id, 'revealed_at' => null]);
        $this->get('/my-secret')->assertSee('Bob');
    }

    public function test_database_rejects_self_assignment(): void
    {
        $event = $this->event();
        $a = $this->participant($event);
        $this->expectException(QueryException::class);
        DB::table('assignments')->insert(['event_id' => $event->id, 'giver_id' => $a->id, 'receiver_id' => $a->id]);
    }

    public function test_post_without_csrf_token_is_rejected_outside_testing_bypass(): void
    {
        $this->app->detectEnvironment(fn () => 'local');
        $this->post('/join', ['code' => str_repeat('a', 64)])->assertStatus(419);
    }

    public function test_invalid_participant_input_does_not_write_data(): void
    {
        $event = $this->event();
        $participant = $this->participant($event);
        $this->actingAs($this->admin())->patch(route('admin.participants.update', [$event, $participant]), ['name' => '', 'email' => 'not-an-email'])->assertSessionHasErrors(['name', 'email']);
        $this->assertDatabaseHas('participants', ['id' => $participant->id, 'email' => null]);
    }

    public function test_seed_does_not_add_people_after_registration_is_closed(): void
    {
        $this->seed();
        $event = Event::first();
        $event->status = EventStatus::Drawing;
        $event->save();
        $this->seed();
        $this->assertDatabaseCount('participants', 8);
        $this->assertSame(EventStatus::Drawing, $event->fresh()->status);
    }

    public function test_database_rejects_cross_event_assignment(): void
    {
        $event = $this->event();
        $a = $this->participant($event);
        $b = $this->participant($this->event());
        $this->expectException(QueryException::class);
        DB::table('assignments')->insert(['event_id' => $event->id, 'giver_id' => $a->id, 'receiver_id' => $b->id]);
    }

    public function test_database_rejects_duplicate_giver(): void
    {
        $event = $this->event(EventStatus::Registration);
        $a = $this->participant($event, 'Alice');
        $b = $this->participant($event, 'Bob');
        $c = $this->participant($event, 'Carol');
        foreach ([$a, $b, $c] as $participant) {
            $this->register($participant);
        }
        app(EventService::class)->closeRegistration($event);
        DB::table('assignments')->insert(['event_id' => $event->id, 'giver_id' => $a->id, 'receiver_id' => $b->id]);
        $this->expectException(QueryException::class);
        DB::table('assignments')->insert(['event_id' => $event->id, 'giver_id' => $a->id, 'receiver_id' => $c->id]);
    }

    public function test_database_rejects_duplicate_receiver(): void
    {
        $event = $this->event(EventStatus::Registration);
        $a = $this->participant($event, 'Alice');
        $b = $this->participant($event, 'Bob');
        $c = $this->participant($event, 'Carol');
        foreach ([$a, $b, $c] as $participant) {
            $this->register($participant);
        }
        app(EventService::class)->closeRegistration($event);
        DB::table('assignments')->insert(['event_id' => $event->id, 'giver_id' => $a->id, 'receiver_id' => $b->id]);
        $this->expectException(QueryException::class);
        DB::table('assignments')->insert(['event_id' => $event->id, 'giver_id' => $c->id, 'receiver_id' => $b->id]);
    }

    public function test_admin_deletion_removes_pending_participant_invitation_and_wishlist(): void
    {
        $event = $this->event();
        $participant = $this->participant($event, 'Alice');
        $other = $this->participant($event, 'Bob');
        $code = app(InvitationService::class)->issue($participant);
        $list = $participant->giftList;
        $list->items()->create(['title' => 'A book']);
        $this->actingAs($this->admin())->get(route('admin.events.show', $event))
            ->assertOk()->assertSee(route('admin.participants.destroy', [$event, $participant]), false);

        $this->delete(route('admin.participants.destroy', [$event, $participant]))
            ->assertRedirect(route('admin.events.show', $event))->assertSessionHasNoErrors()->assertSessionHas('status');

        $this->assertModelMissing($participant);
        $this->assertModelExists($other);
        $this->assertDatabaseMissing('invitations', ['participant_id' => $participant->id]);
        $this->assertDatabaseMissing('gift_lists', ['id' => $list->id]);
        $this->assertDatabaseMissing('gift_items', ['gift_list_id' => $list->id]);
        $this->assertNull(app(InvitationService::class)->findForCode($code));
        $this->assertSame(1, $event->participants()->count());
    }

    public function test_admin_deletion_of_registered_participant_invalidates_existing_access(): void
    {
        $event = $this->event(EventStatus::Registration);
        $participant = $this->participant($event, 'Alice');
        $this->enter($participant);
        $invitationId = session('invitation_id');

        $this->actingAs($this->admin(), 'web')->delete(route('admin.participants.destroy', [$event, $participant]))
            ->assertRedirect(route('admin.events.show', $event))->assertSessionHasNoErrors();

        $this->assertModelMissing($participant);
        $this->assertDatabaseMissing('invitations', ['id' => $invitationId]);
        $this->get('/my-secret')->assertRedirect(route('join'));
        $this->assertGuest('participant');
    }

    public function test_participant_deletion_requires_an_authenticated_administrator(): void
    {
        $event = $this->event();
        $participant = $this->participant($event);
        $url = route('admin.participants.destroy', [$event, $participant]);

        $this->delete($url)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->delete($url)->assertForbidden();

        $this->assertModelExists($participant);
    }

    public function test_participant_deletion_rejects_a_different_parent_event_with_404(): void
    {
        $event = $this->event();
        $otherEvent = $this->event();
        $participant = $this->participant($event);

        $this->actingAs($this->admin())->delete(route('admin.participants.destroy', [$otherEvent, $participant]))->assertNotFound();

        $this->assertModelExists($participant);
    }

    public function test_participant_deletion_rechecks_closed_registration_and_disables_the_form(): void
    {
        $event = $this->event(EventStatus::Registration);
        $alice = $this->participant($event, 'Alice');
        $bob = $this->participant($event, 'Bob');
        $this->register($alice);
        $this->register($bob);
        $alice->load('event');
        app(EventService::class)->closeRegistration($event);
        try {
            app(ParticipantService::class)->remove($alice);
            $this->fail('A stale event must not allow deleting a closed participant.');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('event', $failure->errors());
        }

        $this->actingAs($this->admin())->delete(route('admin.participants.destroy', [$event, $alice]))->assertSessionHasErrors('event');

        $this->assertModelExists($alice);
        $this->assertSame(2, $event->participants()->count());
        $this->get(route('admin.events.show', $event))->assertOk()
            ->assertSee('Eliminar participante')->assertDontSee('action="'.route('admin.participants.destroy', [$event, $alice]).'"', false);
    }

    public function test_participant_deletion_preserves_every_assignment_after_a_draw(): void
    {
        $event = $this->event(EventStatus::Registration);
        $alice = $this->participant($event, 'Alice');
        $bob = $this->participant($event, 'Bob');
        $this->register($alice);
        $this->register($bob);
        $this->draw($event);
        $pairs = DB::table('assignments')->orderBy('id')->get();

        $this->actingAs($this->admin())->delete(route('admin.participants.destroy', [$event, $alice]))->assertSessionHasErrors('event');

        $this->assertModelExists($alice);
        $this->assertModelExists($bob);
        $this->assertEquals($pairs, DB::table('assignments')->orderBy('id')->get());
    }

    public function test_participant_deletion_without_csrf_is_rejected_with_419(): void
    {
        $event = $this->event();
        $participant = $this->participant($event);
        $this->actingAs($this->admin());
        $this->app->detectEnvironment(fn () => 'local');

        $this->delete(route('admin.participants.destroy', [$event, $participant]))->assertStatus(419);

        $this->assertModelExists($participant);
    }

    public function test_organizer_registers_a_named_participant_and_issues_a_private_code_atomically(): void
    {
        $event = $this->event(EventStatus::Registration);
        $this->actingAs($this->admin())->post(route('admin.participants.store', $event), ['name' => '  Ana   María  ', 'email' => 'ana@example.test'])
            ->assertRedirect(route('admin.events.show', $event))->assertSessionHasNoErrors();
        $code = $this->lastDeliveredCode('ana@example.test');
        $this->get(route('admin.events.show', $event))->assertDontSee($code);
        $participant = $event->participants()->firstOrFail();
        $this->assertSame('Ana María', $participant->name);
        $this->assertTrue($participant->isRegistered());
        $this->assertMatchesRegularExpression('/\A[0-9]{8}\z/', $code);
        $this->assertDatabaseCount('gift_lists', 1);
        $this->assertDatabaseCount('invitations', 1);
        $this->assertNotSame($code, Invitation::firstOrFail()->code_hash);

        $this->post('/join', ['participant_id' => $participant->id, 'code' => $code])->assertRedirect(route('secret.show'))->assertSessionMissing('pending_invitation');

        $this->assertAuthenticatedAs($participant, 'participant');
        $this->assertNotNull(Invitation::firstOrFail()->accepted_at);
    }

    public function test_organizer_cannot_duplicate_a_name_by_changing_spaces_or_case(): void
    {
        $event = $this->event();
        $this->actingAs($this->admin());
        $this->post(route('admin.participants.store', $event), ['name' => 'Ana María', 'email' => 'ana@example.test'])->assertSessionHasNoErrors();

        $this->post(route('admin.participants.store', $event), ['name' => ' anaMARÍA ', 'email' => 'duplicate@example.test'])->assertSessionHasErrors('name');

        $this->assertDatabaseCount('participants', 1);
        $this->assertDatabaseCount('invitations', 1);
        $this->assertDatabaseCount('gift_lists', 1);
    }

    public function test_home_lists_names_and_each_name_opens_its_own_code_form_without_private_details(): void
    {
        $event = $this->event(EventStatus::Registration);
        $entry = app(InvitationService::class)->registerByOrganizer($event, ['name' => 'Alice', 'email' => 'private@example.test']);
        $this->participant($event, 'Unnamed placeholder');

        $this->get('/')->assertOk()->assertSee('Alice')->assertSee(route('join', ['participant' => $entry['participant_id']]), false)
            ->assertDontSee('Unnamed placeholder')->assertDontSee('private@example.test')->assertDontSee($entry['code']);
        $this->get(route('join', ['participant' => $entry['participant_id']]))->assertOk()
            ->assertSee('Alice')->assertSee('name="participant_id"', false)->assertSee('name="code"', false)->assertDontSee($entry['code']);
        $this->get(route('join', ['participant' => 'invalid']))->assertNotFound();
    }

    public function test_a_valid_code_for_another_selected_name_does_not_authenticate(): void
    {
        $event = $this->event(EventStatus::Registration);
        $service = app(InvitationService::class);
        $alice = $service->registerByOrganizer($event, ['name' => 'Alice']);
        $bob = $service->registerByOrganizer($event, ['name' => 'Bob']);

        $this->post('/join', ['participant_id' => $alice['participant_id'], 'code' => $bob['code']])
            ->assertSessionHasErrors('code')->assertSessionMissing('_old_input.code');

        $this->assertGuest('participant');
        $this->assertSame(0, Invitation::whereNotNull('accepted_at')->count());
        $this->post('/join', ['participant_id' => ['bad'], 'code' => $alice['code']])->assertSessionHasErrors('code');
        $this->assertGuest('participant');
    }

    public function test_organizer_can_complete_an_existing_unnamed_slot_and_replace_its_old_code(): void
    {
        $event = $this->event(EventStatus::Registration);
        $participant = $this->participant($event);
        $oldCode = app(InvitationService::class)->issue($participant);

        $this->actingAs($this->admin())->patch(route('admin.participants.update', [$event, $participant]), ['name' => 'Alice', 'email' => 'alice@example.test'])
            ->assertSessionHasNoErrors()->assertSessionMissing('issued_invitations');

        $this->assertTrue($participant->fresh()->isRegistered());
        $this->assertNull(app(InvitationService::class)->findForCode($oldCode));
        $this->post('/join', ['participant_id' => $participant->id, 'code' => $this->lastDeliveredCode('alice@example.test')])->assertRedirect(route('secret.show'));
        $this->assertDatabaseCount('participants', 1);
    }

    public function test_admin_panel_has_direct_registration_and_no_invitation_batch_option(): void
    {
        $event = $this->event();

        $this->actingAs($this->admin())->get(route('admin.events.show', $event))->assertOk()
            ->assertSee('Agregar participante y enviar código')->assertSee('Nombre completo')
            ->assertDontSee('Generar las 8 invitaciones iniciales')->assertDontSee('>Invitaciones<', false);
        $this->post('/admin/events/'.$event->id.'/invitations/initial')->assertNotFound();
        $this->post(route('admin.participants.store', $event), [])->assertSessionHasErrors('name');

        $this->assertDatabaseCount('participants', 0);
        $this->assertDatabaseCount('invitations', 0);
    }

    public function test_participant_name_edit_preserves_the_code_and_email_change_sends_a_replacement(): void
    {
        $event = $this->event(EventStatus::Registration);
        $entry = app(InvitationService::class)->registerByOrganizer($event, ['name' => 'Alice', 'email' => 'alice@example.test']);
        $participant = $event->participants()->firstOrFail();
        $url = route('admin.participants.update', [$event, $participant]);

        $this->actingAs($this->admin())->patch($url, ['name' => 'Alicia', 'email' => 'alice@example.test'])->assertSessionHasNoErrors();
        $this->assertSame('Alicia', $participant->fresh()->name);
        $this->assertNotNull(app(InvitationService::class)->findForCode($entry['code']));
        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());

        $this->patch($url, ['name' => 'Alicia', 'email' => 'alicia@example.test'])->assertSessionHasNoErrors();

        $newCode = $this->lastDeliveredCode('alicia@example.test');
        $this->assertNull(app(InvitationService::class)->findForCode($entry['code']));
        $this->assertSame($participant->id, app(InvitationService::class)->findForCode($newCode)->participant_id);
        $this->assertDatabaseCount('participants', 1);
    }

    public function test_registration_with_unconfigured_mail_saves_participant_without_logging_or_flashing_the_code(): void
    {
        config(['mail.default' => 'log']);
        Mail::shouldReceive('mailer')->never();
        $event = $this->event();

        $this->actingAs($this->admin())->post(route('admin.participants.store', $event), ['name' => 'Alice', 'email' => 'alice@example.test'])
            ->assertSessionMissing('issued_invitations')
            ->assertSessionHas('status', fn ($status) => str_contains($status, 'No se pudo enviar'));

        $this->assertDatabaseHas('participants', ['email' => 'alice@example.test']);
        $this->assertDatabaseCount('invitations', 1);
    }

    public function test_admin_can_delete_an_undrawn_event_and_its_participants(): void
    {
        $event = $this->event();
        $other = $this->event();
        $participant = $this->participant($event);
        app(InvitationService::class)->issue($participant);
        $url = route('admin.events.destroy', $event);

        $this->actingAs(User::factory()->create())->delete($url)->assertForbidden();
        $this->assertModelExists($event);
        $this->actingAs($this->admin())->delete($url)->assertRedirect(route('admin.events.index'))->assertSessionHasNoErrors();

        $this->assertModelMissing($event);
        $this->assertModelMissing($participant);
        $this->assertModelExists($other);
        $this->assertDatabaseCount('invitations', 0);
        $this->assertDatabaseCount('gift_lists', 0);
    }

    public function test_admin_cannot_delete_an_event_with_a_completed_draw(): void
    {
        $event = $this->event(EventStatus::Registration);
        $this->register($this->participant($event, 'Alice'));
        $this->register($this->participant($event, 'Bob'));
        $this->draw($event);

        $this->actingAs($this->admin())->delete(route('admin.events.destroy', $event))->assertSessionHasErrors('event');

        $this->assertModelExists($event);
        $this->assertDatabaseCount('participants', 2);
        $this->assertDatabaseCount('assignments', 2);
    }
}
