<?php

declare(strict_types=1);

namespace SlotNorth\Services;

use DateTimeImmutable;
use DateTimeZone;
use SlotNorth\Core\App;

/**
 * The automated phone and chat assistant. It follows fixed rules on this server: nothing is sent to an
 * outside AI. It books, moves and cancels through the same Booking service as everyone else, so it can
 * never double-book. It always says that it is automated, gives no health advice, and hands over on request.
 *
 * What a caller has said so far is kept in $state, a plain array that lives in the visitor's session.
 */
final class Agent
{
    /** The fictional person who calls for the first time. */
    private const NEW_CALLER = ['first_name' => 'Alex', 'last_name' => 'Newcaller', 'preferred_name' => '', 'dob' => '1990-01-01', 'email' => 'alex.newcaller@example.com', 'phone' => '+16135550198', 'contact_name' => '', 'contact_relationship' => '', 'sms' => false];

    private const EMERGENCY = '/chest pain|can ?not breathe|can ?t breathe|trouble breathing|\bstroke\b|unconscious|overdose|bleeding (a lot|badly|heavily)|heart attack|\b911\b|douleurs? (a|dans) la poitrine|crise cardiaque|pas respirer|mal a respirer|\bavc\b|inconscient|saigne beaucoup/';
    private const CRISIS = '/suicid|kill myself|end my life|hurt(ing)? myself|want to die|me tuer|en finir avec la vie|me faire du mal|envie de mourir/';

    /** Checked in this order. */
    private const INTENTS = [
        'human' => '/\b(human|receptionist|reception|real person|a person|operator|leave a message|(talk|speak) (to|with))\b|parler a quelqu|une personne|receptionniste/',
        'advice' => '/should i (take|stop|worry|be worried)|what.{0,3}s wrong|what is wrong|diagnos|is it (serious|broken)|do i have|medicine|medication|advice|est ce (grave|casse)|qu est ce que j ai|medicament|conseil/',
        'cancel' => '/\bcancel|annul/',
        'change' => '/\b(change|move|reschedul|postpone|push|different time|another time)|deplac|chang|modifi|reporter|autre heure/',
        'waitlist' => '/wait ?list|waiting list|liste d attente/',
        'hours' => '/\b(hours|what time do you|when are you|open|close|closed)\b|heures d ouverture|\bouvert|\bferme/',
        'where' => '/\b(where|address|parking|park|located|location|directions?)\b|adresse|stationn|ou etes vous|ou se trouve|\bsitu/',
        'price' => '/\b(price|prices|cost|costs|how much|fee|fees|insurance|pay)\b|prix|combien|tarif|cout|assurance|payer/',
        'book' => '/\b(book|appointment|appointments|visit|see (someone|a)|schedule|reserve|come in|hurts?|sore|aches?|pain)\b|rendez vous|\brdv\b|reserver|prendre une? |\bj ai mal\b|\bdouleur/',
        'thanks' => '/\b(bye|goodbye|hang up|thank|thanks|that.{0,3}s all|nothing else)\b|au revoir|merci|c est tout|raccroch/',
    ];

    private const WEEKDAYS = ['monday|lundi' => 1, 'tuesday|mardi' => 2, 'wednesday|mercredi' => 3, 'thursday|jeudi' => 4, 'friday|vendredi' => 5, 'saturday|samedi' => 6, 'sunday|dimanche' => 7];
    private const MONTHS = ['january|janvier', 'february|fevrier', 'march|mars', 'april|avril', 'may|mai', 'june|juin', 'july|juillet', 'august|aout', 'september|septembre', 'october|octobre', 'november|novembre', 'december|decembre'];
    private const ORDINALS = ['/\b(1|one|first|un|une|premier|premiere)\b/', '/\b(2|two|second|deux|deuxieme)\b/', '/\b(3|three|third|trois|troisieme)\b/', '/\b(4|four|fourth|quatre|quatrieme)\b/', '/\b(5|five|fifth|cinq|cinquieme)\b/', '/\b(6|six|sixth|sixieme)\b/'];

    /** @var array<string, mixed> */
    private array $clinic;
    /** @var array<string, mixed> */
    private array $state;

    public function __construct(private readonly App $app)
    {
    }

