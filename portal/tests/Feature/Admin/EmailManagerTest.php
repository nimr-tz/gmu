<?php

namespace Tests\Feature\Admin;

use App\Mail\OfficeMessage;
use App\Models\EmailContact;
use App\Models\EmailList;
use App\Models\EmailMessage;
use App\Models\Role;
use App\Models\User;
use App\Services\Email\AddressBook;
use App\Services\Email\Outbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/** The email manager: the address book, who a message goes to, sending it, and what became of it. */
class EmailManagerTest extends TestCase
{
    use RefreshDatabase;

    private function person(string $role, array $with = []): User
    {
        $id = Role::firstOrCreate(['name' => $role], ['display_name' => ucfirst($role)])->id;

        return User::factory()->create($with + ['role_id' => $id, 'is_active' => true, 'last_login_at' => now()]);
    }

    private function contact(string $email, array $with = []): EmailContact
    {
        return EmailContact::create($with + ['email' => $email]);
    }

    private function draft(array $audience, array $with = []): EmailMessage
    {
        return EmailMessage::create($with + ['subject' => 'Hello', 'body' => 'Some words.', 'audience' => AddressBook::audience($audience)]);
    }

    public function test_only_the_administrator_and_the_coordinator_open_it(): void
    {
        foreach (['pi', 'planning_officer', 'drcp'] as $role) {
            $this->actingAs($this->person($role))->get(route('admin.emails.index'))->assertForbidden();
        }
        foreach (['admin', 'coordinator'] as $role) {
            $by = $this->person($role);
            foreach (['index', 'people', 'people.create', 'create'] as $page) {
                $this->actingAs($by)->get(route('admin.emails.' . $page))->assertOk();
            }
        }
    }

    public function test_it_reads_addresses_however_they_are_pasted(): void
    {
        $read = app(AddressBook::class)->parse(implode("\n", [
            "Name\tEmail\tCentre",
            "Dr Rose Kitali\tRose.Kitali@nimr.or.tz\tMwanza Centre",
            'juma@nimr.or.tz, Juma Ally, Tanga Centre',
            '"Said, Asha", asha@nimr.or.tz',
            'Neema Mosha <neema@nimr.or.tz>',
            'one@nimr.or.tz; Two Person <two@nimr.or.tz>, three@nimr.or.tz',
            'plain@nimr.or.tz',
            'No address here',
            'broken@nimr',
        ]));

        $this->assertSame(['email' => 'rose.kitali@nimr.or.tz', 'name' => 'Dr Rose Kitali', 'centre' => 'Mwanza Centre'], $read['people']['rose.kitali@nimr.or.tz']);
        $this->assertSame(['email' => 'juma@nimr.or.tz', 'name' => 'Juma Ally', 'centre' => 'Tanga Centre'], $read['people']['juma@nimr.or.tz']);
        $this->assertSame('Said, Asha', $read['people']['asha@nimr.or.tz']['name']);
        $this->assertSame('Neema Mosha', $read['people']['neema@nimr.or.tz']['name']);
        $this->assertSame('Two Person', $read['people']['two@nimr.or.tz']['name']);
        $this->assertArrayHasKey('one@nimr.or.tz', $read['people']);
        $this->assertArrayHasKey('three@nimr.or.tz', $read['people']);
        $this->assertNull($read['people']['plain@nimr.or.tz']['name']);
        $this->assertCount(8, $read['people']);
        $this->assertSame(['No address here', 'broken@nimr'], $read['unread']);
    }

    public function test_adding_people_puts_them_on_a_list_and_hands_back_what_it_could_not_read(): void
    {
        $by = $this->person('admin');
        $this->contact('known@nimr.or.tz', ['name' => 'Known Person']);

        $this->actingAs($by)->post(route('admin.emails.people.store'), [
            'people' => "known@nimr.or.tz\nNew One, new@nimr.or.tz\nrubbish", 'new_list' => 'Mwanza Centre',
        ])->assertRedirect()->assertSessionHas('success', '1 person added, 1 already here. All of them are on "Mwanza Centre".')
            ->assertSessionHasInput('people', 'rubbish');

        $this->assertSame(2, EmailList::firstWhere('name', 'Mwanza Centre')->contacts()->count());
        $this->assertSame('Known Person', EmailContact::firstWhere('email', 'known@nimr.or.tz')->name);

        // A CSV saved by Excel, in its own encoding.
        $file = UploadedFile::fake()->createWithContent('staff.csv', mb_convert_encoding("Name;Email\r\nJosé Mushi;jose@nimr.or.tz\r\n", 'Windows-1252', 'UTF-8'));
        $this->actingAs($by)->post(route('admin.emails.people.store'), ['file' => $file])->assertSessionHasNoErrors();
        $this->assertSame('José Mushi', EmailContact::firstWhere('email', 'jose@nimr.or.tz')->name);

        $this->actingAs($by)->post(route('admin.emails.people.store'), ['people' => 'nothing'])->assertSessionHasErrors('people');
    }

