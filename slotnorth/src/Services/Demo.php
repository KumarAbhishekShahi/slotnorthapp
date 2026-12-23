<?php

declare(strict_types=1);

namespace SlotNorth\Services;

use DateTimeImmutable;
use DateTimeZone;
use SlotNorth\Core\App;
use SlotNorth\Core\Clock;
use SlotNorth\Core\ConfigException;
use SlotNorth\Core\Ids;
use SlotNorth\Core\Migrator;

/** The fictional clinic: made, wiped, and kept away from real ones. */
final class Demo
{
    public const SLUG = 'maple-lane-demo';
    /** Card on /demo => account */
    public const STAFF = ['owner' => 'owner.demo@example.com', 'practitioner' => 'therapist.demo@example.com', 'reception' => 'reception.demo@example.com'];
    public const RECEPTION = self::STAFF['reception'];
    public const PATIENT = 'avery@example.com';
    private const ZONE = 'America/Toronto';

    /** Name, language, date of birth, phone ending, texts on. All fictional. */
    private const PATIENTS = [
        ['Avery', 'Testwood', 'en-CA', '1984-02-29', '01', true],
        ['Béatrice', 'Lafiction', 'fr-CA', '1957-08-14', '02', true],
        ['Harjit', 'Namoona', 'en-CA', '1979-11-03', '03', true],
        ['Lin', 'Shifan', 'en-CA', '1991-05-20', '04', false],
        ['Mateo', 'Ejemplo', 'en-CA', '1988-07-07', '05', true],
        ['Priya', 'Udaharan', 'en-CA', '1995-01-12', '06', true],
        ['Owen', 'Placeholder', 'en-CA', '1962-10-30', '07', false],
        ['Sofia', 'Campione', 'en-CA', '2001-03-18', '08', true],
        ['Noah', 'Samplewell', 'en-CA', '1973-12-25', '09', false],
        ['Émile', 'Exemple', 'fr-CA', '1969-06-24', '10', false],
        ['Grace', 'Mockford', 'en-CA', '1950-04-02', '11', false],
        ['Tariq', 'Misaal', 'en-CA', '1986-09-09', '12', true],
    ];

    /** Patient, form language, what they wrote. The words match demo_seed.sql, except the first. */
    private const FORMS = [
        [0, 'en-CA', 'My knee aches after running.', 'None', 'None', 'Run a 10 km race again.', 'knee', 'month'],
        [1, 'fr-CA', "J'ai mal au bas du dos depuis deux semaines.", 'La douleur est pire le matin.', 'Aucune', '', 'lower_back', 'month'],
        [2, 'en-CA', 'ਮੇਰੇ ਗੋਡੇ ਵਿੱਚ ਦਰਦ ਹੈ।', '', 'None', 'ਮੈਂ ਟਰੱਕ ਚਲਾਉਂਦਾ ਹਾਂ।', 'knee', 'year'],
        [3, 'en-CA', '我的脖子很僵硬。', '', 'None', '我走楼梯时膝盖疼。', 'neck', 'week'],
        [4, 'en-CA', 'Me duele el hombro cuando levanto el brazo.', '[demo: respuesta lenta]', 'Trabajo sentada ocho horas al día.', 'Quiero volver a jugar fútbol.', 'shoulder', 'year'],
        [9, 'fr-CA', 'Je suis tombé sur la glace en janvier.', '[demo: service indisponible]', 'Aucune', '', 'hip', 'longer'],
    ];

    public function __construct(private readonly App $app)
    {
    }

    /** Pilot and live must never run beside fictional people. */
    public function refuseOutsideDemo(): void
    {
        if (!$this->app->config->isDemo() && $this->rowsExist()) {
            throw new ConfigException('Demo rows exist in this database, so the app will not start in ' . $this->app->config->string('app.env') . ' mode. Run: php cron/cli.php demo:purge --confirm=PURGE');
        }
    }

    public function rowsExist(): bool
    {
        return (int) $this->app->db()->value('SELECT EXISTS(SELECT 1 FROM clinics WHERE is_demo = 1) OR EXISTS(SELECT 1 FROM users WHERE is_demo = 1) OR EXISTS(SELECT 1 FROM demo_translations)') === 1;
    }

    /** @return array<string, mixed>|null */
    public function clinic(): ?array
    {
        $clinic = $this->app->clinics()->findBySlug(self::SLUG);

        return $clinic !== null && $clinic['is_demo'] === 1 ? $clinic : null;
    }