    /** @return array<string, mixed> the first state, with the greeting said */
    public function start(array $clinic, ?int $patientId, string $channel, string $locale): array
    {
        $this->clinic = $clinic;
        $this->state = ['patient' => $patientId, 'channel' => $channel, 'locale' => $locale, 'step' => 'menu', 'outcome' => 'open', 'lines' => [], 'choices' => [], 'missed' => 0, 'ended' => false];
        $patient = $patientId === null ? null : $this->app->patients()->find($clinic['id'], $patientId);
        $this->say($patient === null ? 'agent.hello' : 'agent.hello_name', ['clinic' => $clinic['name'], 'name' => $patient['first_name'] ?? '']);
        $this->menu();
        $this->state['call'] = $this->app->care()->startCall($clinic['id'], $patientId, $channel, $locale, $this->sealed(), $this->app->clock()->sql());

        return $this->state;
    }

    /** @return array<string, mixed> the next state. Its last line is the answer. */
    public function hear(array $clinic, array $state, string $text, string $ip): array
    {
        $this->clinic = $clinic;
        $this->state = $state;
        if ($state['ended'] || trim($text) === '') {
            return $state;
        }
        // A pressed key is shown as the choice it stands for.
        $shown = preg_match('/^[1-6]$/D', trim($text)) === 1 && isset($state['choices'][(int) $text - 1]) ? $state['choices'][(int) $text - 1]['text'] : trim($text);
        $this->state['lines'][] = ['who' => 'caller', 'text' => mb_substr($shown, 0, 300)];
        $this->answer(self::plain($text), $text, $ip);
        $this->state['lines'] = array_slice($this->state['lines'], -80);
        $this->app->care()->saveCall($clinic['id'], $state['call'], $this->state['patient'], $this->state['outcome'], $this->sealed(), $this->app->clock()->sql());

        return $this->state;
    }

    private function answer(string $heard, string $raw, string $ip): void
    {
        if (preg_match(self::CRISIS, $heard) === 1) {
            $this->finish('emergency', 'agent.crisis');

            return;
        }
        if (preg_match(self::EMERGENCY, $heard) === 1) {
            $this->finish('emergency', 'agent.emergency');

            return;
        }
        if (preg_match('/\b(repeat|again|pardon|repete|repeter)\b/', $heard) === 1 && mb_strlen($heard) < 30) {
            $last = array_values(array_filter($this->state['lines'], static fn (array $line) => $line['who'] === 'agent'));
            $this->state['lines'][] = end($last);

            return;
        }
        if (preg_match('/\b(menu|start over|recommencer|help|aide)\b|^(hi|hello|hey|good (morning|afternoon|evening)|bonjour|bonsoir|allo)( there)?$/', $heard) === 1 && mb_strlen($heard) < 30) {
            $this->menu(true);

            return;
        }
        $step = 'at' . ucfirst($this->state['step']);
        if ($this->{$step}($heard, $raw, $ip)) {
            $this->state['missed'] = 0;

            return;
        }
        $intent = $this->intent($heard);
        if ($intent !== null) {
            $this->state['missed'] = 0;
            $this->follow($intent, $heard);

            return;
        }
        $this->state['missed']++;
        if ($this->state['missed'] >= 2) {
            $this->state['missed'] = 0;
            $this->say('agent.lost_twice');
            $this->askMessage();

            return;
        }
        $this->say('agent.lost');
    }

    // Steps. Each returns false when it could not use the words.

    private function atMenu(string $heard): bool
    {
        $options = ['book', 'change', 'cancel', 'questions', 'human'];
        $pick = $this->pick($heard, count($options), true);
        if ($pick === null) {
            // "A massage on Friday afternoon" is a booking, whatever else it says.
            if ($this->intent($heard) === null && ($this->service($heard) !== null || $this->when($heard) !== null)) {
                $this->follow('book', $heard);

                return true;
            }

            return false;
        }
        if ($options[$pick] === 'questions') {
            $this->say('agent.questions');
            $this->choices(['agent.ask_hours', 'agent.ask_where', 'agent.ask_price', 'agent.ask_waitlist'], 'questions');

            return true;
        }
        $this->follow($options[$pick], '');

        return true;
    }