    public function test_an_address_becomes_the_person_who_signs_in_with_it(): void
    {
        $contact = $this->contact('rose@nimr.or.tz', ['name' => 'Rose']);
        $user = $this->person('pi', ['email' => 'Rose@nimr.or.tz', 'name' => 'Dr Rose Kitali']);
        app(AddressBook::class)->sync();

        $this->assertSame($user->id, $contact->fresh()->user_id);
        $this->assertTrue($contact->fresh()->signedIn());
        $this->assertSame('Dr Rose Kitali', $contact->fresh()->displayName());
        $this->assertSame(1, EmailContact::count());

        // Their address changes in NREIMS, and the book follows.
        $user->update(['email' => 'rose.kitali@nimr.or.tz']);
        app(AddressBook::class)->sync();
        $this->assertSame('rose.kitali@nimr.or.tz', $contact->fresh()->email);
        $this->assertSame(1, EmailContact::count());
    }

    public function test_who_a_message_goes_to(): void
    {
        $staff = $this->person('pi', ['email' => 'staff@nimr.or.tz']);
        $this->person('pi', ['email' => 'reviewer@nimr.or.tz', 'is_reviewer' => true]);
        $this->person('pi', ['email' => 'gone@nimr.or.tz', 'is_active' => false]);
        $this->person('pi', ['email' => 'added@nimr.or.tz', 'last_login_at' => null]);
        $outside = $this->contact('outside@nimr.or.tz');
        $this->contact('stopped@nimr.or.tz', ['opted_out_at' => now()]);
        $list = EmailList::create(['name' => 'Some']);
        $list->contacts()->attach($outside);
        $book = app(AddressBook::class);
        $book->sync();
        $to = fn (array $a) => $book->recipients($a)->orderBy('email')->pluck('email')->all();

        $this->assertSame([], $to([]));
        $this->assertSame([], $to(['only_new' => true]));
        $this->assertSame(['added@nimr.or.tz', 'outside@nimr.or.tz', 'reviewer@nimr.or.tz', 'staff@nimr.or.tz'], $to(['everyone' => true]));
        $this->assertSame(['added@nimr.or.tz', 'outside@nimr.or.tz'], $to(['everyone' => true, 'only_new' => true]));
        $this->assertSame(['reviewer@nimr.or.tz'], $to(['roles' => ['reviewer']]));
        $this->assertSame(['added@nimr.or.tz', 'outside@nimr.or.tz', 'reviewer@nimr.or.tz', 'staff@nimr.or.tz'], $to(['roles' => ['pi', 'reviewer'], 'lists' => [$list->id]]));
        $this->assertSame(['staff@nimr.or.tz'], $to(['people' => [EmailContact::firstWhere('user_id', $staff->id)->id]]));
    }

