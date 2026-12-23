<?php

declare(strict_types=1);

namespace SlotNorth\Services;

use SlotNorth\Core\App;

/** Clinical notes, home exercises and messages. Text is encrypted before it is stored. */
final class Care
{
    public const PARTS = ['subjective', 'objective', 'assessment', 'plan'];

    /** exercise => picture */
    public const EXERCISES = ['neck_turns' => 'yoga', 'shoulder_rolls' => 'stretch', 'cat_cow' => 'yoga', 'bridge' => 'muscle', 'squats' => 'lift', 'calf_raises' => 'leg', 'walking' => 'walk', 'cycling' => 'bike'];

    public function __construct(private readonly App $app)
    {
    }

    /** @return list<array<string, mixed>> */
    public function notes(int $clinicId, int $patientId): array
    {
        return array_map(fn (array $row) => ['text' => $this->open($row['body_enc'])] + array_diff_key($row, ['body_enc' => 1]), $this->app->care()->notes($clinicId, $patientId));
    }

    /** @param array<string, string> $text */
    public function seal(array $text): string
    {
        return $this->app->crypto()->encrypt(json_encode($text, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    /** @return array<string, string> */
    public function open(string $sealed): array
    {
        return json_decode((string) $this->app->crypto()->decrypt($sealed), true) ?? [];
    }

    /**
     * A first draft of the "subjective" part, copied from the patient's own form. It repeats what the
     * patient wrote and adds nothing: no diagnosis, no score, no advice.
     */
    public function draftFromForm(int $clinicId, int $patientId, string $locale): ?string
    {
        foreach ($this->app->forms()->ofPatient($clinicId, $patientId) as $form) {
            if (!in_array($form['status'], ['submitted', 'reviewed'], true)) {
                continue;
            }
            $lines = [];
            foreach ($this->app->formDocument()->data($this->app->forms()->assignment($clinicId, $form['id']), $locale)['steps'] as $section) {
                foreach ($section['rows'] as $row) {
                    if (in_array($row['key'], ['help_with', 'where', 'since', 'conditions', 'medicines', 'allergies', 'goals'], true) && !in_array($row['answer'], ['', '–', null], true)) {
                        $lines[] = $row['question'] . ' ' . $row['answer'];
                    }
                }
            }

            return $lines === [] ? null : implode("\n", $lines);
        }

        return null;
    }

    public function write(int $clinicId, int $patientId, string $author, string $name, string $text): void
    {
        $this->app->care()->addMessage($clinicId, $patientId, $author, $name, $this->app->crypto()->encrypt($text), $this->app->clock()->sql());
    }

    /** @return list<array<string, mixed>> oldest first */
    public function messages(int $clinicId, int $patientId): array
    {
        return array_reverse(array_map(fn (array $row) => ['text' => (string) $this->app->crypto()->decrypt($row['body_enc'])] + array_diff_key($row, ['body_enc' => 1]), $this->app->care()->messages($clinicId, $patientId)));
    }

    /** Ticks an exercise for a day, or takes the tick away. */
    public function toggleDay(int $clinicId, int $patientId, int $id, string $day): void
    {
        foreach ($this->app->care()->exercises($clinicId, $patientId) as $row) {
            if ($row['id'] === $id) {
                $days = array_filter(explode(',', $row['days_done']));
                $days = in_array($day, $days, true) ? array_diff($days, [$day]) : [...$days, $day];
                sort($days);
                $this->app->care()->saveDays($clinicId, $patientId, $id, implode(',', array_slice($days, -30)));
            }
        }
    }
}