    private function atQuestions(string $heard): bool
    {
        $pick = $this->pick($heard, 4, true);
        if ($pick === null) {
            return false;
        }
        $this->follow(['hours', 'where', 'price', 'waitlist'][$pick], '');

        return true;
    }

    private function atService(string $heard): bool
    {
        $services = $this->app->services()->online($this->clinic['id']);
        $service = $this->service($heard);
        $pick = $this->pick($heard, count($services), true);
        $service ??= $pick === null ? null : $services[$pick]['id'];
        if ($service === null) {
            return false;
        }
        $this->state['service'] = $service;
        $this->state['when'] = $this->when($heard) ?? $this->state['when'];
        $this->nextForBooking();

        return true;
    }

    private function atWhen(string $heard): bool
    {
        $words = ['agent.when_soon' => 'soon', 'agent.when_tomorrow' => 'tomorrow', 'agent.when_week' => 'next week'];
        $pick = $this->pick($heard, 3, true);
        $when = $this->when($pick === null ? $heard : array_values($words)[$pick]);
        if ($when === null) {
            return false;
        }
        $this->state['when'] = $when;
        $this->offer();

        return true;
    }

    private function atOffer(string $heard): bool
    {
        $times = $this->state['offers'];
        $pick = $this->pick($heard, count($times) + 1);
        $clock = self::clock($heard);
        foreach ($times as $index => $offer) {
            if ($pick === null && $clock !== null && $this->minutes($offer['start']) === $clock && $this->when($heard)['onlyTime']) {
                $pick = $index;
            }
        }
        if ($pick === null && count($times) === 1 && self::isYes($heard)) {
            $pick = 0;
        }
        if ($pick !== null && $pick < count($times)) {
            $this->state['chosen'] = $times[$pick];
            $this->say($this->state['task'] === 'change' ? 'agent.confirm_move' : 'agent.confirm_book', ['time' => $this->spoken($times[$pick]['start']), 'who' => $times[$pick]['name']]);
            $this->yesNo('confirm');

            return true;
        }
        $when = $this->when($heard);
        if ($when !== null) {
            // Only a time was said: keep the day that they were talking about.
            $sameDay = array_unique(array_map(fn (array $one) => $this->local($one['start'])->format('Y-m-d'), $times));
            $this->state['when'] = $when['onlyTime'] ? ['from' => count($sameDay) === 1 ? $sameDay[0] : $this->state['when']['from'], 'days' => count($sameDay) === 1 ? 1 : $this->state['when']['days']] + $when : $when;
            $this->offer();

            return true;
        }
        if ($pick === count($times) || self::isNo($heard)) {
            $this->askWhen();

            return true;
        }

        return false;
    }

    private function atConfirm(string $heard, string $raw, string $ip): bool
    {
        if (self::isNo($heard) || $this->pick($heard, 2, true) === 1) {
            $this->askWhen();

            return true;
        }
        if (!self::isYes($heard) && $this->pick($heard, 2, true) !== 0) {
            return false;
        }
        $start = $this->state['chosen']['start'];
        try {
            if ($this->state['task'] === 'change') {
                $visit = $this->app->appointments()->find($this->clinic['id'], $this->state['visit']);
                $this->app->booking()->moveByPatient($this->clinic, $visit, $start, $ip);
                $this->finished('moved', 'agent.moved', ['time' => $this->spoken($start)]);
            } else {
                $service = $this->app->services()->find($this->clinic['id'], $this->state['service']);
                $visit = $this->app->booking()->bookOnline($this->clinic, $service, $this->state['chosen']['practitioner'], $start, $this->person(), 'agent:' . $this->state['call'] . ':' . $start, $this->state['locale'], $ip);
                $this->state['patient'] = $visit['patient_id'];
                $this->finished('booked', 'agent.booked', ['time' => $this->spoken($start), 'who' => $visit['practitioner_name']]);
            }
        } catch (BookingRefused $refused) {
            if ($refused->reason === 'taken') {
                $this->say('agent.taken');
                $this->offer();
            } else {
                $this->say($refused->reason === 'too_many' ? 'agent.too_many' : 'agent.too_late');
                $this->askMessage();
            }
        }

        return true;
    }