    public function test_sending_gives_each_person_one_copy_and_the_portal_a_twin(): void
    {
        Mail::fake();
        $by = $this->person('admin', ['email' => 'it@nimr.or.tz']);
        $staff = $this->person('pi', ['email' => 'staff@nimr.or.tz']);
        $list = EmailList::create(['name' => 'Some']);
        $list->contacts()->attach($this->contact('outside@nimr.or.tz', ['name' => 'Out Side']));

        $words = ['subject' => 'Come in', 'body' => 'Please sign in.', 'button_label' => 'Open', 'button_url' => 'https://grants.example/x',
            'audience' => ['lists' => [$list->id], 'roles' => ['pi']], 'extra' => "typed@nimr.or.tz\nOut Side <outside@nimr.or.tz>"];

        // The count beside the form is the number that goes.
        $this->actingAs($by)->postJson(route('admin.emails.preview'), $words)->assertOk()->assertJson(['count' => 3, 'unread' => []]);

        // A number that has moved stops it.
        $this->actingAs($by)->post(route('admin.emails.store'), $words + ['do' => 'send', 'expect' => 2])->assertSessionHas('error');
        Mail::assertNothingSent();
        $email = EmailMessage::sole();
        $this->assertTrue($email->isDraft());

        $again = ['extra' => '', 'audience' => $email->audience] + $words;
        $this->actingAs($by)->put(route('admin.emails.update', $email), $again + ['do' => 'send', 'expect' => 3])->assertSessionHas('success', 'On its way to 3 people.');
        $this->artisan('gmu:send-emails');
        $this->artisan('gmu:send-emails');

        Mail::assertSent(OfficeMessage::class, 3);
        foreach (['staff@nimr.or.tz', 'outside@nimr.or.tz', 'typed@nimr.or.tz'] as $address) {
            Mail::assertSent(OfficeMessage::class, fn ($m) => $m->hasTo($address) && count($m->to) === 1);
        }
        $this->assertSame('sent', $email->fresh()->status);
        $this->assertSame(2, $email->recipients()->where('was_new', true)->count());

        $twin = $staff->notifications()->sole();
        $this->assertSame('Come in', $twin->title);
        $this->assertSame('https://grants.example/x', $twin->actionUrl());
        $this->actingAs($staff)->get(route('notifications.index'))->assertOk()->assertSee('Please sign in.');

        // A sent email can no longer be changed, sent again or deleted.
        $this->actingAs($by)->put(route('admin.emails.update', $email), $again + ['do' => 'send', 'expect' => 3])->assertStatus(409);
        $this->actingAs($by)->delete(route('admin.emails.destroy', $email))->assertStatus(409);
        $this->actingAs($by)->get(route('admin.emails.show', $email))->assertOk()->assertSee('3 of 3')->assertSee('0 of 2');
        $this->actingAs($by)->get(route('admin.emails.index'))->assertOk()->assertSee('Come in');
        $this->actingAs($by)->get(route('admin.activity-log.index'))->assertOk();
    }

    public function test_a_test_goes_only_to_the_writer(): void
    {
        Mail::fake();
        $by = $this->person('coordinator', ['email' => 'gmu@nimr.or.tz']);
        $this->contact('outside@nimr.or.tz');

        $this->actingAs($by)->post(route('admin.emails.store'), ['subject' => 'Try', 'body' => 'Words', 'do' => 'test', 'audience' => ['everyone' => 1]])->assertSessionHas('success');
        Mail::assertSent(OfficeMessage::class, 1);
        Mail::assertSent(OfficeMessage::class, fn ($m) => $m->hasTo('gmu@nimr.or.tz'));
        $this->assertTrue(EmailMessage::sole()->isDraft());
    }

    public function test_an_unreadable_address_stops_the_sending_and_is_given_back(): void
    {
        Mail::fake();
        $this->actingAs($this->person('admin'))->post(route('admin.emails.store'), [
            'subject' => 'Hi', 'body' => 'Words', 'do' => 'send', 'expect' => 1, 'extra' => "good@nimr.or.tz\nbad@nimr",
        ])->assertSessionHas('error')->assertSessionHasInput('extra', 'bad@nimr');
        Mail::assertNothingSent();
        $this->assertTrue(EmailMessage::sole()->isDraft());
    }

    public function test_a_failure_is_shown_and_can_be_tried_again(): void
    {
        $by = $this->person('admin');
        $email = $this->draft(['people' => [$this->contact('a@nimr.or.tz')->id, $this->contact('b@nimr.or.tz')->id]]);

        $manager = app('mail.manager');
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('Connection refused'));
        app(Outbox::class)->send($email, $by);
        app(Outbox::class)->deliver(10);
        $this->assertSame(2, $email->recipients()->where('status', 'failed')->count());
        $this->actingAs($by)->get(route('admin.emails.show', $email))->assertSee('Connection refused');