    /**
     * Called before each page while app.env is demo. Adds the tables of a newer release, and makes the
     * sample clinic again when it is incomplete or when the nightly cron job did not run.
     *
     * @return bool true when the sample clinic was made again
     */
    public function keepReady(): bool
    {
        if (!$this->app->config->isDemo()) {
            return false;
        }
        $db = $this->app->db();
        if ($db->all("SHOW TABLES LIKE 'schema_migrations'") === []) {
            return false; // Not installed yet.
        }
        $done = array_column($db->all('SELECT version FROM schema_migrations'), 'version');
        $files = array_map(static fn (string $file) => substr(basename($file), 0, 4), glob($this->app->root . '/database/migrations/*.sql') ?: []);
        $missing = array_diff($files, $done) !== [];
        $clinic = $missing ? null : $this->clinic();
        if (!$missing && ($clinic === null || !$this->isOld($clinic))) {
            return false;
        }
        $lock = substr(hash('sha256', $db->databaseName() . '|demo-ready'), 0, 60);
        if (!$db->lock($lock, 20)) {
            return false;
        }
        try {
            @set_time_limit(120);
            if ($missing) {
                (new Migrator($db, $this->app->clock(), $this->app->root . '/database'))->run();
            }
            $clinic = $this->clinic();
            if ($clinic === null || !$this->isOld($clinic)) {
                return false; // Another visitor's page did it while this one waited.
            }
            $this->reset();

            return true;
        } finally {
            $db->unlock($lock);
        }
    }

    /** Older than the last nightly reset (8:00 UTC), or without the sample content of release 2. */
    private function isOld(array $clinic): bool
    {
        $now = $this->app->clock()->now();
        $night = $now->setTime(8, 0);
        $night = $night > $now ? $night->modify('-1 day') : $night;

        return $clinic['created_at'] < $night->format(Clock::SQL) || $this->app->care()->locations($clinic['id']) === [];
    }

    /** Signs the visitor in as one of the fictional staff. */
    public function enterAs(string $role): bool
    {
        $clinic = $this->clinic();
        $user = $clinic === null ? null : $this->app->users()->findByEmail(self::STAFF[$role]);
        if ($user === null || $this->app->memberships()->findActive($clinic['id'], $user['id']) === null) {
            return false;
        }
        $this->app->session()->signIn($user['id'], $clinic['id'], $user['session_version']);
        $this->app->users()->signedIn($user['id'], $this->app->clock()->sql());

        return true;
    }

    /** @return bool false when the demo clinic is already there */
    public function seed(): bool
    {
        if (!$this->app->config->isDemo()) {
            throw new ConfigException('Demo data can only be loaded while app.env is demo.');
        }
        if ($this->clinic() !== null) {
            return false;
        }
        $this->app->content()->ensureStarters();
        $this->app->formEditor()->ensureStarters();
        $this->app->db()->transaction(function (): void {
            foreach (Migrator::split((string) file_get_contents($this->app->root . '/database/demo_seed.sql')) as $statement) {
                $this->app->db()->pdo()->exec($statement);
            }
            $this->makeClinic();
        });

        return true;
    }

    /**
     * Deletes every demo clinic and user, their files, and the sample translations.
     *
     * @return array<string, int> how many of each were there
     */
    public function purge(): array
    {
        $db = $this->app->db();
        $counts = [];
        foreach (['patients', 'appointments', 'form_assignments', 'waitlist_entries', 'notifications', 'practitioners', 'services', 'exports'] as $table) {
            $counts[$table] = (int) $db->value("SELECT COUNT(*) FROM {$table} WHERE clinic_id IN (SELECT id FROM clinics WHERE is_demo = 1)");
        }
        $clinics = array_column($db->all('SELECT id FROM clinics WHERE is_demo = 1'), 'id');
        $counts['clinics'] = count($clinics);
        $before = (int) $db->value('SELECT COUNT(*) FROM users');
        foreach ($clinics as $id) {
            $this->app->privacy()->deleteClinic($id);
        }
        $db->run('DELETE FROM users WHERE is_demo = 1');
        $counts['users'] = $before - (int) $db->value('SELECT COUNT(*) FROM users');
        $counts['demo_translations'] = $db->run('DELETE FROM demo_translations')->rowCount();

        return $counts;
    }