    private function atCancelling(string $heard, string $raw, string $ip): bool
    {
        if (self::isNo($heard) || $this->pick($heard, 2, true) === 1) {
            $this->say('agent.kept');
            $this->more();

            return true;
        }
        if (!self::isYes($heard) && $this->pick($heard, 2, true) !== 0) {
            return false;
        }
        $visit = $this->app->appointments()->find($this->clinic['id'], $this->state['visit']);
        try {
            $this->app->booking()->cancel($this->clinic, $visit, 'patient', '', null, $ip);
        } catch (BookingRefused) {
        }
        $this->finished('cancelled', 'agent.cancelled', ['time' => $this->spoken(Availability::unix($visit['starts_at']))]);

        return true;
    }

    private function atMessage(string $heard, string $raw): bool
    {
        if ($this->state['patient'] === null) {
            $this->state['patient'] = $this->app->patientRecords()->findOrCreate($this->clinic['id'], self::NEW_CALLER, $this->state['locale'])['id'];
        }
        $patient = $this->app->patients()->find($this->clinic['id'], $this->state['patient']);
        $this->app->careNotes()->write($this->clinic['id'], $patient['id'], 'patient', $patient['first_name'] . ' ' . $patient['last_name'], mb_substr(trim($raw), 0, 1000));
        $this->finished('message', 'agent.message_kept');

        return true;
    }

    private function atMore(string $heard): bool
    {
        if (self::isNo($heard) || $this->pick($heard, 2, true) === 1 || $this->intent($heard) === 'thanks') {
            $this->finish(null, 'agent.bye', ['clinic' => $this->clinic['name']]);

            return true;
        }
        if ($this->intent($heard) === null && (self::isYes($heard) || $this->pick($heard, 2, true) === 0)) {
            $this->menu(true);

            return true;
        }

        return false;
    }

    // What the caller wants

    private function follow(string $intent, string $heard): void
    {
        switch ($intent) {
            case 'book':
                $this->state['task'] = 'book';
                $this->state['service'] = $this->service($heard);
                $this->state['when'] = $this->when($heard);
                $this->nextForBooking();
                break;
            case 'change':
            case 'cancel':
                $visit = $this->nextVisit();
                if ($visit === null) {
                    $this->say('agent.no_visit');
                    $this->more();
                    break;
                }
                $this->state['task'] = $intent;
                $this->state['visit'] = $visit['id'];
                $this->state['service'] = $visit['service_id'];
                $time = $this->spoken(Availability::unix($visit['starts_at']));
                if ($intent === 'cancel') {
                    $late = $this->app->booking()->isLate($this->clinic, $visit);
                    $this->say($late ? 'agent.ask_cancel_late' : 'agent.ask_cancel', ['time' => $time, 'who' => $visit['practitioner_name'], 'hours' => intdiv($this->clinic['cancel_cutoff_minutes'], 60)]);
                    $this->yesNo('cancelling');
                } elseif ($this->app->booking()->isLate($this->clinic, $visit)) {
                    $this->say('agent.too_late');
                    $this->askMessage();
                } else {
                    $this->state['when'] = $this->when($heard);
                    $this->say('agent.your_visit', ['time' => $time, 'who' => $visit['practitioner_name']]);
                    $this->state['when'] === null ? $this->askWhen() : $this->offer();
                }
                break;
            case 'waitlist':
                $this->joinWaitlist();
                break;
            case 'human':
                $this->askMessage();
                break;
            case 'thanks':
                $this->finish(null, 'agent.bye', ['clinic' => $this->clinic['name']]);
                break;
            case 'price':
                $prices = [];
                foreach ($this->app->services()->online($this->clinic['id']) as $service) {
                    if ($service['price_cents'] !== null) {
                        $prices[] = $this->name($service) . ', ' . $this->app->format()->money($service['price_cents'], $this->state['locale']);
                    }
                }
                $this->answered('agent.price', ['prices' => implode('; ', $prices)]);
                break;
            case 'where':
                $this->answered('agent.where', ['address' => $this->clinic['address_line'] . ', ' . $this->clinic['city']]);
                break;
            default:
                $this->answered('agent.' . $intent);
        }
    }

