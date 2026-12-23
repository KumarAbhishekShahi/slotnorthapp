<?php

declare(strict_types=1);

namespace SlotNorth\Services;

use DateTimeImmutable;
use DateTimeZone;
use SlotNorth\Core\App;
use SlotNorth\Core\Clock;

/** Sample content for the demo-only features. Everything and everyone here is invented. */
final class DemoExtras
{
    public function __construct(private readonly App $app)
    {
    }

    /** Patient forms in Spanish, Chinese and Punjabi, marked as unapproved drafts. */
    public function addLanguages(int $versionId): void
    {
        $now = $this->app->clock()->sql();
        foreach (require $this->app->root . '/database/demo_languages.php' as $locale => $strings) {
            $this->app->forms()->saveTranslation($versionId, $locale, json_encode($strings, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 'Demo draft, not approved', $now);
        }
    }

    /** @param list<int> $patients in the order of section 7 */
    public function seed(array $clinic, array $patients): void
    {
        $id = $clinic['id'];
        $care = $this->app->care();
        $now = $this->app->clock()->now();
        $at = static fn (string $change): string => $now->modify($change)->format(Clock::SQL);
        foreach ([
            ['Maple Lane', '10 Example Street', 'Ottawa', 'Ramp at the front door. Free parking behind the building.', "Rampe à l'entrée. Stationnement gratuit derrière l'immeuble."],
            ['Kanata Sample Studio', '22 Placeholder Drive', 'Kanata', 'Large exercise room. Open Monday to Friday.', "Grande salle d'exercice. Ouvert du lundi au vendredi."],
            ['Orléans Example Rooms', '5 Fictional Avenue', 'Orléans', 'Second floor, with a lift. Service in French every day.', 'Deuxième étage, avec ascenseur. Service en français tous les jours.'],
        ] as $order => [$name, $address, $city, $en, $fr]) {
            $care->addLocation($id, ['name' => $name, 'address_line' => $address, 'city' => $city, 'note_en' => $en, 'note_fr' => $fr, 'sort_order' => $order]);
        }

        // Care records for the first six patients
        $texts = [
            ['Knee aches after running. Wants to run a race again.', 'Full range of movement. Mild swelling. Squat to 90 degrees.', 'Example note for the demo. Not a clinical opinion.', 'Bridges and squats every second day. Visit again in one week.'],
            ['Lower back hurts, worse in the morning.', 'Bends forward to mid-shin. Walks without help.', 'Example note for the demo. Not a clinical opinion.', 'Short walks twice a day. Cat and cow stretch.'],
        ];
        $plans = [['bridge', 'squats', 'cycling'], ['cat_cow', 'walking'], ['squats', 'calf_raises'], ['neck_turns', 'shoulder_rolls'], ['shoulder_rolls', 'neck_turns'], ['walking', 'bridge']];
        foreach (array_slice($patients, 0, 6) as $index => $patient) {
            $text = array_combine(Care::PARTS, $texts[$index % 2]);
            $care->addNote($id, $patient, $index % 2 === 0 ? 'Dana Fictif' : 'Sam Modelo', $this->app->careNotes()->seal($text), $at('-4 days'), $at('-4 days'));
            for ($week = 5; $week >= 0; $week--) {
                $care->addScore($id, $patient, max(1, 3 + $week - $index % 3), min(100, 88 - $week * 8 + $index), $now->modify("-{$week} weeks")->format('Y-m-d'));
            }
            foreach ($plans[$index] as $exercise) {
                $care->setExercise($id, $patient, $exercise, 10, $at('-4 days'));
            }
            $days = implode(',', array_map(static fn (int $back) => $now->modify("-{$back} days")->format('Y-m-d'), $index % 2 === 0 ? [4, 3, 1] : [3, 2]));
            foreach ($care->exercises($id, $patient) as $row) {
                $care->saveDays($id, $patient, $row['id'], $days);
            }
        }

        // Invoices for finished visits: most are paid, some are not
        $count = 0;
        $comments = ['Easy to book, and no clipboard.', 'The reminder helped me.', 'Clear exercises.', null, 'J\'ai pu tout faire en français.', null];
        foreach ($this->app->appointments()->between($id, $at('-30 days'), $at('+0 days')) as $visit) {
            if ($visit['status'] !== 'completed') {
                continue;
            }
            $invoice = $this->app->money()->invoiceFor($clinic, $visit, $visit['ends_at']);
            if ($count % 5 === 1) {
                $this->app->money()->claim($id, $invoice, $count % 2 === 0 ? 'lakeside' : 'northern');
            }
            if ($count % 4 !== 3) {
                $this->app->money()->pay($id, $invoice, 'approved_card');
            }
            if ($count < count($comments)) {
                $care->addFeedback($id, $visit['id'], $count === 3 ? 4 : 5, $comments[$count] === null ? null : $this->app->crypto()->encrypt($comments[$count]), $visit['ends_at']);
            }
            $count++;
        }

        // Messages
        $say = fn (int $who, string $author, string $name, string $text, string $when, bool $read = true) => $care->addMessage($id, $patients[$who], $author, $name, $this->app->crypto()->encrypt($text), $at($when), $read ? $at($when) : null);
        $say(0, 'patient', 'Avery Testwood', 'Hi! Can I bring my running shoes to the next visit?', '-26 hours');
        $say(0, 'staff', 'Marcus Pretend', 'Yes, please do. Dana would like to see them.', '-25 hours');
        $say(0, 'patient', 'Avery Testwood', 'Great, thank you.', '-24 hours', false);
        $say(1, 'patient', 'Béatrice Lafiction', 'Bonjour, est-ce que le stationnement est gratuit?', '-3 hours', false);

        // Calls that the automated assistant has already taken
        foreach ([
            [5, 'phone', 'booked', '-5 hours', ['caller' => 'I need a massage on Friday afternoon.', 'agent' => 'I can help with that. The visit is booked and a confirmation is on its way.']],
            [8, 'phone', 'message', '-8 hours', ['caller' => 'Can someone call me back?', 'agent' => 'Of course. I have passed your message to the front desk.']],
            [null, 'chat', 'answered', '-20 hours', ['caller' => 'What are your hours?', 'agent' => 'The times on the booking page are always up to date.']],
        ] as [$who, $channel, $outcome, $when, $lines]) {
            $talk = [['who' => 'agent', 'text' => 'Hello, this is the automated assistant at Maple Lane Physio (Demo). How can I help?']];
            foreach ($lines as $speaker => $text) {
                $talk[] = ['who' => $speaker, 'text' => $text];
            }
            $care->startCall($id, $who === null ? null : $patients[$who], $channel, 'en-CA', $this->app->crypto()->encrypt(json_encode($talk, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)), $at($when), $outcome);
        }
        $samples = require $this->app->root . '/database/demo_simulations.php';
        foreach ($samples['past_calls'] as [$who, $channel, $outcome, $when, $lines]) {
            $talk = [['who' => 'agent', 'text' => 'Hello, this is the automated assistant at Maple Lane Physio (Demo). How can I help?']];
            foreach ($lines as $speaker => $text) {
                $talk[] = ['who' => trim($speaker), 'text' => $text];
            }
            $care->startCall($id, $who === null ? null : $patients[$who], $channel, 'en-CA', $this->app->crypto()->encrypt(json_encode($talk, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)), $at($when), $outcome);
        }
        foreach ($samples['past_messages'] as [$who, $text, $answer, $hours]) {
            $person = $this->app->patients()->find($id, $patients[$who]);
            $say($who, 'patient', $person['first_name'] . ' ' . $person['last_name'], $text, "-{$hours} hours", $answer !== null);
            if ($answer !== null) {
                $say($who, 'staff', 'Marcus Pretend', $answer, '-' . ($hours - 1) . ' hours');
            }
        }
        $care->connect($id, 'records', 40, $at('-2 hours'));
    }

    /**
     * Invented figures for one location. They change every hour and stay the same within it.
     *
     * @return array{visits: int, busy: int, rooms: int, waiting: int, open: int}
     */
    public function activity(int $index): array
    {
        $number = crc32($this->app->clock()->now()->format('Y-m-d H') . '|' . $index);
        $rooms = [4, 6, 3][$index % 3];

        return ['visits' => 8 + $number % 15, 'busy' => 1 + intdiv($number, 16) % $rooms, 'rooms' => $rooms, 'waiting' => intdiv($number, 256) % 5, 'open' => 1 + intdiv($number, 4096) % 9];
    }

    /** @return list<array<string, mixed>> the sample directory */
    public function directory(): array
    {
        return array_map(static fn (array $row) => array_combine(['slug', 'name', 'city', 'province', 'services', 'languages', 'colour', 'picture'], $row), require $this->app->root . '/database/demo_directory.php');
    }

    /** @return list<list<string>> */
    public function phrases(): array
    {
        return require $this->app->root . '/database/demo_phrases.php';
    }
}