        Mail::swap(new \Illuminate\Support\Testing\Fakes\MailFake($manager));
        $this->actingAs($by)->post(route('admin.emails.retry', $email))->assertSessionHas('success');
        app(Outbox::class)->deliver(10);
        Mail::assertSent(OfficeMessage::class, 2);
        $this->assertSame('sent', $email->fresh()->status);
    }

    public function test_it_goes_in_batches_and_can_be_stopped(): void
    {
        Mail::fake();
        $by = $this->person('admin');
        $ids = collect(range(1, 5))->map(fn ($n) => $this->contact("p{$n}@nimr.or.tz")->id)->all();
        $email = $this->draft(['people' => $ids]);
        app(Outbox::class)->send($email, $by);

        $this->assertSame(2, app(Outbox::class)->deliver(2));
        $this->assertSame('sending', $email->fresh()->status);
        // Someone who asks us to stop meanwhile gets nothing.
        EmailContact::whereKey($ids[2])->update(['opted_out_at' => now()]);
        app(Outbox::class)->deliver(1);
        $this->actingAs($by)->post(route('admin.emails.stop', $email));
        app(Outbox::class)->deliver(10);

        Mail::assertSent(OfficeMessage::class, 2);
        $this->assertSame('sent', $email->fresh()->status);
        $this->assertSame(3, $email->recipients()->where('status', 'stopped')->count());
    }

    public function test_a_reminder_goes_only_to_those_who_have_not_signed_in_since(): void
    {
        Mail::fake();
        $by = $this->person('admin');
        $came = $this->contact('came@nimr.or.tz');
        $not = $this->contact('not@nimr.or.tz');
        $email = $this->draft(['people' => [$came->id, $not->id]], ['subject' => 'Come in']);
        app(Outbox::class)->send($email, $by);
        app(Outbox::class)->deliver(10);

        $this->person('pi', ['email' => 'came@nimr.or.tz']);
        $this->actingAs($by)->get(route('admin.emails.show', $email))->assertSee('1 of 2')->assertSee('Remind the 1 not signed in');
        $this->actingAs($by)->post(route('admin.emails.again', $email), ['to' => 'not-in']);

        $reminder = EmailMessage::latest('id')->first();
        $this->assertSame('Reminder: Come in', $reminder->subject);
        $this->assertSame(['not@nimr.or.tz'], app(AddressBook::class)->recipients($reminder->audience)->pluck('email')->all());
        $this->actingAs($by)->get(route('admin.emails.show', $reminder))->assertOk()->assertSee('not@nimr.or.tz');
    }

    public function test_the_stop_link_needs_no_sign_in_but_a_press_of_the_button(): void
    {
        $contact = $this->contact('outside@nimr.or.tz');
        $link = URL::signedRoute('emails.stop', $contact, absolute: false);

        $this->get(route('emails.stop', $contact))->assertForbidden();
        $this->get($link)->assertOk()->assertSee('Stop these emails');
        $this->assertNull($contact->fresh()->opted_out_at);

        $press = URL::signedRoute('emails.stop.store', $contact, absolute: false);
        $this->post($press)->assertRedirect();
        $this->assertNotNull($contact->fresh()->opted_out_at);
        $this->get($link)->assertSee('We have stopped these emails');
        $this->post($press, ['again' => 1]);
        $this->assertNull($contact->fresh()->opted_out_at);
    }

    public function test_the_words_are_safe_and_shaped(): void
    {
        $email = new EmailMessage(['subject' => 'Hi', 'body' => "One\ntwo\n\n- first\n- second\n\n<script>x</script> see https://nimr.or.tz/a?b=1&c=2."]);
        $html = (new OfficeMessage($email, null))->render();

        $this->assertStringContainsString('Dear colleague,', $html);
        $this->assertStringContainsString('One<br>two', $html);
        $this->assertSame(2, substr_count($html, '<li'));
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('href="https://nimr.or.tz/a?b=1&amp;c=2"', $html);
    }

    public function test_ticked_people_can_be_listed_written_to_and_removed(): void
    {
        $by = $this->person('admin');
        $a = $this->contact('a@nimr.or.tz');
        $stopped = $this->contact('s@nimr.or.tz', ['opted_out_at' => now()]);
        $list = EmailList::create(['name' => 'L']);
        $act = fn (string $do) => $this->actingAs($by)->post(route('admin.emails.people.act'), ['do' => $do, 'people' => [$a->id, $stopped->id], 'list' => $list->id]);

        $act('list');
        $this->assertSame(2, $list->contacts()->count());
        $this->actingAs($by)->get(route('admin.emails.people', ['list' => $list->id]))->assertOk()->assertSee('a@nimr.or.tz');
        $act('unlist');
        $this->assertSame(0, $list->contacts()->count());
        $act('write')->assertRedirect(route('admin.emails.show', EmailMessage::sole()));
        $act('delete');
        $this->assertNull($a->fresh());
        $this->assertNotNull($stopped->fresh(), 'someone who asked us to stop is remembered');
    }
}