    private function nextForBooking(): void
    {
        if ($this->state['service'] === null) {
            $this->say('agent.which_service');
            $this->state['choices'] = array_map(fn (array $one) => ['text' => $this->name($one)], array_slice($this->app->services()->online($this->clinic['id']), 0, 6));
            $this->state['step'] = 'service';
        } elseif ($this->state['when'] === null) {
            $this->askWhen();
        } else {
            $this->offer();
        }
    }

    private function askWhen(): void
    {
        $this->say('agent.when');
        $this->choices(['agent.when_soon', 'agent.when_tomorrow', 'agent.when_week'], 'when');
    }

    /** Up to three open times, on different half-days when there is a choice. */
    private function offer(): void
    {
        $service = $this->app->services()->find($this->clinic['id'], $this->state['service']);
        $change = $this->state['task'] === 'change';
        $visit = $change ? $this->app->appointments()->find($this->clinic['id'], $this->state['visit']) : null;
        $people = array_column($this->app->practitioners()->forService($this->clinic['id'], $service['id'], true), 'display_name', 'id');
        if ($visit !== null) {
            $people = [$visit['practitioner_id'] => $visit['practitioner_name']];
        }
        $when = $this->state['when'];
        $found = $this->times($service, array_keys($people), $when, $visit);
        if ($found === []) {
            $this->say('agent.nothing_then');
            $found = $this->times($service, array_keys($people), ['from' => $when['from'], 'days' => 21, 'part' => 'any', 'at' => $when['at']], $visit);
        }
        if ($found === []) {
            $this->joinWaitlist();

            return;
        }
        if ($when['at'] !== null && !in_array($when['at'], array_map(fn (array $one) => $this->minutes($one['start']), $found), true)) {
            $this->say('agent.near');
        }
        $this->state['offers'] = array_map(static fn (array $one) => $one + ['name' => $people[$one['practitioner']]], $found);
        $texts = array_map(fn (array $one) => $this->spoken($one['start']), $found);
        $this->say(count($texts) === 1 ? 'agent.offer_one' : 'agent.offer', ['times' => implode('; ', $texts)]);
        $this->state['choices'] = array_map(static fn (string $text) => ['text' => $text], [...$texts, $this->t('agent.other_time')]);
        $this->state['step'] = 'offer';
    }

    /** @return list<array{start: int, practitioner: int}> */
    private function times(array $service, array $people, array $when, ?array $visit): array
    {
        $picked = [];
        $spare = [];
        $near = [];
        foreach ($this->app->availability()->openTimes($this->clinic, $service, $people, $when['from'], $when['days'], true, $visit['id'] ?? 0) as $date => $times) {
            foreach ($times as $start => $practitioner) {
                $hour = (int) $this->local($start)->format('G');
                $part = $hour < 12 ? 'morning' : ($hour < 17 ? 'afternoon' : 'evening');
                if (($when['part'] !== 'any' && $when['part'] !== $part) || ($visit !== null && Availability::unix($visit['starts_at']) === $start)) {
                    continue;
                }
                $one = ['start' => $start, 'practitioner' => $practitioner];
                $near[] = $one;
                if (!isset($picked[$date . $part])) {
                    $picked[$date . $part] = $one;
                } elseif ($spare === [] || $start - end($spare)['start'] >= 3600) {
                    $spare[] = $one;
                }
            }
        }
        if ($when['at'] !== null && $near !== []) {
            // Closest to the time that was asked for. The exact time on the exact day needs no choice.
            usort($near, fn (array $a, array $b) => [abs($this->minutes($a['start']) - $when['at']), $a['start']] <=> [abs($this->minutes($b['start']) - $when['at']), $b['start']]);
            $near = array_slice($near, 0, $when['days'] === 1 && $this->minutes($near[0]['start']) === $when['at'] ? 1 : 3);
            usort($near, static fn (array $a, array $b) => $a['start'] <=> $b['start']);

            return $near;
        }
        $all = array_slice([...array_slice(array_values($picked), 0, 3), ...$spare], 0, 3);
        usort($all, static fn (array $a, array $b) => $a['start'] <=> $b['start']);

        return $all;
    }

