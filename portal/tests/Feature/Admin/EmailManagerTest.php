<?php

namespace Tests\Feature\Admin;

use App\Mail\OfficeMessage;
use App\Models\EmailContact;
use App\Models\EmailList;
use App\Models\EmailMessage;
use App\Models\Role;
use App\Models\User;
use App\Models\Seed\SeedApplication;
use App\Models\Seed\SeedCall;
use App\Services\Email\AddressBook;
use App\Services\Email\CallGroups;
use App\Support\SeedGrant as S;
use App\Services\Email\ListReader;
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

    public function test_a_list_is_read_checked_and_saved(): void
    {
        $by = $this->person('admin');
        $this->contact('known@example.org', ['name' => 'Known Person']);
        $this->contact('stopped@example.org', ['opted_out_at' => now()]);

        // Reading saves nothing. Excel's own CSV encoding, columns in any order, a title above the headings.
        $file = UploadedFile::fake()->createWithContent('Guests.csv', mb_convert_encoding("Guests 2026;;;\r\nPhone;Surname;First name;E-mail address\r\n0754;Mushi;José;Jose@Example.org\r\n0755;Ally;Juma;\r\n", 'Windows-1252', 'UTF-8'));
        $read = $this->actingAs($by)->postJson(route('admin.emails.people.read'), ['file' => $file])->assertOk()->json();
        $this->assertSame(['', 'last', 'first', 'email'], $read['columns']);
        $this->assertSame([['0754', 'Mushi', 'José', 'Jose@Example.org'], ['0755', 'Ally', 'Juma', '']], $read['rows']);
        $this->assertSame(2, EmailContact::whereNull('user_id')->count());

        $rows = [...$read['rows'], ['', '', '', 'known@example.org'], ['', '', '', 'stopped@example.org'], ['', '', '', 'KNOWN@example.org'], ['', '', '', '']];
        $save = fn (array $with) => $this->actingAs($by)->postJson(route('admin.emails.people.store'), $with + ['rows' => json_encode($rows), 'columns' => $read['columns'], 'new_list' => 'Guests']);
        $list = fn () => EmailList::firstWhere('name', 'Guests');
        $save([])->assertOk()->assertJson(['to' => route('admin.emails.people', ['list' => $list()->id])]);

        $this->assertSame('José Mushi', EmailContact::firstWhere('email', 'jose@example.org')->name);
        $this->assertSame('Known Person', EmailContact::firstWhere('email', 'known@example.org')->name);
        $this->assertSame(3, $list()->contacts()->count());
        $this->assertSame('3 people saved on "Guests". 2 of them were in the address book already. 1 row left out: no email address. 1 asked us to stop and will not be emailed.', session('success'));

        // Saved again, nobody is doubled.
        $save([])->assertOk();
        $this->assertSame(3, $list()->contacts()->count());

        $save(['columns' => ['', '', 'name', '']])->assertUnprocessable();
        $save(['rows' => '[["a","b","c","no address"]]'])->assertUnprocessable();
        $save(['rows' => 'nonsense'])->assertUnprocessable();
        $this->actingAs($this->person('pi'))->postJson(route('admin.emails.people.read'), ['text' => 'a@example.org'])->assertForbidden();
    }

    public function test_lists_pasted_from_anywhere_are_read(): void
    {
        $read = fn (string $text) => app(ListReader::class)->text($text);

        // Cells from a spreadsheet, with and without headings.
        $this->assertSame(['name', 'email', 'organisation'], $read("Jina kamili\tBarua pepe\tTaasisi\nAsha Said\tasha@example.org\tMUHAS")['columns']);
        $this->assertSame(['email', 'name', 'organisation'], $read("asha@example.org\tAsha Said\tMUHAS\njuma@example.org\tJuma Ally\tNIMR")['columns']);
        // Addresses as an email program copies them.
        $all = $read('Asha Said <asha@example.org>; juma@example.org, "Ally, Neema" <neema@example.org>');
        $this->assertCount(3, $all['rows']);
        $this->assertSame(['Asha Said', 'asha@example.org', ''], $all['rows'][0]);
        // What has no address is shown, to be put right.
        $this->assertSame(['', 'Peter Moshi', ''], $read("asha@example.org\nPeter Moshi")['rows'][1]);

        // Two addresses in one cell are both theirs.
        $two = app(ListReader::class)->people([['Asha Said', 'a@example.org; b@example.org']], ['name', 'email']);
        $this->assertSame(['Asha Said', 'Asha Said'], array_column($two['people'], 'name'));
    }

    public function test_an_excel_file_is_read(): void
    {
        $sheet = fn (string $rows) => '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>' . $rows . '</sheetData></worksheet>';
        $bytes = $this->zip([
            'xl/workbook.xml' => '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Notes" sheetId="1" r:id="rId1"/><sheet name="People" sheetId="2" r:id="rId2"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Target="/xl/worksheets/sheet2.xml"/></Relationships>',
            'xl/sharedStrings.xml' => '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>Name</t></si><si><t>Email</t></si><si><r><t>Asha </t></r><r><t>Said</t></r></si><si><t>asha@example.org</t></si></sst>',
            'xl/worksheets/sheet1.xml' => $sheet('<row r="1"><c r="A1"><v>1</v></c></row>'),
            // Column B is empty, so the file leaves it out.
            'xl/worksheets/sheet2.xml' => $sheet('<row r="1"><c r="A1" t="s"><v>0</v></c><c r="C1" t="s"><v>1</v></c></row><row r="2"><c r="A2" t="s"><v>2</v></c><c r="C2" t="s"><v>3</v></c></row><row r="3"><c r="A3" t="inlineStr"><is><t>Juma &amp; Co</t></is></c><c r="C3" t="str"><f>x</f><v>juma@example.org</v></c></row>'),
        ]);
        $read = app(ListReader::class)->file('people.xlsx', $bytes);
        $this->assertSame(['name', '', 'email'], $read['columns']);
        $this->assertSame([['Asha Said', '', 'asha@example.org'], ['Juma & Co', '', 'juma@example.org']], $read['rows']);

        $by = $this->person('admin');
        foreach (['old.xls' => "\xD0\xCF\x11\xE0rest", 'cut.xlsx' => substr($bytes, 0, 300), 'photo.csv' => "\x89PNG\0\0\1", 'bomb.xlsx' => $this->zip(['xl/workbook.xml' => '<!DOCTYPE x [<!ENTITY a "b">]><x/>', 'xl/_rels/workbook.xml.rels' => '<x/>'])] as $name => $bad) {
            $this->actingAs($by)->postJson(route('admin.emails.people.read'), ['file' => UploadedFile::fake()->createWithContent($name, $bad)])->assertUnprocessable();
        }
    }

    private function zip(array $files): string
    {
        $body = $index = '';
        foreach ($files as $name => $text) {
            $packed = gzdeflate($text);
            $sizes = pack('VVV', crc32($text), strlen($packed), strlen($text));
            $index .= "PK\x01\x02" . pack('vvvvvv', 20, 20, 0, 8, 0, 0) . $sizes . pack('vvvvvVV', strlen($name), 0, 0, 0, 0, 0, strlen($body)) . $name;
            $body .= "PK\x03\x04" . pack('vvvvv', 20, 0, 8, 0, 0) . $sizes . pack('vv', strlen($name), 0) . $name . $packed;
        }

        return $body . $index . "PK\x05\x06" . pack('vvvvVVv', 0, 0, count($files), count($files), strlen($index), strlen($body), 0);
    }

    public function test_a_list_brought_in_while_writing_goes_back_to_that_email(): void
    {
        $by = $this->person('admin');
        $this->actingAs($by)->post(route('admin.emails.store'), ['subject' => 'Half written', 'do' => 'bring'])
            ->assertRedirect(route('admin.emails.people.create', ['email' => EmailMessage::sole()->id]));
        $draft = EmailMessage::sole();
        $this->actingAs($by)->get(route('admin.emails.people.create', ['email' => $draft->id]))->assertOk()->assertSee('Save and go back to the email');

        // Without a name, the list gets one, so the email has something to be addressed to.
        $this->actingAs($by)->postJson(route('admin.emails.people.store'), ['rows' => '[["a@example.org"],["b@example.org"]]', 'columns' => ['email'], 'email' => $draft->id, 'do' => 'write'])
            ->assertJson(['to' => route('admin.emails.show', $draft)]);
        $this->assertSame(1, EmailMessage::count());
        $this->assertSame(2, app(AddressBook::class)->recipients($draft->fresh()->audience)->count());

        // From a list's own page, a new email is already addressed to it.
        $this->actingAs($by)->get(route('admin.emails.create', ['list' => EmailList::sole()->id]))->assertOk()->assertSee('checked', false);
    }

    public function test_many_typed_addresses_become_a_list(): void
    {
        $by = $this->person('admin');
        $typed = implode("\n", array_map(fn ($n) => "p{$n}@example.org", range(1, 150)));
        $this->actingAs($by)->post(route('admin.emails.store'), ['subject' => 'Hi', 'extra' => $typed, 'do' => 'draft']);

        $audience = EmailMessage::sole()->audience;
        $this->assertSame([[], [EmailList::sole()->id]], [$audience['people'], $audience['lists']]);
        $this->assertSame(150, app(AddressBook::class)->recipients($audience)->count());
    }

    public function test_someone_can_be_corrected_and_a_list_deleted_with_its_people(): void
    {
        $by = $this->person('admin');
        $a = $this->contact('a@example.org');
        $b = $this->contact('b@example.org');
        $stopped = $this->contact('s@example.org', ['opted_out_at' => now()]);
        app(AddressBook::class)->sync();
        $own = EmailContact::firstWhere('user_id', $by->id);
        $list = EmailList::create(['name' => 'Bought']);
        $list->contacts()->attach([$a->id, $b->id, $stopped->id, $own->id]);
        EmailList::create(['name' => 'Kept'])->contacts()->attach($b->id);

        $fix = fn (EmailContact $c, array $to) => $this->actingAs($by)->patch(route('admin.emails.people.update', $c), $to);
        $fix($a, ['name' => 'Asha Said', 'email' => 'Asha@Example.org'])->assertSessionHasNoErrors();
        $this->assertSame(['Asha Said', 'asha@example.org'], [$a->fresh()->name, $a->fresh()->email]);
        $fix($a, ['email' => 'b@example.org'])->assertSessionHasErrors('email');
        $fix($own, ['email' => 'x@example.org'])->assertStatus(409);

        $this->actingAs($by)->delete(route('admin.emails.lists.destroy', $list), ['people' => 1])
            ->assertSessionHas('success', 'The list "Bought" is deleted, with 1 person who was on no other list.');
        $this->assertNull($a->fresh());
        $this->assertCount(3, EmailContact::findMany([$b->id, $stopped->id, $own->id]));
    }

    public function test_an_address_becomes_the_person_who_signs_in_with_it(): void
    {
        $contact = $this->contact('rose@nimr.or.tz', ['name' => 'Rose']);
        $user = $this->person('pi', ['email' => 'Rose@nimr.or.tz', 'name' => 'Dr Rose Kitali']);
        app(AddressBook::class)->sync();

        $this->assertSame($user->id, $contact->fresh()->user_id);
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
        $this->assertSame(['added@nimr.or.tz', 'outside@nimr.or.tz', 'reviewer@nimr.or.tz', 'staff@nimr.or.tz'], $to(['everyone' => true]));
        $this->assertSame(['reviewer@nimr.or.tz'], $to(['roles' => ['reviewer']]));
        $this->assertSame(['added@nimr.or.tz', 'outside@nimr.or.tz', 'reviewer@nimr.or.tz', 'staff@nimr.or.tz'], $to(['roles' => ['pi', 'reviewer'], 'lists' => [$list->id]]));
        $this->assertSame(['staff@nimr.or.tz'], $to(['people' => [EmailContact::firstWhere('user_id', $staff->id)->id]]));
    }

    /** A call with one person in each place: [call, [key => user]]. */
    private function callWithPeople(string $code = '2627', array $with = []): array
    {
        $call = SeedCall::forceCreate($with + ['title' => 'Call ' . $code, 'code' => $code, 'fiscal_year' => '2026/27', 'min_amount' => 1, 'max_amount' => 9, 'status' => 'open', 'concept_deadline' => now()->addDays(20)]);
        $people = [];
        foreach (['started' => S::DRAFT, 'returned' => S::DRAFT, 'waiting' => S::CONCEPT_REVIEW, 'shortlisted' => S::SHORTLISTED, 'declined' => S::CONCEPT_DECLINED] as $key => $status) {
            $people[$key] = $this->person('pi', ['email' => "{$key}.{$code}@nimr.or.tz", 'name' => ucfirst($key) . ' ' . $code]);
            $notes[$key] = SeedApplication::forceCreate(['seed_call_id' => $call->id, 'pi_id' => $people[$key]->id, 'reference' => "SG-{$code}-{$key}", 'title' => 'Study', 'status' => $status,
                'concept_submitted_at' => $key === 'started' ? null : now(), 'shortlist_choice' => $key === 'waiting' ? 'advance' : null]);
        }
        foreach (['reviewer' => null, 'left' => now()] as $key => $removed) {
            $people[$key] = $this->person('pi', ['email' => "{$key}.{$code}@nimr.or.tz", 'is_reviewer' => true]);
            $notes['waiting']->assignments()->create(['stage' => 'concept', 'reviewer_id' => $people[$key]->id, 'label' => $removed ? 'B' : 'A', 'coi_status' => 'none', 'removed_at' => $removed]);
        }

        return [$call, $people];
    }

    public function test_a_message_goes_to_the_people_in_one_call(): void
    {
        [$call, $people] = $this->callWithPeople();
        [$other] = $this->callWithPeople('2526', ['status' => 'closed', 'concept_deadline' => '2025-12-01']);
        $this->person('pi', ['email' => 'nobody@nimr.or.tz']);
        $book = app(AddressBook::class);
        $book->sync();
        $to = fn (string ...$groups) => $book->recipients(['calls' => array_map(fn ($g) => $call->id . ':' . $g, $groups)])->orderBy('email')->pluck('email')->map(fn ($e) => strtok($e, '.'))->all();

        $this->assertSame(['declined', 'returned', 'shortlisted', 'waiting'], $to('applied'));   // returned for correction still applied
        $this->assertSame(['started'], $to('started'));
        $this->assertSame(['shortlisted'], $to('shortlisted'));                                  // "waiting" is picked, but not told yet
        $this->assertSame(['declined'], $to('declined'));
        $this->assertSame(['reviewer'], $to('reviewers'));                                       // not the one who left
        $this->assertSame(['declined', 'returned', 'shortlisted', 'started', 'waiting'], $to('applied', 'started', 'shortlisted'));   // each once
        $this->assertSame([], $to('everybody'));
        $this->assertSame([], AddressBook::audience(['calls' => ['x', '1', '1:', "1:applied\n", ['1:applied'], '0:applied']])['calls']);

        // Someone who asked to stop is left out, of the number too.
        EmailContact::firstWhere('user_id', $people['declined']->id)->update(['opted_out_at' => now()]);
        $this->assertSame(['returned', 'shortlisted', 'waiting'], $to('applied'));
        $calls = app(CallGroups::class)->calls();
        $this->assertSame([$call->id, $other->id], $calls->pluck('id')->all());                  // running first
        $this->assertSame(['Running now', 'Closed 2025'], $calls->pluck('part')->all());
        foreach ($calls[0]['groups'] as $group) {
            $this->assertSame($book->recipients(['calls' => [$group['key']]])->count(), $group['n'], $group['key']);
        }
    }

    public function test_writing_to_a_call_names_it_until_it_is_sent(): void
    {
        Mail::fake();
        [$call] = $this->callWithPeople();
        $hidden = SeedCall::forceCreate(['title' => 'Not out yet', 'code' => 'NEW', 'fiscal_year' => '2027/28', 'min_amount' => 1, 'max_amount' => 9, 'status' => 'draft']);
        $by = $this->person('coordinator', ['email' => 'gmu@nimr.or.tz']);
        $this->actingAs($by);

        // From the call's page, with those who applied chosen already.
        $this->get(route('seed.calls.show', $call))->assertOk()->assertSee('Write to applicants')->assertSee(route('admin.emails.create', ['call' => $call->id]));
        $this->get(route('admin.emails.create', ['call' => $call->id]))->assertOk()->assertSee('People in a call')->assertSee("picked: JSON.parse('[\\u0022{$call->id}:applied\\u0022]')", false)->assertDontSee('Not out yet');

        $words = ['subject' => 'The deadline', 'body' => 'Please read.', 'audience' => ['calls' => ["{$call->id}:applied"]]];
        $this->postJson(route('admin.emails.preview'), $words)->assertOk()->assertJson(['count' => 4, 'to' => ['Everyone who applied to Call 2627 (2627)']]);
        $this->getJson(route('admin.emails.call-names', [$call, 'applied']))->assertOk()->assertJsonCount(4)->assertJsonFragment(['name' => 'Returned 2627']);
        $this->getJson(route('admin.emails.call-names', [$call, 'nobody']))->assertNotFound();
        $this->getJson(route('admin.emails.call-names', [$hidden, 'applied']))->assertNotFound();

        $this->post(route('admin.emails.store'), $words + ['do' => 'send', 'expect' => 4])->assertSessionHas('success', 'On its way to 4 people.');
        $this->get(route('admin.emails.show', EmailMessage::sole()))->assertOk()->assertSee('To: Everyone who applied to Call 2627 (2627)');

        // Staff neither see the button nor the names.
        $this->actingAs($this->person('pi'))->get(route('seed.calls.show', $call))->assertOk()->assertDontSee('Write to applicants');
        $this->getJson(route('admin.emails.call-names', [$call, 'applied']))->assertForbidden();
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

        $twin = $staff->notifications()->sole();
        $this->assertSame('Come in', $twin->title);
        $this->assertSame('https://grants.example/x', $twin->actionUrl());
        $this->actingAs($staff)->get(route('notifications.index'))->assertOk()->assertSee('Please sign in.');

        // A sent email can no longer be changed, sent again or deleted.
        $this->actingAs($by)->put(route('admin.emails.update', $email), $again + ['do' => 'send', 'expect' => 3])->assertStatus(409);
        $this->actingAs($by)->delete(route('admin.emails.destroy', $email))->assertStatus(409);
        $this->actingAs($by)->get(route('admin.emails.show', $email))->assertOk()->assertSee('3 of 3');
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

    public function test_a_sent_email_can_be_used_again(): void
    {
        Mail::fake();
        $by = $this->person('admin');
        $email = $this->draft(['people' => [$this->contact('a@example.org')->id]], ['subject' => 'Come in']);
        app(Outbox::class)->send($email, $by);
        app(Outbox::class)->deliver(10);

        $this->actingAs($by)->post(route('admin.emails.again', $email));
        $copy = EmailMessage::latest('id')->first();
        $this->assertTrue($copy->isDraft());
        $this->assertSame(['Come in', $email->fresh()->audience], [$copy->subject, $copy->audience]);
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

    public function test_the_greeting_is_gmus_to_choose_and_no_name_is_made_up(): void
    {
        $opens = fn (array $with, ?string $name) => (new EmailMessage($with))->greetingFor($name);
        $this->assertSame('Dear Dr Neema Mosha,', $opens([], 'Dr Neema Mosha'));
        $this->assertSame('Dear colleague,', $opens([], null));
        $this->assertSame('Habari Neema,', $opens(['greeting' => 'Habari'], 'Neema'));
        $this->assertSame('Habari,', $opens(['greeting' => 'Habari, '], null));
        $this->assertSame('Dear colleagues,', $opens(['greeting' => 'Dear colleagues', 'greet_by_name' => false], 'Neema'));

        $by = $this->person('admin');
        $named = $this->contact('n@nimr.or.tz', ['name' => 'Neema Mosha']);
        $see = fn (array $with) => $this->actingAs($by)->postJson(route('admin.emails.preview'), $with)->assertOk()->json('html');
        $this->assertStringContainsString('Dear (their name),', $see([]));
        $this->assertStringContainsString('Habari Neema Mosha,', $see(['greeting' => 'Habari', 'audience' => ['people' => [$named->id]]]));
        $this->assertStringContainsString('Dear Typed Person,', $see(['extra' => 'Typed Person <t@nimr.or.tz>']));

        // The choice is kept with the draft, and with a copy of it.
        $this->actingAs($by)->post(route('admin.emails.store'), ['subject' => 'Hi', 'greeting' => 'Dear colleagues', 'greet_by_name' => '0', 'do' => 'draft']);
        $draft = EmailMessage::sole();
        $this->assertSame(['Dear colleagues', false], [$draft->greeting, $draft->greet_by_name]);
        $this->actingAs($by)->get(route('admin.emails.show', $draft))->assertOk()->assertSee('Dear colleagues');
        $this->actingAs($by)->post(route('admin.emails.again', $draft));
        $this->assertFalse(EmailMessage::latest('id')->first()->greet_by_name);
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
