<?php

declare(strict_types=1);

namespace SlotNorth\Services;

use DateTimeImmutable;
use DateTimeZone;
use SlotNorth\Core\App;
use SlotNorth\Core\Input;

final class Patients
{
    public const RELATIONSHIPS = ['parent', 'guardian', 'caregiver', 'other'];

    public function __construct(private readonly App $app)
    {
    }

    /**
     * Reads the F02 fields.
     *
     * @return array<string, mixed>
     */
    public function read(Input $in, array $clinic, bool $byStaff = false): array
    {
        $other = $in->checked('for_other');

        return [
            'first_name' => $in->name('first_name'),
            'last_name' => $in->name('last_name'),
            'preferred_name' => $in->name('preferred_name', false),
            'dob' => $in->birthDate('dob', $this->app->availability()->today($clinic)),
            'email' => $in->email('email', !$byStaff),
            'phone' => $in->phone('phone', !$byStaff),
            'sms' => $in->checked('sms'),
            'contact_name' => $other ? $in->name('contact_name', max: 120) : '',
            'contact_relationship' => $other ? $in->choice('contact_relationship', self::RELATIONSHIPS) : '',
        ];
    }

    public function dobHash(int $clinicId, string $dob): string
    {
        return hash_hmac('sha256', "dob|{$clinicId}|{$dob}", $this->app->config->key('app.hash_key'));
    }

    /** @param array<string, mixed> $patient */
    public function dob(array $patient): string
    {
        return (string) $this->app->crypto()->decrypt($patient['date_of_birth_enc']);
    }

    /**
     * Finds the patient only when email, last name and date of birth all match. Otherwise makes a new
     * record, flagged for staff when someone similar exists. Callers never tell the visitor which happened.
     *
     * @return array{id: int, new: bool}
     */
    public function findOrCreate(int $clinicId, array $data, string $locale): array
    {
        $now = $this->app->clock()->sql();
        $hash = $this->dobHash($clinicId, $data['dob']);
        $known = $data['email'] === '' ? null : $this->app->patients()->match($clinicId, $data['email'], $data['last_name'], $hash);
        if ($known !== null) {
            $changes = ['locale' => $locale];
            if ($data['phone'] !== '') {
                $changes['phone'] = $data['phone'];
            }
            if ($data['preferred_name'] !== '') {
                $changes['preferred_name'] = $data['preferred_name'];
            }
            $this->app->patients()->update($clinicId, $known['id'], $changes, $now);

            return ['id' => $known['id'], 'new' => false];
        }

        return ['id' => $this->app->patients()->create($clinicId, [
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'preferred_name' => $data['preferred_name'] ?: null,
            'date_of_birth_enc' => $this->app->crypto()->encrypt($data['dob']),
            'dob_hash' => $hash,
            'email' => $data['email'] ?: null,
            'phone' => $data['phone'] ?: null,
            'locale' => $locale,
            'contact_name' => $data['contact_name'] ?: null,
            'contact_relationship' => $data['contact_relationship'] ?: null,
            'possible_duplicate_of' => $this->app->patients()->similar($clinicId, $data['email'], $data['last_name'], $hash),
            'created_at' => $now,
            'updated_at' => $now,
        ]), 'new' => true];
    }

    /** Stores a choice about texts and the record of it. Nothing is recorded when a new patient simply leaves the box empty. */
    public function chooseTexts(int $clinicId, int $patientId, bool $wanted, string $locale, string $ip): void
    {
        $patient = $this->app->patients()->find($clinicId, $patientId);
        if (($patient['sms_opt_in'] === 1) === $wanted) {
            return;
        }
        $now = $this->app->clock()->sql();
        $this->app->patients()->update($clinicId, $patientId, ['sms_opt_in' => $wanted ? 1 : 0], $now);
        $this->app->consents()->forPatient($clinicId, $patientId, 'sms_reminders', $wanted, $this->app->content()->version('privacy'), $locale, $ip, $now);
    }

    /** Last visit, or 18th birthday if later, plus the clinic's retention years. */
    public static function retainUntil(string $dob, string $lastVisit, int $years, int $adultAge = 18): string
    {
        $birth = new DateTimeImmutable($dob);
        $adult = $birth->modify("+{$adultAge} years");
        $visit = new DateTimeImmutable($lastVisit);
        if ($adult > $visit) {
            return $birth->modify('+' . ($adultAge + $years) . ' years')->format('Y-m-d');
        }

        return $visit->modify("+{$years} years")->format('Y-m-d');
    }

    /** Works out the last completed visit and the retention date again. */
    public function refreshVisits(array $clinic, int $patientId): void
    {
        $patient = $this->app->patients()->find($clinic['id'], $patientId);
        $last = null;
        foreach ($this->app->appointments()->ofPatient($clinic['id'], $patientId) as $visit) {
            if (in_array($visit['status'], ['arrived', 'completed'], true)) {
                $last = $visit['starts_at'];
                break;
            }
        }
        $retain = null;
        if ($last !== null) {
            $local = (new DateTimeImmutable($last, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone($clinic['timezone']))->format('Y-m-d');
            $retain = self::retainUntil($this->dob($patient), $local, $clinic['retention_years'], $this->app->country()['adult_age']);
        }
        $this->app->patients()->update($clinic['id'], $patientId, ['last_visit_at' => $last, 'retain_until' => $retain], $this->app->clock()->sql());
    }

    /**
     * Joins two records. Empty fields of the kept record are filled from the other; the stricter message choice wins.
     *
     * @param array<string, string> $choices field => "other" to take the other record's value
     */
    public function merge(array $clinic, int $keepId, int $otherId, array $choices): void
    {
        $clinicId = $clinic['id'];
        $this->app->db()->transaction(function () use ($clinic, $clinicId, $keepId, $otherId, $choices): void {
            $keep = $this->app->patients()->find($clinicId, $keepId);
            $other = $this->app->patients()->find($clinicId, $otherId);
            $values = [
                'email_opt_out' => max($keep['email_opt_out'], $other['email_opt_out']),
                'sms_opt_in' => min($keep['sms_opt_in'], $other['sms_opt_in']),
            ];
            foreach (['first_name', 'last_name', 'preferred_name', 'email', 'phone', 'locale', 'contact_name', 'contact_relationship'] as $field) {
                if (($choices[$field] ?? '') === 'other' || $keep[$field] === null) {
                    $values[$field] = $other[$field] ?? $keep[$field];
                }
            }
            if (($choices['dob'] ?? '') === 'other') {
                $values += ['date_of_birth_enc' => $other['date_of_birth_enc'], 'dob_hash' => $other['dob_hash']];
            }
            $notes = array_filter([$this->note($keep), $this->note($other)]);
            $values['notes_enc'] = $notes === [] ? null : $this->app->crypto()->encrypt(mb_substr(implode("\n", $notes), 0, 2000));
            $this->app->patients()->moveAll($clinicId, $otherId, $keepId);
            $this->app->patients()->update($clinicId, $keepId, $values, $this->app->clock()->sql());
            $this->refreshVisits($clinic, $keepId);
        });
    }

    /** @param array<string, mixed> $patient */
    public function note(array $patient): string
    {
        return $patient['notes_enc'] === null ? '' : (string) $this->app->crypto()->decrypt($patient['notes_enc']);
    }
}