    private function joinWaitlist(): void
    {
        if ($this->state['patient'] === null) {
            $this->say('agent.waitlist_new');
            $this->askMessage();

            return;
        }
        $service = $this->state['service'] ?? $this->app->services()->online($this->clinic['id'])[0]['id'];
        $today = $this->app->availability()->today($this->clinic);
        $this->app->waitlist()->join($this->clinic, $service, $this->state['patient'], [
            'practitioner_id' => null, 'date_from' => $today, 'date_to' => (new DateTimeImmutable($today))->modify('+30 days')->format('Y-m-d'), 'weekdays' => ['1', '2', '3', '4', '5', '6', '7'], 'day_part' => 'any',
        ], $this->state['locale'], '');
        $this->finished('waitlist', 'agent.waitlisted', ['service' => $this->name($this->app->services()->find($this->clinic['id'], $service))]);
    }

    private function askMessage(): void
    {
        $this->say('agent.leave_message');
        $this->state['choices'] = [];
        $this->state['step'] = 'message';
    }

    private function menu(bool $again = false): void
    {
        $this->say($again ? 'agent.menu_again' : 'agent.menu');
        $this->choices(['agent.do_book', 'agent.do_change', 'agent.do_cancel', 'agent.do_ask', 'agent.do_human'], 'menu');
    }

    private function more(): void
    {
        $this->say('agent.more');
        $this->yesNo('more');
    }

    private function answered(string $key, array $params = []): void
    {
        $this->finished('answered', $key, $params);
    }

    private function finished(string $outcome, string $key, array $params = []): void
    {
        $this->say($key, $params);
        // A booking matters more than a question answered in the same call.
        if ($outcome !== 'answered' || $this->state['outcome'] === 'open') {
            $this->state['outcome'] = $outcome;
        }
        $this->more();
    }

    private function finish(?string $outcome, string $key, array $params = []): void
    {
        $this->say($key, $params);
        $this->state['outcome'] = $outcome ?? ($this->state['outcome'] === 'open' ? 'answered' : $this->state['outcome']);
        $this->state['choices'] = [];
        $this->state['ended'] = true;
    }

    // Words

    private function intent(string $heard): ?string
    {
        foreach (self::INTENTS as $intent => $pattern) {
            if (preg_match($pattern, $heard) === 1) {
                return $intent;
            }
        }

        return null;
    }

    /** Which of the numbered choices? A longer sentence only counts when $strict is off. */
    private function pick(string $heard, int $count, bool $strict = false): ?int
    {
        if ($strict && (str_word_count($heard) > 3 || preg_match('/\d+(st|nd|rd|th|er|h)\b/', $heard) === 1)) {
            return null;
        }
        if (!$strict && preg_match('/\d\s*(:|h|am|pm|a m|p m)|\b(at|around|vers) \d/', $heard) === 1) {
            return null;
        }
        $said = $heard;
        // In "the second one", the word that counts is "second".
        $heard = (string) preg_replace('/\b(first|second|third|fourth|fifth|sixth) one\b/', '$1', $heard);
        if ($strict) {
            // "The first" and "option 2" choose. "Un massage vendredi" does not, although it holds a "un".
            $heard = trim((string) preg_replace('/\b(the|la|le|option|number|numero|choice|choix|please|s il vous plait|press)\b/', '', $heard));
            if (str_contains($heard, ' ')) {
                $heard = '';
            }
        }
        if (!$strict && preg_match('/\b(last|dernier|derniere)\b/', $heard) === 1) {
            return $count > 1 ? $count - 2 : 0; // The very last choice is "another time".
        }
        foreach (array_slice(self::ORDINALS, 0, $count) as $index => $pattern) {
            if (preg_match($pattern, $heard) === 1) {
                return $index;
            }
        }
        foreach ($this->state['choices'] as $index => $choice) {
            if (self::plain($choice['text']) === $said) {
                return $index;
            }
        }

        return null;
    }

    private function service(string $heard): ?int
    {
        $length = preg_match('/\b(30|45|60|90|thirty|sixty|half an hour|trente|soixante|demi heure|an hour|une heure)\b/', $heard, $found) === 1 ? $found[1] : '';
        $length = ['thirty' => 30, 'half an hour' => 30, 'trente' => 30, 'demi heure' => 30, 'sixty' => 60, 'soixante' => 60, 'an hour' => 60, 'une heure' => 60][$length] ?? (int) $length;
        $match = null;
        foreach ($this->app->services()->online($this->clinic['id']) as $service) {
            $name = self::plain($service['name_en'] . ' ' . $service['name_fr']);
            foreach (['massage|masso', 'assess|evaluat|first visit|premiere visite|new patient', 'treatment|traitement|follow up|suivi', 'physio'] as $words) {
                if (preg_match("/{$words}/", $heard) === 1 && preg_match("/{$words}/", $name) === 1) {
                    if ($length === 0 || $length === $service['duration_min']) {
                        return $service['id'];
                    }
                    $match ??= $service['id'];
                    break;
                }
            }
        }

        return $match;
    }

