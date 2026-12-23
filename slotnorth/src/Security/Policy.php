<?php

declare(strict_types=1);

namespace SlotNorth\Security;

/** The permission table in F09, in one place. "own" means: only the practitioner's own records. */
final class Policy
{
    private const TABLE = [
        // action => owner, manager, reception, practitioner
        'team' => [true, false, false, false],
        'plan' => [true, false, false, false],
        'export' => [true, false, false, false],
        'agreement' => [true, false, false, false],
        'services' => [true, true, false, false],
        'hours' => [true, true, false, 'own'],
        'settings' => [true, true, false, false],
        'templates' => [true, true, false, false],
        'appointments' => [true, true, true, 'own'],
        'waitlist' => [true, true, true, false],
        'patients' => [true, true, true, 'own'],
        'form_answers' => [true, true, 'if_allowed', 'own'],
        'reports' => [true, true, false, false],
        'audit' => [true, true, false, false],
        // Release 2, demo mode only
        'care' => [true, false, false, 'own'],
        'billing' => [true, true, true, false],
        'inbox' => [true, true, true, false],
        'calls' => [true, true, true, false],
        'insights' => [true, true, false, false],
        'connections' => [true, true, false, false],
        'phrases' => [true, true, true, true],
        // From F12, F15 and F16
        'merge' => [true, true, false, false],
        'export_patient' => [true, true, false, false],
        'privacy_log' => [true, true, true, false],
        'privacy_decide' => [true, false, false, false],
    ];

    private const ROLES = ['owner', 'manager', 'reception', 'practitioner'];

    public static function allows(string $role, string $action, bool $receptionSeesForms = false): bool
    {
        $rule = self::rule($role, $action);

        return $rule === 'if_allowed' ? $receptionSeesForms : $rule !== false;
    }

    /** True when the role may use the action, but only on the practitioner's own records. */
    public static function ownOnly(string $role, string $action): bool
    {
        return self::rule($role, $action) === 'own';
    }

    /** @return list<string> roles that may open a page for this action */
    public static function roles(string $action): array
    {
        return array_values(array_filter(self::ROLES, static fn (string $role) => self::rule($role, $action) !== false));
    }

    private static function rule(string $role, string $action): bool|string
    {
        $column = array_search($role, self::ROLES, true);

        return $column === false || !isset(self::TABLE[$action]) ? false : self::TABLE[$action][$column];
    }
}