    /** Every night: visitors' changes go, the seed comes back with fresh dates. */
    public function reset(): void
    {
        if (!$this->app->config->isDemo()) {
            throw new ConfigException('demo:reset only runs while app.env is demo.');
        }
        $this->purge();
        foreach (['support_tickets', 'rate_limits', 'auth_tokens'] as $table) {
            $this->app->db()->run("DELETE FROM {$table}");
        }
        $this->app->db()->run('DELETE FROM notifications WHERE is_simulated = 1 OR clinic_id IS NULL');
        $this->seed();
    }

    /**
     * What the clinic's messages say, newest first. Addresses that visitors typed are not shown to other visitors.
     *
     * @return list<array<string, mixed>>
     */
    public function outbox(int $clinicId): array
    {
        $rows = $this->app->db()->all(
            "SELECT * FROM notifications WHERE clinic_id = :clinic AND (patient_id IS NOT NULL OR template IN ('new_booking', 'form_submitted')) AND status <> 'skipped' AND send_after <= :now ORDER BY COALESCE(sent_at, created_at) DESC, id DESC LIMIT 50",
            ['clinic' => $clinicId, 'now' => $this->app->clock()->sql()],
        );
        $list = [];
        foreach ($rows as $row) {
            $message = $row['params_enc'] === null ? 'skipped' : $this->app->messages()->build($row);
            $sent = is_array($message);
            $text = $sent ? $message['text'] : '';
            $list[] = [
                'channel' => $row['channel'],
                'status' => $row['status'],
                'time' => $row['sent_at'] ?? $row['created_at'],
                'to' => $sent && preg_match('/@example\.com$|^\+16135550[01]\d\d$/D', $message['to']) === 1 ? $message['to'] : null,
                'subject' => $sent ? $message['subject'] : null,
                'parts' => preg_split('~(https?://\S+)~', trim(explode("\n\n--\n", $text)[0]), -1, PREG_SPLIT_DELIM_CAPTURE) ?: [],
            ];
        }

        return $list;
    }