    /** Minutes after midnight for "at 3", "10:30", "4 pm", "14 h 30" or "noon". Hours 1 to 7 are in the afternoon. */
    private static function clock(string $heard): ?int
    {
        if (preg_match('/\b(noon|midi)\b/', $heard) === 1 && !str_contains($heard, 'apres midi')) {
            return 720;
        }
        if (preg_match('/\b(\d{1,2}):(\d{2})\s*(am|pm)?\b|\b(\d{1,2})\s*(am|pm)\b|\b(\d{1,2}) ?(?:h|heures?)(?: (\d{2}))?\b|\b(?:at|around|about) (\d{1,2})\b/', $heard, $found) !== 1) {
            return null;
        }
        $found += array_fill(0, 9, '');
        $hour = (int) ($found[1] . $found[4] . $found[6] . $found[8]);
        $half = $found[3] . $found[5];
        if ($hour > 23) {
            return null;
        }
        if (($half === 'pm' && $hour < 12) || ($half === '' && $hour >= 1 && $hour <= 7)) {
            $hour += 12;
        } elseif ($half === 'am' && $hour === 12) {
            $hour = 0;
        }

        return $hour * 60 + (int) ($found[2] . $found[7]);
    }

    private function minutes(int $start): int
    {
        $local = $this->local($start);

        return (int) $local->format('G') * 60 + (int) $local->format('i');
    }

    /** @return array{from: string, days: int, part: string, at: int|null, onlyTime: bool}|null */
    private function when(string $heard): ?array
    {
        $today = new DateTimeImmutable($this->app->availability()->today($this->clinic));
        $part = match (true) {
            preg_match('/afternoon|apres midi/', $heard) === 1 => 'afternoon',
            preg_match('/morning|matin/', $heard) === 1 => 'morning',
            preg_match('/evening|after work|\bsoir/', $heard) === 1 => 'evening',
            default => 'any',
        };
        $at = self::clock($heard);
        $onlyTime = false;
        $day = null;
        $days = 1;
        foreach (self::MONTHS as $index => $names) {
            if (preg_match("/(?:{$names}) (\d{1,2})|\b(\d{1,2})(?:st|nd|rd|th|er)?(?: of)? (?:{$names})/", $heard, $found) === 1) {
                $number = (int) ($found[1] !== '' ? $found[1] : $found[2]);
                $day = $today->setDate((int) $today->format('Y'), $index + 1, max(1, min(31, $number)));
                $day = $day < $today ? $day->modify('+1 year') : $day;
            }
        }
        if ($day === null && preg_match('/\bthe (\d{1,2})(?:st|nd|rd|th)\b|\ble (\d{1,2})\b/', $heard, $found) === 1) {
            $number = (int) ($found[1] !== '' ? $found[1] : $found[2]);
            $day = $today->setDate((int) $today->format('Y'), (int) $today->format('n') + ($number < (int) $today->format('j') ? 1 : 0), max(1, min(31, $number)));
        }
        if ($day === null) {
            foreach (self::WEEKDAYS as $names => $number) {
                if (preg_match("/\b({$names})\b/", $heard) === 1) {
                    $ahead = ($number - (int) $today->format('N') + 7) % 7;
                    $day = $today->modify('+' . ($ahead === 0 ? 7 : $ahead) . ' days');
                }
            }
        }
        if ($day === null && preg_match('/next week|semaine prochaine/', $heard) === 1) {
            $day = $today->modify('next monday');
            $days = 7;
        } elseif ($day === null && preg_match('/day after tomorrow|apres demain/', $heard) === 1) {
            $day = $today->modify('+2 days');
        } elseif ($day === null && preg_match('/tomorrow|demain/', $heard) === 1) {
            $day = $today->modify('+1 day');
        } elseif ($day === null && preg_match('/\btoday\b|aujourd hui|tonight|ce soir/', $heard) === 1) {
            $day = $today;
        } elseif ($day === null && ($part !== 'any' || preg_match('/soon|any ?time|earliest|whenever|this week|des que possible|plus tot|n importe quand|cette semaine/', $heard) === 1)) {
            $day = $today;
            $days = 14;
        } elseif ($day === null && $at !== null) {
            $day = $today;
            $days = 14;
            $onlyTime = true;
        }

        return $day === null ? null : ['from' => $day->format('Y-m-d'), 'days' => $days, 'part' => $at === null ? $part : 'any', 'at' => $at, 'onlyTime' => $onlyTime];
    }

    private static function isYes(string $heard): bool
    {
        return preg_match('/^(yes|yeah|yep|yup|sure|ok|okay|correct|please|right|perfect|great|confirm|go ahead|oui|d accord|parfait|exact|bien sur|vas y|allez y)\b/', $heard) === 1;
    }

    private static function isNo(string $heard): bool
    {
        return preg_match('/^(no|nope|nah|not|neither|none|non|pas|aucun)\b/', $heard) === 1;
    }

    private static function plain(string $text): string
    {
        $text = (string) transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', mb_substr($text, 0, 300));

        return trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[^a-z0-9: ]+/', ' ', (string) preg_replace('/([ap])\.\s?m\.?/', '$1m', $text))));
    }

    // Helpers

    /** @param array<string, string|int> $params */
    private function say(string $key, array $params = []): void
    {
        $this->state['lines'][] = ['who' => 'agent', 'text' => $this->t($key, $params)];
    }

    private function t(string $key, array $params = []): string
    {
        return $this->app->lang()->get($this->state['locale'], $key, $params);
    }

    /** @param list<string> $keys */
    private function choices(array $keys, string $step): void
    {
        $this->state['choices'] = array_map(fn (string $key) => ['text' => $this->t($key)], $keys);
        $this->state['step'] = $step;
    }

    private function yesNo(string $step): void
    {
        $this->choices(['state.yes', 'state.no'], $step);
    }

    private function name(array $service): string
    {
        return $this->state['locale'] === 'fr-CA' && (string) $service['name_fr'] !== '' ? $service['name_fr'] : $service['name_en'];
    }

    private function local(int $time): DateTimeImmutable
    {
        return (new DateTimeImmutable('@' . $time))->setTimezone(new DateTimeZone($this->clinic['timezone']));
    }

    private function spoken(int $time): string
    {
        $locale = $this->state['locale'];

        return $this->t('agent.at', ['day' => $this->app->format()->date($this->local($time)->format('Y-m-d'), $locale, 'day'), 'time' => rtrim($this->app->format()->when(Availability::sql($time), 'time', $locale, $this->clinic['timezone']))]);
    }

    /** @return array<string, mixed>|null */
    private function nextVisit(): ?array
    {
        if ($this->state['patient'] === null) {
            return null;
        }
        $now = $this->app->clock()->sql();
        $next = null;
        foreach ($this->app->appointments()->ofPatient($this->clinic['id'], $this->state['patient']) as $visit) {
            $next = $visit['status'] === 'booked' && $visit['starts_at'] > $now ? $visit : $next; // newest first, so the last one is the soonest
        }

        return $next;
    }

    /** @return array<string, mixed> what the booking form would have sent */
    private function person(): array
    {
        if ($this->state['patient'] === null) {
            return self::NEW_CALLER;
        }
        $patient = $this->app->patients()->find($this->clinic['id'], $this->state['patient']);

        return [
            'first_name' => $patient['first_name'], 'last_name' => $patient['last_name'], 'preferred_name' => (string) $patient['preferred_name'], 'dob' => $this->app->patientRecords()->dob($patient),
            'email' => (string) $patient['email'], 'phone' => (string) $patient['phone'], 'contact_name' => (string) $patient['contact_name'], 'contact_relationship' => (string) $patient['contact_relationship'], 'sms' => $patient['sms_opt_in'] === 1,
        ];
    }

    private function sealed(): string
    {
        return $this->app->crypto()->encrypt(json_encode($this->state['lines'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }
}