    private function makeClinic(): void
    {
        $app = $this->app;
        $now = $app->clock()->sql();
        $id = $app->clinics()->create([
            'slug' => self::SLUG, 'name' => 'Maple Lane Physio (Demo)', 'address_line' => '10 Example Street', 'city' => 'Ottawa', 'postal_code' => 'K1A 0B1', 'phone' => '+16135550100',
            'email' => 'clinic.demo@example.com', 'cancellation_policy_en' => 'Please give us 24 hours. We may charge for later cancellations.',
            'cancellation_policy_fr' => "Merci de nous aviser 24 heures à l'avance. Des frais peuvent s'appliquer ensuite.",
            'privacy_contact_name' => 'Dana Fictif', 'privacy_contact_email' => 'owner.demo@example.com',
            'status' => 'live', 'is_demo' => 1, 'reception_can_view_forms' => 1, 'search_indexing' => 0,
            'agreement_version' => $app->content()->version('agreement'), 'agreement_accepted_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $app->subscriptions()->create($id, ['plan' => 'clinic', 'status' => 'active', 'updated_at' => $now]);
        $owner = $this->person($id, 'owner.demo@example.com', 'Dana Fictif', 'owner', $now);
        $this->person($id, self::RECEPTION, 'Marcus Pretend', 'reception', $now);
        $second = $this->person($id, 'therapist.demo@example.com', 'Sam Modelo', 'practitioner', $now);

        $practitioners = [];
        foreach ([['Dana Fictif', 'Physiotherapist', 'Physiothérapeute', 'English, français', $owner], ['Sam Modelo', 'Registered massage therapist', 'Massothérapeute', 'English, español', $second]] as $order => [$name, $en, $fr, $languages, $user]) {
            $prac = $app->practitioners()->create($id, ['user_id' => $user, 'display_name' => $name, 'title_en' => $en, 'title_fr' => $fr, 'languages' => $languages, 'sort_order' => $order, 'created_at' => $now]);
            $rules = [];
            for ($day = 1; $day <= 7; $day++) { // Open every day, so that the demo is never empty.
                $rules[] = ['weekday' => $day, 'start' => '09:00', 'end' => '12:30'];
                $rules[] = ['weekday' => $day, 'start' => '13:00', 'end' => '18:00'];
            }
            $app->hours()->replaceRules($id, $prac, $rules);
            $practitioners[] = $prac;
        }
        $starters = array_column($app->forms()->starters(), null, 'name');
        $form = $app->formEditor()->copyStarter($id, $starters['Health history'], $owner);
        $app->formEditor()->publish($id, $app->forms()->newestVersion($form), ['en-CA' => 'Dana Fictif', 'fr-CA' => 'Dana Fictif']);

        $app->demoExtras()->addLanguages($app->forms()->newestVersion($form, true)['id']);

        $services = [];
        foreach ([['Physiotherapy assessment', 'Évaluation en physiothérapie', 60, 15, 11000, 0], ['Physiotherapy treatment', 'Traitement de physiothérapie', 45, 15, 9000, 0], ['Massage therapy, 60 minutes', 'Massothérapie, 60 minutes', 60, 15, 10500, 1], ['Massage therapy, 30 minutes', 'Massothérapie, 30 minutes', 30, 15, 6500, 1]] as $order => [$en, $fr, $length, $buffer, $price, $who]) {
            $service = $app->services()->create($id, ['name_en' => $en, 'name_fr' => $fr, 'duration_min' => $length, 'buffer_min' => $buffer, 'price_cents' => $price, 'tax_note' => $who === 1 ? 'plus_tax' : 'no_tax', 'sort_order' => $order, 'created_at' => $now]);
            $app->services()->setPractitioners($id, $service, [$practitioners[$who]]);
            $app->services()->setForms($service, [$form => 'new_patients']);
            $services[] = ['id' => $service, 'length' => $length, 'buffer' => $buffer];
        }
        $patients = $this->patients($id);
        $visits = $this->appointments($app->clinics()->find($id), $practitioners, $services, $patients);
        $this->forms($id, $form, $patients, $visits);
        $this->waitlist($id, $services, $patients);
        $app->demoExtras()->seed($app->clinics()->find($id), $patients);
    }

    private function person(int $clinicId, string $email, string $name, string $role, string $now): int
    {
        // "!" matches no password: these people are entered from /demo only.
        $user = $this->app->users()->create($email, '!', $name, 'en-CA', $now, true);
        $this->app->db()->run('UPDATE users SET is_demo = 1 WHERE id = :id', ['id' => $user]);
        $this->app->memberships()->add($clinicId, $user, $role, $now);

        return $user;
    }

    /** @return list<int> */
    private function patients(int $clinicId): array
    {
        $ids = [];
        foreach (self::PATIENTS as [$first, $last, $locale, $dob, $phone, $texts]) {
            $id = $this->app->patientRecords()->findOrCreate($clinicId, [
                'first_name' => $first, 'last_name' => $last, 'preferred_name' => '', 'dob' => $dob, 'phone' => '+161355501' . $phone, 'contact_name' => '', 'contact_relationship' => '',
                'email' => strtolower((string) transliterator_transliterate('Any-Latin; Latin-ASCII', $first)) . '@example.com',
            ], $locale)['id'];
            $this->app->consents()->forPatient($clinicId, $id, 'privacy_notice', true, $this->app->content()->version('privacy'), $locale, '', $this->app->clock()->sql());
            if ($texts) {
                $this->app->patientRecords()->chooseTexts($clinicId, $id, true, $locale, '');
            }
            $ids[] = $id;
        }

        return $ids;
    }

    /**
     * 40 visits from four days ago to five days ahead, two for each practitioner a day.
     *
     * @return array<int, int> patient => first visit
     */
    private function appointments(array $clinic, array $practitioners, array $services, array $patients): array
    {
        $zone = new DateTimeZone(self::ZONE);
        $today = $this->app->clock()->now()->setTimezone($zone)->setTime(0, 0);
        $now = $this->app->clock()->now();
        $created = $now->modify('-12 days')->format(Clock::SQL);
        $first = [];
        for ($i = 0; $i < 40; $i++) {
            $day = $today->modify((intdiv($i, 4) - 4) . ' days');
            $who = $i % 2;
            $service = $services[$who * 2 + ($i % 3 === 0 ? 0 : 1)];
            [$hour, $minute] = [[9, 30], [10, 30], [14, 0], [15, 30]][$i % 4];
            $start = $day->setTime($hour, $minute)->setTimezone(new DateTimeZone('UTC'));
            $end = $start->modify("+{$service['length']} minutes");
            $patient = $patients[$i % 12];
            $status = match (true) {
                $i === 26 => 'cancelled', // two days ahead, so that the waitlist has a time to offer
                $end < $now => in_array($i, [5, 13], true) ? 'no_show' : ($i === 9 ? 'cancelled' : 'completed'),
                $start < $now => 'arrived',
                default => 'booked',
            };
            $id = $this->app->appointments()->create($clinic['id'], [
                'public_id' => Ids::publicId(), 'practitioner_id' => $practitioners[$who], 'service_id' => $service['id'], 'patient_id' => $patient,
                'starts_at' => $start->format(Clock::SQL), 'ends_at' => $end->format(Clock::SQL), 'blocks_until' => $end->modify("+{$service['buffer']} minutes")->format(Clock::SQL),
                'status' => $status, 'source' => $i % 3 === 1 ? 'staff' : 'online', 'locale' => self::PATIENTS[$i % 12][2],
                'cancelled_by' => $status === 'cancelled' ? 'patient' : null, 'cancelled_at' => $status === 'cancelled' ? min($now->format(Clock::SQL), $start->modify('-1 day')->format(Clock::SQL)) : null,
                'created_at' => $created, 'updated_at' => $created,
            ]);
            $this->app->appointments()->addEvent($id, 'created', $i % 3 === 1 ? 'staff' : 'patient', null, null, null, $created);
            $first[$patient] ??= $id;
        }
        foreach ($patients as $patient) {
            $this->app->patientRecords()->refreshVisits($clinic, $patient);
        }

        return $first;
    }

    private function forms(int $clinicId, int $templateId, array $patients, array $visits): void
    {
        $version = $this->app->forms()->newestVersion($templateId, true);
        $now = $this->app->clock()->now();
        foreach (self::FORMS as $index => [$who, $locale, $reason, $medicines, $allergies, $goals, $where, $since]) {
            $patient = $patients[$who];
            $visit = $this->app->appointments()->find($clinicId, $visits[$patient]);
            $done = (new DateTimeImmutable($visit['starts_at'], new DateTimeZone('UTC')))->modify('-1 day');
            $done = min($done, $now->modify('-' . (($index + 1) * 40) . ' minutes'))->format(Clock::SQL);
            $id = $this->app->forms()->createAssignment($clinicId, [
                'public_id' => Ids::publicId(), 'patient_id' => $patient, 'appointment_id' => $visit['id'], 'form_version_id' => $version['id'], 'locale' => $locale,
                'expires_at' => (new DateTimeImmutable($visit['ends_at'], new DateTimeZone('UTC')))->modify('+1 day')->format(Clock::SQL), 'created_at' => $visit['created_at'],
            ]);
            $name = self::PATIENTS[$who][0] . ' ' . self::PATIENTS[$who][1];
            $answers = [
                'contact_name' => 'Alex Contactfictif', 'contact_phone' => '613-555-0199', 'help_with' => $reason, 'where' => [$where], 'since' => $since, 'conditions' => ['none'],
                'medicines' => $medicines, 'allergies' => $allergies, 'goals' => $goals,
            ];
            $this->app->formService()->saveStep($this->app->forms()->assignment($clinicId, $id), array_filter($answers, static fn ($answer) => $answer !== ''), 5);
            $this->app->forms()->finishResponse($id, $name, $done);
            $this->app->forms()->updateAssignment($clinicId, $id, ['status' => 'submitted', 'submitted_at' => $done]);
        }
    }

    private function waitlist(int $clinicId, array $services, array $patients): void
    {
        $now = $this->app->clock()->now();
        $today = $now->setTimezone(new DateTimeZone(self::ZONE));
        foreach ([[5, 0, 'any'], [7, 1, 'any'], [11, 2, 'afternoon'], [0, 0, 'any'], [4, 3, 'evening']] as $order => [$who, $service, $part]) {
            $asked = $now->modify('-' . (10 - $order) . ' hours')->format(Clock::SQL);
            $this->app->waitlistEntries()->createEntry($clinicId, [
                'public_id' => Ids::publicId(), 'patient_id' => $patients[$who], 'service_id' => $services[$service]['id'], 'date_from' => $today->format('Y-m-d'),
                'date_to' => $today->modify('+30 days')->format('Y-m-d'), 'day_part' => $part, 'created_at' => $asked, 'updated_at' => $asked,
            ]);
            $this->app->consents()->forPatient($clinicId, $patients[$who], 'waitlist_messages', true, $this->app->content()->version('privacy'), self::PATIENTS[$who][2], '', $asked);
        }
    }
}
